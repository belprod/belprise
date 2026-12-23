<?php

declare(strict_types=1);

namespace Belprise\Media;

use Belprise\Lifecycle\Notices;
use Belprise\Repository\AuditLog;
use Belprise\Storage;
use DateTimeImmutable;
use PDO;

/**
 * Automatic archiving (CAHIER_DES_CHARGES §5.13): a validated video (its
 * latest published version is approved) with no new version and no new
 * revision for 6 months is archived. Since 3.3.1, the administrators get a
 * notice 7 days before (one e-mail per organization); « Conserver » on the
 * video restarts the delay. A video is archived only 7 days after its
 * notice, even if the scheduled task missed some days. Each notice and each
 * archiving is written to the organization's journal.
 */
final class AutoArchiver
{
    public const ACTOR = 'Archivage automatique';
    public const IDLE = '-6 months';
    public const NOTICE_DAYS = 7;

    public function __construct(
        private readonly PDO $db,
        private readonly Storage $storage,
        private readonly ?Notices $notices = null,
    ) {
    }

    /**
     * Validated videos not archived, with their last activity and their
     * notice, if one is still valid (newer than the last activity).
     */
    private const VIDEOS = "SELECT * FROM (
            SELECT v.id, v.number, v.title, p.client_id, c.organization_id, v.archive_notice_at,
                (SELECT ve.status FROM versions ve WHERE ve.video_id = v.id AND ve.is_published = 1
                    ORDER BY ve.number DESC LIMIT 1) AS status,
                MAX(
                    COALESCE(
                        (SELECT MAX(a.created_at) FROM activity a WHERE a.video_id = v.id AND a.type IN ('version', 'revision', 'reply')),
                        v.created_at
                    ),
                    COALESCE(v.archive_kept_at, '')
                ) AS last_activity
            FROM videos v JOIN projects p ON p.id = v.project_id JOIN clients c ON c.id = p.client_id
            WHERE v.archived_at IS NULL
        ) WHERE status = 'approved'";

    private static function utc(DateTimeImmutable $date): DateTimeImmutable
    {
        return $date->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * Videos to archive at this date: idle for 6 months, and told 7 days ago at least.
     *
     * @return list<array<string, mixed>> video rows (id, number, title, client_id, last_activity)
     */
    public function candidates(DateTimeImmutable $now): array
    {
        $now = self::utc($now);
        $stmt = $this->db->prepare(self::VIDEOS . ' AND last_activity < ? AND archive_notice_at >= last_activity AND archive_notice_at <= ? ORDER BY last_activity, id');
        $stmt->execute([
            $now->modify(self::IDLE)->format('Y-m-d H:i:s'),
            $now->modify('-' . self::NOTICE_DAYS . ' days')->format('Y-m-d H:i:s'),
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Videos to announce at this date: archived in 7 days or less, not told yet.
     *
     * @return list<array<string, mixed>>
     */
    public function toNotify(DateTimeImmutable $now): array
    {
        $now = self::utc($now);
        $stmt = $this->db->prepare(self::VIDEOS . ' AND last_activity < ? AND (archive_notice_at IS NULL OR archive_notice_at < last_activity) ORDER BY organization_id, last_activity, id');
        $stmt->execute([$now->modify('+' . self::NOTICE_DAYS . ' days')->modify(self::IDLE)->format('Y-m-d H:i:s')]);

        return $stmt->fetchAll();
    }

    /** Date of the automatic archiving announced for this video, or null. */
    public function scheduledFor(int $videoId): ?DateTimeImmutable
    {
        $stmt = $this->db->prepare(self::VIDEOS . ' AND id = ? AND archive_notice_at >= last_activity');
        $stmt->execute([$videoId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $idleEnd = (new DateTimeImmutable($row['last_activity'] . ' UTC'))->modify('+6 months');
        $noticeEnd = (new DateTimeImmutable($row['archive_notice_at'] . ' UTC'))->modify('+' . self::NOTICE_DAYS . ' days');

        return max($idleEnd, $noticeEnd);
    }

    /** « Conserver » : the 6 months start again from now. */
    public function keep(int $videoId, string $actor, int $organizationId, DateTimeImmutable $now): void
    {
        $this->db->prepare('UPDATE videos SET archive_kept_at = ? WHERE id = ?')
            ->execute([self::utc($now)->format('Y-m-d H:i:s'), $videoId]);
        $video = $this->db->prepare('SELECT number, title FROM videos WHERE id = ?');
        $video->execute([$videoId]);
        $row = $video->fetch();
        (new AuditLog($this->db))->add($organizationId, $actor, 'Archivage automatique repoussé', 'n° ' . ($row['number'] ?? '') . ' ' . ($row['title'] ?? '') . ' : 6 mois de plus');
    }

    /**
     * Notices (grouped by organization), then the archivings that are due.
     *
     * @return array{notified: list<array<string, mixed>>, archived: list<array{video: array<string, mixed>, plan: array<string, mixed>}>}
     */
    public function run(DateTimeImmutable $now, bool $dryRun): array
    {
        $notified = $this->toNotify($now);
        if (!$dryRun) {
            $this->notify($notified, $now);
        }
        $archiver = new VideoArchiver($this->db, $this->storage);
        $done = [];
        foreach ($this->candidates($now) as $video) {
            $done[] = ['video' => $video, 'plan' => $dryRun ? $archiver->plan($video) : $archiver->execute($video, self::ACTOR)];
        }

        return ['notified' => $notified, 'archived' => $done];
    }

    /** @param list<array<string, mixed>> $videos */
    private function notify(array $videos, DateTimeImmutable $now): void
    {
        $stamp = self::utc($now)->format('Y-m-d H:i:s');
        $byOrganization = [];
        foreach ($videos as $video) {
            $byOrganization[(int) $video['organization_id']][] = $video;
        }
        $mark = $this->db->prepare('UPDATE videos SET archive_notice_at = ? WHERE id = ?');
        $paris = new \DateTimeZone('Europe/Paris');
        foreach ($byOrganization as $organization => $list) {
            $lines = [];
            foreach ($list as $video) {
                $mark->execute([$stamp, (int) $video['id']]);
                $when = $this->scheduledFor((int) $video['id']) ?? self::utc($now)->modify('+' . self::NOTICE_DAYS . ' days');
                $url = $this->notices?->adminUrl('/videos/' . $video['id']);
                $lines[] = '- n° ' . $video['number'] . ' ' . $video['title'] . ' — le ' . $when->setTimezone($paris)->format('d/m/Y')
                    . ($url === null ? '' : "\n  " . $url);
            }
            (new AuditLog($this->db))->add($organization, self::ACTOR, 'Préavis d’archivage automatique', count($list) . ' vidéo(s) dans ' . self::NOTICE_DAYS . ' jours');
            if ($this->notices === null) {
                continue;
            }
            $this->notices->send(
                $this->notices->adminEmails($organization),
                count($list) === 1 ? 'Belprise : une vidéo sera archivée dans 7 jours' : 'Belprise : ' . count($list) . ' vidéos seront archivées dans 7 jours',
                "Ces vidéos validées n’ont reçu ni nouvelle version ni révision depuis 6 mois. Elles seront archivées automatiquement :\n\n"
                . implode("\n", $lines) . "\n\n"
                . "L’archivage garde la dernière version validée et supprime définitivement les autres versions et toutes les révisions.\n"
                . "Pour garder une vidéo telle quelle 6 mois de plus, ouvrez-la et cliquez sur « Conserver ».",
            );
        }
    }
}
