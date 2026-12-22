<?php

declare(strict_types=1);

namespace Belprise\Controller\Admin;

use Belprise\Http\HttpException;
use Belprise\Http\Request;
use Belprise\Http\Response;
use Belprise\Services;
use Belprise\Storage;
use Belprise\Support\Input;
use Belprise\Transfer\DownloadPage;

/**
 * "Page de téléchargement" (§5.18, administrator only): one customization
 * for all the transfers of the organization. Logo, colours, a background
 * (colour, image or video), a welcome text and up to 8 links.
 *
 * Background video: sent in chunks like the masters. Encoding in the
 * browser: the file sent is already the version shown (H.264, no sound) and
 * its still image follows. Encoding on the server: the file sent is the
 * source, prepared by the scheduled task (TransferVideoEncoder).
 */
final class DownloadPageController
{
    public const IMAGE_MAX = 10 * 1024 * 1024;
    public const VIDEO_MAX = 500 * 1024 * 1024;
    /** The name in the fingerprint of the background video (same in the browser). */
    public const VIDEO_NAME = 'background';
    private const CHUNK_SIZE = UploadsController::CHUNK_SIZE;
    private const DISK_MARGIN = 512 * 1024 * 1024;

    public function __construct(private readonly Services $services)
    {
    }

    public function show(): Response
    {
        return Response::json($this->present());
    }

    /** Colours, background type, welcome text and links (all optional). */
    public function update(Request $request): Response
    {
        $body = $request->json();
        $input = new Input($body);
        $fields = [];
        foreach (['bgColor' => 'bg_color', 'textColor' => 'text_color', 'accentColor' => 'accent_color'] as $key => $column) {
            if ($input->has($key)) {
                $fields[$column] = $input->color($key, 'Couleur');
            }
        }
        if ($input->has('background')) {
            $background = $body['background'];
            if (!in_array($background, ['color', 'image', 'video'], true)) {
                throw new HttpException(422, 'Fond invalide.', ['field' => 'background']);
            }
            $fields['background'] = $background;
        }
        if ($input->has('welcomeText')) {
            $fields['welcome_text'] = trim($input->text('welcomeText', 'Texte d’accueil', DownloadPage::WELCOME_LENGTH));
        }
        $page = $this->page();
        $org = $this->org();
        $page->update($org, $fields);
        if ($input->has('links')) {
            $page->setLinks($org, self::links($body['links']));
        }

        return Response::json($this->present());
    }

    public function uploadLogo(Request $request): Response
    {
        $upload = $request->files['logo'] ?? throw new HttpException(422, 'Choisissez un fichier.', ['field' => 'logo']);
        $path = $this->services->logos()->store('t' . $this->org(), $upload);
        $this->replace('logo', $path);

        return Response::json($this->present());
    }

    public function deleteLogo(): Response
    {
        $this->replace('logo', null);

        return Response::json($this->present());
    }

    /** Background image: JPEG or WebP, 10 MB at most, checked by its content. */
    public function uploadImage(Request $request): Response
    {
        $path = $this->storeImage($request->files['image'] ?? null, 'image', 'image');
        $this->replace('background_image', $path);
        $this->page()->update($this->org(), ['background' => 'image']);

        return Response::json($this->present());
    }

    public function deleteImage(): Response
    {
        $settings = $this->page()->settings($this->org());
        $this->replace('background_image', null);
        if ($settings['background'] === 'image') {
            $this->page()->update($this->org(), ['background' => 'color']);
        }

        return Response::json($this->present());
    }

    /** Still image of the video (first frame, or chosen): telephones and reduced motion. */
    public function uploadStill(Request $request): Response
    {
        $path = $this->storeImage($request->files['still'] ?? null, 'still', 'still');
        $this->replace('background_still', $path);

        return Response::json($this->present());
    }

    /** Starts (or resumes) sending the background video. Body: size, fingerprint. */
    public function startVideo(Request $request): Response
    {
        $input = new Input($request->json());
        $size = $input->intRange('size', 'Taille', 1, PHP_INT_MAX);
        if ($size > self::VIDEO_MAX) {
            throw new HttpException(422, 'La vidéo de fond ne doit pas dépasser 500 Mo.', ['field' => 'video']);
        }
        $fingerprint = $input->string('fingerprint', 'Empreinte', 64);
        if (preg_match('/^[0-9a-f]{64}$/D', $fingerprint) !== 1) {
            throw new HttpException(422, 'Empreinte invalide.', ['field' => 'fingerprint']);
        }
        $org = $this->org();
        $settings = $this->page()->settings($org);
        $part = $this->part();
        $same = $settings['video_state'] === 'uploading' && $settings['video_fingerprint'] === $fingerprint && is_file($part);
        if (!$same) {
            $this->services->quota()->ensureRoom($org, $size);
            $free = $this->services->storage()->freeSpace();
            if ($free !== null && $free < $size + self::DISK_MARGIN) {
                throw new HttpException(507, 'Espace disque insuffisant sur le serveur.');
            }
            $this->ensureDir();
            file_put_contents($part, '');
            $this->page()->update($org, [
                'video_state' => 'uploading', 'video_size' => $size, 'video_received' => 0, 'video_fingerprint' => $fingerprint,
                // In the browser, the file sent is the version shown; on the server, its source.
                'video_encoded' => $this->services->encodingMode() === 'server' ? 0 : 1,
                'video_attempts' => 0, 'video_error' => null,
            ]);
        }

        return Response::json($this->present());
    }

