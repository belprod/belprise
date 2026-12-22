<?php

declare(strict_types=1);

namespace Belprise\Transfer;

use Belprise\Media\ServerEncoder;
use Belprise\Storage;
use PDO;

/**
 * Background video of the download page, prepared on the server (§5.18):
 * H.264 in MP4, 1080p at most, no sound, about 3 Mbit/s, faststart, 60 s at
 * most; plus its still image. Run by the scheduled task only, at low
 * priority. The file sent is erased once the preparation succeeded; until
 * then, the previous background stays.
 */
final class TransferVideoEncoder
{
    public const MAX_ATTEMPTS = 3;
    private const KBPS = 3000;
    private const SECONDS = 60;
    /** A run that stopped without a word (host limit) is retried after this. */
    private const STALE = 2 * 3600;

    /**
     * @param array{path: string, probe: string|null} $ffmpeg
     */
    public function __construct(
        private readonly PDO $db,
        private readonly Storage $storage,
        private readonly array $ffmpeg,
        private readonly int $threads = 1,
    ) {
    }

    /**
     * Prepares the next video waiting, if any.
     *
     * @return array{organization: int, status: string, details: string}|null
     */
    public function runOne(int $now): ?array
    {
        $page = new DownloadPage($this->db);
        foreach ($page->queuedVideos() as $row) {
            $running = $row['video_state'] === 'running';
            if ($running && $row['video_heartbeat'] !== null && strtotime($row['video_heartbeat'] . ' UTC') > $now - self::STALE) {
                continue; // another run holds it
            }

            return $this->prepare($page, $row, $now);
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{organization: int, status: string, details: string}
     */
    private function prepare(DownloadPage $page, array $row, int $now): array
    {
        $org = (int) $row['organization_id'];
        $dir = Storage::transferPageDir($org);
        $source = $this->storage->absolute($dir . '/source.mov');
        $attempts = (int) $row['video_attempts'] + 1;
        if (!is_file($source)) {
            $page->update($org, ['video_state' => 'failed', 'video_error' => 'La vidéo envoyée est introuvable : envoyez-la à nouveau.']);

            return ['organization' => $org, 'status' => 'failed', 'details' => 'source introuvable'];
        }
        if (function_exists('proc_nice')) {
            @proc_nice(19); // low priority: the web requests come first
        }
        $page->update($org, ['video_state' => 'running', 'video_attempts' => $attempts, 'video_heartbeat' => gmdate('Y-m-d H:i:s', $now)]);

        $name = bin2hex(random_bytes(6));
        $video = $dir . '/video-' . $name . '.mp4';
        $still = $dir . '/still-' . $name . '.jpg';
        $error = $this->run($this->videoCommand($source, $this->storage->absolute($video)));
        if ($error === null && !self::isMp4($this->storage->absolute($video))) {
            $error = 'FFmpeg n’a pas produit la vidéo.';
        }
        if ($error === null) {
            $error = $this->run($this->stillCommand($source, $this->storage->absolute($still)));
            if ($error === null && !is_file($this->storage->absolute($still))) {
                $error = 'FFmpeg n’a pas produit l’image fixe.';
            }
        }
        if ($error !== null) {
            $this->storage->deleteFile($video);
            $this->storage->deleteFile($still);
            $failed = $attempts >= self::MAX_ATTEMPTS;
            $page->update($org, ['video_state' => $failed ? 'failed' : 'queued', 'video_error' => $error]);
            if ($failed) {
                @unlink($source);
            }

            return ['organization' => $org, 'status' => $failed ? 'failed' : 'retry', 'details' => $error];
        }

        // Success: the new background replaces the previous one, the file sent is erased.
        $settings = $page->settings($org);
        $page->update($org, [
            'background_video' => $video, 'background_still' => $still, 'background' => 'video',
            'video_state' => null, 'video_error' => null, 'video_heartbeat' => null,
        ]);
        foreach (['background_video', 'background_still'] as $column) {
            if (is_string($settings[$column]) && $settings[$column] !== '') {
                $this->storage->deleteFile($settings[$column]);
            }
        }
        @unlink($source);

        return ['organization' => $org, 'status' => 'done', 'details' => 'fond vidéo prêt'];
    }

    /** @return list<string> */
    public function videoCommand(string $source, string $target): array
    {
        $threads = (string) $this->threads;

        return [
            $this->ffmpeg['path'], '-hide_banner', '-nostdin', '-nostats', '-loglevel', 'error', '-y', '-threads', $threads,
            ...ServerEncoder::input($source),
            '-t', (string) self::SECONDS, '-map', '0:v:0', '-an',
            '-vf', 'scale=-2:min(1080\,trunc(ih/2)*2)',
            '-c:v', 'libx264', '-preset', 'veryfast', '-profile:v', 'high', '-pix_fmt', 'yuv420p', '-threads', $threads,
            '-b:v', self::KBPS . 'k', '-maxrate', (int) (self::KBPS * 1.2) . 'k', '-bufsize', (self::KBPS * 2) . 'k',
            '-movflags', '+faststart', '-f', 'mp4',
            $target,
        ];
    }

    /** @return list<string> */
    public function stillCommand(string $source, string $target): array
    {
        return [
            $this->ffmpeg['path'], '-hide_banner', '-nostdin', '-loglevel', 'error', '-y', '-threads', (string) $this->threads,
            ...ServerEncoder::input($source),
            '-frames:v', '1', '-vf', 'scale=-2:min(1080\,trunc(ih/2)*2)', '-q:v', '3',
            $target,
        ];
    }

    /** Runs FFmpeg at low priority; null when it went well, else the error. */
    private function run(array $command): ?string
    {
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            return 'FFmpeg n’a pas pu être lancé.';
        }
        $errors = substr((string) stream_get_contents($pipes[2]), -2000);
        fclose($pipes[2]);
        do {
            $status = proc_get_status($process);
            if ($status['running']) {
                usleep(50_000);
            }
        } while ($status['running']);
        proc_close($process);
        if ($status['signaled'] || $status['exitcode'] > 128) {
            return 'FFmpeg a été arrêté (limite de l’hébergement ?).';
        }
        if ($status['exitcode'] !== 0) {
            $last = trim((string) preg_replace('/\s+/', ' ', $errors));

            return 'FFmpeg a échoué' . ($last === '' ? '.' : ' : ' . mb_substr($last, -300));
        }

        return null;
    }

    private static function isMp4(string $file): bool
    {
        return is_file($file) && substr((string) file_get_contents($file, false, null, 0, 12), 4, 4) === 'ftyp';
    }
}
