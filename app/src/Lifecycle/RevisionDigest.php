<?php

declare(strict_types=1);

namespace Belprise\Lifecycle;

use Belprise\Repository\RevisionNotices;
use Belprise\Support\Dates;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * E-mail notices of the clients' revisions (§5.14, 3.2), run by the
 * scheduled task. For each administrator and editor: what clients of their
 * organization wrote (revisions, replies) or validated since the last notice,
 * grouped by video. "grouped": one hour after the first activity not yet
 * told, everything since in one e-mail. "daily": the first run after 8 h,
 * Paris time. What the team does never counts; viewers never receive any.
 */
final class RevisionDigest
{
    public const DELAY_SECONDS = 3600;
    public const DAILY_HOUR = 8;
    public const EXCERPTS = 3;
    public const EXCERPT_LENGTH = 120;
    private const CLIENT_TYPES = "('revision', 'reply', 'approved')";

    public function __construct(
        private readonly PDO $db,
        private readonly Notices $notices,
    ) {
    }

    /**
     * @return list<array{organization: string, event: string, details: string}>
     */
    public function run(DateTimeImmutable $now, bool $dryRun): array
    {
        $notices = new RevisionNotices($this->db);
        $report = [];
        $users = $this->db->query(
            'SELECT u.id, u.email, u.role, u.organization_id, o.name AS organization_name
             FROM users u JOIN organizations o ON o.id = u.organization_id ORDER BY u.id'
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($users as $user) {
            $id = (int) $user['id'];
            if (!in_array($user['role'], RevisionNotices::ROLES, true)) {
                if (!$dryRun) {
                    $notices->forget($id);
                }
                continue;
            }
            $row = $notices->row($id);
            if ($row === null) {
                // New administrator or editor: from now on.
                if (!$dryRun) {
                    $notices->start($id);
                }
                continue;
            }
            if ($row['rhythm'] === 'off') {
                continue;
            }
            $activities = $this->pending((int) $user['organization_id'], $row['last_activity_id']);
            if ($activities === [] || !$this->due($row, $activities, $now)) {
                continue;
            }
            [$subject, $body] = $this->compose($activities);
            $report[] = ['organization' => (string) $user['organization_name'], 'event' => 'Avis des révisions', 'details' => $subject . ' (utilisateur ' . $id . ')'];
            if ($dryRun) {
                continue;
            }
            $body .= "\n\nVous recevez cet e-mail parce que vous l’avez choisi dans « Réglages › Mon compte › E-mails ».";
            // Kept for the next run when the e-mail could not go.
            if ($this->notices->send([(string) $user['email']], 'Belprise : ' . $subject, $body) > 0) {
                $notices->told($id, (int) end($activities)['id'], self::utc($now));
            }
        }

        return $report;
    }

    /**
     * Activities of clients not yet told, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    private function pending(int $organizationId, int $after): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.id, a.type, a.actor, a.video_id, a.version_number, a.created_at,
                    v.title, v.number, p.name AS project_name, c.name AS client_name
             FROM activity a
             JOIN videos v ON v.id = a.video_id JOIN projects p ON p.id = a.project_id JOIN clients c ON c.id = a.client_id
             WHERE a.organization_id = ? AND a.id > ? AND a.is_admin = 0 AND a.type IN ' . self::CLIENT_TYPES . '
             ORDER BY a.id'
        );
        $stmt->execute([$organizationId, $after]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array{rhythm: string, last_activity_id: int, last_sent_at: ?string} $row
     * @param list<array<string, mixed>> $activities
     */
    private function due(array $row, array $activities, DateTimeImmutable $now): bool
    {
        if ($row['rhythm'] === 'grouped') {
            $first = (new DateTimeImmutable((string) $activities[0]['created_at'], new DateTimeZone('UTC')))->getTimestamp();

            return $now->getTimestamp() - $first >= self::DELAY_SECONDS;
        }
        // Daily: from 8 h (Paris), what happened before 8 h; what comes later waits for the next morning.
        $local = $now->setTimezone(new DateTimeZone(Dates::LOCAL_TIMEZONE));
        $eight = $local->setTime(self::DAILY_HOUR, 0);
        $first = new DateTimeImmutable((string) $activities[0]['created_at'], new DateTimeZone('UTC'));

        return $local >= $eight && $first < $eight;
    }

    /**
     * @param list<array<string, mixed>> $activities
     * @return array{0: string, 1: string} subject, body
     */
    private function compose(array $activities): array
    {
        $videos = [];
        foreach ($activities as $a) {
            $videos[(int) $a['video_id']][] = $a;
        }
        $totals = ['revision' => 0, 'reply' => 0, 'approved' => 0];
        $parts = [];
        foreach ($videos as $videoId => $events) {
            $counts = ['revision' => 0, 'reply' => 0, 'approved' => 0];
            $versions = [];
            $approvals = [];
            foreach ($events as $e) {
                $counts[$e['type']]++;
                $totals[$e['type']]++;
                if ($e['version_number'] !== null) {
                    $versions[(int) $e['version_number']] = true;
                }
                if ($e['type'] === 'approved') {
                    $approvals[] = 'V' . $e['version_number'] . ' validée par ' . $e['actor'];
                }
            }
            ksort($versions);
            $first = $events[0];
            $what = self::counts(['revision' => $counts['revision'], 'reply' => $counts['reply']]);
            $lines = ['« ' . $first['title'] . ' » — ' . $first['client_name'] . ' · ' . $first['project_name'] . ' (n° ' . $first['number'] . ')'];
            if ($what !== '') {
                $list = array_map(static fn (int $n) => 'V' . $n, array_keys($versions));
                $lines[] = ucfirst($what) . ' sur ' . (count($list) > 1 ? 'les ' . self::join($list) : 'la ' . ($list[0] ?? 'version')) . '.';
            }
            if ($approvals !== []) {
                $lines[] = ucfirst(self::join($approvals)) . '.';
            }
            foreach ($this->excerpts($videoId, (string) $first['created_at']) as [$author, $text]) {
                $lines[] = '  « ' . $text . ' » — ' . $author;
            }
            $url = $this->notices->adminUrl('/videos/' . $videoId);
            if ($url !== null) {
                $lines[] = $url;
            }
            $parts[] = implode("\n", $lines);
        }

        $summary = self::counts($totals);
        $subject = ucfirst($summary) . ' de vos clients';
        $body = 'Du nouveau de vos clients : ' . $summary . ".\n\n" . implode("\n\n", $parts);

        return [$subject, $body];
    }

    /**
     * The first revisions of clients on this video since $since, shortened.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function excerpts(int $videoId, string $since): array
    {
        $stmt = $this->db->prepare(
            'SELECT c.author_name, c.body FROM comments c JOIN versions ver ON ver.id = c.version_id
             WHERE ver.video_id = ? AND c.is_admin = 0 AND c.parent_id IS NULL AND c.deleted_at IS NULL AND c.created_at >= ?
             ORDER BY c.id LIMIT ' . self::EXCERPTS
        );
        $stmt->execute([$videoId, $since]);

        return array_map(static function (array $r): array {
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) $r['body']));
            if (mb_strlen($text) > self::EXCERPT_LENGTH) {
                $text = rtrim(mb_substr($text, 0, self::EXCERPT_LENGTH - 1)) . '…';
            }

            return [(string) $r['author_name'], $text];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** "2 révisions, 1 réponse et 1 validation" (zeros left out). */
    private static function counts(array $counts): string
    {
        $words = ['revision' => ['révision', 'révisions'], 'reply' => ['réponse', 'réponses'], 'approved' => ['validation', 'validations']];
        $out = [];
        foreach ($counts as $type => $n) {
            if ($n > 0) {
                $out[] = $n . ' ' . $words[$type][$n > 1 ? 1 : 0];
            }
        }

        return self::join($out);
    }

    /** @param list<string> $items */
    private static function join(array $items): string
    {
        if (count($items) < 2) {
            return $items[0] ?? '';
        }
        $last = array_pop($items);

        return implode(', ', $items) . ' et ' . $last;
    }

    private static function utc(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
