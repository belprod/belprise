<?php

declare(strict_types=1);

namespace Belprise\Tests;

use Belprise\Database\Database;
use Belprise\Http\HttpException;
use Belprise\Repository\Organizations;
use Belprise\Repository\Superadmins;
use Belprise\Repository\Users;
use Belprise\Security\AdminAuth;
use Belprise\Security\RateLimiter;
use Belprise\Security\SecretBox;
use Belprise\Security\SuperAuth;
use Belprise\Security\Totp;
use Belprise\Tests\Support\ArraySession;
use Belprise\Tests\Support\TempDir;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Audit SEC-001: the authenticator codes are counted per account. A right
 * password, a new session or another network never resets the count.
 */
final class TotpThrottleTest extends TestCase
{
    private const PASSWORD = 'un-mot-de-passe-long';

    private string $tmp;
    private int $now = 1_800_000_000;
    private PDO $db;
    private SecretBox $box;
    private string $secret;

    protected function setUp(): void
    {
        $this->tmp = TempDir::create();
        $this->db = Database::open($this->tmp . '/belprise.sqlite', __DIR__ . '/../../app/migrations');
        $this->box = new SecretBox(str_repeat('s', 64), 'totp');
        $this->secret = Totp::generateSecret();
    }

    protected function tearDown(): void
    {
        TempDir::remove($this->tmp);
    }

    private function clock(): \Closure
    {
        return fn (): int => $this->now;
    }

    private function adminAuth(ArraySession $session): AdminAuth
    {
        $users = new Users($this->db);

        return new AdminAuth($users, new Organizations($this->db), $this->db, $session, new RateLimiter($this->db, $this->clock()), $this->clock(), $this->box);
    }

    private function createUser(): void
    {
        $org = (new Organizations($this->db))->create('belprod');
        $users = new Users($this->db);
        $id = $users->create($org, 'lea@belprod.test', 'Léa', password_hash(self::PASSWORD, PASSWORD_ARGON2ID), 'admin');
        $users->update($id, ['totp_secret' => $this->box->seal($this->secret)]);
    }

    /** One cycle: right password (new session, new network), then a wrong code. Returns the status. */
    private function adminCycle(int $i): int
    {
        $session = new ArraySession();
        $auth = $this->adminAuth($session);
        self::assertFalse($auth->login('lea@belprod.test', self::PASSWORD, 'net-' . $i));
        try {
            $auth->verifyLoginCode($this->wrongCode(), 'net-' . $i);
        } catch (HttpException $e) {
            return $e->status;
        }
        self::fail('a wrong code must be refused');
    }

    private function wrongCode(): string
    {
        $right = Totp::code($this->secret, $this->now);

        return $right === '000000' ? '111111' : '000000';
    }

    private function wait(): int
    {
        $row = $this->db->query("SELECT blocked_until FROM login_attempts WHERE scope = '" . AdminAuth::TOTP_SCOPE . "'")->fetchColumn();

        return max(0, (int) $row - $this->now);
    }

    public function testReconnectingDoesNotResetTheCountOfWrongCodes(): void
    {
        $this->createUser();
        $delays = [];
        for ($i = 1; $i <= 12; $i++) {
            self::assertSame(401, $this->adminCycle($i), 'cycle ' . $i);
            $delays[] = $this->wait();
            // Straight away, even after a right password from another network: refused.
            self::assertSame(429, $this->adminCycle(100 + $i), 'blocked during the delay, cycle ' . $i);
            $this->now += $this->wait();
        }
        // The delay grows from one cycle to the next, up to the cap.
        self::assertSame([1, 2, 4, 8, 16, 32, 64, 128, 256, 512], array_slice($delays, 0, 10));
        self::assertSame(RateLimiter::MAX_DELAY, $delays[11]);
    }

    public function testTheRightCodeClearsTheCount(): void
    {
        $this->createUser();
        foreach (range(1, 3) as $i) {
            self::assertSame(401, $this->adminCycle($i));
            $this->now += $this->wait();
        }
        $this->now += 60; // a new step, never used
        $session = new ArraySession();
        $auth = $this->adminAuth($session);
        $auth->login('lea@belprod.test', self::PASSWORD, 'net');
        $auth->verifyLoginCode(Totp::code($this->secret, $this->now), 'net');
        self::assertNotNull($auth->user());
        self::assertSame(0, (int) $this->db->query("SELECT COUNT(*) FROM login_attempts WHERE scope = '" . AdminAuth::TOTP_SCOPE . "'")->fetchColumn());

        // One wrong code later: 1 s only, the user is not hindered.
        self::assertSame(401, $this->adminCycle(9));
        self::assertSame(1, $this->wait());
    }

    public function testTheOperatorCodesAreCountedPerAccountToo(): void
    {
        (new Superadmins($this->db))->create('op@example.test', 'Op', password_hash(self::PASSWORD, PASSWORD_ARGON2ID), $this->box->seal($this->secret), 0);
        $cycle = function (int $i): int {
            $auth = new SuperAuth(new Superadmins($this->db), new ArraySession(), new RateLimiter($this->db, $this->clock()), $this->box, $this->clock());
            $auth->login('op@example.test', self::PASSWORD, 'net-' . $i);
            try {
                $auth->verifyCode($this->wrongCode(), 'net-' . $i);
            } catch (HttpException $e) {
                return $e->status;
            }
            self::fail('a wrong code must be refused');
        };
        $wait = fn (): int => max(0, (int) $this->db->query("SELECT blocked_until FROM login_attempts WHERE scope = '" . SuperAuth::TOTP_SCOPE . "'")->fetchColumn() - $this->now);

        $delays = [];
        for ($i = 1; $i <= 6; $i++) {
            self::assertSame(401, $cycle($i));
            $delays[] = $wait();
            self::assertSame(429, $cycle(100 + $i));
            $this->now += $wait();
        }
        self::assertSame([1, 2, 4, 8, 16, 32], $delays);
    }
}
