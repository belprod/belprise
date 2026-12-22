<?php

declare(strict_types=1);

namespace Belprise\Tests;

use Belprise\Lifecycle\Downgrade;
use Belprise\Lifecycle\Notices;
use Belprise\Lifecycle\OrganizationDeletion;
use Belprise\Lifecycle\TransferLifecycle;
use Belprise\Tests\Support\TransferTestCase;
use DateTimeImmutable;

/**
 * Transfers in time (§5.18, §5.14, §5.12), with a simulated clock: expiry at
 * J+30 and nothing more, extension, traces, unfinished uploads, the e-mails
 * each author chose, purge before the videos.
 */
final class TransferLifecycleTest extends TransferTestCase
{
    private function lifecycle(): TransferLifecycle
    {
        $services = $this->app->services();

        return new TransferLifecycle($services->db(), $services->storage(), new Notices($services->db(), $this->outbox, 'https://app.exemple.test'));
    }

    /** Sends a transfer, then sets its dates as if it was sent at $sent. */
    private function sentAt(string $sent, array $files = ['a.txt' => 'bonjour']): array
    {
        $transfer = $this->sendTransfer($files);
        $this->db()->prepare("UPDATE transfers SET created_at = ?, sent_at = ?, expires_at = datetime(?, '+30 days') WHERE id = ?")
            ->execute([$sent, $sent, $sent, $transfer['id']]);

        return $transfer;
    }

    private function state(int $id): string
    {
        return (string) $this->db()->query('SELECT state FROM transfers WHERE id = ' . $id)->fetchColumn();
    }

    public function testAtJ30TheFilesGoAndNothingElseAndTheLinkSaysItExpired(): void
    {
        $old = $this->sentAt('2027-01-01 10:00:00');
        $young = $this->sentAt('2027-01-05 10:00:00', ['b.txt' => 'salut']);
        $this->outbox->messages = [];

        // J0 and J+29: nothing.
        self::assertSame([], $this->lifecycle()->run(self::at('2027-01-01 10:00:00'), false));
        self::assertSame([], array_filter($this->lifecycle()->run(self::at('2027-01-30 10:00:00'), false), static fn ($e) => $e['event'] === 'Transfert expiré'));
        self::assertSame('active', $this->state($old['id']));

        // J+30, dry run: listed, nothing done.
        $events = $this->lifecycle()->run(self::at('2027-01-31 10:00:00'), true);
        self::assertSame(['Transfert expiré'], array_column($events, 'event'));
        self::assertSame('active', $this->state($old['id']));
        self::assertDirectoryExists($this->tmp . '/data/transfers/1/' . $old['id']);

        // J+30: the old one's files go, the young one stays.
        $this->lifecycle()->run(self::at('2027-01-31 10:00:00'), false);
        self::assertSame(['expired', 'active'], [$this->state($old['id']), $this->state($young['id'])]);
        self::assertDirectoryDoesNotExist($this->tmp . '/data/transfers/1/' . $old['id']);
        self::assertDirectoryExists($this->tmp . '/data/transfers/1/' . $young['id']);
        self::assertSame(1, (int) $this->db()->query('SELECT COUNT(*) FROM transfers WHERE id = ' . (int) $old['id'])->fetchColumn(), 'the trace stays');
        self::assertStringContainsString('Transfert expiré', (string) $this->db()->query("SELECT action FROM audit_log ORDER BY id DESC LIMIT 1")->fetchColumn());
        $this->session->data = [];
        self::assertSame(410, $this->request('GET', $old['link']['path'])->status);
        self::assertSame(200, $this->request('GET', $young['link']['path'])->status);
    }

    public function testExtendedAtJ28ItStaysOnlineUntilJ58(): void
    {
        $transfer = $this->sentAt('2027-01-01 10:00:00');
        // J+28: "Repartir sur 30 jours" (the server's clock is simulated through the dates).
        $this->db()->prepare("UPDATE transfers SET expires_at = '2027-03-01 10:00:00', extended_at = '2027-01-29 10:00:00' WHERE id = ?")->execute([$transfer['id']]);

        $this->lifecycle()->run(self::at('2027-01-31 10:00:00'), false);
        self::assertSame('active', $this->state($transfer['id']), 'J+30');
        $this->lifecycle()->run(self::at('2027-02-28 10:00:00'), false);
        self::assertSame('active', $this->state($transfer['id']), 'J+58, before the time');
        $this->lifecycle()->run(self::at('2027-03-01 10:00:00'), false);
        self::assertSame('expired', $this->state($transfer['id']), 'J+58');
    }

    public function testExtendingThroughTheApiMovesTheDeadlineThirtyDaysFromNow(): void
    {
        $transfer = $this->sendTransfer(['a.txt' => 'bonjour']);
        $this->db()->exec("UPDATE transfers SET expires_at = datetime('now', '+2 days')");
        $extended = $this->api('POST', '/api/admin/transfers/' . $transfer['id'] . '/extend');
        self::assertEqualsWithDelta(time() + 30 * 86400, strtotime($extended['expiresAt']), 5);
        // After the deadline, no more.
        $this->db()->exec("UPDATE transfers SET expires_at = datetime('now', '-1 minute')");
        $this->api('POST', '/api/admin/transfers/' . $transfer['id'] . '/extend', null, 409);
    }

