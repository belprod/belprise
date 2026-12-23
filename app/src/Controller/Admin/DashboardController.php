<?php

declare(strict_types=1);

namespace Belprise\Controller\Admin;

use Belprise\Http\Response;
use Belprise\Review\ActivitySummary;
use Belprise\Services;
use Belprise\Support\Dates;

/**
 * Tableau de bord (CAHIER_DES_CHARGES §5.7): how many clients, projects and
 * videos, the storage, and quick access to what moved lately.
 */
final class DashboardController
{
    /** Events told for an item: those of the week before its latest one. */
    private const WINDOW = 7 * 86400;
    /** One feed (audit UX-004): the videos, each with its client and project. */
    private const RECENT = ['video' => 12];

    public function __construct(private readonly Services $services)
    {
    }

    public function stats(): Response
    {
        $org = (int) $this->services->organizationId();
        $db = $this->services->db();
        $count = static function (string $sql) use ($db, $org): int {
            $stmt = $db->prepare($sql);
            $stmt->execute([$org]);

            return (int) $stmt->fetchColumn();
        };
        $counts = $this->services->comments()->counts();

        return Response::json([
            'clients' => $count('SELECT COUNT(*) FROM clients WHERE organization_id = ? AND archived_at IS NULL'),
            'projects' => $count('SELECT COUNT(*) FROM projects p JOIN clients c ON c.id = p.client_id
                WHERE c.organization_id = ? AND p.archived_at IS NULL AND c.archived_at IS NULL'),
            'videos' => $count('SELECT COUNT(*) FROM videos v JOIN projects p ON p.id = v.project_id JOIN clients c ON c.id = p.client_id
                WHERE c.organization_id = ? AND v.archived_at IS NULL AND p.archived_at IS NULL AND c.archived_at IS NULL'),
            'todo' => $counts['todo'],
            'unread' => $counts['unread'],
            'transfers' => $this->services->transfers()->activeCount(),
            'storage' => $this->services->quota()->usage($org),
            'recent' => [
                'transfers' => $this->recentTransfers(),
                'videos' => $this->recentVideos(),
            ],
        ]);
    }

    /**
     * Transfers sent and first downloads (§5.18), newest first.
     *
     * @return list<array{id: int, name: string, context: string, summary: string, at: string}>
     */
    private function recentTransfers(): array
    {
        $events = [];
        foreach ($this->services->transfers()->list() as $row) {
            if ($row['sent_at'] !== null) {
                $events[] = ['id' => (int) $row['id'], 'name' => (string) $row['title'], 'context' => (string) $row['author_name'], 'summary' => 'Transfert envoyé', 'at' => (string) $row['sent_at']];
            }
            if ($row['first_download_at'] !== null) {
                $events[] = ['id' => (int) $row['id'], 'name' => (string) $row['title'], 'context' => (string) $row['author_name'], 'summary' => 'Premier téléchargement', 'at' => (string) $row['first_download_at']];
            }
        }
        usort($events, static fn (array $a, array $b) => strcmp($b['at'], $a['at']));
        // One line per transfer: its latest event.
        $seen = [];
        $out = [];
        foreach ($events as $event) {
            if (isset($seen[$event['id']]) || count($out) >= 6) {
                continue;
            }
            $seen[$event['id']] = true;
            $out[] = ['at' => Dates::toIso($event['at'])] + $event;
        }

        return $out;
    }

    /** Cheap call polled by the menu badge. */
    public function unread(): Response
    {
        return Response::json(['unread' => $this->services->comments()->counts()['unread']]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentVideos(): array
    {
        $out = [];
        foreach ($this->services->activity()->latest('video', self::RECENT['video']) as ['id' => $id, 'at' => $at]) {
            $video = $this->services->videos()->find($id);
            if ($video === null) {
                continue;
            }
            $events = $this->services->activity()->events('video', $id, self::since($at));
            $out[] = [
                'id' => $id,
                'number' => (int) $video['number'],
                'title' => $video['title'],
                'context' => $video['client_name'] . ' · ' . $video['project_name'],
                'summary' => ActivitySummary::line($events),
                'at' => Dates::toIso($at),
                // Revisions open the review of the version concerned.
                'versionId' => isset($events[0]['version_id']) ? (int) $events[0]['version_id'] : null,
            ];
        }

        return $out;
    }

    private static function since(string $at): string
    {
        return gmdate('Y-m-d H:i:s', (int) strtotime($at . ' UTC') - self::WINDOW);
    }
}
