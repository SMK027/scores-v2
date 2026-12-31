<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PushDeviceToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Notifications push mobiles via l'API Expo Push (envoi groupé, 100 messages par requête).
 * Les jetons qu'Expo déclare désinscrits (application supprimée) sont oubliés.
 */
class ExpoPushNotifier
{
    private const ENDPOINT = 'https://exp.host/--/api/v2/push/send';

    private const BATCH = 100;

    /**
     * Messages pour tous les appareils valides d'un compte.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public static function messagesFor(int $userId, string $title, string $body, array $data = []): array
    {
        $model = new PushDeviceToken();
        $messages = [];
        foreach ($model->findTokensByUser($userId) as $token) {
            if ($model->isValidExpoPushToken($token)) {
                $messages[] = ['to' => $token, 'title' => $title, 'body' => $body, 'sound' => 'default', 'data' => $data];
            }
        }

        return $messages;
    }

    /** @param list<array<string, mixed>> $messages */
    public function send(array $messages): void
    {
        if ($messages === []) {
            return;
        }

        $request = Http::acceptJson()->asJson()->timeout(8);
        $accessToken = trim((string) config('scores.expo_access_token'));
        if ($accessToken !== '') {
            $request = $request->withToken($accessToken);
        }

        foreach (array_chunk($messages, self::BATCH) as $batch) {
            try {
                $tickets = $request->post(self::ENDPOINT, $batch)->json('data');
            } catch (\Throwable $e) {
                Log::warning('Expo push: envoi impossible (' . count($batch) . ' message(s)) : ' . $e->getMessage());
                continue;
            }
            foreach (is_array($tickets) ? $tickets : [] as $i => $ticket) {
                if (($ticket['status'] ?? null) === 'error' && ($ticket['details']['error'] ?? null) === 'DeviceNotRegistered' && isset($batch[$i]['to'])) {
                    DB::table('push_device_tokens')->where('expo_push_token', $batch[$i]['to'])->delete();
                }
            }
        }
    }
}
