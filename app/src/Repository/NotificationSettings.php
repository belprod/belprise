<?php

declare(strict_types=1);

namespace Belprise\Repository;

use PDO;

/**
 * E-mails each user chooses to receive about their own transfers
 * (§5.14, "Mon compte → E-mails"), with the defaults of the specification.
 */
final class NotificationSettings
{
    /** type => enabled by default */
    public const DEFAULTS = [
        'transfer_first_download' => true,
        'transfer_downloads' => false,
        'transfer_reminder_unused' => true,
        'transfer_reminder_always' => false,
        'transfer_expired' => false,
    ];

    public function __construct(private readonly PDO $db)
    {
    }

    /** @return array<string, bool> */
    public function forUser(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT type, enabled FROM notification_settings WHERE user_id = ?');
        $stmt->execute([$userId]);
        $out = self::DEFAULTS;
        foreach ($stmt->fetchAll() as $row) {
            if (array_key_exists($row['type'], $out)) {
                $out[$row['type']] = (int) $row['enabled'] === 1;
            }
        }

        return $out;
    }

    public function enabled(int $userId, string $type): bool
    {
        return $this->forUser($userId)[$type] ?? false;
    }

    /** @param array<string, bool> $choices */
    public function set(int $userId, array $choices): void
    {
        $upsert = $this->db->prepare(
            'INSERT INTO notification_settings (user_id, type, enabled) VALUES (?, ?, ?)
             ON CONFLICT (user_id, type) DO UPDATE SET enabled = excluded.enabled'
        );
        foreach (array_intersect_key($choices, self::DEFAULTS) as $type => $enabled) {
            $upsert->execute([$userId, $type, $enabled ? 1 : 0]);
        }
    }
}
