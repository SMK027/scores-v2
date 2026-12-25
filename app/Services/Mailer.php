<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Envoi d'emails HTML via le mailer Laravel (config/mail.php).
 */
class Mailer
{
    /**
     * Envoie un email HTML à un destinataire.
     *
     * @throws \RuntimeException si l'envoi échoue
     */
    public function send(string $to, string $subject, string $htmlBody): bool
    {
        return $this->dispatch($subject, $htmlBody, static fn (Message $m) => $m->to($to));
    }

    /**
     * Envoie un email à plusieurs destinataires en copie cachée (un seul envoi).
     *
     * @param  string[]  $bccEmails
     */
    public function sendBcc(array $bccEmails, string $subject, string $htmlBody): bool
    {
        $bccEmails = array_values(array_unique(array_filter($bccEmails)));
        if ($bccEmails === []) {
            return false;
        }

        return $this->dispatch($subject, $htmlBody, static fn (Message $m) => $m->bcc($bccEmails));
    }

    private function dispatch(string $subject, string $htmlBody, callable $recipients): bool
    {
        try {
            Mail::html($htmlBody, static function (Message $message) use ($subject, $recipients): void {
                $recipients($message);
                $message->subject($subject);
            });
        } catch (\Throwable $e) {
            if (config('app.debug')) {
                Log::error('Mailer error: '.$e->getMessage());
            }
            throw new \RuntimeException($e->getMessage(), 0, $e);
        }

        return true;
    }
}
