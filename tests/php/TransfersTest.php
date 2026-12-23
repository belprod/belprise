<?php

declare(strict_types=1);

namespace Belprise\Tests;

use Belprise\Repository\Organizations;
use Belprise\Repository\Users;
use Belprise\Tests\Support\TransferTestCase;

/**
 * Transfers, administration side (§5.18): sending, resume, fingerprint,
 * cleaned names, quota, link shown at the end, extension, deletion, access.
 */
final class TransfersTest extends TransferTestCase
{
    public function testAFolderIsSentAndItsLinkAppearsOnlyAtTheEnd(): void
    {
        $files = ['Rushes/A001.mov' => random_bytes(2_500_000), 'Rushes/Son/A001.wav' => random_bytes(1000), 'Rushes/vide.txt' => ''];
        $started = $this->startTransfer($files, ['message' => 'Bonne réception']);

        self::assertSame('uploading', $started['state']);
        self::assertSame('Rushes', $started['title'], 'a folder sent whole is named after it');
        self::assertNull($started['link'], 'no link before the end');
        self::assertSame([false, false, true], array_column($started['files'], 'complete'), 'an empty file is complete at once');
        $key = (string) $this->db()->query("SELECT key FROM links WHERE type = 'transfer'")->fetchColumn();
        self::assertSame(404, $this->request('GET', '/' . $key)->status, 'neutral 404 while uploading');
        $this->api('POST', '/api/admin/transfers/' . $started['id'] . '/complete', null, 409);

        $transfer = $this->sendTransfer(['Rushes/A001.mov' => $files['Rushes/A001.mov']] + $files);
        self::assertSame('active', $transfer['state']);
        self::assertSame('/' . $this->db()->query('SELECT key FROM links WHERE target_id = ' . (int) $transfer['id'] . " AND type = 'transfer'")->fetchColumn(), $transfer['link']['path']);
        self::assertSame(3, $transfer['fileCount']);
        self::assertSame(2_501_000, $transfer['size']);
        self::assertEqualsWithDelta(time() + 30 * 86400, strtotime($transfer['expiresAt']), 5);
        // Stored under their ids, never under their names; the CRC-32 is known for the ZIP.
        foreach ($this->db()->query('SELECT * FROM transfer_files WHERE transfer_id = ' . (int) $transfer['id'])->fetchAll() as $row) {
            $stored = $this->tmp . '/data/transfers/1/' . $transfer['id'] . '/' . $row['id'];
            self::assertFileExists($stored);
            self::assertSame(hexdec(hash('crc32b', $files[$row['path']])), (int) $row['crc32'], $row['path']);
        }
        $list = $this->api('GET', '/api/admin/transfers');
        self::assertSame(['active', 'uploading'], array_column($list, 'state'));
        self::assertSame('Jules', $list[0]['author']['name']);
        self::assertContains('Rushes/Son/A001.wav', $list[0]['fileNames']);
    }

