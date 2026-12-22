<?php

declare(strict_types=1);

namespace Belprise\Tests\Support;

use Belprise\Controller\Admin\UploadsController;
use Belprise\Http\Response;

/** Transfers (§5.18): sending files the way the browser does. */
abstract class TransferTestCase extends LifecycleTestCase
{
    /** Fingerprint of bytes in memory (same formula as the browser and the server). */
    protected static function fingerprintOf(string $content, string $path): string
    {
        $sample = min(strlen($content), UploadsController::FINGERPRINT_SAMPLE);

        return hash('sha256', $path . "\n" . strlen($content) . "\n"
            . hash('sha256', substr($content, 0, $sample)) . "\n" . hash('sha256', $sample === 0 ? '' : substr($content, -$sample)));
    }

    /**
     * Starts a transfer of these files (path => content).
     *
     * @param array<string, string> $files
     * @param array<string, mixed>  $extra title, message, password
     * @return array<mixed>
     */
    protected function startTransfer(array $files, array $extra = [], int $expected = 201): array
    {
        $list = [];
        foreach ($files as $path => $content) {
            $list[] = ['path' => (string) $path, 'size' => strlen($content), 'fingerprint' => self::fingerprintOf($content, (string) $path)];
        }

        return $this->api('POST', '/api/admin/transfers', ['files' => $list] + $extra, $expected);
    }

    protected function putChunk(int $transferId, int $fileId, int $offset, string $bytes, ?string $hash = null): Response
    {
        return $this->request('PUT', '/api/admin/transfers/' . $transferId . '/files/' . $fileId . '?offset=' . $offset, [
            'X-CSRF-Token' => (string) $this->session->data['csrf'],
            'Content-Type' => 'application/octet-stream',
            'X-Chunk-Sha256' => $hash ?? hash('sha256', $bytes),
        ], $bytes);
    }

    /**
     * Sends a whole transfer and completes it; returns its detail.
     *
     * @param array<string, string> $files
     * @param array<string, mixed>  $extra
     * @return array<mixed>
     */
    protected function sendTransfer(array $files, array $extra = [], int $chunk = 1024 * 1024): array
    {
        $transfer = $this->startTransfer($files, $extra);
        foreach ($transfer['files'] as $file) {
            $content = $files[$file['path']];
            for ($offset = 0; $offset < strlen($content); $offset += $chunk) {
                $response = $this->putChunk($transfer['id'], $file['id'], $offset, substr($content, $offset, $chunk));
                self::assertSame(200, $response->status, $response->body);
            }
        }

        return $this->api('POST', '/api/admin/transfers/' . $transfer['id'] . '/complete');
    }
}
