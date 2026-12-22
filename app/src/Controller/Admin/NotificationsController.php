<?php

declare(strict_types=1);

namespace Belprise\Controller\Admin;

use Belprise\Http\HttpException;
use Belprise\Http\Response;
use Belprise\Http\Request;
use Belprise\Repository\NotificationSettings;
use Belprise\Repository\RevisionNotices;
use Belprise\Services;

/**
 * "Mon compte → E-mails" (§5.14): what each user receives about their own
 * transfers, and (3.2) the rhythm of the notices of the clients' revisions,
 * null for a viewer, who never receives them.
 */
final class NotificationsController
{
    public function __construct(private readonly Services $services)
    {
    }

    public function show(): Response
    {
        $user = $this->user();

        return Response::json($this->settings()->forUser((int) $user['id'])
            + ['revisions' => (new RevisionNotices($this->services->db()))->rhythm((int) $user['id'], (string) $user['role'])]);
    }

    /** Body: some of the types, each true or false; "revisions": grouped, daily or off. */
    public function update(Request $request): Response
    {
        $user = $this->user();
        $body = $request->json();
        if (array_key_exists('revisions', $body)) {
            $rhythm = $body['revisions'];
            if (!in_array($user['role'], RevisionNotices::ROLES, true) || !is_string($rhythm) || !in_array($rhythm, RevisionNotices::RHYTHMS, true)) {
                throw new HttpException(422, 'Réglage d’e-mail invalide.', ['field' => 'revisions']);
            }
            (new RevisionNotices($this->services->db()))->setRhythm((int) $user['id'], $rhythm);
            unset($body['revisions']);
        }
        $choices = [];
        foreach ($body as $type => $enabled) {
            if (!array_key_exists((string) $type, NotificationSettings::DEFAULTS) || !is_bool($enabled)) {
                throw new HttpException(422, 'Réglage d’e-mail invalide.', ['field' => (string) $type]);
            }
            $choices[(string) $type] = $enabled;
        }
        $this->settings()->set((int) $user['id'], $choices);

        return $this->show();
    }

    private function settings(): NotificationSettings
    {
        return new NotificationSettings($this->services->db());
    }

    /** @return array<string, mixed> */
    private function user(): array
    {
        return $this->services->user() ?? throw new HttpException(401, 'Votre session a expiré. Reconnectez-vous.');
    }
}
