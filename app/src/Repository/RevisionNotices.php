<?php

declare(strict_types=1);

namespace Belprise\Repository;

use PDO;

/**
 * "Révisions de vos clients" in "Mon compte → E-mails" (§5.14, 3.2): the
 * rhythm each administrator or editor chose, and the last activity told.
 * Viewers never receive them. Turning the notice on never tells the past.
 */
final class RevisionNotices
{
    public const RHYTHMS = ['grouped', 'daily', 'off'];
    public const DEFAULT = 'grouped';
    public const ROLES = ['admin', 'editor'];

    public function __construct(private readonly PDO $db)
    {
    }

    /** The rhythm of this user, or null for a viewer (not offered). */
    public function rhythm(int $userId, string $role): ?string
    {
        if (!in_array($role, self::ROLES, true)) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT rhythm FROM revision_notices WHERE user_id = ?');
        $stmt->execute([$userId]);
        $rhythm = $stmt->fetchColumn();

        return $rhythm === false ? self::DEFAULT : (string) $rhythm;
    }

    public function setRhythm(int $userId, string $rhythm): void
    {
        $was = $this->row($userId);
        if ($was === null) {
            $this->start($userId, $rhythm);

            return;
        }
        // Back on after "off": from now on, not from when it was turned off.
        $restart = $was['rhythm'] === 'off' && $rhythm !== 'off';
        $this->db->prepare('UPDATE revision_notices SET rhythm = ?' . ($restart ? ', last_activity_id = (SELECT COALESCE(MAX(id), 0) FROM activity)' : '') . ' WHERE user_id = ?')
            ->execute([$rhythm, $userId]);
    }

    /** A row starting at the latest activity: nothing before it is ever told. */
    public function start(int $userId, string $rhythm = self::DEFAULT): void
    {
        $this->db->prepare('INSERT OR IGNORE INTO revision_notices (user_id, rhythm, last_activity_id)
            VALUES (?, ?, (SELECT COALESCE(MAX(id), 0) FROM activity))')->execute([$userId, $rhythm]);
    }

    /** @return array{rhythm: string, last_activity_id: int, last_sent_at: ?string}|null */
    public function row(int $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT rhythm, last_activity_id, last_sent_at FROM revision_notices WHERE user_id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : [
            'rhythm' => (string) $row['rhythm'],
            'last_activity_id' => (int) $row['last_activity_id'],
            'last_sent_at' => $row['last_sent_at'] === null ? null : (string) $row['last_sent_at'],
        ];
    }

    public function told(int $userId, int $lastActivityId, ?string $sentAt): void
    {
        $this->db->prepare('UPDATE revision_notices SET last_activity_id = ?' . ($sentAt !== null ? ', last_sent_at = ?' : '') . ' WHERE user_id = ?')
            ->execute($sentAt !== null ? [$lastActivityId, $sentAt, $userId] : [$lastActivityId, $userId]);
    }

    /** A viewer keeps no row: promoted later, they start afresh. */
    public function forget(int $userId): void
    {
        $this->db->prepare('DELETE FROM revision_notices WHERE user_id = ?')->execute([$userId]);
    }
}
