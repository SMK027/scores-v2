<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** La vue v_user_win_rate est recréée par la migration-pont. */
    protected bool $dropViews = true;

    /**
     * Garde-fou : RefreshDatabase vide la base. On refuse de le faire ailleurs que sur scores_test.
     * (Vérifié avant l'initialisation des traits, donc avant toute réinitialisation.)
     */
    protected function setUpTraits()
    {
        $database = DB::connection()->getDatabaseName();
        if ($database !== 'scores_test') {
            throw new \RuntimeException("Tests interrompus : base « {$database} » au lieu de scores_test (voir phpunit.xml).");
        }

        $traits = parent::setUpTraits();
        // Les tests existants utilisent des comptes admin sans double authentification :
        // l'obligation n'est vérifiée que par TwoFactorTest, qui la réactive.
        config(['scores.two_factor.required' => false]);

        return $traits;
    }

    /**
     * Crée un utilisateur actif (email vérifié) et le retourne.
     */
    protected function createUser(array $overrides = [], string $password = 'Secret!Passw0rd'): User
    {
        static $n = 0;
        $n++;
        $email = $overrides['email'] ?? "user{$n}_".uniqid().'@example.com';

        $id = (new User())->insertRow(array_merge([
            'username' => 'user'.$n.'_'.substr(uniqid(), -6),
            'email' => $email,
            'email_normalized' => User::normalizeEmail($email),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'global_role' => 'user',
            'email_verification_required' => 0,
        ], $overrides));

        return User::findOrFail($id);
    }
}
