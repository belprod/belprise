<?php

declare(strict_types=1);

namespace Belprise\Tests;

use Belprise\Export\ZipSink;
use Belprise\Export\ZipStream;
use Belprise\Http\ZipResponse;
use Belprise\Tests\Support\TransferTestCase;

/**
 * Transfers, recipient side (§5.18, §6): the page, signed downloads as
 * attachments, Range, the ZIP on the fly, the counter, 410 against 404.
 */
final class TransferDownloadTest extends TransferTestCase
{
    /** @return array<string, mixed> */
    private function boot(string $html): array
    {
        self::assertSame(1, preg_match('#<script[^>]*id="belprise-boot"[^>]*>(.*?)</script>#s', $html, $m), 'boot data');

        return json_decode(html_entity_decode($m[1]), true, 512, JSON_THROW_ON_ERROR);
    }

    private function visit(string $path): \Belprise\Http\Response
    {
        $this->session->data = [];

        return $this->request('GET', $path);
    }

    public function testTheRecipientSeesNamesAndSizesAndDownloadsEachFileAsAnAttachment(): void
    {
        $files = ['Rushes/A001.mov' => random_bytes(300_000), 'page.html' => '<script>alert(1)</script>', 'logo.svg' => '<svg onload="alert(1)"/>'];
        $transfer = $this->sendTransfer($files, ['title' => 'Livraison', 'message' => 'Bonne réception']);
        $page = $this->visit($transfer['link']['path']);

        self::assertSame(200, $page->status);
        self::assertStringContainsString('noindex', (string) $page->header('X-Robots-Tag'));
        $boot = $this->boot($page->body);
        self::assertSame('transfer', $boot['page']);
        self::assertSame(['Livraison', 'Bonne réception'], [$boot['transfer']['title'], $boot['transfer']['message']]);
        self::assertSame(['Rushes/A001.mov', 'page.html', 'logo.svg'], array_column($boot['transfer']['files'], 'path'));
        self::assertSame('belprod', $boot['organization']['name']);
        self::assertNotNull($boot['transfer']['zipUrl']);

        foreach ($boot['transfer']['files'] as $file) {
            $response = $this->request('GET', $file['url']);
            self::assertSame(200, $response->status);
            self::assertStringStartsWith('attachment;', (string) $response->header('Content-Disposition'));
            self::assertSame('application/octet-stream', $response->header('Content-Type'));
            self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
            self::assertStringContainsString('sandbox', (string) $response->header('Content-Security-Policy'));
            self::assertSame($files[$file['path']], $response->contents());
        }
        self::assertStringContainsString("filename*=UTF-8''A001.mov", (string) $this->request('GET', $boot['transfer']['files'][0]['url'])->header('Content-Disposition'));

        // Unsigned, badly signed, another file's signature: the neutral 404.
        $url = $boot['transfer']['files'][0]['url'];
        self::assertSame(404, $this->request('GET', strtok($url, '?'))->status);
        self::assertSame(404, $this->request('GET', $url . 'x')->status);
        $other = preg_replace('#/t/([a-z]+)/[0-9]+\?#', '/t/$1/' . $transfer['files'][1]['id'] . '?', $url);
        self::assertSame(404, $this->request('GET', (string) $other)->status);
    }

    public function testDownloadsAreCountedOnceAResumeIsNot(): void
    {
        $content = random_bytes(200_000);
        $transfer = $this->sendTransfer(['a.bin' => $content, 'b.txt' => 'bonjour']);
        $boot = $this->boot($this->visit($transfer['link']['path'])->body);
        $url = $boot['transfer']['files'][0]['url'];

        self::assertSame(200, $this->request('GET', $url)->status);
        $resumed = $this->request('GET', $url, ['Range' => 'bytes=100000-']);
        self::assertSame(206, $resumed->status);
        self::assertSame(substr($content, 100000), $resumed->contents());
        self::assertSame(206, $this->request('GET', $url, ['Range' => 'bytes=0-999'])->status); // a fresh start
        self::assertSame(200, $this->request('HEAD', $url)->status); // a check, not a download

        $this->loginAgain();
        $detail = $this->api('GET', '/api/admin/transfers/' . $transfer['id']);
        self::assertSame(2, $detail['downloads']);
        self::assertSame([2, 0], array_column($detail['files'], 'downloads'));
        self::assertNotNull($detail['firstDownloadAt']);

        // "Tout télécharger" counts for the transfer and for each file.
        $this->request('GET', $boot['transfer']['zipUrl']);
        $detail = $this->api('GET', '/api/admin/transfers/' . $transfer['id']);
        self::assertSame(3, $detail['downloads']);
        self::assertSame([3, 1], array_column($detail['files'], 'downloads'));
    }

