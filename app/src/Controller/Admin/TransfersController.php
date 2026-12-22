<?php

declare(strict_types=1);

namespace Belprise\Controller\Admin;

use Belprise\Database\Database;
use Belprise\Http\HttpException;
use Belprise\Http\Request;
use Belprise\Http\Response;
use Belprise\Repository\Transfers;
use Belprise\Services;
use Belprise\Storage;
use Belprise\Support\Dates;
use Belprise\Support\Input;
use Belprise\Transfer\TransferEraser;
use Belprise\Transfer\TransferPaths;

/**
 * Transfers of files (CAHIER_DES_CHARGES §5.18), shared by the whole team.
 *
 * 1. POST /api/admin/transfers                       {title, message, password, files: [{path, size, fingerprint}]}
 * 2. PUT  /api/admin/transfers/{id}/files/{fid}?offset=N   raw chunk + X-Chunk-Sha256 (same protocol as the masters)
 * 3. POST /api/admin/transfers/{id}/complete         → online for 30 days, the link is shown
 *
 * The CRC-32 of each file is computed while it arrives, so the ZIP of the
 * download page can be written on the fly, without reading the files twice.
 */
final class TransfersController
{
    public const CHUNK_SIZE = UploadsController::CHUNK_SIZE;
    private const DISK_MARGIN = 512 * 1024 * 1024;
    private const MESSAGE_LENGTH = 2000;

    public function __construct(private readonly Services $services)
    {
    }

    public function list(): Response
    {
        return Response::json(array_map($this->summary(...), $this->services->transfers()->list()));
    }

    public function show(int $id): Response
    {
        return Response::json($this->present($this->find($id)));
    }

    public function create(Request $request): Response
    {
        $body = $request->json();
        $input = new Input($body);
        $files = $body['files'] ?? null;
        if (!is_array($files) || $files === [] || !array_is_list($files)) {
            throw new HttpException(422, 'Ajoutez au moins un fichier.', ['field' => 'files']);
        }
        if (count($files) > Transfers::MAX_FILES) {
            throw new HttpException(422, 'Un transfert compte au plus ' . Transfers::MAX_FILES . ' fichiers.', ['field' => 'files']);
        }
        $clean = [];
        $seen = [];
        foreach ($files as $file) {
            if (!is_array($file)) {
                throw new HttpException(422, 'Fichier invalide.', ['field' => 'files']);
            }
            $one = new Input($file);
            $path = TransferPaths::clean(is_string($file['path'] ?? null) ? $file['path'] : '');
            $key = mb_strtolower($path);
            if (isset($seen[$key])) {
                throw new HttpException(422, 'Deux fichiers portent le même nom : ' . $path . '.', ['field' => 'files']);
            }
            $seen[$key] = true;
            $fingerprint = $one->string('fingerprint', 'Empreinte', 64);
            if (preg_match('/^[0-9a-f]{64}$/D', $fingerprint) !== 1) {
                throw new HttpException(422, 'Empreinte invalide.', ['field' => 'files']);
            }
            $clean[] = ['path' => $path, 'size' => $one->intRange('size', 'Taille', 0, PHP_INT_MAX), 'fingerprint' => $fingerprint];
        }
        $title = $input->has('title') ? trim($input->string('title', 'Titre', 200)) : '';
        if ($title === '') {
            $title = self::defaultTitle($clean);
        }
        $message = $input->has('message') ? trim($input->text('message', 'Message', self::MESSAGE_LENGTH)) : '';
        $password = null;
        if (($body['password'] ?? null) !== null && $body['password'] !== '') {
            $password = $input->string('password', 'Mot de passe', 200);
            if (mb_strlen($password) < LinksController::MIN_PASSWORD_LENGTH) {
                throw new HttpException(422, 'Le mot de passe doit compter au moins ' . LinksController::MIN_PASSWORD_LENGTH . ' caractères.', ['field' => 'password']);
            }
        }

        // Plan first (the organization's share), then the disk (the server's).
        $total = array_sum(array_column($clean, 'size'));
        $org = (int) $this->services->organizationId();
        $this->services->quota()->ensureRoom($org, $total);
        $free = $this->services->storage()->freeSpace();
        if ($free !== null && $free < $total + self::DISK_MARGIN) {
            throw new HttpException(507, 'Espace disque insuffisant sur le serveur pour ce transfert.');
        }

        $user = (array) $this->services->user();
        $services = $this->services;
        $id = Database::transaction($services->db(), static function () use ($services, $user, $title, $message, $clean, $password): int {
            $id = $services->transfers()->create((int) $user['id'], (string) $user['name'], $title, $message, $clean);
            // The link exists from the start (its password with it), but answers only once the upload is over.
            $link = $services->links()->create('transfer', $id);
            if ($password !== null) {
                $services->links()->update((int) $link['id'], ['password_hash' => password_hash($password, PASSWORD_ARGON2ID)]);
            }

            return $id;
        });
        $storage = $this->services->storage();
        $dir = $storage->absolute(Storage::transferDir($org, $id));
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create transfer folder ' . $id);
        }
        foreach ($this->services->transfers()->files($id) as $file) {
            $final = (int) $file['size_bytes'] === 0;
            touch($storage->absolute(Storage::transferFile($org, $id, (int) $file['id'], !$final)));
        }