    public function videoChunk(Request $request): Response
    {
        $settings = $this->page()->settings($this->org());
        if ($settings['video_state'] !== 'uploading') {
            throw new HttpException(409, 'Aucun envoi de vidéo en cours.', ['bytesReceived' => 0]);
        }
        $received = (int) $settings['video_received'];
        $size = (int) $settings['video_size'];
        $offset = $request->queryString('offset');
        if ($offset === null || !ctype_digit($offset)) {
            throw new HttpException(400, 'Position du morceau manquante.');
        }
        $offset = (int) $offset;
        $body = $request->body(self::CHUNK_SIZE);
        $length = strlen($body);
        if ($offset > $received) {
            throw new HttpException(409, 'Morceau hors séquence.', ['bytesReceived' => $received]);
        }
        if ($length === 0 || $offset + $length > $size) {
            throw new HttpException(400, 'Taille de morceau invalide.', ['bytesReceived' => $received]);
        }
        if (!hash_equals(hash('sha256', $body), strtolower((string) $request->header('X-Chunk-Sha256')))) {
            throw new HttpException(422, 'Morceau corrompu pendant l’envoi : il sera renvoyé.', ['bytesReceived' => $received]);
        }
        $handle = fopen($this->part(), 'c+b');
        if ($handle === false || fseek($handle, $offset) !== 0 || fwrite($handle, $body) !== $length) {
            throw new \RuntimeException('Cannot write the background video.');
        }
        fclose($handle);
        $received = max($received, $offset + $length);
        $this->page()->update($this->org(), ['video_received' => $received]);

        return Response::json(['bytesReceived' => $received]);
    }

    public function completeVideo(): Response
    {
        $org = $this->org();
        $settings = $this->page()->settings($org);
        $part = $this->part();
        clearstatcache(true, $part);
        if ($settings['video_state'] !== 'uploading' || (int) $settings['video_received'] !== (int) $settings['video_size']
            || !is_file($part) || filesize($part) !== (int) $settings['video_size']) {
            throw new HttpException(409, 'L’envoi de la vidéo n’est pas terminé.', ['bytesReceived' => (int) $settings['video_received']]);
        }
        if (!hash_equals((string) $settings['video_fingerprint'], UploadsController::fingerprint($part, self::VIDEO_NAME))) {
            $this->page()->update($org, ['video_state' => null, 'video_received' => 0]);
            @unlink($part);
            throw new HttpException(422, 'Le fichier reçu ne correspond pas à l’original. Renvoyez-le.');
        }
        $head = (string) file_get_contents($part, false, null, 0, 12);
        if (substr($head, 4, 4) !== 'ftyp') {
            $this->page()->update($org, ['video_state' => null, 'video_received' => 0]);
            @unlink($part);
            throw new HttpException(422, 'Formats acceptés : MP4 ou MOV en H.264.', ['field' => 'video']);
        }
        if ((int) $settings['video_encoded'] === 1) {
            // Already prepared by the browser: it becomes the background at once.
            $path = Storage::transferPageDir($org) . '/video-' . bin2hex(random_bytes(6)) . '.mp4';
            rename($part, $this->services->storage()->absolute($path));
            $this->replace('background_video', $path);
            $this->page()->update($org, ['video_state' => null, 'background' => 'video']);
        } else {
            // The scheduled task prepares it; the previous background stays until then.
            rename($part, $this->source());
            $this->page()->update($org, ['video_state' => 'queued', 'video_attempts' => 0, 'video_error' => null]);
        }

        return Response::json($this->present());
    }

    public function deleteVideo(): Response
    {
        $org = $this->org();
        $settings = $this->page()->settings($org);
        $this->replace('background_video', null);
        $this->replace('background_still', null);
        @unlink($this->part());
        @unlink($this->source());
        $this->page()->update($org, ['video_state' => null, 'video_received' => 0, 'video_error' => null]
            + ($settings['background'] === 'video' ? ['background' => 'color'] : []));

        return Response::json($this->present());
    }

