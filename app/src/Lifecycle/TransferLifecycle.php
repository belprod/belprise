<?php

declare(strict_types=1);

namespace Belprise\Lifecycle;

use Belprise\Quota;
use Belprise\Repository\AuditLog;
use Belprise\Repository\NotificationSettings;
use Belprise\Repository\Transfers;
use Belprise\Storage;
use Belprise\Support\Dates;
use Belprise\Transfer\TransferEraser;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Hourly task of the transfers (§5.18, §5.14):
 * 1. at the deadline, the files are erased and a trace is kept;
 * 2. traces older than 90 days, and uploads never finished after 24 hours, go;
 * 3. the e-mails each author chose: first download, downloads grouped by
 *    hour, reminder 3 days before the deadline, expiry.
 * Never more than planned; nothing is done in a dry run.
 */
final class TransferLifecycle
{
    public const ACTOR = 'belprise (tâche planifiée)';
    public const REMINDER_DAYS = 3;
    public const UPLOAD_HOURS = 24;

    public function __construct(
        private readonly PDO $db,
        private readonly Storage $storage,
        private readonly Notices $notices,
    ) {
    }

    /**
     * @return list<array{organization: string, event: string, details: string}>
     */
    public function run(DateTimeImmutable $now, bool $dryRun): array
    {
        $at = self::utc($now);
        $report = [];
        $eraser = new TransferEraser($this->db, $this->storage);
        $audit = new AuditLog($this->db);

        // 1. Deadline reached.
        foreach ($this->select("SELECT t.*, o.name AS organization_name FROM transfers t JOIN organizations o ON o.id = t.organization_id
            WHERE t.state = 'active' AND t.expires_at <= ? ORDER BY t.expires_at, t.id", [$at]) as $transfer) {
            $report[] = $this->event($transfer, 'Transfert expiré', '« ' . $transfer['title'] . ' », ' . Quota::gigabytes((int) $transfer['total_bytes']) . ' effacés');
            if ($dryRun) {
                continue;
            }
            $eraser->erase($transfer, 'expired', $at);
            $audit->add((int) $transfer['organization_id'], self::ACTOR, 'Transfert expiré', '« ' . $transfer['title'] . ' » : '
                . $transfer['file_count'] . ' fichier(s), ' . Quota::gigabytes((int) $transfer['total_bytes']) . ' effacés');
            $this->mail($transfer, 'transfer_expired', 'Transfert expiré : « ' . $transfer['title'] . ' »',
                'Votre transfert « ' . $transfer['title'] . ' » a expiré : ses fichiers ont été effacés et son lien affiche « Ce lien a expiré ».' . "\n\n"
                . self::downloads($transfer));
        }

        // 2. Old traces, unfinished uploads.
        $traceLimit = self::utc($now->modify('-' . Transfers::TRACE_DAYS . ' days'));
        foreach ($this->select("SELECT t.*, o.name AS organization_name FROM transfers t JOIN organizations o ON o.id = t.organization_id
            WHERE t.state IN ('expired', 'deleted') AND t.erased_at <= ?", [$traceLimit]) as $transfer) {
            $report[] = $this->event($transfer, 'Trace effacée', '« ' . $transfer['title'] . ' »');
            if (!$dryRun) {
                $eraser->remove($transfer);
            }
        }
        $uploadLimit = self::utc($now->modify('-' . self::UPLOAD_HOURS . ' hours'));
        // An upload still receiving chunks stays, however long it takes: 24 hours without a byte.
        foreach ($this->select("SELECT t.*, o.name AS organization_name FROM transfers t JOIN organizations o ON o.id = t.organization_id
            WHERE t.state = 'uploading' AND t.created_at <= ?", [$uploadLimit]) as $transfer) {
            if ($this->lastWrite($transfer) > $now->getTimestamp() - self::UPLOAD_HOURS * 3600) {
                continue;
            }
            $report[] = $this->event($transfer, 'Envoi interrompu effacé', '« ' . $transfer['title'] . ' »');
            if (!$dryRun) {
                $eraser->remove($transfer);
                $audit->add((int) $transfer['organization_id'], self::ACTOR, 'Envoi interrompu effacé', '« ' . $transfer['title'] . ' » (plus rien reçu depuis 24 heures)');
            }
        }

        if ($dryRun) {
            return $report;
        }

        // 3. E-mails to the authors.
        foreach ($this->select("SELECT * FROM transfers WHERE state = 'active' AND first_download_at IS NOT NULL AND first_reported = 0", []) as $transfer) {
            $sent = $this->mail($transfer, 'transfer_first_download', 'Premier téléchargement : « ' . $transfer['title'] . ' »',
                'Votre transfert « ' . $transfer['title'] . ' » a été téléchargé pour la première fois le '
                . self::when((string) $transfer['first_download_at']) . ".\n\n" . self::downloads($transfer));
            $this->db->prepare('UPDATE transfers SET first_reported = 1' . ($sent ? ', reported_downloads = downloads, reported_at = ?' : '') . ' WHERE id = ?')
                ->execute($sent ? [$at, (int) $transfer['id']] : [(int) $transfer['id']]);
        }
        $hourAgo = self::utc($now->modify('-1 hour'));
        foreach ($this->select("SELECT * FROM transfers WHERE state = 'active' AND downloads > reported_downloads
            AND (reported_at IS NULL OR reported_at <= ?)", [$hourAgo]) as $transfer) {
            $new = (int) $transfer['downloads'] - (int) $transfer['reported_downloads'];
            $this->mail($transfer, 'transfer_downloads', 'Téléchargements : « ' . $transfer['title'] . ' »',
                $new . ($new > 1 ? ' nouveaux téléchargements' : ' nouveau téléchargement') . ' de votre transfert « ' . $transfer['title'] . " ».\n\n"
                . self::downloads($transfer));
            // Counted as told even when this author does not want them: turning the e-mail on later starts afresh.
            $this->db->prepare('UPDATE transfers SET reported_downloads = ?, reported_at = ? WHERE id = ?')
                ->execute([(int) $transfer['downloads'], $at, (int) $transfer['id']]);
        }
        $soon = self::utc($now->modify('+' . self::REMINDER_DAYS . ' days'));
        foreach ($this->select("SELECT * FROM transfers WHERE state = 'active' AND expires_at > ? AND expires_at <= ?
            AND (reminded_for IS NULL OR reminded_for <> expires_at)", [$at, $soon]) as $transfer) {
            $never = (int) $transfer['downloads'] === 0;
            $body = 'Votre transfert « ' . $transfer['title'] . ' » expire le ' . Dates::frenchDay((string) $transfer['expires_at'])
                . ($never ? ' et n’a encore jamais été téléchargé.' : '.') . "\n\n" . self::downloads($transfer) . "\n\n"
                . 'Pour le garder en ligne, ouvrez sa fiche et cliquez sur « Repartir sur 30 jours ».';
            $subject = 'Rappel : « ' . $transfer['title'] . ' » expire dans ' . self::REMINDER_DAYS . ' jours';
            $sent = $never && $this->mail($transfer, 'transfer_reminder_unused', $subject, $body);
            if (!$sent) {
                $this->mail($transfer, 'transfer_reminder_always', $subject, $body);
            }
            $this->db->prepare('UPDATE transfers SET reminded_for = expires_at WHERE id = ?')->execute([(int) $transfer['id']]);
        }

        return $report;
    }

    /**
     * Sends to the author, if they chose this e-mail; true when sent.
     *
     * @param array<string, mixed> $transfer
     */
    private function mail(array $transfer, string $type, string $subject, string $body): bool
    {
        if ($transfer['author_id'] === null) {
            return false;
        }
        $stmt = $this->db->prepare('SELECT email FROM users WHERE id = ?');
        $stmt->execute([(int) $transfer['author_id']]);
        $email = $stmt->fetchColumn();
        if ($email === false || !(new NotificationSettings($this->db))->enabled((int) $transfer['author_id'], $type)) {
            return false;
        }
        // The e-mail leads to the page of the transfer in the administration, never to the link itself.
        $url = $this->notices->adminUrl('/transfers/' . $transfer['id']);
        $body .= ($url === null ? '' : "\n\nFiche du transfert : " . $url)
            . "\n\nVous recevez cet e-mail parce que vous l’avez choisi dans « Réglages › Mon compte › E-mails ».";

        return $this->notices->send([(string) $email], 'Belprise : ' . $subject, $body) > 0;
    }

    /**
     * Time of the last byte received (0 when nothing is there).
     *
     * @param array<string, mixed> $transfer
     */
    private function lastWrite(array $transfer): int
    {
        $dir = $this->storage->absolute(Storage::transferDir((int) $transfer['organization_id'], (int) $transfer['id']));
        $last = 0;
        foreach (glob($dir . '/*') ?: [] as $file) {
            $last = max($last, (int) filemtime($file));
        }

        return $last;
    }

    /** @param array<string, mixed> $transfer */
    private static function downloads(array $transfer): string
    {
        $count = (int) $transfer['downloads'];

        return $count === 0 ? 'Aucun téléchargement pour l’instant.' : 'Téléchargements à ce jour : ' . $count . '.';
    }

    private static function when(string $utc): string
    {
        $local = (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(Dates::LOCAL_TIMEZONE));

        return Dates::frenchDay($utc) . ' à ' . $local->format('H:i');
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    private function select(string $sql, array $params): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $transfer
     * @return array{organization: string, event: string, details: string}
     */
    private function event(array $transfer, string $event, string $details): array
    {
        return ['organization' => (string) $transfer['organization_name'], 'event' => $event, 'details' => $details];
    }

    private static function utc(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
