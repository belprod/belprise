<?php

declare(strict_types=1);

namespace Belprise\Repository;

use PDO;

/**
 * Transfers of files (CAHIER_DES_CHARGES §5.18) and their files.
 * States: uploading → active → expired | deleted (files erased, trace kept 90 days).
 */
final class Transfers
{
    public const DAYS = 30;
    public const TRACE_DAYS = 90;
    public const MAX_FILES = 500;

    /** @param int|null $org organization of the signed-in user (null: public pages, scheduled task) */
    public function __construct(private readonly PDO $db, private readonly ?int $org = null)
    {
    }

    private function scope(string $alias = 't'): string
    {
        return $this->org === null ? '' : ' AND ' . $alias . '.organization_id = ' . $this->org;
    }

    /**
     * Every transfer of the organization, newest first, with its link and file names (for the search).
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return $this->db->query(
            "SELECT t.*, l.id AS link_id, l.key AS link_key, l.is_active AS link_active, l.password_hash AS link_password,
                (SELECT GROUP_CONCAT(f.path, char(10)) FROM transfer_files f WHERE f.transfer_id = t.id) AS file_paths,
                (SELECT COALESCE(SUM(f.bytes_received), 0) FROM transfer_files f WHERE f.transfer_id = t.id) AS bytes_received
             FROM transfers t LEFT JOIN links l ON l.type = 'transfer' AND l.target_id = t.id
             WHERE 1 = 1" . $this->scope() . ' ORDER BY t.created_at DESC, t.id DESC'
        )->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT t.* FROM transfers t WHERE t.id = ?' . $this->scope());
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param list<array{path: string, size: int, fingerprint: string}> $files
     */
    public function create(int $authorId, string $authorName, string $title, string $message, array $files): int
    {
        $org = $this->org ?? throw new \LogicException('Transfers are created inside an organization.');
        $total = array_sum(array_column($files, 'size'));
        $this->db->prepare(
            'INSERT INTO transfers (organization_id, author_id, author_name, title, message, total_bytes, file_count)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$org, $authorId, $authorName, $title, $message, $total, count($files)]);
        $id = (int) $this->db->lastInsertId();
        $insert = $this->db->prepare(
            'INSERT INTO transfer_files (transfer_id, position, path, size_bytes, fingerprint, crc_state, crc32)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $empty = serialize(hash_init('crc32b'));
        foreach (array_values($files) as $position => $file) {
            // An empty file is complete from the start.
            $insert->execute([$id, $position, $file['path'], $file['size'], $file['fingerprint'],
                $file['size'] === 0 ? null : $empty, $file['size'] === 0 ? 0 : null]);
        }

        return $id;
    }

    /** @param array{title?: string, message?: string} $fields */
    public function update(int $id, array $fields): void
    {
        $fields = array_intersect_key($fields, array_flip(['title', 'message']));
        if ($fields === []) {
            return;
        }
        $set = implode(', ', array_map(static fn ($column) => $column . ' = :' . $column, array_keys($fields)));
        $this->db->prepare('UPDATE transfers SET ' . $set . ", updated_at = datetime('now') WHERE id = :id")
            ->execute($fields + ['id' => $id]);
    }

    /** End of the upload: online for 30 days from now. */
    public function activate(int $id, string $now): void
    {
        $this->db->prepare(
            "UPDATE transfers SET state = 'active', sent_at = ?, expires_at = datetime(?, '+" . self::DAYS . " days'),
             updated_at = datetime('now') WHERE id = ? AND state = 'uploading'"
        )->execute([$now, $now, $id]);
    }

    /** "Repartir sur 30 jours": the deadline becomes 30 days from now. */
    public function extend(int $id, string $now): void
    {
        $this->db->prepare(
            "UPDATE transfers SET expires_at = datetime(?, '+" . self::DAYS . " days'), extended_at = ?,
             reminded_for = NULL, updated_at = datetime('now') WHERE id = ? AND state = 'active'"
        )->execute([$now, $now, $id]);
    }

    /** Files erased: the transfer becomes a trace ("expired" or "deleted"). */
    public function markErased(int $id, string $state, string $now): void
    {
        $this->db->prepare(
            "UPDATE transfers SET state = ?, erased_at = ?, updated_at = datetime('now') WHERE id = ? AND state IN ('uploading', 'active')"
        )->execute([$state, $now, $id]);
    }

    public function delete(int $id): void
    {
        $this->db->prepare("DELETE FROM links WHERE type = 'transfer' AND target_id = ?")->execute([$id]);
        $this->db->prepare('DELETE FROM transfers WHERE id = ?')->execute([$id]);
    }

    /** @return list<array<string, mixed>> */
    public function files(int $transferId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM transfer_files WHERE transfer_id = ? ORDER BY position');
        $stmt->execute([$transferId]);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function file(int $transferId, int $fileId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM transfer_files WHERE transfer_id = ? AND id = ?');
        $stmt->execute([$transferId, $fileId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function setReceived(int $fileId, int $received, ?string $crcState, ?int $crc32 = null): void
    {
        $this->db->prepare('UPDATE transfer_files SET bytes_received = ?, crc_state = ?, crc32 = ? WHERE id = ?')
            ->execute([$received, $crcState, $crc32, $fileId]);
    }

    /** One download that started at the beginning of the file. */
    public function countFileDownload(int $fileId, string $now): void
    {
        $this->db->prepare('UPDATE transfer_files SET downloads = downloads + 1, last_download_at = ? WHERE id = ?')
            ->execute([$now, $fileId]);
    }

    public function countDownload(int $id, string $now): void
    {
        $this->db->prepare(
            'UPDATE transfers SET downloads = downloads + 1, first_download_at = COALESCE(first_download_at, ?), last_download_at = ? WHERE id = ?'
        )->execute([$now, $now, $id]);
    }

    /** Active transfers of the organization (dashboard). */
    public function activeCount(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM transfers t WHERE t.state = 'active'" . $this->scope())->fetchColumn();
    }
}
