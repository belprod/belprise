<?php

declare(strict_types=1);

namespace Belprise\Tests;

use Belprise\Controller\Admin\DownloadPageController;
use Belprise\Media\ServerEncoder;
use Belprise\Repository\Settings;
use Belprise\Tests\Support\TransferTestCase;
use Belprise\Transfer\TransferVideoEncoder;

/**
 * The download page of the transfers (§5.18): administrator only, logo,
 * colours, background image or video (prepared in the browser or by the
 * scheduled task with a fake FFmpeg), links in https:// only.
 */
final class DownloadPageTest extends TransferTestCase
{
    private const FAKE = __DIR__ . '/../fixtures/bin';
    private const JPEG = '/9j/4AAQSkZJRgABAgAAAQABAAD//gAQTGF2YzYyLjI4LjEwMAD/2wBDAAgEBAQEBAUFBQUFBQYGBgYGBgYGBgYGBgYHBwcICAgHBwcGBgcHCAgICAkJCQgICAgJCQoKCgwMCwsODg4RERT/xABMAAEBAAAAAAAAAAAAAAAAAAAABgEBAQAAAAAAAAAAAAAAAAAABgcQAQAAAAAAAAAAAAAAAAAAAAARAQAAAAAAAAAAAAAAAAAAAAD/wAARCAACAAIDASIAAhEAAxEA/9oADAMBAAIRAxEAPwCLAE1/f//Z';
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        putenv('FAKE_FFMPEG');
    }

    protected function tearDown(): void
    {
        putenv('FAKE_FFMPEG');
        parent::tearDown();
    }

    /** @return array{name: string, tmp_name: string, size: int, error: int} */
    private function file(string $name, string $content): array
    {
        $path = $this->tmp . '/upload-' . bin2hex(random_bytes(4));
        file_put_contents($path, $content);

        return ['name' => $name, 'tmp_name' => $path, 'size' => strlen($content), 'error' => UPLOAD_ERR_OK];
    }

    private function sendFile(string $path, string $field, string $name, string $content): \Belprise\Http\Response
    {
        return $this->request('POST', $path, ['X-CSRF-Token' => (string) $this->session->data['csrf']], '', [], [$field => $this->file($name, $content)]);
    }

    /** Sends a background video the way the browser does; returns the page after completion. */
    private function sendVideo(string $content): array
    {
        $this->api('POST', '/api/admin/transfer-page/video', ['size' => strlen($content), 'fingerprint' => self::fingerprintOf($content, DownloadPageController::VIDEO_NAME)]);
        $chunk = 1024 * 1024;
        for ($offset = 0; $offset < strlen($content); $offset += $chunk) {
            $bytes = substr($content, $offset, $chunk);
            $response = $this->request('PUT', '/api/admin/transfer-page/video?offset=' . $offset, [
                'X-CSRF-Token' => (string) $this->session->data['csrf'], 'X-Chunk-Sha256' => hash('sha256', $bytes),
            ], $bytes);
            self::assertSame(200, $response->status, $response->body);
        }

        return $this->api('POST', '/api/admin/transfer-page/video/complete');
    }

    private static function mp4(int $bytes = 2_000_000): string
    {
        return "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2" . random_bytes($bytes);
    }

    private function encoder(): TransferVideoEncoder
    {
        return new TransferVideoEncoder($this->app->services()->db(), $this->app->services()->storage(), ['path' => (string) realpath(self::FAKE . '/ffmpeg'), 'probe' => null]);
    }

    public function testWithoutCustomizationThePageTakesTheOrganizationsIdentity(): void
    {
        $page = $this->api('GET', '/api/admin/transfer-page');
        self::assertSame(['#0a0a0b', '#fafafa', 'color'], [$page['bgColor'], $page['textColor'], $page['background']]);
        self::assertSame('belprod', $page['preview']['name']);
        self::assertSame([], $page['links']);
    }

    public function testColoursWelcomeTextAndLinksAreSavedAndShownToTheRecipient(): void
    {
        $page = $this->api('PATCH', '/api/admin/transfer-page', [
            'bgColor' => '#f3ede4', 'textColor' => '#1c1915', 'accentColor' => '#a8481f',
            'welcomeText' => 'Merci de votre confiance',
            'links' => [
                ['type' => 'website', 'url' => 'https://exemple.test'],
                ['type' => 'instagram', 'url' => 'https://instagram.com/exemple'],
                ['type' => 'other', 'url' => 'https://exemple.test/presse', 'label' => 'Presse'],
            ],
        ]);
        self::assertSame(['website', 'instagram', 'other'], array_column($page['links'], 'type'));

        $transfer = $this->sendTransfer(['a.txt' => 'bonjour']);
        $this->session->data = [];
        $html = $this->request('GET', $transfer['link']['path'])->body;
        self::assertStringContainsString('--client-bg:#f3ede4', $html);
        self::assertStringContainsString('Merci de votre confiance', $html);
        self::assertStringContainsString('https:\/\/instagram.com\/exemple', $html);
    }

    public function testLinksMustBeHttpsAndAtMostEight(): void
    {
        foreach ([
            [['type' => 'website', 'url' => 'http://exemple.test']],
            [['type' => 'website', 'url' => 'javascript:alert(1)']],
            [['type' => 'website', 'url' => 'https://user:pass@exemple.test']],
            [['type' => 'website', 'url' => 'https://exemple.test/"><script>']],
            [['type' => 'myspace', 'url' => 'https://exemple.test']],
            [['type' => 'other', 'url' => 'https://exemple.test']],
            array_fill(0, 9, ['type' => 'website', 'url' => 'https://exemple.test']),
        ] as $links) {
            $this->api('PATCH', '/api/admin/transfer-page', ['links' => $links], 422);
        }
        $this->api('PATCH', '/api/admin/transfer-page', ['bgColor' => 'red'], 422);
    }

    public function testLogoAndBackgroundImageAreCheckedByTheirContent(): void
    {
        self::assertSame(200, $this->sendFile('/api/admin/transfer-page/logo', 'logo', 'logo.png', (string) base64_decode(self::PNG))->status);
        $image = $this->sendFile('/api/admin/transfer-page/image', 'image', 'fond.jpg', (string) base64_decode(self::JPEG));
        self::assertSame(200, $image->status, $image->body);
        $page = $this->decode($image);
        self::assertSame('image', $page['background']);
        self::assertStringStartsWith('/media/transfers/1/page/image-', (string) $page['imageUrl']);
        self::assertSame(200, $this->request('GET', (string) $page['imageUrl'])->status);
        self::assertStringStartsWith('/media/logos/t1-', (string) $page['logoUrl']);
        self::assertSame(200, $this->request('GET', (string) $page['logoUrl'])->status);

        // Not an image, a PNG as background, too big.
        self::assertSame(422, $this->sendFile('/api/admin/transfer-page/image', 'image', 'fond.jpg', '<html>')->status);
        self::assertSame(422, $this->sendFile('/api/admin/transfer-page/image', 'image', 'fond.png', (string) base64_decode(self::PNG))->status);
        self::assertSame(422, $this->sendFile('/api/admin/transfer-page/image', 'image', 'fond.jpg', base64_decode(self::JPEG) . str_repeat("\0", 10 * 1024 * 1024))->status);

        // Deleting the image brings the colour back, and the file goes.
        $file = $this->tmp . '/data/' . substr(strtok((string) $page['imageUrl'], '?'), strlen('/media/'));
        self::assertFileExists($file);
        $after = $this->api('DELETE', '/api/admin/transfer-page/image');
        self::assertSame('color', $after['background']);
        self::assertFileDoesNotExist($file);
    }

    public function testAVideoPreparedInTheBrowserBecomesTheBackgroundWithItsStill(): void
    {
        $page = $this->sendVideo(self::mp4());
        self::assertNull($page['video']['state']);
        self::assertSame('video', $page['background']);
        self::assertNotNull($page['videoUrl']);
        // Without its still image, the recipient sees the colour.
        self::assertSame('color', $page['preview']['background']['type']);

        $page = $this->decode($this->sendFile('/api/admin/transfer-page/still', 'still', 'still.jpg', (string) base64_decode(self::JPEG)));
        self::assertSame('video', $page['preview']['background']['type']);
        $video = $this->request('GET', (string) $page['videoUrl'], ['Range' => 'bytes=0-99']);
        self::assertSame(206, $video->status);
        self::assertSame('video/mp4', $video->header('Content-Type'));

        // Not an MP4 or MOV: refused.
        $this->api('POST', '/api/admin/transfer-page/video', ['size' => 5000, 'fingerprint' => self::fingerprintOf(str_repeat('x', 5000), 'background')]);
        $this->request('PUT', '/api/admin/transfer-page/video?offset=0', ['X-CSRF-Token' => (string) $this->session->data['csrf'], 'X-Chunk-Sha256' => hash('sha256', str_repeat('x', 5000))], str_repeat('x', 5000));
        $this->api('POST', '/api/admin/transfer-page/video/complete', null, 422);
        // Too big.
        $this->api('POST', '/api/admin/transfer-page/video', ['size' => 600 * 1024 * 1024, 'fingerprint' => str_repeat('a', 64)], 422);
    }

    public function testOnTheServerTheScheduledTaskPreparesTheVideoAndKeepsThePreviousOneUntilThen(): void
    {
        (new Settings($this->db()))->set(ServerEncoder::MODE_KEY, 'server');
        $this->api('PATCH', '/api/admin/account/encoding', ['encoding' => 'server']);
        $page = $this->sendVideo(self::mp4());
        self::assertSame('queued', $page['video']['state']);
        self::assertNull($page['videoUrl'], 'nothing shown before the preparation');
        self::assertFileExists($this->tmp . '/data/transfers/1/page/source.mov');

        // Fails twice (a host's limit, an error), then succeeds.
        putenv('FAKE_FFMPEG=killed');
        self::assertSame('retry', $this->encoder()->runOne(time())['status']);
        putenv('FAKE_FFMPEG=fail');
        self::assertSame('retry', $this->encoder()->runOne(time())['status']);
        self::assertStringContainsString('FFmpeg a échoué', (string) $this->api('GET', '/api/admin/transfer-page')['video']['error']);
        putenv('FAKE_FFMPEG');
        self::assertSame('done', $this->encoder()->runOne(time())['status']);
        self::assertNull($this->encoder()->runOne(time()), 'nothing left');

        $page = $this->api('GET', '/api/admin/transfer-page');
        self::assertNull($page['video']['state']);
        self::assertSame('video', $page['preview']['background']['type']);
        self::assertFileDoesNotExist($this->tmp . '/data/transfers/1/page/source.mov', 'the file sent is erased after success');
        $first = $page['videoUrl'];

        // A second video that fails three times: the first stays.
        $this->sendVideo(self::mp4());
        putenv('FAKE_FFMPEG=fail');
        foreach (['retry', 'retry', 'failed'] as $status) {
            self::assertSame($status, $this->encoder()->runOne(time())['status']);
        }
        $page = $this->api('GET', '/api/admin/transfer-page');
        self::assertSame('failed', $page['video']['state']);
        self::assertSame(strtok((string) $first, '?'), strtok((string) $page['videoUrl'], '?'));
        self::assertSame(1, count(glob($this->tmp . '/data/transfers/1/page/video-*.mp4')));
    }

    public function testARunningPreparationIsLeftToItsRunUnlessItStopped(): void
    {
        (new Settings($this->db()))->set(ServerEncoder::MODE_KEY, 'server');
        $this->api('PATCH', '/api/admin/account/encoding', ['encoding' => 'server']);
        $this->sendVideo(self::mp4(1000));
        $this->db()->exec("UPDATE transfer_pages SET video_state = 'running', video_heartbeat = datetime('now')");
        self::assertNull($this->encoder()->runOne(time()), 'held by another run');
        self::assertSame('done', $this->encoder()->runOne(time() + 3 * 3600)['status'], 'a run that stopped is taken over');
    }

    public function testOnlyTheAdministratorAndNeverInTheDemo(): void
    {
        $this->db()->exec("UPDATE users SET role = 'editor'");
        foreach ([['GET', '/api/admin/transfer-page'], ['PATCH', '/api/admin/transfer-page'], ['POST', '/api/admin/transfer-page/image'],
            ['DELETE', '/api/admin/transfer-page/logo'], ['POST', '/api/admin/transfer-page/video'], ['PUT', '/api/admin/transfer-page/video'],
            ['POST', '/api/admin/transfer-page/video/complete'], ['DELETE', '/api/admin/transfer-page/video']] as [$method, $path]) {
            $this->api($method, $path, [], 403);
        }
        $this->session->data = [];
        self::assertSame(401, $this->request('GET', '/api/admin/transfer-page')->status);
    }
}
