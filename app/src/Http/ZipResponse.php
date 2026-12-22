<?php

declare(strict_types=1);

namespace Belprise\Http;

use Belprise\Export\ZipSink;
use Belprise\Export\ZipStream;

/**
 * "Tout télécharger" (§5.18): the ZIP is written while it is sent, with its
 * exact length announced. Not resumable: a cut means starting it again.
 */
final class ZipResponse extends Response implements ZipSink
{
    private const BLOCK = 1024 * 1024;

    private bool $aborted = false;

    public function __construct(private readonly ZipStream $zip)
    {
        parent::__construct(200, '', 'application/zip');
        $this->setHeader('Content-Length', (string) $zip->length());
        $this->setHeader('Accept-Ranges', 'none');
    }

    public function send(bool $withBody = true): void
    {
        parent::send(false);
        if (!$withBody) {
            return;
        }
        set_time_limit(0);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $this->zip->write($this);
    }

    public function write(string $bytes): void
    {
        if (!$this->aborted) {
            echo $bytes;
            flush();
        }
    }

    public function file(string $path, int $size): void
    {
        $handle = $this->aborted ? false : fopen($path, 'rb');
        if ($handle === false) {
            $this->aborted = true;

            return;
        }
        $remaining = $size;
        while ($remaining > 0 && !feof($handle)) {
            if (connection_status() !== CONNECTION_NORMAL) {
                $this->aborted = true;
                break;
            }
            $block = fread($handle, min(self::BLOCK, $remaining));
            if ($block === false || $block === '') {
                break;
            }
            echo $block;
            flush();
            $remaining -= strlen($block);
        }
        fclose($handle);
    }

    /** The archive as a string (tests, small transfers only). */
    public function contents(): string
    {
        $sink = new class () implements ZipSink {
            public string $out = '';

            public function write(string $bytes): void
            {
                $this->out .= $bytes;
            }

            public function file(string $path, int $size): void
            {
                $this->out .= (string) file_get_contents($path, false, null, 0, $size);
            }
        };
        $this->zip->write($sink);

        return $sink->out;
    }
}