        return Response::json($this->present($this->find($id)), 201);
    }

    /** Title and message, while the files are online. */
    public function update(int $id, Request $request): Response
    {
        $transfer = $this->find($id);
        if (!in_array($transfer['state'], ['uploading', 'active'], true)) {
            throw new HttpException(409, 'Ce transfert a expiré : il ne se modifie plus.');
        }
        $input = new Input($request->json());
        $fields = [];
        if ($input->has('title')) {
            $title = trim($input->string('title', 'Titre', 200));
            if ($title === '') {
                throw new HttpException(422, 'Le titre est obligatoire.', ['field' => 'title']);
            }
            $fields['title'] = $title;
        }
        if ($input->has('message')) {
            $fields['message'] = trim($input->text('message', 'Message', self::MESSAGE_LENGTH));
        }
        $this->services->transfers()->update($id, $fields);

        return Response::json($this->present($this->find($id)));
    }

    /**
     * Writes one chunk of a file. Chunks come in order; a chunk sent again
     * (retry after a cut) is checked and changes nothing.
     */
    public function chunk(int $id, int $fileId, Request $request): Response
    {
        $transfer = $this->find($id);
        if ($transfer['state'] !== 'uploading') {
            throw HttpException::notFound();
        }
        $file = $this->services->transfers()->file($id, $fileId) ?? throw HttpException::notFound();
        $offset = $request->queryString('offset');
        if ($offset === null || !ctype_digit($offset)) {
            throw new HttpException(400, 'Position du morceau manquante.');
        }
        $offset = (int) $offset;
        $received = (int) $file['bytes_received'];
        $size = (int) $file['size_bytes'];
        $body = $request->body(self::CHUNK_SIZE);
        $length = strlen($body);

        if ($offset > $received) {
            throw new HttpException(409, 'Morceau hors séquence.', ['bytesReceived' => $received]);
        }
        if ($length === 0 || $length > self::CHUNK_SIZE || $offset + $length > $size) {
            throw new HttpException(400, 'Taille de morceau invalide.', ['bytesReceived' => $received]);
        }
        $expected = strtolower((string) $request->header('X-Chunk-Sha256'));
        if (!hash_equals(hash('sha256', $body), $expected)) {
            throw new HttpException(422, 'Morceau corrompu pendant l’envoi : il sera renvoyé.', ['bytesReceived' => $received]);
        }
        if ($offset + $length <= $received) {
            // Already here (the answer was lost): nothing to write.
            return Response::json(['bytesReceived' => $received]);
        }
        if ($offset !== $received) {
            // Overlaps the end of what was received: the CRC is computed in order only.
            throw new HttpException(409, 'Morceau hors séquence.', ['bytesReceived' => $received]);
        }
        $free = $this->services->storage()->freeSpace();
        if ($free !== null && $free < $length + self::DISK_MARGIN) {
            throw new HttpException(507, 'Espace disque insuffisant pour continuer l’envoi.', ['bytesReceived' => $received]);
        }

        $org = (int) $transfer['organization_id'];
        $part = $this->services->storage()->absolute(Storage::transferFile($org, $id, $fileId, true));
        $crc = self::crcContext($file['crc_state'], $part, $received);
        $handle = fopen($part, 'c+b');
        if ($handle === false || fseek($handle, $offset) !== 0 || fwrite($handle, $body) !== $length) {
            throw new \RuntimeException('Cannot write transfer part ' . $fileId);
        }
        fflush($handle);
        fclose($handle);
        hash_update($crc, $body);
        $received += $length;

        if ($received < $size) {
            $this->services->transfers()->setReceived($fileId, $received, serialize($crc));

            return Response::json(['bytesReceived' => $received]);
        }

        // Last chunk: the whole file is checked against the fingerprint, then kept under its id.
        clearstatcache(true, $part);
        if (filesize($part) !== $size || !hash_equals((string) $file['fingerprint'], UploadsController::fingerprint($part, (string) $file['path']))) {
            ftruncate($handle = fopen($part, 'c+b'), 0);
            fclose($handle);
            clearstatcache(true, $part); // PHP 8.2 keeps the size read above
            $this->services->transfers()->setReceived($fileId, 0, serialize(hash_init('crc32b')));
            throw new HttpException(422, 'Le fichier reçu ne correspond pas à l’original : il sera renvoyé.', ['bytesReceived' => 0]);
        }
        rename($part, $this->services->storage()->absolute(Storage::transferFile($org, $id, $fileId)));
        $this->services->transfers()->setReceived($fileId, $received, null, (int) hexdec(hash_final($crc)));

        return Response::json(['bytesReceived' => $received, 'complete' => true]);
    }

    /** Every file is here: online for 30 days, and the link can be shown. */
    public function complete(int $id): Response
    {
        $transfer = $this->find($id);
        if ($transfer['state'] === 'active') {
            return Response::json($this->present($transfer));
        }
        if ($transfer['state'] !== 'uploading') {
            throw new HttpException(409, 'Ce transfert a expiré.');
        }
        foreach ($this->services->transfers()->files($id) as $file) {
            if ($file['crc32'] === null || (int) $file['bytes_received'] !== (int) $file['size_bytes']) {
                throw new HttpException(409, 'L’envoi n’est pas terminé : ' . $file['path'] . '.');
            }
        }
        $this->services->transfers()->activate($id, gmdate('Y-m-d H:i:s'));

        return Response::json($this->present($this->find($id)));
    }

    /** "Repartir sur 30 jours", as often as needed, until the deadline. */
    public function extend(int $id): Response
    {
        $transfer = $this->find($id);
        if ($transfer['state'] !== 'active' || (string) $transfer['expires_at'] <= gmdate('Y-m-d H:i:s')) {
            throw new HttpException(409, 'Ce transfert a expiré : il ne se prolonge plus.');
        }
        $this->services->transfers()->extend($id, gmdate('Y-m-d H:i:s'));

        return Response::json($this->present($this->find($id)));
    }

    public function regenerate(int $id): Response
    {
        $this->find($id);
        $link = $this->services->links()->forTarget('transfer', $id) ?? throw HttpException::notFound();
        $this->services->links()->regenerate((int) $link['id']);

        return Response::json($this->present($this->find($id)));
    }

    /**
     * "Supprimer maintenant": files erased, a trace kept for 90 days. An
     * upload never finished, or a trace, is removed altogether.
     */
    public function delete(int $id): Response
    {
        $transfer = $this->find($id);
        $eraser = new TransferEraser($this->services->db(), $this->services->storage());
        if ($transfer['state'] === 'active') {
            $eraser->erase($transfer, 'deleted', gmdate('Y-m-d H:i:s'));

            return Response::json($this->present($this->find($id)));
        }
        $eraser->remove($transfer);

        return Response::json(['deleted' => true]);
    }

    /**
     * @param list<array{path: string}> $files
     */
    private static function defaultTitle(array $files): string
    {
        $first = $files[0]['path'];
        $top = explode('/', $first)[0];
        // A folder sent whole is named after it.
        $sameFolder = str_contains($first, '/') && array_filter($files, static fn (array $f) => !str_starts_with($f['path'], $top . '/')) === [];
        if ($sameFolder) {
            return mb_substr($top, 0, 200);
        }
        $name = mb_substr(basename($first), 0, 150);
        $others = count($files) - 1;

        return $others === 0 ? $name : $name . ' et ' . $others . ($others === 1 ? ' autre' : ' autres');
    }

    /** The running CRC-32, or (lost) computed again from the bytes on disk. */
    private static function crcContext(?string $state, string $part, int $received): \HashContext
    {
        $crc = $state === null ? false : @unserialize($state, ['allowed_classes' => [\HashContext::class]]);
        if ($crc instanceof \HashContext) {
            return $crc;
        }
        $crc = hash_init('crc32b');
        if ($received > 0) {
            $handle = fopen($part, 'rb') ?: throw new \RuntimeException('Cannot read transfer part.');
            $left = $received;
            while ($left > 0 && !feof($handle)) {
                $bytes = (string) fread($handle, min($left, 8 * 1024 * 1024));
                hash_update($crc, $bytes);
                $left -= strlen($bytes);
            }
            fclose($handle);
        }

        return $crc;
    }

    /**
     * @return array<string, mixed>
     */
    private function find(int $id): array
    {
        return $this->services->transfers()->find($id) ?? throw HttpException::notFound();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function summary(array $row): array
    {
        $paths = $row['file_paths'] === null ? [] : explode("\n", (string) $row['file_paths']);
        $active = $row['state'] === 'active';

        return [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'state' => self::state($row, $row['link_active'] === null ? null : (int) $row['link_active'] === 1),
            'author' => ['id' => $row['author_id'] === null ? null : (int) $row['author_id'], 'name' => $row['author_name']],
            'fileCount' => (int) $row['file_count'],
            'size' => (int) $row['total_bytes'],
            'bytesReceived' => (int) $row['bytes_received'],
            'downloads' => (int) $row['downloads'],
            'fileNames' => array_slice($paths, 0, Transfers::MAX_FILES),
            'createdAt' => Dates::toIso((string) $row['created_at']),
            'sentAt' => $row['sent_at'] === null ? null : Dates::toIso((string) $row['sent_at']),
            'expiresAt' => $row['expires_at'] === null ? null : Dates::toIso((string) $row['expires_at']),
            'path' => $active && $row['link_key'] !== null ? '/' . $row['link_key'] : null,
            'hasPassword' => $row['link_password'] !== null,
        ];
    }

    /**
     * @param array<string, mixed> $transfer
     * @return array<string, mixed>
     */
    private function present(array $transfer): array
    {
        $id = (int) $transfer['id'];
        $link = $this->services->links()->forTarget('transfer', $id);
        $online = in_array($transfer['state'], ['uploading', 'active'], true);
        $files = array_map(static fn (array $f) => [
            'id' => (int) $f['id'],
            'path' => $f['path'],
            'size' => (int) $f['size_bytes'],
            'fingerprint' => $f['fingerprint'],
            'bytesReceived' => (int) $f['bytes_received'],
            'complete' => $f['crc32'] !== null,
            'downloads' => (int) $f['downloads'],
            'lastDownloadAt' => $f['last_download_at'] === null ? null : Dates::toIso((string) $f['last_download_at']),
        ], $online ? $this->services->transfers()->files($id) : []);
        $traceUntil = $transfer['erased_at'] === null ? null
            : gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($transfer['erased_at'] . ' UTC') + Transfers::TRACE_DAYS * 86400);

        return [
            'id' => $id,
            'title' => $transfer['title'],
            'message' => $transfer['message'],
            'state' => self::state($transfer, $link === null ? null : (int) $link['is_active'] === 1),
            'author' => ['id' => $transfer['author_id'] === null ? null : (int) $transfer['author_id'], 'name' => $transfer['author_name']],
            'fileCount' => (int) $transfer['file_count'],
            'size' => (int) $transfer['total_bytes'],
            'downloads' => (int) $transfer['downloads'],
            'firstDownloadAt' => $transfer['first_download_at'] === null ? null : Dates::toIso((string) $transfer['first_download_at']),
            'lastDownloadAt' => $transfer['last_download_at'] === null ? null : Dates::toIso((string) $transfer['last_download_at']),
            'createdAt' => Dates::toIso((string) $transfer['created_at']),
            'sentAt' => $transfer['sent_at'] === null ? null : Dates::toIso((string) $transfer['sent_at']),
            'expiresAt' => $transfer['expires_at'] === null ? null : Dates::toIso((string) $transfer['expires_at']),
            'extendedAt' => $transfer['extended_at'] === null ? null : Dates::toIso((string) $transfer['extended_at']),
            'erasedAt' => $transfer['erased_at'] === null ? null : Dates::toIso((string) $transfer['erased_at']),
            'traceUntil' => $traceUntil,
            'files' => $files,
            // The link is shown once the upload is over, and while the files are online (§5.18).
            'link' => $link === null || $transfer['state'] !== 'active' ? null : $this->services->presenter()->link($link, null),
        ];
    }

    /**
     * "uploading", "active", "disabled", "expired" or "deleted".
     *
     * @param array<string, mixed> $transfer
     */
    private static function state(array $transfer, ?bool $linkActive): string
    {
        return $transfer['state'] === 'active' && $linkActive === false ? 'disabled' : (string) $transfer['state'];
    }
}