    public function testTheZipIsValidWithItsFoldersAndAccentedNames(): void
    {
        $files = [
            'Rushes/Jour 1/Caméra A/A001.mov' => random_bytes(150_000),
            'Rushes/Son/Prise ç’été.wav' => random_bytes(1000),
            'Lisez-moi.txt' => "Bonjour\n",
            'vide.txt' => '',
        ];
        $transfer = $this->sendTransfer($files, ['title' => 'Rushes : jour 1/2']);
        $boot = $this->boot($this->visit($transfer['link']['path'])->body);
        $response = $this->request('GET', $boot['transfer']['zipUrl']);

        self::assertInstanceOf(ZipResponse::class, $response);
        self::assertSame('application/zip', $response->header('Content-Type'));
        self::assertStringContainsString('filename="Rushes jour 1 2.zip"', (string) $response->header('Content-Disposition'));
        self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
        $zip = $response->contents();
        self::assertSame((int) $response->header('Content-Length'), strlen($zip), 'the announced length is exact');

        $file = $this->tmp . '/out.zip';
        file_put_contents($file, $zip);
        exec('unzip -tq ' . escapeshellarg($file) . ' 2>&1', $out, $code);
        self::assertSame(0, $code, implode("\n", $out));
        $dir = $this->tmp . '/unzipped';
        exec('unzip -q ' . escapeshellarg($file) . ' -d ' . escapeshellarg($dir) . ' 2>&1', $out, $code);
        self::assertSame(0, $code, implode("\n", $out));
        foreach ($files as $path => $content) {
            self::assertSame($content, file_get_contents($dir . '/' . $path), $path);
        }
    }

    public function testAZipBeyondFourGigabytesUsesZip64(): void
    {
        // A sparse file of 4.3 GB: nothing is written on the disk.
        $big = $this->tmp . '/big.bin';
        $handle = fopen($big, 'w');
        ftruncate($handle, 4_300_000_000);
        fclose($handle);
        $crc = hash_init('crc32b');
        $zeros = str_repeat("\0", 16 * 1024 * 1024);
        for ($left = 4_300_000_000; $left > 0; $left -= strlen($zeros)) {
            hash_update($crc, $left >= strlen($zeros) ? $zeros : substr($zeros, 0, $left));
        }
        $small = $this->tmp . '/small.txt';
        file_put_contents($small, 'après');

        $zip = new ZipStream(time());
        $zip->add('Énorme/rushes.bin', $big, 4_300_000_000, (int) hexdec(hash_final($crc)));
        $zip->add('après.txt', $small, 6, (int) hexdec(hash('crc32b', 'après')));
        $out = $this->tmp . '/big.zip';
        // Writes the archive sparsely too: the bytes of the big file are a hole.
        $sink = new class ($out) implements ZipSink {
            /** @var resource */
            private $handle;

            public function __construct(string $path)
            {
                $this->handle = fopen($path, 'w');
            }

            public function write(string $bytes): void
            {
                fwrite($this->handle, $bytes);
            }

            public function file(string $path, int $size): void
            {
                if ($size > 1_000_000) {
                    fseek($this->handle, $size, SEEK_CUR);
                    ftruncate($this->handle, ftell($this->handle));
                } else {
                    fwrite($this->handle, (string) file_get_contents($path));
                }
            }
        };
        $zip->write($sink);
        clearstatcache();

        self::assertSame($zip->length(), filesize($out));
        exec('LC_ALL=C.UTF-8 zipinfo ' . escapeshellarg($out) . ' 2>&1', $lines, $code);
        self::assertSame(0, $code, implode("\n", $lines));
        $listing = implode("\n", $lines);
        self::assertStringContainsString('4300000000', $listing);
        self::assertStringContainsString('Énorme/rushes.bin', $listing);
        self::assertStringContainsString('après.txt', $listing);
        exec('LC_ALL=C.UTF-8 unzip -p ' . escapeshellarg($out) . ' ' . escapeshellarg('après.txt') . ' 2>&1', $text, $code);
        self::assertSame([0, 'après'], [$code, implode('', $text)]);
    }

