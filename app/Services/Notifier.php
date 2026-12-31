<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Canaux push et email des notifications (le canal « dans l'appli » est la table notifications,
 * voir Notification::createForUser). Les envois sont mis en file pendant la requête puis partent
 * après la réponse : une seule requête Expo groupée, et une page jamais ralentie par le SMTP.
 */
class Notifier
{
    /** @var list<array<string, mixed>> */
    private static array $push = [];

    /** @var list<array{user_id: int, title: string, message: string, url: ?string}> */
    private static array $mail = [];

    public static function register(): void
    {
        self::$push = [];
        self::$mail = [];
        app()->terminating(static fn () => self::flush());
    }

    /**
     * @param array{in_app: bool, push: bool, email: bool} $channels
     * @param array<string, mixed>                          $data     données jointes au push (navigation dans l'appli)
     */
    public static function queue(int $userId, string $type, string $title, string $message, ?string $url, array $channels, array $data = []): void
    {
        if ($channels['push']) {
            array_push(self::$push, ...ExpoPushNotifier::messagesFor($userId, self::plain($title), $message, $data + ['type' => $type, 'url' => $url]));
        }
        if ($channels['email']) {
            self::$mail[] = ['user_id' => $userId, 'title' => $title, 'message' => $message, 'url' => $url];
        }
    }

    /** @return array{push: list<array<string, mixed>>, mail: list<array<string, mixed>>} */
    public static function pending(): array
    {
        return ['push' => self::$push, 'mail' => self::$mail];
    }

    public static function flush(): void
    {
        [$push, $mail] = [self::$push, self::$mail];
        self::$push = [];
        self::$mail = [];

        if ($push !== []) {
            (new ExpoPushNotifier())->send($push);
        }
        foreach ($mail as $item) {
            self::sendMail($item);
        }
    }

    /** @param array{user_id: int, title: string, message: string, url: ?string} $item */
    private static function sendMail(array $item): void
    {
        $user = DB::table('users')->where('id', $item['user_id'])
            ->where('account_status', 'active')->where('is_bot', 0)->where('is_anonymized', 0)
            ->first(['email', 'username', 'email_verified_at', 'email_verification_required']);
        // Adresse non vérifiée alors que la vérification est exigée : rien n'est envoyé.
        if ($user === null || empty($user->email) || ((int) $user->email_verification_required === 1 && $user->email_verified_at === null)) {
            return;
        }
        $base = rtrim((string) config('app.url'), '/');
        try {
            (new Mailer())->send((string) $user->email, 'Scores — ' . self::plain($item['title']), view('emails.notification', [
                'username' => (string) $user->username,
                'title'    => self::plain($item['title']),
                'body'     => $item['message'],
                'link'     => $item['url'] !== null ? $base . $item['url'] : null,
                'settings' => $base . '/profile/notifications',
            ])->render());
        } catch (\Throwable $e) {
            Log::warning('Notification email non envoyée au compte #' . $item['user_id'] . ' : ' . $e->getMessage());
        }
    }

    /** Titre sans pictogramme de tête (« 🏠 Invitation » → « Invitation »). */
    public static function plain(string $title): string
    {
        return trim((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $title)) ?: $title;
    }
}
