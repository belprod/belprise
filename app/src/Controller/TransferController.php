<?php

declare(strict_types=1);

namespace Belprise\Controller;

use Belprise\Export\ZipStream;
use Belprise\Http\FileResponse;
use Belprise\Http\HttpException;
use Belprise\Http\Request;
use Belprise\Http\Response;
use Belprise\Http\ZipResponse;
use Belprise\Repository\Transfers;
use Belprise\Security\Keys;
use Belprise\Services;
use Belprise\Storage;
use Belprise\Transfer\DownloadPage;

/**
 * Files of a transfer for its recipient (§5.18): /t/{key}/{file} and
 * /t/{key}/zip, signed like the media, always as attachments.
 */
final class TransferController
{
    public const FILE_PATTERN = '#^/t/(?<key>' . Keys::CHAR_CLASS . '{' . Keys::LENGTH . '})/(?<file>[0-9]{1,12}|zip)$#';

    public function __construct(private readonly Services $services)
    {
    }

    /** Signed address of a file ("12") or of the whole archive ("zip"). */
    public static function url(Services $services, string $key, string $file): string
    {
        $signed = $services->signer()->url('t/' . $key . '/' . $file);

        return '/' . substr($signed, strlen('/media/'));
    }

    /**
     * The transfer behind a link, when it is online and its link usable.
     *
     * @return array{array<string, mixed>, array<string, mixed>}|null [link, transfer]
     */
    public static function online(Services $services, string $key): ?array
    {
        $link = $services->links()->findByKey($key);
        if ($link === null || $link['type'] !== 'transfer' || !$services->linkAccess()->isUsable($link)) {
            return null;
        }
        $transfer = (new Transfers($services->db()))->find((int) $link['target_id']);
        if ($transfer === null || $transfer['state'] !== 'active' || (string) $transfer['expires_at'] <= gmdate('Y-m-d H:i:s')) {
            return null;
        }

        return [$link, $transfer];
    }

    public function download(Request $request, string $key, string $file): Response
    {
        if (!$this->services->signer()->isValid('t/' . $key . '/' . $file, $request->queryString('e'), $request->queryString('s'))) {
            throw HttpException::notFound();
        }
        [, $transfer] = self::online($this->services, $key) ?? throw HttpException::notFound();
        $transfers = new Transfers($this->services->db());
        $files = $transfers->files((int) $transfer['id']);
        $now = gmdate('Y-m-d H:i:s');
        $org = (int) $transfer['organization_id'];
        $counted = $request->method === 'GET';

        if ($file === 'zip') {
            if (count($files) < 2) {
                throw HttpException::notFound();
            }
            $zip = new ZipStream((int) strtotime($transfer['sent_at'] . ' UTC'));
            foreach ($files as $row) {
                $zip->add((string) $row['path'], $this->path($org, $transfer, $row), (int) $row['size_bytes'], (int) $row['crc32']);
            }
            $response = new ZipResponse($zip);
            if ($counted) {
                $transfers->countDownload((int) $transfer['id'], $now);
                foreach ($files as $row) {
                    $transfers->countFileDownload((int) $row['id'], $now);
                }
            }

            return $this->attachment($response, self::zipName((string) $transfer['title']));
        }

        $row = null;
        foreach ($files as $candidate) {
            if ((int) $candidate['id'] === (int) $file) {
                $row = $candidate;
            }
        }
        if ($row === null) {
            throw HttpException::notFound();
        }
        $range = $request->header('Range');
        $response = new FileResponse($this->path($org, $transfer, $row), 'application/octet-stream', $range, $this->services->config->xsendfile);
        // A download counts when it starts at the beginning: resuming it does not count twice.
        $parsed = $range === null ? null : FileResponse::parseRange($range, (int) $row['size_bytes']);
        if ($counted && $response->status !== 416 && ($parsed === null || $parsed[0] === 0)) {
            $transfers->countDownload((int) $transfer['id'], $now);
            $transfers->countFileDownload((int) $row['id'], $now);
        }

        return $this->attachment($response, basename((string) $row['path']));
    }

    /**
     * @param array<string, mixed> $transfer
     * @param array<string, mixed> $row
     */
    private function path(int $org, array $transfer, array $row): string
    {
        $path = $this->services->storage()->absolute(Storage::transferFile($org, (int) $transfer['id'], (int) $row['id']));
        if (!is_file($path) || is_link($path)) {
            throw HttpException::notFound();
        }

        return $path;
    }

    /** Never shown in the browser: an HTML or SVG file sent does not run (§6). */
    private function attachment(Response $response, string $name): Response
    {
        $response->setHeader('Content-Disposition', sprintf(
            'attachment; filename="%s"; filename*=UTF-8\'\'%s',
            ClientReviewController::asciiName($name) ?: 'fichier',
            rawurlencode($name),
        ));
        $response->setHeader('X-Content-Type-Options', 'nosniff');
        $response->setHeader('Cache-Control', 'private, no-store');
        $response->setHeader('Content-Security-Policy', "default-src 'none'; sandbox");

        return $response;
    }

    /** "Rushes.zip", without characters forbidden in file names. */
    public static function zipName(string $title): string
    {
        $title = trim((string) preg_replace('#\s+#u', ' ', (string) preg_replace('#[\\\\/:*?"<>|\x00-\x1F]+#u', ' ', $title)));

        return mb_substr($title === '' ? 'transfert' : $title, 0, 120) . '.zip';
    }

    /**
     * The page of the recipient, or "Ce lien a expiré" (410) for a transfer
     * expired or deleted whose trace remains. Anything else: the neutral 404.
     *
     * @param array<string, mixed> $link
     * @return array{state: string, transfer: array<string, mixed>}|null
     */
    public static function pageState(Services $services, array $link): ?array
    {
        $transfer = (new Transfers($services->db()))->find((int) $link['target_id']);
        if ($transfer === null) {
            return null;
        }
        $over = in_array($transfer['state'], ['expired', 'deleted'], true)
            || ($transfer['state'] === 'active' && (string) $transfer['expires_at'] <= gmdate('Y-m-d H:i:s'));
        if ($over) {
            return ['state' => 'expired', 'transfer' => $transfer];
        }
        if ($transfer['state'] !== 'active') {
            return null; // still uploading: the link does not exist yet
        }

        return ['state' => 'active', 'transfer' => $transfer];
    }

    /** @return array<string, mixed> */
    public static function brand(Services $services, int $organizationId): array
    {
        return (new DownloadPage($services->db()))->colors($organizationId);
    }
}
