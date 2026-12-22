<?php

declare(strict_types=1);

namespace Belprise\Transfer;

use Belprise\Repository\Transfers;
use Belprise\Storage;
use PDO;

/**
 * Erases the files of a transfer and keeps its trace (expired, deleted by
 * hand, purged), or removes it altogether (upload never finished, old trace).
 */
final class TransferEraser
{
    public function __construct(private readonly PDO $db, private readonly Storage $storage)
    {
    }

    /**
     * @param array<string, mixed> $transfer
     */
    public function erase(array $transfer, string $state, string $now): void
    {
        (new Transfers($this->db))->markErased((int) $transfer['id'], $state, $now);
        // The link stays, so that its key shows "Ce lien a expiré" (§6); it is switched off.
        $this->db->prepare("UPDATE links SET is_active = 0, updated_at = datetime('now') WHERE type = 'transfer' AND target_id = ?")
            ->execute([(int) $transfer['id']]);
        $this->db->prepare('DELETE FROM transfer_files WHERE transfer_id = ?')->execute([(int) $transfer['id']]);
        $this->storage->deleteTree(Storage::transferDir((int) $transfer['organization_id'], (int) $transfer['id']));
    }

    /**
     * @param array<string, mixed> $transfer
     */
    public function remove(array $transfer): void
    {
        (new Transfers($this->db))->delete((int) $transfer['id']);
        $this->storage->deleteTree(Storage::transferDir((int) $transfer['organization_id'], (int) $transfer['id']));
    }
}