    public function testTheUploadResumesAcceptsADuplicateChunkAndRefusesABadOne(): void
    {
        $content = random_bytes(3 * 1024 * 1024 + 17);
        $transfer = $this->startTransfer(['Export.mp4' => $content]);
        $id = $transfer['id'];
        $fid = $transfer['files'][0]['id'];
        $mb = 1024 * 1024;

        self::assertSame(200, $this->putChunk($id, $fid, 0, substr($content, 0, $mb))->status);
        // The answer was lost: the same chunk again changes nothing.
        $again = $this->putChunk($id, $fid, 0, substr($content, 0, $mb));
        self::assertSame(200, $again->status);
        self::assertSame($mb, $this->decode($again)['bytesReceived']);
        // Out of sequence, overlapping, corrupt.
        self::assertSame(409, $this->putChunk($id, $fid, 2 * $mb, substr($content, 2 * $mb, $mb))->status);
        self::assertSame(409, $this->putChunk($id, $fid, $mb / 2, substr($content, $mb / 2, $mb))->status);
        $corrupt = $this->putChunk($id, $fid, $mb, substr($content, $mb, $mb), str_repeat('0', 64));
        self::assertSame(422, $corrupt->status);
        self::assertSame($mb, $this->decode($corrupt)['bytesReceived']);
        // The tab was closed: the detail says where to resume.
        self::assertSame($mb, $this->api('GET', '/api/admin/transfers/' . $id)['files'][0]['bytesReceived']);
        // The running CRC is lost (older PHP, damaged row): computed again from the disk.
        $this->db()->exec('UPDATE transfer_files SET crc_state = NULL');
        for ($offset = $mb; $offset < strlen($content); $offset += $mb) {
            self::assertSame(200, $this->putChunk($id, $fid, $offset, substr($content, $offset, $mb))->status);
        }
        self::assertSame(hexdec(hash('crc32b', $content)), (int) $this->db()->query('SELECT crc32 FROM transfer_files')->fetchColumn());
        self::assertSame('active', $this->api('POST', '/api/admin/transfers/' . $id . '/complete')['state']);
    }

    public function testAFileThatDoesNotMatchItsFingerprintIsSentAgain(): void
    {
        $content = random_bytes(5000);
        $transfer = $this->api('POST', '/api/admin/transfers', ['files' => [
            ['path' => 'a.bin', 'size' => 5000, 'fingerprint' => self::fingerprintOf(random_bytes(5000), 'a.bin')],
        ]], 201);
        $response = $this->putChunk($transfer['id'], $transfer['files'][0]['id'], 0, $content);

        self::assertSame(422, $response->status);
        self::assertSame(0, $this->decode($response)['bytesReceived']);
        self::assertSame(0, filesize($this->tmp . '/data/transfers/1/' . $transfer['id'] . '/' . $transfer['files'][0]['id'] . '.part'));
    }

    public function testTrappedNamesAreCleanedAndNeverUsedOnDisk(): void
    {
        $files = [
            '../../etc/passwd' => 'a',
            'Dossier\\sous\\fichier.txt' => 'b',
            "nul\0:<>|?*.txt" => 'c',
            './.cache/..' . '/x.html' => 'd',
        ];
        $transfer = $this->startTransfer($files);

        self::assertSame(['etc/passwd', 'Dossier/sous/fichier.txt', 'nul_______.txt', '.cache/x.html'], array_column($transfer['files'], 'path'));
        self::assertSame(1, count(glob($this->tmp . '/data/transfers/1/*')));
        $this->api('POST', '/api/admin/transfers', ['files' => [['path' => '../..', 'size' => 1, 'fingerprint' => str_repeat('a', 64)]]], 422);
        $this->api('POST', '/api/admin/transfers', ['files' => [
            ['path' => 'A.txt', 'size' => 1, 'fingerprint' => str_repeat('a', 64)],
            ['path' => 'a.txt', 'size' => 1, 'fingerprint' => str_repeat('b', 64)],
        ]], 422);
        $this->api('POST', '/api/admin/transfers', ['files' => []], 422);
        $many = array_map(static fn ($i) => ['path' => 'f' . $i, 'size' => 1, 'fingerprint' => str_repeat('a', 64)], range(1, 501));
        $this->api('POST', '/api/admin/transfers', ['files' => $many], 422);
    }

    public function testTheQuotaIsCheckedBeforeTheFirstByteAndCountsTheTransfers(): void
    {
        $this->db()->exec('UPDATE organizations SET quota_bytes = 10000000');
        $refused = $this->api('POST', '/api/admin/transfers', ['files' => [
            ['path' => 'gros.mov', 'size' => 20_000_000, 'fingerprint' => str_repeat('a', 64)],
        ]], 422);
        self::assertTrue($refused['quota']);

        $this->startTransfer(['a.bin' => random_bytes(6_000_000)]);
        // 6 MB reserved by the transfer being sent: 5 more do not fit.
        $this->api('POST', '/api/admin/transfers', ['files' => [
            ['path' => 'b.bin', 'size' => 5_000_000, 'fingerprint' => str_repeat('a', 64)],
        ]], 422);
        $usage = $this->app->services()->quota()->usage(1);
        self::assertSame(6_000_000, $usage['reserved']);
    }

