<?php

declare(strict_types=1);

namespace Belprise\Tests;

use Belprise\Lifecycle\Notices;
use Belprise\Lifecycle\RevisionDigest;
use Belprise\Repository\Organizations;
use Belprise\Repository\Users;
use Belprise\Review\CommentService;
use Belprise\Support\Input;
use Belprise\Tests\Support\LifecycleTestCase;

/**
 * Notices of the clients' revisions (§5.14, 3.2), with a simulated clock:
 * one e-mail one hour after the first activity, grouping everything since;
 * once a day at 8 h; nothing for viewers, for what the team does, for
 * another organization, or when turned off; the past is never told.
 */
final class RevisionDigestTest extends LifecycleTestCase
{
    private array $fixture;
    private array $version;
    private int $editor;
    private int $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = $this->createClientProjectVideo();
        $this->version = $this->versionOf((int) $this->fixture['video']['id'], 1000);
        $users = new Users($this->app->services()->db());
        $hash = password_hash('un-mot-de-passe-long', PASSWORD_ARGON2ID);
        $this->editor = $users->create(1, 'editeur@exemple.test', 'Sam Leroy', $hash, 'editor');
        $this->viewer = $users->create(1, 'lecteur@exemple.test', 'Charlie Durand', $hash, 'viewer');
        // First run: everybody starts from now, nothing is sent.
        $this->digest()->run(self::at('2027-03-01 08:00:00'), false);
        $this->outbox->messages = [];
    }

    private function digest(): RevisionDigest
    {
        $db = $this->app->services()->db();

        return new RevisionDigest($db, new Notices($db, $this->outbox, 'https://app.exemple.test'));
    }

    /** A revision (or reply) by a client, or by the team, written at $utc. */
    private function write(string $utc, string $text, bool $team = false, ?int $parent = null, ?array $version = null): int
    {
        $services = $this->app->services();
        $row = $this->db()->query('SELECT * FROM versions WHERE id = ' . (int) ($version ?? $this->version)['id'])->fetch();
        $data = ['text' => $text, 'frameIn' => 10] + ($parent === null ? [] : ['parentId' => $parent]);
        $id = (new CommentService($services->db(), $services->comments(), $services->versions()))
            ->create($row, new Input($data), $team ? 'Jules' : 'Claire Vasseur', null, $team, null);
        $this->dated($utc);
        $this->db()->prepare('UPDATE comments SET created_at = ? WHERE id = ?')->execute([$utc, $id]);

        return $id;
    }

    private function approve(string $utc): void
    {
        $services = $this->app->services();
        $row = $this->db()->query('SELECT * FROM versions WHERE id = ' . (int) $this->version['id'])->fetch();
        (new CommentService($services->db(), $services->comments(), $services->versions()))->approve($row, 'Claire Vasseur');
        $this->dated($utc);
    }

    /** The activity just written happened at $utc. */
    private function dated(string $utc): void
    {
        $this->db()->prepare('UPDATE activity SET created_at = ? WHERE id = (SELECT MAX(id) FROM activity)')->execute([$utc]);
    }

    /** @return list<string> */
    private function recipients(): array
    {
        $to = array_map(static fn ($m) => $m->to, $this->outbox->messages);
        sort($to);

        return $to;
    }

    public function testOneGroupedEmailOneHourAfterTheFirstRevision(): void
    {
        $this->write('2027-03-02 10:00:00', 'Le logo arrive trop tôt, on le décale ?');
        $first = $this->write('2027-03-02 10:20:00', "Superbe plan.\nOn le garde absolument.");
        $this->write('2027-03-02 10:25:00', 'Merci !', false, $first);
        $this->approve('2027-03-02 10:30:00');

        // 59 minutes after the first one: nothing yet.
        self::assertSame([], $this->digest()->run(self::at('2027-03-02 10:59:00'), false));
        self::assertSame([], $this->outbox->messages);

        // Dry run: listed, nothing sent.
        self::assertCount(2, $this->digest()->run(self::at('2027-03-02 11:00:00'), true));
        self::assertSame([], $this->outbox->messages);

        // One hour after: one e-mail each, for the administrator and the editor, not the viewer.
        $this->digest()->run(self::at('2027-03-02 11:00:00'), false);
        self::assertSame(['editeur@exemple.test', self::ADMIN_EMAIL], $this->recipients());
        $mail = $this->outbox->messages[0];
        self::assertSame('Belprise : 2 révisions, 1 réponse et 1 validation de vos clients', $mail->subject);
        self::assertStringContainsString('« Film manifeste » — Maison Aurore · Printemps', $mail->text);
        self::assertStringContainsString('2 révisions et 1 réponse sur la V1.', $mail->text);
        self::assertStringContainsString('V1 validée par Claire Vasseur.', $mail->text);
        self::assertStringContainsString('« Le logo arrive trop tôt, on le décale ? » — Claire Vasseur', $mail->text);
        self::assertStringContainsString('« Superbe plan. On le garde absolument. » — Claire Vasseur', $mail->text);
        self::assertStringContainsString('https://app.exemple.test/admin/videos/' . $this->fixture['video']['id'], $mail->text);
        self::assertStringNotContainsString('/v/', $mail->text, 'never a client link');

        // Told once.
        $this->outbox->messages = [];
        $this->digest()->run(self::at('2027-03-02 12:00:00'), false);
        self::assertSame([], $this->outbox->messages);

        // A new revision starts a new hour.
        $this->write('2027-03-02 12:10:00', 'Encore une chose.');
        $this->digest()->run(self::at('2027-03-02 13:00:00'), false);
        self::assertSame([], $this->outbox->messages);
        $this->digest()->run(self::at('2027-03-02 13:10:00'), false);
        self::assertCount(2, $this->outbox->messages);
        self::assertSame('Belprise : 1 révision de vos clients', $this->outbox->messages[0]->subject);
    }

    public function testLongRevisionsAreShortenedAndThreeAtMostAreQuoted(): void
    {
        $this->write('2027-03-02 10:00:00', str_repeat('Trop long. ', 30));
        foreach (['Deux', 'Trois', 'Quatre'] as $i => $text) {
            $this->write('2027-03-02 10:0' . ($i + 1) . ':00', $text);
        }
        $this->digest()->run(self::at('2027-03-02 11:00:00'), false);

        $text = $this->outbox->messages[0]->text;
        self::assertMatchesRegularExpression('/« (Trop long\. ){10}Trop long…/u', $text);
        self::assertStringContainsString('« Trois »', $text);
        self::assertStringNotContainsString('« Quatre »', $text);
        self::assertStringContainsString('4 révisions sur la V1.', $text);
    }

    public function testWhatTheTeamDoesAndAnotherOrganizationNeverCount(): void
    {
        $this->write('2027-03-02 10:00:00', 'Note interne', true);
        $db = $this->app->services()->db();
        $other = (new Organizations($db))->create('Autre studio');
        (new Users($db))->create($other, 'autre@exemple.test', 'Autre', password_hash('un-mot-de-passe-long', PASSWORD_ARGON2ID), 'admin');
        $this->digest()->run(self::at('2027-03-02 10:05:00'), false); // the new administrator starts from now

        $this->write('2027-03-02 10:10:00', 'Une révision de notre client');
        $this->digest()->run(self::at('2027-03-02 12:00:00'), false);

        self::assertSame(['editeur@exemple.test', self::ADMIN_EMAIL], $this->recipients());
        self::assertStringNotContainsString('Note interne', $this->outbox->messages[0]->text);
        self::assertStringStartsWith('Belprise : 1 révision de vos clients', $this->outbox->messages[0]->subject);
    }

    public function testOnceADayAtEightParisTime(): void
    {
        $this->api('PATCH', '/api/admin/account/notifications', ['revisions' => 'daily']);
        $this->write('2027-03-02 10:00:00', 'Première');
        $this->write('2027-03-02 17:00:00', 'Deuxième');

        // The same day: only the editor (grouped) hears of it.
        $this->digest()->run(self::at('2027-03-02 18:00:00'), false);
        self::assertSame(['editeur@exemple.test'], $this->recipients());
        $this->outbox->messages = [];

        // Next morning: 7:59 in Paris (6:59 UTC in March) is too early, 8:00 is the time.
        $this->digest()->run(self::at('2027-03-03 06:59:00'), false);
        self::assertSame([], $this->outbox->messages);
        $this->digest()->run(self::at('2027-03-03 07:00:00'), false);
        self::assertSame([self::ADMIN_EMAIL], $this->recipients());
        self::assertStringContainsString('2 révisions sur la V1.', $this->outbox->messages[0]->text);

        // Once a day, even with something new.
        $this->outbox->messages = [];
        $this->write('2027-03-03 07:30:00', 'Troisième');
        $this->digest()->run(self::at('2027-03-03 09:00:00'), false);
        self::assertSame(['editeur@exemple.test'], $this->recipients());
        $this->outbox->messages = [];
        $this->digest()->run(self::at('2027-03-04 07:00:00'), false);
        self::assertSame([self::ADMIN_EMAIL], $this->recipients());
    }

    public function testTurnedOffNothingAndBackOnThePastIsNotTold(): void
    {
        $this->api('PATCH', '/api/admin/account/notifications', ['revisions' => 'off']);
        $this->write('2027-03-02 10:00:00', 'Pendant la pause');
        $this->digest()->run(self::at('2027-03-02 12:00:00'), false);
        self::assertSame(['editeur@exemple.test'], $this->recipients());

        $this->outbox->messages = [];
        $this->api('PATCH', '/api/admin/account/notifications', ['revisions' => 'grouped']);
        $this->digest()->run(self::at('2027-03-02 14:00:00'), false);
        self::assertSame([], $this->outbox->messages);
    }

    public function testTheSettingIsOfferedToAdministratorsAndEditorsOnly(): void
    {
        $settings = $this->api('GET', '/api/admin/account/notifications');
        self::assertSame('grouped', $settings['revisions']);
        self::assertTrue($settings['transfer_first_download']);
        self::assertSame('daily', $this->api('PATCH', '/api/admin/account/notifications', ['revisions' => 'daily'])['revisions']);
        $this->api('PATCH', '/api/admin/account/notifications', ['revisions' => 'weekly'], 422);
        $this->api('PATCH', '/api/admin/account/notifications', ['revisions' => true], 422);

        $this->asAdmin('lecteur@exemple.test', 'un-mot-de-passe-long');
        $settings = $this->api('GET', '/api/admin/account/notifications');
        self::assertNull($settings['revisions']);
        $this->api('PATCH', '/api/admin/account/notifications', ['revisions' => 'grouped'], 422);
        self::assertSame(0, (int) $this->db()->query('SELECT COUNT(*) FROM revision_notices WHERE user_id = ' . $this->viewer)->fetchColumn());
    }

    public function testAViewerPromotedToEditorStartsFromThen(): void
    {
        $this->write('2027-03-02 10:00:00', 'Avant la promotion');
        $this->db()->exec("UPDATE users SET role = 'editor' WHERE id = " . $this->viewer);
        $this->digest()->run(self::at('2027-03-02 10:30:00'), false); // starts from now
        $this->digest()->run(self::at('2027-03-02 12:00:00'), false);

        self::assertSame(['editeur@exemple.test', self::ADMIN_EMAIL], $this->recipients());
    }

    public function testTheScheduledTaskRunsTheNotices(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/app/bin/cron.php');
        self::assertStringContainsString('new RevisionDigest(', (string) $source);
        // In the demo, the task stops at the reset, before any e-mail.
        self::assertLessThan(strpos((string) $source, 'new RevisionDigest('), strpos((string) $source, 'exit(0);'));
    }
}