    public function testTracesGoAfter90DaysAndUnfinishedUploadsAfter24HoursWithoutAByte(): void
    {
        $expired = $this->sentAt('2027-01-01 10:00:00');
        $this->lifecycle()->run(self::at('2027-01-31 10:00:00'), false);
        $this->lifecycle()->run(self::at('2027-04-30 10:00:00'), false);
        self::assertSame('expired', $this->state($expired['id']), 'J+89 after the expiry');
        $this->lifecycle()->run(self::at('2027-05-01 10:00:00'), false);
        self::assertSame(0, (int) $this->db()->query('SELECT COUNT(*) FROM transfers WHERE id = ' . (int) $expired['id'])->fetchColumn());
        $this->session->data = [];
        self::assertSame(404, $this->request('GET', $expired['link']['path'])->status, 'trace gone: the neutral 404');

        $this->asAdmin();
        $upload = $this->startTransfer(['c.bin' => random_bytes(3000)]);
        $this->db()->exec("UPDATE transfers SET created_at = '2027-01-01 00:00:00' WHERE id = " . (int) $upload['id']);
        $part = glob($this->tmp . '/data/transfers/1/' . $upload['id'] . '/*')[0];
        touch($part, (int) strtotime('2027-01-01 20:00:00 UTC'));
        $this->lifecycle()->run(self::at('2027-01-02 10:00:00'), false);
        self::assertSame('uploading', $this->state($upload['id']), 'a byte arrived less than 24 hours ago');
        $this->lifecycle()->run(self::at('2027-01-02 20:00:01'), false);
        self::assertSame(0, (int) $this->db()->query('SELECT COUNT(*) FROM transfers WHERE id = ' . (int) $upload['id'])->fetchColumn());
        self::assertDirectoryDoesNotExist($this->tmp . '/data/transfers/1/' . $upload['id']);
    }

    public function testEachAuthorReceivesOnlyTheEmailsTheyChose(): void
    {
        $transfer = $this->sentAt('2027-01-01 10:00:00');
        $id = (int) $transfer['id'];
        $this->outbox->messages = [];

        // Defaults: first download yes, each download no.
        self::assertSame(['transfer_first_download' => true, 'transfer_downloads' => false, 'transfer_reminder_unused' => true,
            'transfer_reminder_always' => false, 'transfer_expired' => false, 'revisions' => 'grouped'], $this->api('GET', '/api/admin/account/notifications'));
        $this->db()->exec("UPDATE transfers SET downloads = 1, first_download_at = '2027-01-02 09:00:00' WHERE id = {$id}");
        $this->lifecycle()->run(self::at('2027-01-02 10:00:00'), false);
        self::assertCount(1, $this->outbox->messages);
        $mail = $this->outbox->messages[0];
        self::assertStringContainsString('Premier téléchargement', $mail->subject);
        self::assertStringContainsString('https://app.exemple.test/admin/transfers/' . $id, $mail->text);
        self::assertStringNotContainsString($transfer['link']['path'], $mail->text, 'never the link itself');
        $this->lifecycle()->run(self::at('2027-01-02 11:00:00'), false);
        self::assertCount(1, $this->outbox->messages, 'only once');

        // Grouped downloads, once an hour at most, when chosen.
        $this->api('PATCH', '/api/admin/account/notifications', ['transfer_downloads' => true, 'transfer_first_download' => false]);
        $this->api('PATCH', '/api/admin/account/notifications', ['unknown' => true], 422);
        $this->db()->exec("UPDATE transfers SET downloads = 4 WHERE id = {$id}");
        $this->lifecycle()->run(self::at('2027-01-02 12:00:00'), false);
        self::assertCount(2, $this->outbox->messages);
        self::assertStringContainsString('3 nouveaux téléchargements', $this->outbox->messages[1]->text);
        $this->db()->exec("UPDATE transfers SET downloads = 5, reported_at = '2027-01-02 12:00:00' WHERE id = {$id}");
        $this->lifecycle()->run(self::at('2027-01-02 12:30:00'), false);
        self::assertCount(2, $this->outbox->messages, 'not within the hour');
        $this->lifecycle()->run(self::at('2027-01-02 13:00:00'), false);
        self::assertCount(3, $this->outbox->messages);

        // J-3 reminder: "never downloaded" does not apply any more; "always" is off: nothing.
        $this->lifecycle()->run(self::at('2027-01-28 11:00:00'), false);
        self::assertCount(3, $this->outbox->messages);
        // Chosen "always": after an extension, a new reminder for the new deadline, once.
        $this->api('PATCH', '/api/admin/account/notifications', ['transfer_reminder_always' => true, 'transfer_expired' => true]);
        $this->db()->exec("UPDATE transfers SET expires_at = '2027-03-01 10:00:00' WHERE id = {$id}");
        $this->lifecycle()->run(self::at('2027-02-26 11:00:00'), false);
        $this->lifecycle()->run(self::at('2027-02-27 11:00:00'), false);
        self::assertCount(4, $this->outbox->messages);
        self::assertStringContainsString('expire dans 3 jours', $this->outbox->messages[3]->subject);
        // Expiry, chosen.
        $this->lifecycle()->run(self::at('2027-03-01 10:00:00'), false);
        self::assertCount(5, $this->outbox->messages);
        self::assertStringContainsString('Transfert expiré', $this->outbox->messages[4]->subject);
    }

