<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Mailer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Pour chaque compte en pending_deletion arrivé à échéance (J+15) : suspension définitive,
 * anonymisation, déliaison des joueurs et notification sur l'email de contact.
 */
#[Signature('scores:process-account-deletions')]
#[Description('Finalise les suppressions de compte arrivées à échéance')]
class ProcessAccountDeletions extends Command
{
    public function handle(Mailer $mailer): int
    {
        $userModel = new User();
        $dueUsers = $userModel->findDueDeletionRequests(200);

        if ($dueUsers === []) {
            $this->line($this->stamp().' Aucun compte à anonymiser.');

            return self::SUCCESS;
        }

        foreach ($dueUsers as $user) {
            $userId = (int) $user['id'];
            $contactEmail = (string) ($user['deletion_contact_email'] ?? '');

            try {
                if (! $userModel->finalizeDeletion($userId)) {
                    $this->line($this->stamp()." Skip user #{$userId} (statut non éligible).");

                    continue;
                }

                ActivityLog::logAuth('account.deletion.finalized', $userId, ['executed_at' => date('Y-m-d H:i:s')]);

                if ($contactEmail !== '') {
                    $mailer->send($contactEmail, 'Scores — Suppression de compte finalisée', '<p>Bonjour,</p>'
                        .'<p>Votre demande de suppression de compte a été traitée définitivement.</p>'
                        .'<p>Vos données personnelles ont été anonymisées conformément au droit à l\'oubli. '
                        .'Votre compte n\'est plus visible dans les espaces ni dans le leaderboard.</p>'
                        .'<p>L\'équipe Scores</p>');
                }

                $this->line($this->stamp()." ✓ Compte #{$userId} anonymisé.");
            } catch (\Throwable $e) {
                $this->error($this->stamp()." ERREUR user #{$userId}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }

    private function stamp(): string
    {
        return '['.date('Y-m-d H:i:s').']';
    }
}