    public function testTitleMessagePasswordAndLinkOptions(): void
    {
        $transfer = $this->sendTransfer(['a.txt' => 'bonjour'], ['title' => 'Livraison', 'message' => 'Voici', 'password' => 'secret-lien']);
        self::assertSame('Livraison', $transfer['title']);
        self::assertTrue($transfer['link']['hasPassword']);

        $updated = $this->api('PATCH', '/api/admin/transfers/' . $transfer['id'], ['title' => 'Livraison finale', 'message' => 'Merci']);
        self::assertSame(['Livraison finale', 'Merci'], [$updated['title'], $updated['message']]);
        $this->api('PATCH', '/api/admin/transfers/' . $transfer['id'], ['title' => '  '], 422);

        // The link: disabled, then regenerated (the old key gives the neutral 404).
        $old = $transfer['link']['path'];
        $this->api('PATCH', '/api/admin/links/' . $transfer['link']['id'], ['isActive' => false]);
        self::assertSame('disabled', $this->api('GET', '/api/admin/transfers/' . $transfer['id'])['state']);
        $this->api('PATCH', '/api/admin/links/' . $transfer['link']['id'], ['expiresOn' => '2030-01-01'], 422);
        $this->api('PATCH', '/api/admin/links/' . $transfer['link']['id'], ['isActive' => true]);
        $regenerated = $this->api('POST', '/api/admin/transfers/' . $transfer['id'] . '/regenerate');
        self::assertNotSame($old, $regenerated['link']['path']);
        self::assertSame(404, $this->request('GET', $old)->status);
    }

    public function testRestartingForThirtyDaysAndDeletingNow(): void
    {
        $transfer = $this->sendTransfer(['a.txt' => 'bonjour']);
        $id = $transfer['id'];
        // 28 days later, 2 days left: back to 30.
        $this->db()->exec("UPDATE transfers SET sent_at = datetime('now', '-28 days'), expires_at = datetime('now', '+2 days')");
        $extended = $this->api('POST', '/api/admin/transfers/' . $id . '/extend');
        self::assertEqualsWithDelta(time() + 30 * 86400, strtotime($extended['expiresAt']), 5);
        self::assertNotNull($extended['extendedAt']);

        $deleted = $this->api('DELETE', '/api/admin/transfers/' . $id);
        self::assertSame('deleted', $deleted['state']);
        self::assertSame([], $deleted['files']);
        self::assertNull($deleted['link']);
        self::assertDirectoryDoesNotExist($this->tmp . '/data/transfers/1/' . $id);
        self::assertSame(1, (int) $this->db()->query('SELECT COUNT(*) FROM transfers')->fetchColumn(), 'a trace is kept');
        $this->api('POST', '/api/admin/transfers/' . $id . '/extend', null, 409);
        $this->api('PATCH', '/api/admin/transfers/' . $id, ['title' => 'x'], 409);
        // Deleting the trace removes it altogether.
        $this->api('DELETE', '/api/admin/transfers/' . $id);
        self::assertSame(0, (int) $this->db()->query('SELECT COUNT(*) FROM transfers')->fetchColumn());
        self::assertSame(0, (int) $this->db()->query("SELECT COUNT(*) FROM links WHERE type = 'transfer'")->fetchColumn());
    }

    public function testAnUnfinishedUploadIsRemovedAltogether(): void
    {
        $transfer = $this->startTransfer(['a.bin' => random_bytes(100)]);
        $this->api('DELETE', '/api/admin/transfers/' . $transfer['id']);

        self::assertSame(0, (int) $this->db()->query('SELECT COUNT(*) FROM transfers')->fetchColumn());
        self::assertDirectoryDoesNotExist($this->tmp . '/data/transfers/1/' . $transfer['id']);
    }