    public function testTheReminderNeverDownloadedIsSentByDefaultOnce(): void
    {
        $this->sentAt('2027-01-01 10:00:00');
        $this->outbox->messages = [];
        $this->lifecycle()->run(self::at('2027-01-27 11:00:00'), false);
        self::assertCount(0, $this->outbox->messages, 'J-4');
        $this->lifecycle()->run(self::at('2027-01-28 11:00:00'), false);
        $this->lifecycle()->run(self::at('2027-01-29 11:00:00'), false);
        self::assertCount(1, $this->outbox->messages);
        self::assertStringContainsString('jamais été téléchargé', $this->outbox->messages[0]->text);
    }

    public function testTheDowngradePurgesTransfersFirstOldestFirstAndNoMore(): void
    {
        $video = $this->createClientProjectVideo()['video'];
        $this->versionOf((int) $video['id'], 3_000_000);
        $old = $this->sentAt('2027-01-01 10:00:00', ['old.bin' => random_bytes(2_000_000)]);
        $mid = $this->sentAt('2027-01-02 10:00:00', ['mid.bin' => random_bytes(2_000_000)]);
        $new = $this->sentAt('2027-01-03 10:00:00', ['new.bin' => random_bytes(2_000_000)]);
        $usage = $this->app->services()->quota()->usage(1);
        // A quota that leaves 3 MB too many: two transfers go, the third and the video stay.
        $quota = $usage['used'] - 3_000_000;
        $this->db()->prepare('UPDATE organizations SET quota_bytes = ?, purge_at = ? WHERE id = 1')->execute([$quota, '2027-02-01 00:00:00']);
        $services = $this->app->services();
        $downgrade = new Downgrade($services->db(), $services->storage(), new Notices($services->db(), $this->outbox, null));

        $plan = $downgrade->plan(1);
        self::assertSame([$old['id'], $mid['id']], array_column($plan['transfers'], 'id'));
        self::assertSame([], $plan['videos']);
        $downgrade->run(self::at('2027-02-01 00:00:00'), false);
        self::assertSame(['deleted', 'deleted', 'active'], [$this->state($old['id']), $this->state($mid['id']), $this->state($new['id'])]);
        self::assertSame(1, (int) $this->db()->query('SELECT COUNT(*) FROM versions')->fetchColumn());
        self::assertStringContainsString('2 transferts et 0 vidéo', end($this->outbox->messages)->subject);
    }

    public function testDeletingTheOrganizationTakesItsTransfersAndPage(): void
    {
        $transfer = $this->sendTransfer(['a.txt' => 'bonjour']);
        $this->api('PATCH', '/api/admin/transfer-page', ['welcomeText' => 'Bonjour']);
        $this->db()->exec("UPDATE organizations SET deletion_at = '2027-01-01 00:00:00', deletion_by = 'admin'");
        $services = $this->app->services();
        (new OrganizationDeletion($services->db(), $services->storage(), new Notices($services->db(), $this->outbox, null)))->run(self::at('2027-01-01 00:00:00'), false);

        foreach (['transfers', 'transfer_files', 'transfer_pages', "links WHERE type = 'transfer'"] as $table) {
            self::assertSame(0, (int) $this->db()->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn(), $table);
        }
        self::assertDirectoryDoesNotExist($this->tmp . '/data/transfers/1');
        $this->session->data = [];
        self::assertSame(404, $this->request('GET', $transfer['link']['path'])->status);
    }

    public function testTheScheduledTaskRunsTheTransfers(): void
    {
        $transfer = $this->sendTransfer(['a.txt' => 'bonjour']);
        $this->db()->exec("UPDATE transfers SET expires_at = datetime('now', '-1 minute')");
        $root = dirname(__DIR__, 2);
        $config = $this->tmp . '/config.php';
        file_put_contents($config, '<?php return ' . var_export(['data_dir' => $this->tmp . '/data', 'secret' => str_repeat('s', 64), 'update_check' => false], true) . ';');
        exec('BELPRISE_CONFIG=' . escapeshellarg($config) . ' php ' . escapeshellarg($root . '/app/bin/cron.php') . ' --dry-run 2>&1', $out, $code);
        self::assertSame(0, $code, implode("\n", $out));
        self::assertStringContainsString('Transfert expiré', implode("\n", $out));
        self::assertSame('active', $this->state($transfer['id']));
    }

    protected static function at(string $utc, string $modify = '+0 seconds'): DateTimeImmutable
    {
        return parent::at($utc, $modify);
    }
}