    public function testExpiredOrDeletedShowsTheExpiredPageEverythingElseTheNeutral404(): void
    {
        $neutral = $this->visit('/zzzzzzzzzz');
        self::assertSame(404, $neutral->status);
        $this->loginAgain();

        // Expired (the deadline passed, before the scheduled task even ran): 410, without title, files or message.
        $expired = $this->sendTransfer(['a.txt' => 'bonjour'], ['title' => 'Titre secret', 'message' => 'Message secret']);
        $this->db()->exec("UPDATE transfers SET expires_at = datetime('now', '-1 minute') WHERE id = " . (int) $expired['id']);
        $page = $this->visit($expired['link']['path']);
        self::assertSame(410, $page->status);
        self::assertSame('transferExpired', $this->boot($page->body)['page']);
        self::assertStringNotContainsString('Titre secret', $page->body);
        self::assertStringNotContainsString('Message secret', $page->body);
        self::assertStringNotContainsString('a.txt', $page->body);
        self::assertStringContainsString('noindex', (string) $page->header('X-Robots-Tag'));

        // Deleted by hand: 410 too, even with a password.
        $this->loginAgain();
        $deleted = $this->sendTransfer(['b.txt' => 'bonjour'], ['password' => 'secret-lien']);
        $this->api('DELETE', '/api/admin/transfers/' . $deleted['id']);
        self::assertSame(410, $this->visit($deleted['link']['path'])->status);

        // Disabled, regenerated (old key), still uploading, trace erased: the neutral 404.
        $this->loginAgain();
        $disabled = $this->sendTransfer(['c.txt' => 'bonjour']);
        $this->api('PATCH', '/api/admin/links/' . $disabled['link']['id'], ['isActive' => false]);
        self::assertSame($neutral->body, $this->visit($disabled['link']['path'])->body);

        $this->loginAgain();
        $regenerated = $this->sendTransfer(['d.txt' => 'bonjour']);
        $this->api('POST', '/api/admin/transfers/' . $regenerated['id'] . '/regenerate');
        self::assertSame(404, $this->visit($regenerated['link']['path'])->status);

        $this->loginAgain();
        $uploading = $this->startTransfer(['e.txt' => 'bonjour']);
        $key = (string) $this->db()->query("SELECT key FROM links WHERE type = 'transfer' AND target_id = " . (int) $uploading['id'])->fetchColumn();
        self::assertSame(404, $this->visit('/' . $key)->status);

        $this->loginAgain();
        $this->api('DELETE', '/api/admin/transfers/' . $deleted['id']);
        self::assertSame(404, $this->visit($deleted['link']['path'])->status);

        // Downloads stop with the page.
        $this->loginAgain();
        $live = $this->sendTransfer(['f.txt' => 'bonjour']);
        $url = $this->boot($this->visit($live['link']['path'])->body)['transfer']['files'][0]['url'];
        $this->loginAgain();
        $this->api('PATCH', '/api/admin/links/' . $live['link']['id'], ['isActive' => false]);
        self::assertSame(404, $this->request('GET', $url)->status);
    }

    public function testAPasswordGuardsThePageAndItsFiles(): void
    {
        $transfer = $this->sendTransfer(['a.txt' => 'bonjour', 'b.txt' => 'salut'], ['password' => 'secret-lien']);
        $page = $this->visit($transfer['link']['path']);
        self::assertSame(200, $page->status);
        self::assertStringNotContainsString('a.txt', $page->body);
        self::assertStringNotContainsString('/t/', $page->body);

        $wrong = $this->request('POST', $transfer['link']['path'], ['Content-Type' => 'application/x-www-form-urlencoded'], 'password=faux', [], [], ['password' => 'faux']);
        self::assertStringContainsString('Mot de passe incorrect', $wrong->body);
        $this->db()->exec('DELETE FROM login_attempts');
        $right = $this->request('POST', $transfer['link']['path'], ['Content-Type' => 'application/x-www-form-urlencoded'], 'password=secret-lien', [], [], ['password' => 'secret-lien']);
        self::assertSame(303, $right->status);
        $cookies = array_map(static fn ($c) => $c['value'], $right->cookies());
        $unlocked = $this->request('GET', $transfer['link']['path'], [], '', $cookies);
        self::assertSame(['a.txt', 'b.txt'], array_column($this->boot($unlocked->body)['transfer']['files'], 'path'));
    }

    private function loginAgain(): void
    {
        $response = $this->asAdmin();
        self::assertSame(200, $response->status);
    }
}
