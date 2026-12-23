<?php

declare(strict_types=1);

namespace Belprise\Security;

use Closure;
use PDO;

/**
 * Brake on wrong link keys (§6, 3.3): beyond 20 unknown link addresses in
 * 10 minutes, the network gets the neutral 404 on every link address for
 * 15 minutes, even with a valid key: nothing tells a right key from a wrong one.
 */
final class KeyBrake
{
    public const MAX_MISSES = 20;
    public const WINDOW = 600;
    public const BLOCK = 900;
    private const FORGET_AFTER = 86400;

    /** @var Closure(): int */
    private readonly Closure $now;

    /** @param (Closure(): int)|null $now */
    public function __construct(private readonly PDO $db, ?Closure $now = null)
    {
        $this->now = $now ?? static fn (): int => time();
    }

    /** The link addresses: client space, video, collection or transfer page, their API and transfer files. */
    public static function isLinkPath(string $path): bool
    {
        return preg_match('#^/' . Keys::CHAR_CLASS . '{' . Keys::LENGTH . '}$#', $path) === 1
            || preg_match('#^/(?:api/)?v/[^/]+(?:/|$)#', $path) === 1
            || preg_match('#^/t/[^/]+/#', $path) === 1;
    }

    public function blocked(string $ipHash): bool
    {
        $stmt = $this->db->prepare('SELECT blocked_until FROM key_brake WHERE ip_hash = ?');
        $stmt->execute([$ipHash]);

        return (int) $stmt->fetchColumn() > ($this->now)();
    }

    /** An unknown key was asked for. */
    public function miss(string $ipHash): void
    {
        $now = ($this->now)();
        $this->db->prepare('DELETE FROM key_brake WHERE window_start < ? AND blocked_until < ?')->execute([$now - self::FORGET_AFTER, $now]);
        // A new window once the previous one is over; the count goes on inside it.
        $this->db->prepare(
            'INSERT INTO key_brake (ip_hash, window_start, misses) VALUES (:ip, :now, 1)
             ON CONFLICT (ip_hash) DO UPDATE SET
               misses = CASE WHEN window_start <= :now - :window THEN 1 ELSE misses + 1 END,
               window_start = CASE WHEN window_start <= :now - :window THEN :now ELSE window_start END'
        )->execute(['ip' => $ipHash, 'now' => $now, 'window' => self::WINDOW]);
        $this->db->prepare('UPDATE key_brake SET blocked_until = ? WHERE ip_hash = ? AND misses > ?')
            ->execute([$now + self::BLOCK, $ipHash, self::MAX_MISSES]);
    }
}
