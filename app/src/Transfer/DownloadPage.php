<?php

declare(strict_types=1);

namespace Belprise\Transfer;

use Belprise\Security\MediaSigner;
use PDO;

/**
 * The download page of an organization (§5.18): one customization for all
 * its transfers and for "Ce lien a expiré". Without one, the organization's
 * logo, accent and theme.
 */
final class DownloadPage
{
    public const LINK_TYPES = ['website', 'instagram', 'linkedin', 'facebook', 'youtube', 'vimeo', 'tiktok', 'x', 'behance', 'other'];
    public const MAX_LINKS = 8;
    public const WELCOME_LENGTH = 300;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * The stored settings, or the organization's defaults.
     *
     * @return array<string, mixed>
     */
    public function settings(int $organizationId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM transfer_pages WHERE organization_id = ?');
        $stmt->execute([$organizationId]);
        $row = $stmt->fetch();

        return $row === false ? $this->defaults($organizationId) : $row;
    }

    /**
     * Colours of a page never customized: those of the organization.
     *
     * @return array<string, mixed>
     */
    public function defaults(int $organizationId): array
    {
        $organization = $this->organization($organizationId);
        $light = ($organization['theme'] ?? 'dark') === 'light';

        return [
            'organization_id' => $organizationId,
            'logo' => null,
            'bg_color' => $light ? '#f4f4f5' : '#0a0a0b',
            'text_color' => $light ? '#141416' : '#fafafa',
            'accent_color' => (string) ($organization['accent_color'] ?? '#e8515f'),
            'background' => 'color',
            'background_image' => null,
            'background_video' => null,
            'background_still' => null,
            'video_state' => null,
            'video_size' => null,
            'video_received' => 0,
            'video_fingerprint' => null,
            'video_encoded' => 0,
            'video_attempts' => 0,
            'video_error' => null,
            'video_heartbeat' => null,
            'welcome_text' => '',
            'updated_at' => null,
        ];
    }

    /** Creates the row of the organization, with its defaults, if needed. */
    public function ensure(int $organizationId): void
    {
        $d = $this->defaults($organizationId);
        $this->db->prepare(
            'INSERT OR IGNORE INTO transfer_pages (organization_id, bg_color, text_color, accent_color) VALUES (?, ?, ?, ?)'
        )->execute([$organizationId, $d['bg_color'], $d['text_color'], $d['accent_color']]);
    }

    /** @param array<string, mixed> $fields columns of transfer_pages */
    public function update(int $organizationId, array $fields): void
    {
        if ($fields === []) {
            return;
        }
        $this->ensure($organizationId);
        $set = implode(', ', array_map(static fn ($column) => $column . ' = :' . $column, array_keys($fields)));
        $this->db->prepare('UPDATE transfer_pages SET ' . $set . ", updated_at = datetime('now') WHERE organization_id = :organization_id")
            ->execute($fields + ['organization_id' => $organizationId]);
    }

    /** @param list<array{type: string, url: string, label: string}> $links */
    public function setLinks(int $organizationId, array $links): void
    {
        $this->db->prepare('DELETE FROM transfer_page_links WHERE organization_id = ?')->execute([$organizationId]);
        $insert = $this->db->prepare('INSERT INTO transfer_page_links (organization_id, position, type, url, label) VALUES (?, ?, ?, ?, ?)');
        foreach (array_values($links) as $position => $link) {
            $insert->execute([$organizationId, $position, $link['type'], $link['url'], $link['label']]);
        }
    }

    /**
     * Background videos waiting for the scheduled task (encoding on the server).
     *
     * @return list<array<string, mixed>>
     */
    public function queuedVideos(): array
    {
        return $this->db->query(
            "SELECT * FROM transfer_pages WHERE video_state IN ('queued', 'running') ORDER BY updated_at"
        )->fetchAll();
    }

    /** @return list<array{type: string, url: string, label: string}> */
    public function links(int $organizationId): array
    {
        $stmt = $this->db->prepare('SELECT type, url, label FROM transfer_page_links WHERE organization_id = ? ORDER BY position');
        $stmt->execute([$organizationId]);

        return $stmt->fetchAll();
    }

    /**
     * What the public page needs: name, logo, background, welcome text, links.
     *
     * @return array<string, mixed>
     */
    public function present(int $organizationId, MediaSigner $signer): array
    {
        $settings = $this->settings($organizationId);
        $organization = $this->organization($organizationId);
        $logo = $settings['logo'] ?? $organization['logo'] ?? null;
        $background = (string) $settings['background'];
        $image = $settings['background_image'];
        $video = $settings['background_video'];
        $still = $settings['background_still'];
        // An image or a video not ready yet: the colour.
        if (($background === 'image' && $image === null) || ($background === 'video' && ($video === null || $still === null))) {
            $background = 'color';
        }

        return [
            'name' => (string) ($organization['name'] ?? ''),
            'logoUrl' => $logo === null ? null : $signer->url((string) $logo),
            'background' => [
                'type' => $background,
                'imageUrl' => $background === 'image' ? $signer->url((string) $image) : null,
                'videoUrl' => $background === 'video' ? $signer->url((string) $video) : null,
                'stillUrl' => $background === 'video' ? $signer->url((string) $still) : null,
            ],
            'welcomeText' => (string) $settings['welcome_text'],
            'links' => $this->links($organizationId),
        ];
    }

    /**
     * Colours of the page, as the shell injects them.
     *
     * @return array{bg_color: string, text_color: string, accent_color: string}
     */
    public function colors(int $organizationId): array
    {
        $settings = $this->settings($organizationId);

        return [
            'bg_color' => (string) $settings['bg_color'],
            'text_color' => (string) $settings['text_color'],
            'accent_color' => (string) $settings['accent_color'],
        ];
    }

    /** @return array<string, mixed> */
    private function organization(int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM organizations WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? [] : $row;
    }
}
