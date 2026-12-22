<?php

declare(strict_types=1);

namespace Belprise\Tests;

use Belprise\Tests\Support\AppTestCase;

/** Closing the revisions of a video (CAHIER_DES_CHARGES §5.5, 3.3, criterion 38). */
final class ReviewsClosedTest extends AppTestCase
{
    private const META = [
        'codec' => 'avc1.64000c', 'width' => 320, 'height' => 180, 'fpsNum' => 25, 'fpsDen' => 1,
        'dropFrame' => false, 'startFrame' => 90000, 'durationFrames' => 1500, 'timecodeSource' => 'tmcd',
    ];

    /** @var array<string, mixed> */
    private array $fixture;

    /** @var array<string, mixed> */
    private array $version;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAdmin();
        $this->fixture = $this->createClientProjectVideo();
        copy(__DIR__ . '/../fixtures/media/tc25-01000000.mp4', $this->stagingPath('a.mp4'));
        $version = $this->attach(['name' => 'a.mp4', 'videoId' => $this->fixture['video']['id'], 'meta' => self::META], 201);
        $this->version = $this->api('PATCH', '/api/admin/versions/' . $version['id'], ['status' => 'to_review']);
        $this->db()->prepare("INSERT INTO comments (version_id, author_name, frame_in, body) VALUES (?, 'Claire', 10, 'Plus tôt')")->execute([$this->version['id']]);
    }

    public function testClosedRevisionsLeaveTheClientTheVideoOnly(): void
    {
        $videoId = $this->fixture['video']['id'];
        self::assertFalse($this->api('GET', "/api/admin/videos/{$videoId}")['reviewsClosed']);
        self::assertTrue($this->api('PATCH', "/api/admin/videos/{$videoId}", ['reviewsClosed' => true])['reviewsClosed']);

        $videoPath = $this->fixture['video']['links']['client']['path'];
        $ref = substr($videoPath, 3);
        $versionId = $this->version['id'];
        $session = $this->session->data;
        $this->session->data = [];

        $page = $this->boot($videoPath);
        self::assertSame(['review', true, [1]], [$page['page'], $page['reviewsClosed'], array_column($page['versions'], 'number')]);
        self::assertArrayNotHasKey('csrf', $page, 'nothing to send');

        $headers = ['X-Author-Token' => str_repeat('a', 64)];
        $refused = [
            ['GET', "/api/v/{$ref}/versions/{$versionId}/comments", null],
            ['POST', "/api/v/{$ref}/versions/{$versionId}/comments", ['text' => 'Encore', 'frameIn' => 0, 'authorName' => 'Claire']],
            ['POST', "/api/v/{$ref}/versions/{$versionId}/approve", ['authorName' => 'Claire']],
        ];
        foreach ($refused as [$method, $path, $body]) {
            $response = $this->request($method, $path, $headers + ['Content-Type' => 'application/json'], $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR));
            self::assertSame(403, $response->status, "$method $path");
            self::assertSame('Les révisions de cette vidéo sont closes.', json_decode($response->body, true)['error'] ?? null);
        }
        self::assertSame(200, $this->request('GET', "/api/v/{$ref}/versions/{$versionId}/download")->status, 'the download stays');
        self::assertSame('to_review', $this->db()->query('SELECT status FROM versions WHERE id = ' . (int) $versionId)->fetchColumn(), 'not validated');
        self::assertSame(1, (int) $this->db()->query('SELECT COUNT(*) FROM comments')->fetchColumn(), 'the team keeps every revision');

        // Reopened: everything as before.
        $this->session->data = $session;
        self::assertFalse($this->api('PATCH', "/api/admin/videos/{$videoId}", ['reviewsClosed' => false])['reviewsClosed']);
        $this->session->data = [];
        $page = $this->boot($videoPath);
        self::assertArrayNotHasKey('reviewsClosed', $page);
        self::assertArrayHasKey('csrf', $page);
        self::assertSame(200, $this->request('GET', "/api/v/{$ref}/versions/{$versionId}/comments", $headers)->status);
    }

    public function testTheTeamStillSeesTheRevisionsOfAClosedVideo(): void
    {
        $this->api('PATCH', '/api/admin/videos/' . $this->fixture['video']['id'], ['reviewsClosed' => true]);

        self::assertCount(1, $this->api('GET', '/api/admin/versions/' . $this->version['id'] . '/comments')['comments']);
    }

    /** @return array<string, mixed> */
    private function boot(string $path): array
    {
        $body = $this->request('GET', $path)->body;
        self::assertSame(1, preg_match('#id="belprise-boot">(.*?)</script>#s', $body, $m), $path);

        return json_decode(html_entity_decode($m[1]), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testAViewerCannotCloseTheRevisions(): void
    {
        $this->db()->exec("UPDATE users SET role = 'viewer'");

        $response = $this->request('PATCH', '/api/admin/videos/' . $this->fixture['video']['id'], [
            'X-CSRF-Token' => (string) $this->session->data['csrf'],
            'Content-Type' => 'application/json',
        ], '{"reviewsClosed":true}');
        self::assertSame(403, $response->status);
        self::assertNull($this->db()->query('SELECT reviews_closed_at FROM videos')->fetchColumn());
    }
}
