<?php

declare(strict_types=1);

namespace Belprise\Transfer;

use Belprise\Http\HttpException;

/**
 * Names of the files of a transfer (§5.18): a relative path ("Rushes/A001.mov"),
 * cleaned so that it is safe in the list, in a ZIP and on any system. The file
 * itself is stored under its id, never under this name.
 */
final class TransferPaths
{
    public const MAX_LENGTH = 1000;
    private const MAX_DEPTH = 32;
    private const MAX_SEGMENT = 255;

    public static function clean(string $path): string
    {
        if (!mb_check_encoding($path, 'UTF-8') || strlen($path) > 4 * self::MAX_LENGTH) {
            throw new HttpException(422, 'Nom de fichier invalide.', ['field' => 'files']);
        }
        $path = str_replace('\\', '/', $path);
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            // Control characters and the characters Windows refuses become "_".
            $segment = (string) preg_replace('/[\x00-\x1f\x7f<>:"|?*]/u', '_', $segment);
            // Trailing dots and spaces vanish on Windows; "." and ".." become empty.
            $segment = rtrim(trim($segment, " \t"), '. ');
            if ($segment === '') {
                continue; // "", ".", "..", "./": no climbing out, no empty folder
            }
            if (strlen($segment) > self::MAX_SEGMENT) {
                $segment = mb_strcut($segment, 0, self::MAX_SEGMENT);
            }
            $segments[] = $segment;
        }
        if ($segments === [] || count($segments) > self::MAX_DEPTH) {
            throw new HttpException(422, 'Nom de fichier invalide.', ['field' => 'files']);
        }
        $clean = implode('/', $segments);
        if (strlen($clean) > self::MAX_LENGTH) {
            throw new HttpException(422, 'Nom de fichier trop long.', ['field' => 'files']);
        }

        return $clean;
    }
}
