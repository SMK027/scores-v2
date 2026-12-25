<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PushDeviceToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Notifications push mobiles via l'API Expo Push.
 */
class ExpoPushNotifier
{
    private const ENDPOINT = 'https://exp.host/--/api/v2/push/send';

    private PushDeviceToken $pushDeviceTokenModel;

    public function __construct()
    {
        $this->pushDeviceTokenModel = new PushDeviceToken();
    }

    public function sendSpaceInvitation(int $recipientUserId, int $spaceId, int $invitationId, string $spaceName, string $inviterName): void
    {
        $tokens = $this->pushDeviceTokenModel->findTokensByUser($recipientUserId);
        if ($tokens === []) {
            return;
        }

        $messages = [];
        foreach ($tokens as $token) {
            if (! $this->pushDeviceTokenModel->isValidExpoPushToken($token)) {
                continue;
            }

            $messages[] = [
                'to' => $token,
                'title' => 'Nouvelle invitation',
                'body' => sprintf('%s vous invite à rejoindre l\'espace %s.', $inviterName, $spaceName),
                'sound' => 'default',
                'data' => [
                    'type' => 'space_invitation',
                    'space_id' => $spaceId,
                    'invitation_id' => $invitationId,
                ],
            ];
        }

        if ($messages === []) {
            return;
        }

        $request = Http::acceptJson()->asJson()->timeout(8);
        $accessToken = trim((string) config('scores.expo_access_token'));
        if ($accessToken !== '') {
            $request = $request->withToken($accessToken);
        }

        try {
            $request->post(self::ENDPOINT, $messages);
        } catch (\Throwable $e) {
            if (config('app.debug')) {
                Log::warning('Expo push notification failed for invitation #'.$invitationId.': '.$e->getMessage());
            }
        }
    }
}
