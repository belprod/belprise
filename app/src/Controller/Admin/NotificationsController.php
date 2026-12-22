<?php

declare(strict_types=1);

namespace Belprise\Controller\Admin;

use Belprise\Http\HttpException;
use Belprise\Http\Response;
use Belprise\Http\Request;
use Belprise\Repository\NotificationSettings;
use Belprise\Services;

/** "Mon compte → E-mails" (§5.14): what each user receives about their own transfers. */
final class NotificationsController
{
    public function __construct(private readonly Services $services)
    {
    }

    public function show(): Response
    {
        return Response::json($this->settings()->forUser($this->userId()));
    }

    /** Body: some of the types, each true or false. */
    public function update(Request $request): Response
    {
        $choices = [];
        foreach ($request->json() as $type => $enabled) {
            if (!array_key_exists((string) $type, NotificationSettings::DEFAULTS) || !is_bool($enabled)) {
                throw new HttpException(422, 'Réglage d’e-mail invalide.', ['field' => (string) $type]);
            }
            $choices[(string) $type] = $enabled;
        }
        $this->settings()->set($this->userId(), $choices);

        return $this->show();
    }

    private function settings(): NotificationSettings
    {
        return new NotificationSettings($this->services->db());
    }

    private function userId(): int
    {
        return (int) ($this->services->user()['id'] ?? throw new HttpException(401, 'Votre session a expiré. Reconnectez-vous.'));
    }
}