    public function testEachRoleGetsWhatItMayDo(): void
    {
        $transfer = $this->sendTransfer(['a.txt' => 'bonjour']);
        $id = $transfer['id'];
        $writes = [
            ['POST', '/api/admin/transfers', ['files' => [['path' => 'b', 'size' => 1, 'fingerprint' => str_repeat('a', 64)]]]],
            ['PATCH', "/api/admin/transfers/{$id}", ['title' => 'x']],
            ['PUT', "/api/admin/transfers/{$id}/files/1", null],
            ['POST', "/api/admin/transfers/{$id}/complete", null],
            ['POST', "/api/admin/transfers/{$id}/extend", null],
            ['POST', "/api/admin/transfers/{$id}/regenerate", null],
            ['DELETE', "/api/admin/transfers/{$id}", null],
        ];

        $this->db()->exec("UPDATE users SET role = 'viewer'");
        self::assertSame($id, $this->api('GET', '/api/admin/transfers')[0]['id']);
        self::assertSame($id, $this->api('GET', "/api/admin/transfers/{$id}")['id']);
        foreach ($writes as [$method, $path, $data]) {
            $this->api($method, $path, $data, 403);
        }

        // An editor creates, extends, regenerates and deletes.
        $this->db()->exec("UPDATE users SET role = 'editor'");
        $this->api('POST', "/api/admin/transfers/{$id}/extend");
        $this->api('DELETE', "/api/admin/transfers/{$id}");
    }

    public function testAnotherOrganizationTheOperatorAndAnonymousGetNothing(): void
    {
        $transfer = $this->sendTransfer(['a.txt' => 'bonjour']);
        $id = $transfer['id'];
        $routes = [
            ['GET', "/api/admin/transfers/{$id}"], ['PATCH', "/api/admin/transfers/{$id}"], ['DELETE', "/api/admin/transfers/{$id}"],
            ['PUT', "/api/admin/transfers/{$id}/files/1"], ['POST', "/api/admin/transfers/{$id}/complete"],
            ['POST', "/api/admin/transfers/{$id}/extend"], ['POST', "/api/admin/transfers/{$id}/regenerate"],
            ['PATCH', '/api/admin/links/' . $transfer['link']['id']], ['POST', '/api/admin/links/' . $transfer['link']['id'] . '/regenerate'],
        ];

        // Another organization: the neutral 404, and an empty list.
        $org = (new Organizations($this->db()))->create('Studio Nord');
        (new Users($this->db()))->create($org, 'nora@studio-nord.test', 'Nora', password_hash('mot-de-passe-nora', PASSWORD_ARGON2ID), 'admin');
        $this->asAdmin('nora@studio-nord.test', 'mot-de-passe-nora');
        self::assertSame([], $this->api('GET', '/api/admin/transfers'));
        foreach ($routes as [$method, $path]) {
            self::assertSame(404, $this->request($method, $path, [
                'X-CSRF-Token' => (string) $this->session->data['csrf'], 'Content-Type' => 'application/json',
            ], '{"title":"x","isActive":false}')->status, $method . ' ' . $path);
        }

        // The operator: no content route.
        $this->asOperator();
        foreach ([...$routes, ['GET', '/api/admin/transfers'], ['POST', '/api/admin/transfers']] as [$method, $path]) {
            self::assertSame(401, $this->operator($method, $path, [])->status, $method . ' ' . $path);
        }

        // Without a session.
        $this->session->data = [];
        foreach ([...$routes, ['GET', '/api/admin/transfers'], ['POST', '/api/admin/transfers']] as [$method, $path]) {
            self::assertContains($this->request($method, $path)->status, [401, 403], $method . ' ' . $path);
        }
        self::assertSame('active', $this->db()->query('SELECT state FROM transfers')->fetchColumn());
    }
}
