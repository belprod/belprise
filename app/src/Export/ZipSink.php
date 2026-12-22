<?php

declare(strict_types=1);

namespace Belprise\Export;

/** Where a ZipStream goes: the HTTP answer, or a file in the tests. */
interface ZipSink
{
    public function write(string $bytes): void;

    /** The bytes of a file on disk, as they are. */
    public function file(string $path, int $size): void;
}
