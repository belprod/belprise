<?php

declare(strict_types=1);

namespace Belprise\Export;

/**
 * A ZIP written on the fly (§5.18, "Tout télécharger"): files stored as they
 * are (no compression), names in UTF-8, ZIP64 beyond 4 GB or 65,535 files.
 * The CRC-32 and size of each file are known beforehand (computed while the
 * file was received), so the headers come first and the exact length of the
 * archive is known before the first byte: no temporary file, no data descriptor.
 */
final class ZipStream
{
    private const LIMIT32 = 0xFFFFFFFF;
    private const LIMIT16 = 0xFFFF;
    private const UTF8 = 0x0800;

    /** @var list<array{name: string, path: string, size: int, crc: int, offset: int, zip64: bool, local: string}> */
    private array $entries = [];

    private int $offset = 0;
    private int $dosTime;
    private int $dosDate;

    public function __construct(int $modified)
    {
        // DOS date and time (local time of the server, like every archiver).
        $t = getdate(max($modified, 315532800)); // not before 1980
        $this->dosTime = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
        $this->dosDate = (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
    }

    /** Adds a file: its name in the archive, where it is, its size and CRC-32. */
    public function add(string $name, string $path, int $size, int $crc): void
    {
        $zip64 = $size >= self::LIMIT32;
        $extra = $zip64 ? pack('vvPP', 0x0001, 16, $size, $size) : '';
        $local = pack(
            'VvvvvvVVVvv',
            0x04034b50,
            $zip64 ? 45 : 20,           // version needed
            self::UTF8,                 // flags: UTF-8 names
            0,                          // stored
            $this->dosTime,
            $this->dosDate,
            $crc,
            $zip64 ? self::LIMIT32 : $size,
            $zip64 ? self::LIMIT32 : $size,
            strlen($name),
            strlen($extra),
        ) . $name . $extra;
        $this->entries[] = ['name' => $name, 'path' => $path, 'size' => $size, 'crc' => $crc, 'offset' => $this->offset, 'zip64' => $zip64, 'local' => $local];
        $this->offset += strlen($local) + $size;
    }

    /** Exact length of the archive, in bytes. */
    public function length(): int
    {
        return $this->offset + strlen($this->trailer());
    }

    /** Writes the archive: headers and the bytes of each file, in order. */
    public function write(ZipSink $sink): void
    {
        foreach ($this->entries as $entry) {
            $sink->write($entry['local']);
            $sink->file($entry['path'], $entry['size']);
        }
        $sink->write($this->trailer());
    }

    /** Central directory and end records. */
    private function trailer(): string
    {
        $directory = '';
        foreach ($this->entries as $entry) {
            $bigOffset = $entry['offset'] >= self::LIMIT32;
            $extraData = ($entry['zip64'] ? pack('PP', $entry['size'], $entry['size']) : '') . ($bigOffset ? pack('P', $entry['offset']) : '');
            $extra = $extraData === '' ? '' : pack('vv', 0x0001, strlen($extraData)) . $extraData;
            $needs64 = $entry['zip64'] || $bigOffset;
            $directory .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                ($needs64 ? 45 : 20) | (3 << 8), // made by: Unix
                $needs64 ? 45 : 20,
                self::UTF8,
                0,
                $this->dosTime,
                $this->dosDate,
                $entry['crc'],
                $entry['zip64'] ? self::LIMIT32 : $entry['size'],
                $entry['zip64'] ? self::LIMIT32 : $entry['size'],
                strlen($entry['name']),
                strlen($extra),
                0,                       // comment
                0,                       // disk
                0,                       // internal attributes
                0100644 << 16,           // external attributes: a plain file, rw-r--r--
                $bigOffset ? self::LIMIT32 : $entry['offset'],
            ) . $entry['name'] . $extra;
        }

        $count = count($this->entries);
        $start = $this->offset;
        $size = strlen($directory);
        $zip64 = $count >= self::LIMIT16 || $start >= self::LIMIT32 || $size >= self::LIMIT32
            || array_filter($this->entries, static fn (array $e) => $e['zip64']) !== [];
        $end = '';
        if ($zip64) {
            $end .= pack('VPvvVVPPPP', 0x06064b50, 44, 45 | (3 << 8), 45, 0, 0, $count, $count, $size, $start);
            $end .= pack('VVPV', 0x07064b50, 0, $start + $size, 1);
        }
        $end .= pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            min($count, self::LIMIT16),
            min($count, self::LIMIT16),
            min($size, self::LIMIT32),
            min($start, self::LIMIT32),
            0,
        );

        return $directory . $end;
    }
}
