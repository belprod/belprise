<?php

declare(strict_types=1);

namespace Belprise\Tests;

use Belprise\Security\KeyBrake;
use Belprise\Tests\Support\AppTestCase;

/** Brake on wrong link keys (CAHIER_DES_CHARGES §6, 3.3, Q-33-6). */
final class KeyBrakeTest extends AppTestCase
{
    public function testTwentyOneUnknownKeysInTenMinutesBlockTheNetworkForFifteenMinutes(): void
    {
        $this->request('GET', '/admin'); // migrations
        $now = 1_000_000;
        $brake = new KeyBrake($this->db(), static function () use (&$now): int {
            return $now;
        });
        for ($i = 0; $i < KeyBrake::MAX_MISSES; $i++) {
            $brake->miss('ip-a');
            $now += 25;
        }
        self::assertFalse($brake->blocked('ip-a'), '20 misses are allowed');
        $brake->miss('ip-a');
        self::assertTrue($brake->blocked('ip-a'), 'the 21st blocks');
        self::assertFalse($brake->blocked('ip-b'), 'another network is not affected');

        $now += KeyBrake::BLOCK - 1;
        self::assertTrue($brake->blocked('ip-a'), 'still blocked after 14 min 59 s');
        $now += 1;
        self::assertFalse($brake->blocked('ip-a'), 'free again after 15 min');
    }

    public function testTheCountStartsAgainAfterTenMinutes(): void
    {
        $this->request('GET', '/admin'); // migrations
        $now = 2_000_000;
        $brake = new KeyBrake($this->db(), static function () use (&$now): int {
            return $now;
        });
        for ($i = 0; $i < KeyBrake::MAX_MISSES; $i++) {
            $brake->miss('ip-a');
        }
        $now += KeyBrake::WINDOW;
        for ($i = 0; $i < KeyBrake::MAX_MISSES; $i++) {
            $brake->miss('ip-a');
        }
        self::assertFalse($brake->blocked('ip-a'), 'two slow series never block');
    }

    public function testABlockedNetworkGetsTheNeutral404EvenWithAValidKey(): void
    {
        $this->loginAdmin();
        $fixture = $this->createClientProjectVideo();
        $videoPath = $fixture['video']['links']['client']['path'];
        $spacePath = $fixture['client']['link']['path'];
        $this->session->data = [];
        self::assertSame(200, $this->request('GET', $videoPath)->status);
        $neutral = $this->request('GET', '/abcdefghij');
        self::assertSame(404, $neutral->status);

        for ($i = 1; $i < KeyBrake::MAX_MISSES; $i++) {
            $path = $i % 2 === 0 ? '/' . substr(str_repeat('qrstuvwxyz', 2), $i % 10, 10) : '/v/1001' . str_repeat('k', 10);
            self::assertSame(404, $this->request('GET', $path)->status);
        }
        self::assertSame(200, $this->request('GET', $videoPath)->status, 'a valid key still works after 20 misses');
        self::assertSame(404, $this->request('GET', '/v/12')->status, 'a malformed address counts too');

        foreach ([$videoPath, $spacePath, '/api' . $videoPath . '/versions/1/comments'] as $path) {
            $response = $this->request('GET', $path);
            self::assertSame(404, $response->status, $path);
            self::assertSame($neutral->body, $response->body, 'the same neutral page');
        }

        // Another network is not affected; the network is never stored in clear.
        $this->remoteAddr = '198.51.100.20';
        self::assertSame(200, $this->request('GET', $videoPath)->status);
        $stored = $this->db()->query('SELECT ip_hash FROM key_brake')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(1, $stored);
        self::assertStringNotContainsString('203.0.113', (string) $stored[0]);
    }
}