    /**
     * @return list<array{type: string, url: string, label: string}>
     */
    public static function links(mixed $links): array
    {
        if (!is_array($links) || !array_is_list($links) || count($links) > DownloadPage::MAX_LINKS) {
            throw new HttpException(422, 'Huit liens au plus.', ['field' => 'links']);
        }
        $out = [];
        foreach ($links as $link) {
            $input = new Input(is_array($link) ? $link : []);
            $type = is_array($link) ? ($link['type'] ?? null) : null;
            if (!in_array($type, DownloadPage::LINK_TYPES, true)) {
                throw new HttpException(422, 'Type de lien invalide.', ['field' => 'links']);
            }
            $url = $input->string('url', 'Adresse', 500);
            $parts = parse_url($url);
            if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                || preg_match('/[\s<>"]/', $url) === 1) {
                throw new HttpException(422, 'Chaque lien doit être une adresse en https://.', ['field' => 'links']);
            }
            $label = $input->has('label') ? trim($input->text('label', 'Libellé', 40)) : '';
            if ($type === 'other' && $label === '') {
                throw new HttpException(422, 'Donnez un libellé au lien « Autre ».', ['field' => 'links']);
            }
            $out[] = ['type' => $type, 'url' => $url, 'label' => str_replace("\n", ' ', $label)];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function present(): array
    {
        $org = $this->org();
        $page = $this->page();
        $settings = $page->settings($org);
        $signer = $this->services->signer();
        $sign = static fn ($path) => $path === null ? null : $signer->url((string) $path);

        return [
            'bgColor' => $settings['bg_color'],
            'textColor' => $settings['text_color'],
            'accentColor' => $settings['accent_color'],
            'background' => $settings['background'],
            'logoUrl' => $sign($settings['logo']),
            'imageUrl' => $sign($settings['background_image']),
            'videoUrl' => $sign($settings['background_video']),
            'stillUrl' => $sign($settings['background_still']),
            'video' => [
                // null, "uploading", "queued", "running" or "failed"
                'state' => $settings['video_state'],
                'size' => $settings['video_size'] === null ? null : (int) $settings['video_size'],
                'bytesReceived' => (int) $settings['video_received'],
                'error' => $settings['video_error'],
            ],
            'welcomeText' => $settings['welcome_text'],
            'links' => $page->links($org),
            // What the recipient sees (with the organization's logo when the page has none).
            'preview' => $page->present($org, $signer),
            'encoding' => $this->services->encodingMode(),
        ];
    }

    /** Puts a new file in a column and deletes the one it replaces. */
    private function replace(string $column, ?string $path): void
    {
        $org = $this->org();
        $previous = $this->page()->settings($org)[$column] ?? null;
        $this->page()->update($org, [$column => $path]);
        if (is_string($previous) && $previous !== $path) {
            $this->services->storage()->deleteFile($previous);
        }
    }

    /**
     * @param array{name: string, tmp_name: string, size: int, error: int}|null $upload
     */
    private function storeImage(?array $upload, string $field, string $kind): string
    {
        if ($upload === null) {
            throw new HttpException(422, 'Choisissez un fichier.', ['field' => $field]);
        }
        if ($upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE || $upload['size'] > self::IMAGE_MAX) {
            throw new HttpException(422, 'L’image ne doit pas dépasser 10 Mo.', ['field' => $field]);
        }
        if ($upload['error'] !== UPLOAD_ERR_OK || !is_file($upload['tmp_name']) || filesize($upload['tmp_name']) > self::IMAGE_MAX) {
            throw new HttpException(422, 'Le fichier n’a pas pu être reçu. Réessayez.', ['field' => $field]);
        }
        $content = (string) file_get_contents($upload['tmp_name']);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
        $extension = ['image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
        $info = $extension === null ? false : @getimagesizefromstring($content);
        if ($extension === null || $info === false || $info[0] < 1 || $info[1] < 1) {
            throw new HttpException(422, 'Formats acceptés : JPEG ou WebP.', ['field' => $field]);
        }
        $this->ensureDir();
        $path = Storage::transferPageDir($this->org()) . '/' . $kind . '-' . bin2hex(random_bytes(6)) . '.' . $extension;
        if (file_put_contents($this->services->storage()->absolute($path), $content) === false) {
            throw new \RuntimeException('Cannot write the background image.');
        }

        return $path;
    }

    private function ensureDir(): void
    {
        $dir = $this->services->storage()->absolute(Storage::transferPageDir($this->org()));
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }
    }

    private function part(): string
    {
        return $this->services->storage()->absolute(Storage::transferPageDir($this->org()) . '/source.part');
    }

    private function source(): string
    {
        return $this->services->storage()->absolute(Storage::transferPageDir($this->org()) . '/source.mov');
    }

    private function page(): DownloadPage
    {
        return new DownloadPage($this->services->db());
    }

    private function org(): int
    {
        return (int) $this->services->organizationId();
    }
}
