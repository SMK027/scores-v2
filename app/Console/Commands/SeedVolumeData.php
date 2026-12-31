<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Injecte un volume important de données réalistes dans la base de développement
 * pour observer le comportement du site sur le long terme (plusieurs années d'usage).
 *
 * Les tables de configuration (password_policy, fail2ban_config, leaderboard_config,
 * migrations…) ne sont pas remplies : des valeurs fictives y casseraient l'application.
 * activity_logs_archive est alimentée par la procédure d'archivage réelle.
 *
 * Garde-fous : refuse de s'exécuter hors environnement local ou sur une base de test.
 */
#[Signature('scores:seed-volume
    {--scale=1 : Multiplicateur de volume (0.05 pour un essai rapide)}
    {--seed=20261226 : Graine aléatoire, pour un jeu de données reproductible}
    {--force : Ne pas demander de confirmation}')]
#[Description("Injecte un volume important de données (plusieurs années d'usage) dans la base de développement")]
class SeedVolumeData extends Command
{
    private const YEARS = 5;

    private const FIRST_NAMES = ['Alice', 'Bruno', 'Chloé', 'David', 'Émilie', 'François', 'Gaëlle', 'Hugo', 'Inès', 'Julien', 'Karim', 'Léa', 'Mathis', 'Nina', 'Oscar', 'Pauline', 'Quentin', 'Rose', 'Samuel', 'Théo', 'Ugo', 'Valérie', 'William', 'Xavier', 'Yasmine', 'Zoé', 'Adèle', 'Bastien', 'Camille', 'Dorian', 'Élodie', 'Fanny', 'Gabriel', 'Hélène', 'Ilan', 'Jade', 'Lucas', 'Manon', 'Noé', 'Océane'];

    private const LAST_NAMES = ['Martin', 'Bernard', 'Dubois', 'Thomas', 'Robert', 'Richard', 'Petit', 'Durand', 'Leroy', 'Moreau', 'Simon', 'Laurent', 'Lefèvre', 'Michel', 'García', 'David', 'Bertrand', 'Roux', 'Vincent', 'Fournier', 'Morel', 'Girard', 'André', 'Lefebvre', 'Mercier', 'Dupont', 'Lambert', 'Bonnet', 'François', 'Martinez'];

    private const SPACE_WORDS = ['Club', 'Cercle', 'Amicale', 'Ligue', 'Association', 'Soirées', 'Famille', 'Bureau', 'Coloc', 'Tournoi', 'Académie', 'Collectif'];

    private const SPACE_THEMES = ['de tarot', 'de belote', 'des joueurs du jeudi', 'de pétanque', 'de fléchettes', 'd\'échecs', 'de Scrabble', 'du quartier', 'des cousins', 'de billard', 'de poker', 'de Uno', 'de baby-foot', 'de bridge', 'de Mölkky'];

    private const GLOBAL_TYPES = [
        ['Tarot', 'highest_score', 3, 5], ['Belote', 'highest_score', 4, 4], ['Rami', 'lowest_score', 2, 6],
        ['Scrabble', 'highest_score', 2, 4], ['Échecs', 'win_loss', 2, 2], ['Pétanque', 'highest_score', 2, 6],
        ['Fléchettes 501', 'lowest_score', 2, 8], ['Mölkky', 'highest_score', 2, 8], ['Uno', 'lowest_score', 2, 10],
        ['Poker', 'ranking', 2, 9], ['Billard', 'win_loss', 2, 2], ['Yams', 'highest_score', 1, 6],
    ];

    private const COLORS = ['#4f46e5', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6', '#64748b', null];

    private const LOG_ACTIONS = [
        ['auth', 'login.success'], ['auth', 'login.success.api'], ['auth', 'login.failed'], ['auth', 'logout'],
        ['space', 'game.create'], ['space', 'game.complete'], ['space', 'round.create'], ['space', 'round.delete'],
        ['space', 'scores.save'], ['space', 'player.create'], ['space', 'player.update'], ['space', 'member.invite'],
        ['space', 'api.get.api.spaces.:id.games'], ['space', 'api.get.api.spaces.:id.stats'], ['space', 'api.get.api.leaderboard'],
        ['competition', 'competition.create'], ['competition', 'competition.activate'], ['competition', 'session.login'],
        ['competition', 'session.game_create'], ['competition', 'session.scores_saved'], ['competition', 'session.round_create'],
        ['admin', 'admin.user.restrict'], ['admin', 'admin.space.restrict'], ['admin', 'admin.ip_ban'],
    ];

    private float $scale;

    private int $now;

    private string $passwordHash;

    /** @var array<string, int> prochain identifiant par table */
    private array $nextId = [];

    /** @var array<string, list<array<string, mixed>>> tampons d'insertion */
    private array $buffers = [];

    /** @var array<string, int> lignes insérées par table */
    private array $counts = [];

    /** @var list<int> */
    private array $userIds = [];

    /** @var list<int> */
    private array $staffIds = [];

    /** @var list<array{id:int, members:list<int>, players:list<int>, types:list<array{id:int, win:string, min:int, max:int}>, admins:list<int>, big:bool, created:int, competitions?:list<array{id:int, players:list<int>, sessions:list<int>, start:int, end:int}>}> */
    private array $spaces = [];

    public function handle(): int
    {
        $database = (string) DB::connection()->getDatabaseName();
        if (! app()->environment('local') || str_contains($database, 'test')) {
            $this->error("Refusé : environnement « ".app()->environment()." », base « {$database} ». Réservé à la base de développement.");

            return self::FAILURE;
        }

        $this->scale = max(0.01, (float) $this->option('scale'));
        mt_srand((int) $this->option('seed'));
        $this->now = time();

        if (! $this->option('force') && ! $this->confirm("Injecter environ ".number_format((int) (5_000_000 * $this->scale), 0, ',', ' ')." lignes dans « {$database} » ?")) {
            return self::SUCCESS;
        }

        $started = microtime(true);
        $this->passwordHash = password_hash('Password123!', PASSWORD_BCRYPT, ['cost' => 10]);
        $refereePassword = password_hash('Arbitre123!', PASSWORD_BCRYPT, ['cost' => 10]);

        foreach (['users', 'spaces', 'space_members', 'players', 'game_types', 'games', 'game_players', 'rounds',
            'round_scores', 'round_pauses', 'competitions', 'competition_sessions', 'comments', 'contact_tickets',
            'contact_messages', 'lobbies', 'interactive_game_sessions', 'notifications', 'activity_logs'] as $table) {
            $this->nextId[$table] = (int) DB::table($table)->max('id') + 1;
        }

        DB::statement('SET SESSION foreign_key_checks = 0');
        DB::statement('SET SESSION unique_checks = 0');

        try {
            $this->step('Utilisateurs', fn () => $this->seedUsers());
            $this->step('Espaces, membres, joueurs, types de jeu', fn () => $this->seedSpaces());
            $this->step('Compétitions et sessions d\'arbitrage', fn () => $this->seedCompetitions($refereePassword));
            $this->step('Parties, manches et scores', fn () => $this->seedGames());
            $this->step('Commentaires, tickets de contact, cartes de membre', fn () => $this->seedSpaceExtras());
            $this->step('Salons et jeux interactifs', fn () => $this->seedLobbies());
            $this->step('Invitations', fn () => $this->seedInvitations());
            $this->step('Sécurité (jetons, tentatives, bannissements)', fn () => $this->seedSecurity());
            $this->step('Notifications', fn () => $this->seedNotifications());
            $this->step("Journal d'activité", fn () => $this->seedActivityLogs());
            $this->flushAll();
        } finally {
            DB::statement('SET SESSION foreign_key_checks = 1');
            DB::statement('SET SESSION unique_checks = 1');
        }

        $this->step('Archivage chiffré des anciens logs (procédure réelle)', fn () => $this->archiveLogs());
        $this->step('Agrégats de classement (player_day_stats)', fn () => \App\Services\PlayerStats::rebuildAll());

        ksort($this->counts);
        $this->table(['Table', 'Lignes ajoutées'], array_map(
            fn ($t, $n) => [$t, number_format($n, 0, ',', ' ')],
            array_keys($this->counts),
            $this->counts
        ));
        $this->info(sprintf('Total : %s lignes en %.1f s.', number_format(array_sum($this->counts), 0, ',', ' '), microtime(true) - $started));

        return self::SUCCESS;
    }

    // ----------------------------------------------------------------
    // Générateurs
    // ----------------------------------------------------------------

    private function seedUsers(): void
    {
        $total = $this->n(5000);
        for ($i = 0; $i < $total; $i++) {
            $id = $this->id('users');
            $first = $this->pick(self::FIRST_NAMES);
            $last = $this->pick(self::LAST_NAMES);
            $username = $this->ascii($first).'.'.$this->ascii($last).'.'.$id;
            $email = strtolower($username).'@exemple.test';
            $created = $this->pastTime(self::YEARS * 365);
            $role = $i < 4 ? 'admin' : ($i < 20 ? 'moderator' : 'user');
            $status = 'active';
            $deletionRequested = $deletionEffective = null;
            if (mt_rand(1, 400) === 1) {
                $status = 'pending_deletion';
                $deletionRequested = $this->date($this->now - mt_rand(1, 10) * 86400);
                $deletionEffective = $this->date($this->now + mt_rand(5, 25) * 86400);
            } elseif (mt_rand(1, 300) === 1) {
                $status = 'suspended';
            }
            $restricted = mt_rand(1, 250) === 1;

            $this->push('users', [
                'id' => $id,
                'username' => $username,
                'email' => $email,
                'email_normalized' => $email,
                'password_hash' => $this->passwordHash,
                'avatar' => null,
                'bio' => mt_rand(1, 4) === 1 ? "Joueur de {$this->pick(self::GLOBAL_TYPES)[0]} depuis ".date('Y', $created).'.' : null,
                'email_verified_at' => mt_rand(1, 10) > 1 ? $this->date($created + 600) : null,
                'email_verification_required' => 0,
                'show_win_rate_public' => mt_rand(0, 3) > 0 ? 1 : 0,
                'global_role' => $role,
                'is_bot' => 0,
                'account_status' => $status,
                'deletion_requested_at' => $deletionRequested,
                'deletion_effective_at' => $deletionEffective,
                'deletion_contact_email' => $deletionEffective ? $email : null,
                'is_anonymized' => 0,
                'restrictions' => $restricted ? '{"games_manage":true}' : null,
                'restriction_reason' => $restricted ? 'Comportement signalé par plusieurs membres.' : null,
                'restricted_by' => $restricted ? 1 : null,
                'restricted_at' => $restricted ? $this->date($this->now - mt_rand(1, 60) * 86400) : null,
                'created_at' => $this->date($created),
                'updated_at' => $this->date($created),
            ]);
            $this->userIds[] = $id;
            if ($role !== 'user') {
                $this->staffIds[] = $id;
            }
        }
    }

    private function seedSpaces(): void
    {
        $globalTypes = [];
        foreach (self::GLOBAL_TYPES as [$name, $win, $min, $max]) {
            $existing = DB::table('game_types')->where('is_global', 1)->where('name', $name)->first();
            $id = $existing ? (int) $existing->id : $this->id('game_types');
            if (! $existing) {
                $this->push('game_types', $this->gameTypeRow($id, null, 1, $name, $win, $min, $max, $this->now - self::YEARS * 365 * 86400));
            }
            $globalTypes[] = ['id' => $id, 'win' => $existing->win_condition ?? $win, 'min' => $min, 'max' => $max];
        }

        $total = $this->n(400);
        for ($s = 0; $s < $total; $s++) {
            $big = $s === 0;
            $id = $this->id('spaces');
            $created = $big ? $this->now - self::YEARS * 365 * 86400 : $this->pastTime(self::YEARS * 365);
            $owner = $big || $s % 16 === 1 ? 1 : $this->pick($this->userIds);
            $restricted = ! $big && mt_rand(1, 80) === 1;
            $scheduled = ! $big && ! $restricted && mt_rand(1, 150) === 1;

            $this->push('spaces', [
                'id' => $id,
                'name' => $big ? 'Espace volumineux' : $this->pick(self::SPACE_WORDS).' '.$this->pick(self::SPACE_THEMES).' '.$id,
                'description' => mt_rand(0, 2) > 0 ? 'Espace de démonstration généré pour les tests de volume.' : null,
                'color' => $this->pick(self::COLORS),
                'restrictions' => $restricted ? '{"games":true}' : null,
                'restriction_reason' => $restricted ? 'Signalements répétés.' : null,
                'restricted_by' => $restricted ? 1 : null,
                'restricted_at' => $restricted ? $this->date($this->now - 86400 * mt_rand(1, 30)) : null,
                'scheduled_deletion_at' => $scheduled ? $this->date($this->now + 86400 * mt_rand(3, 30)) : null,
                'deletion_reason' => $scheduled ? 'Espace inactif depuis plus d\'un an.' : null,
                'deletion_scheduled_by' => $scheduled ? 1 : null,
                'created_by' => $owner,
                'created_at' => $this->date($created),
                'updated_at' => $this->date($created),
            ]);

            // Membres
            $memberCount = $big ? 120 : mt_rand(3, 40);
            $members = array_values(array_unique(array_merge([$owner], $this->sample($this->userIds, $memberCount))));
            $admins = [$owner];
            foreach ($members as $k => $userId) {
                $role = $userId === $owner ? 'admin' : (mt_rand(1, 12) === 1 ? 'manager' : (mt_rand(1, 15) === 1 ? 'guest' : 'member'));
                if ($role === 'manager') {
                    $admins[] = $userId;
                }
                $this->push('space_members', [
                    'id' => $this->id('space_members'), 'space_id' => $id, 'user_id' => $userId, 'role' => $role,
                    'created_at' => $this->date($created + $k * 3600),
                ]);
            }

            // Joueurs (une partie liée à un compte membre)
            $playerCount = $big ? 400 : mt_rand(6, 45);
            $players = [];
            for ($p = 0; $p < $playerCount; $p++) {
                $playerId = $this->id('players');
                $linked = $members[$p] ?? null;
                $pc = $created + mt_rand(0, max(1, $this->now - $created));
                $this->push('players', [
                    'id' => $playerId, 'space_id' => $id,
                    'name' => $this->pick(self::FIRST_NAMES).' '.mb_substr($this->pick(self::LAST_NAMES), 0, 1).'. '.$playerId,
                    'user_id' => mt_rand(0, 2) > 0 ? $linked : null,
                    'created_at' => $this->date($pc), 'updated_at' => $this->date($pc),
                    'deleted_at' => mt_rand(1, 20) === 1 ? $this->date(min($this->now, $pc + 86400 * mt_rand(1, 300))) : null,
                ]);
                $players[] = $playerId;
            }

            // Types de jeu : quelques globaux joués + des types propres à l'espace
            $types = $this->sample($globalTypes, mt_rand(2, 5));
            for ($t = 0, $own = $big ? 8 : mt_rand(0, 4); $t < $own; $t++) {
                [$name, $win, $min, $max] = $this->pick(self::GLOBAL_TYPES);
                $typeId = $this->id('game_types');
                $this->push('game_types', $this->gameTypeRow($typeId, $id, 0, $name.' (variante '.($t + 1).')', $win, $min, $max, $created));
                $types[] = ['id' => $typeId, 'win' => $win, 'min' => $min, 'max' => $max];
            }

            $this->spaces[] = ['id' => $id, 'members' => $members, 'players' => $players, 'types' => $types, 'admins' => $admins, 'big' => $big, 'created' => $created];
        }
    }

    private function seedCompetitions(string $refereePassword): void
    {
        foreach ($this->spaces as $i => $space) {
            $count = $space['big'] ? 40 : (mt_rand(1, 3) === 1 ? mt_rand(1, 8) : 0);
            $this->spaces[$i]['competitions'] = [];
            for ($c = 0; $c < $count; $c++) {
                $id = $this->id('competitions');
                $start = $space['created'] + mt_rand(0, max(1, $this->now - $space['created']));
                $end = $start + 86400 * mt_rand(1, 14);
                $status = $end < $this->now ? 'closed' : ($start > $this->now ? 'planned' : $this->pick(['active', 'active', 'paused']));
                $this->push('competitions', [
                    'id' => $id, 'space_id' => $space['id'], 'name' => 'Tournoi '.$this->pick(self::GLOBAL_TYPES)[0].' #'.$id,
                    'description' => 'Compétition générée pour les tests de volume.', 'status' => $status,
                    'starts_at' => $this->date($start), 'ends_at' => $this->date($end), 'created_by' => $space['admins'][0],
                    'created_at' => $this->date($start - 86400 * 7), 'updated_at' => $this->date($start),
                ]);
                foreach ($this->sample($space['types'], mt_rand(1, min(3, count($space['types'])))) as $type) {
                    $this->push('competition_game_types', ['competition_id' => $id, 'game_type_id' => $type['id'], 'created_at' => $this->date($start)]);
                }
                $compPlayers = $this->sample($space['players'], mt_rand(min(4, count($space['players'])), min(30, count($space['players']))));
                foreach ($compPlayers as $playerId) {
                    $this->push('competition_players', ['competition_id' => $id, 'player_id' => $playerId, 'added_by' => $space['admins'][0], 'created_at' => $this->date($start)]);
                }
                $sessions = [];
                for ($n = 1, $max = mt_rand(1, 4); $n <= $max; $n++) {
                    $sessionId = $this->id('competition_sessions');
                    $referee = $this->pick($space['members']);
                    $this->push('competition_sessions', [
                        'id' => $sessionId, 'competition_id' => $id, 'session_number' => $n,
                        'referee_name' => 'Arbitre '.$n, 'referee_email' => null, 'referee_user_id' => mt_rand(0, 1) ? $referee : null,
                        'password' => $refereePassword, 'is_active' => $status === 'closed' ? 0 : 1, 'is_locked' => 0,
                        'pause_until' => null, 'closed_at' => $status === 'closed' ? $this->date($end) : null,
                        'created_at' => $this->date($start - 86400),
                    ]);
                    for ($a = 0, $am = mt_rand(0, 12); $a < $am; $a++) {
                        $this->push('session_login_attempts', [
                            'id' => $this->id('session_login_attempts'), 'session_id' => $sessionId, 'ip_address' => $this->ip(),
                            'attempted_at' => $this->date(min($this->now, $start + mt_rand(0, 86400 * 3))),
                        ]);
                    }
                    $sessions[] = $sessionId;
                }
                $this->spaces[$i]['competitions'][] = ['id' => $id, 'players' => $compPlayers, 'sessions' => $sessions, 'start' => $start, 'end' => $end];
            }
        }
    }

    private function seedGames(): void
    {
        foreach ($this->spaces as $space) {
            $space['competitions'] ??= [];
            $count = $space['big'] ? $this->n(25000) : $this->n(mt_rand(30, 650));
            $span = max(1, $this->now - $space['created']);
            for ($g = 0; $g < $count; $g++) {
                $type = $this->pick($space['types']);
                // Croissance : plus de parties récentes que d'anciennes.
                $start = $space['created'] + (int) ($span * sqrt(mt_rand() / mt_getrandmax()));
                $competition = null;
                $started = array_values(array_filter($space['competitions'], fn ($c) => $c['start'] < $this->now));
                if ($started !== [] && mt_rand(1, 8) === 1) {
                    $competition = $this->pick($started);
                    $start = mt_rand($competition['start'], max($competition['start'], min($this->now, $competition['end'])));
                }
                $pool = $competition['players'] ?? $space['players'];
                $hi = max(2, min($type['max'], 6, count($pool)));
                $nPlayers = mt_rand(min(max(2, $type['min']), $hi), $hi);
                $gamePlayers = $this->sample($pool, $nPlayers);
                if (count($gamePlayers) < 2) {
                    continue;
                }

                $age = $this->now - $start;
                $status = $age > 86400 * 2 ? (mt_rand(1, 60) === 1 ? 'paused' : 'completed') : $this->pick(['pending', 'in_progress', 'in_progress', 'completed']);
                $gameId = $this->id('games');
                $rounds = $status === 'pending' ? 0 : mt_rand(1, 8);
                $totals = array_fill_keys($gamePlayers, 0.0);
                $t = $start;

                for ($r = 1; $r <= $rounds; $r++) {
                    $roundId = $this->id('rounds');
                    $duration = mt_rand(180, 1800);
                    $isLast = $r === $rounds;
                    $roundStatus = $status === 'completed' || ! $isLast ? 'completed' : ($status === 'paused' ? 'paused' : 'in_progress');
                    $this->push('rounds', [
                        'id' => $roundId, 'game_id' => $gameId, 'round_number' => $r, 'status' => $roundStatus,
                        'started_at' => $this->date($t), 'ended_at' => $roundStatus === 'completed' ? $this->date($t + $duration) : null,
                        'created_at' => $this->date($t), 'updated_at' => $this->date($t + $duration),
                    ]);
                    if (mt_rand(1, 10) === 1 || $roundStatus === 'paused') {
                        $pause = mt_rand(30, 600);
                        $resumed = $roundStatus !== 'paused';
                        $this->push('round_pauses', [
                            'id' => $this->id('round_pauses'), 'round_id' => $roundId, 'paused_at' => $this->date($t + (int) ($duration / 2)),
                            'resumed_at' => $resumed ? $this->date($t + (int) ($duration / 2) + $pause) : null,
                            'duration_seconds' => $resumed ? $pause : null,
                        ]);
                    }
                    $roundWinner = $this->pick($gamePlayers);
                    foreach ($gamePlayers as $k => $playerId) {
                        $score = match ($type['win']) {
                            'win_loss' => $playerId === $roundWinner ? 1 : 0,
                            'ranking' => $k + 1,
                            'lowest_score' => mt_rand(0, 60),
                            default => mt_rand(0, 150),
                        };
                        $totals[$playerId] += $score;
                        $this->push('round_scores', ['id' => $this->id('round_scores'), 'round_id' => $roundId, 'player_id' => $playerId, 'score' => $score]);
                    }
                    shuffle($gamePlayers);
                    $t += $duration + mt_rand(30, 300);
                }

                $ascending = in_array($type['win'], ['lowest_score', 'ranking'], true);
                $ordered = $totals;
                $ascending ? asort($ordered) : arsort($ordered);
                $rank = 0;
                foreach ($ordered as $playerId => $total) {
                    $rank++;
                    $this->push('game_players', [
                        'id' => $this->id('game_players'), 'game_id' => $gameId, 'player_id' => $playerId, 'total_score' => $total,
                        'rank' => $status === 'completed' ? $rank : null, 'is_winner' => $status === 'completed' && $rank === 1 ? 1 : 0,
                    ]);
                }

                $this->push('games', [
                    'id' => $gameId, 'space_id' => $space['id'], 'competition_id' => $competition['id'] ?? null,
                    'session_id' => $competition ? $this->pick($competition['sessions']) : null, 'game_type_id' => $type['id'],
                    'status' => $status, 'started_at' => $status === 'pending' ? null : $this->date($start),
                    'ended_at' => $status === 'completed' ? $this->date($t) : null,
                    'notes' => mt_rand(1, 12) === 1 ? 'Partie mémorable, revanche prévue.' : null,
                    'created_by' => $this->pick($space['members']), 'created_at' => $this->date($start), 'updated_at' => $this->date($t),
                ]);
                $this->spaceGameIds[$space['id']][] = $gameId;
            }
        }
    }

    /** @var array<int, list<int>> */
    private array $spaceGameIds = [];

    private function seedSpaceExtras(): void
    {
        $cardSecret = (string) config('scores.card_secret');
        foreach ($this->spaces as $space) {
            // Commentaires sur ~25 % des parties
            foreach ($this->spaceGameIds[$space['id']] ?? [] as $gameId) {
                if (mt_rand(1, 4) !== 1) {
                    continue;
                }
                for ($c = 0, $m = mt_rand(1, 3); $c < $m; $c++) {
                    $at = $this->pastTime(self::YEARS * 365);
                    $this->push('comments', [
                        'id' => $this->id('comments'), 'game_id' => $gameId, 'user_id' => $this->pick($space['members']),
                        'content' => $this->pick(['Belle partie !', 'On remet ça la semaine prochaine ?', 'Score serré jusqu\'au bout.', 'Bravo au gagnant.', 'Il y a eu une erreur de saisie à la manche 2, corrigée.']),
                        'created_at' => $this->date($at), 'updated_at' => $this->date($at),
                    ]);
                }
            }

            // Tickets de contact
            for ($k = 0, $m = $space['big'] ? 120 : mt_rand(0, 15); $k < $m; $k++) {
                $ticketId = $this->id('contact_tickets');
                $at = $space['created'] + mt_rand(0, max(1, $this->now - $space['created']));
                $status = $this->now - $at > 86400 * 30 ? 'closed' : $this->pick(['open', 'in_progress', 'closed']);
                $author = $this->pick($space['members']);
                $this->push('contact_tickets', [
                    'id' => $ticketId, 'space_id' => $space['id'], 'user_id' => $author,
                    'category' => $this->pick(['assistance', 'competition_request', 'restriction_contest', 'member_report', 'bug_report']),
                    'subject' => $this->pick(['Problème de score', 'Demande de tournoi', 'Contestation de restriction', 'Signalement d\'un membre', 'Bug à l\'affichage']).' #'.$ticketId,
                    'status' => $status, 'closed_by' => $status === 'closed' ? $space['admins'][0] : null,
                    'closed_at' => $status === 'closed' ? $this->date(min($this->now, $at + 86400 * 3)) : null,
                    'created_at' => $this->date($at), 'updated_at' => $this->date($at),
                ]);
                for ($j = 0, $mm = mt_rand(1, 8); $j < $mm; $j++) {
                    $this->push('contact_messages', [
                        'id' => $this->id('contact_messages'), 'ticket_id' => $ticketId,
                        'user_id' => $j % 2 === 0 ? $author : $space['admins'][0],
                        'body' => $j % 2 === 0 ? 'Bonjour, pouvez-vous regarder ce point ? Merci.' : 'Merci pour le signalement, nous regardons.',
                        'created_at' => $this->date(min($this->now, $at + $j * 3600)),
                    ]);
                }
            }

            // Cartes de membre pour une partie des joueurs
            foreach ($space['players'] as $playerId) {
                if (mt_rand(1, 3) !== 1) {
                    continue;
                }
                $reference = strtoupper(bin2hex(random_bytes(8)));
                $createdAt = $this->date($this->pastTime(365));
                $this->push('member_cards', [
                    'id' => $this->id('member_cards'), 'player_id' => $playerId, 'space_id' => $space['id'], 'reference' => $reference,
                    'signature' => hash_hmac('sha256', "{$reference}|{$playerId}|{$space['id']}|{$createdAt}", $cardSecret),
                    'is_active' => mt_rand(1, 10) > 1 ? 1 : 0, 'created_at' => $createdAt, 'updated_at' => $createdAt,
                ]);
            }
        }
    }

    private function seedLobbies(): void
    {
        foreach ($this->spaces as $space) {
            for ($l = 0, $m = $space['big'] ? 200 : mt_rand(0, 10); $l < $m; $l++) {
                $lobbyId = $this->id('lobbies');
                $owner = $this->pick($space['members']);
                $at = $this->pastTime(self::YEARS * 365);
                $key = $this->pick(['morpion', 'morpion', 'yams']);
                $this->push('lobbies', [
                    'id' => $lobbyId, 'space_id' => $space['id'], 'created_by' => $owner, 'name' => 'Salon '.$lobbyId, 'game_key' => $key,
                    'game_config' => $key === 'morpion' ? '{"grid_size":3,"align_count":3,"max_players":2}' : '{"max_players":4}',
                    'visibility' => mt_rand(0, 3) > 0 ? 'public' : 'private', 'status' => $this->now - $at > 86400 ? 'closed' : 'open',
                    'current_session_id' => null, 'created_at' => $this->date($at), 'updated_at' => $this->date($at),
                ]);
                $lobbyMembers = array_values(array_unique(array_merge([$owner], $this->sample($space['members'], mt_rand(0, 3)))));
                foreach ($lobbyMembers as $userId) {
                    $this->push('lobby_members', ['id' => $this->id('lobby_members'), 'lobby_id' => $lobbyId, 'user_id' => $userId, 'joined_at' => $this->date($at)]);
                }
                foreach (array_diff($this->sample($space['members'], mt_rand(0, 3)), [$owner]) as $userId) {
                    $this->push('lobby_invitations', [
                        'id' => $this->id('lobby_invitations'), 'lobby_id' => $lobbyId, 'invited_user_id' => $userId, 'invited_by' => $owner,
                        'status' => $this->pick(['pending', 'accepted', 'declined']), 'created_at' => $this->date($at),
                    ]);
                }
                // Sessions interactives jouées dans ce salon
                for ($s = 0, $ms = mt_rand(0, 6); $s < $ms && count($lobbyMembers) >= 2; $s++) {
                    $sessionId = $this->id('interactive_game_sessions');
                    [$p1, $p2] = $lobbyMembers;
                    $done = mt_rand(1, 10) > 1;
                    $this->push('interactive_game_sessions', [
                        'id' => $sessionId, 'space_id' => $space['id'], 'lobby_id' => $lobbyId, 'game_key' => 'morpion', 'max_players' => 2,
                        'status' => $done ? 'completed' : 'cancelled', 'created_by' => $owner, 'player1_id' => $p1, 'player2_id' => $p2,
                        'winner_id' => $done && mt_rand(0, 2) > 0 ? $this->pick([$p1, $p2]) : null,
                        'game_state' => '{"board":["X","O","X",null,"X","O","O",null,"X"],"moves":7,"grid_size":3,"align_count":3}',
                        'current_turn' => null, 'created_at' => $this->date($at + $s * 600), 'updated_at' => $this->date($at + $s * 600 + 300),
                        'ended_at' => $this->date($at + $s * 600 + 300),
                    ]);
                    foreach ([$p1, $p2] as $n => $userId) {
                        $this->push('interactive_game_players', [
                            'id' => $this->id('interactive_game_players'), 'session_id' => $sessionId, 'user_id' => $userId,
                            'player_number' => $n + 1, 'joined_at' => $this->date($at + $s * 600),
                        ]);
                    }
                }
            }
        }
    }

    private function seedInvitations(): void
    {
        foreach ($this->spaces as $space) {
            $nonMembers = array_values(array_diff($this->sample($this->userIds, $space['big'] ? 200 : mt_rand(2, 40)), $space['members']));
            foreach ($nonMembers as $userId) {
                $at = $this->pastTime(self::YEARS * 365);
                $status = $this->now - $at > 86400 * 14 ? $this->pick(['declined', 'accepted', 'declined']) : 'pending';
                $this->push('space_invitations', [
                    'id' => $this->id('space_invitations'), 'space_id' => $space['id'], 'invited_user_id' => $userId,
                    'invited_by' => $space['admins'][0], 'role' => mt_rand(1, 10) === 1 ? 'guest' : 'member', 'status' => $status,
                    'created_at' => $this->date($at), 'responded_at' => $status === 'pending' ? null : $this->date($at + 86400),
                ]);
            }
            for ($k = 0, $m = mt_rand(0, 8); $k < $m; $k++) {
                $at = $this->pastTime(self::YEARS * 365);
                $this->push('space_invites', [
                    'id' => $this->id('space_invites'), 'space_id' => $space['id'], 'token' => bin2hex(random_bytes(32)),
                    'created_by' => $space['admins'][0], 'expires_at' => $this->date($at + 86400 * 7), 'created_at' => $this->date($at),
                ]);
            }
        }
    }

    private function seedSecurity(): void
    {
        foreach ($this->userIds as $userId) {
            if (mt_rand(1, 2) === 1) {
                $at = $this->pastTime(365);
                $this->push('remember_tokens', [
                    'id' => $this->id('remember_tokens'), 'user_id' => $userId, 'selector' => bin2hex(random_bytes(12)),
                    'token_hash' => hash('sha256', random_bytes(32)), 'expires_at' => $this->date($at + 86400 * 30),
                    'created_at' => $this->date($at), 'last_used_at' => $this->date($at + 86400), 'created_ip' => $this->ip(),
                    'user_agent' => $this->pick(['Mozilla/5.0 (X11; Linux x86_64) Firefox/133.0', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1) Safari/604.1', 'okhttp/4.12.0']),
                ]);
            }
            if (mt_rand(1, 3) === 1) {
                $at = $this->pastTime(365);
                $this->push('push_device_tokens', [
                    'id' => $this->id('push_device_tokens'), 'user_id' => $userId,
                    'expo_push_token' => 'ExponentPushToken['.bin2hex(random_bytes(11)).']', 'platform' => $this->pick(['android', 'ios']),
                    'created_at' => $this->date($at), 'updated_at' => $this->date($at),
                ]);
            }
            if (mt_rand(1, 3) === 1) {
                $at = $this->pastTime(self::YEARS * 365);
                $this->push('password_resets', [
                    'id' => $this->id('password_resets'), 'user_id' => $userId, 'token' => bin2hex(random_bytes(32)),
                    'expires_at' => $this->date($at + 3600), 'used' => mt_rand(0, 1), 'created_at' => $this->date($at),
                ]);
            }
            if (mt_rand(1, 2) === 1) {
                $at = $this->pastTime(self::YEARS * 365);
                $this->push('email_verification_tokens', [
                    'id' => $this->id('email_verification_tokens'), 'user_id' => $userId, 'email' => "user{$userId}@exemple.test",
                    'code' => str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT), 'expires_at' => $this->date($at + 900),
                    'used' => 1, 'created_at' => $this->date($at),
                ]);
            }
        }

        // Tentatives de connexion (historique ; les tentatives récentes déclencheraient le verrouillage)
        for ($i = 0, $m = $this->n(300000); $i < $m; $i++) {
            $userId = mt_rand(1, 3) === 1 ? null : $this->pick($this->userIds);
            $this->push('login_attempts', [
                'id' => $this->id('login_attempts'), 'ip_address' => $this->ip(), 'email' => $userId ? "user{$userId}@exemple.test" : 'inconnu'.mt_rand(1, 9999).'@exemple.test',
                'user_id' => $userId, 'attempted_at' => $this->date($this->now - 86400 * 2 - mt_rand(0, self::YEARS * 365 * 86400)),
            ]);
        }
        for ($i = 0, $m = $this->n(1000); $i < $m; $i++) {
            $at = $this->now - 86400 * 2 - mt_rand(0, self::YEARS * 365 * 86400);
            $this->push('login_locks', [
                'id' => $this->id('login_locks'), 'ip_address' => $this->ip(), 'user_id' => mt_rand(0, 1) ? $this->pick($this->userIds) : null,
                'locked_until' => $this->date($at + 900), 'reason' => 'Trop de tentatives échouées', 'created_at' => $this->date($at),
            ]);
        }
        for ($i = 0, $m = $this->n(800); $i < $m; $i++) {
            $at = $this->pastTime(self::YEARS * 365);
            $revoked = mt_rand(1, 4) === 1;
            $this->push('ip_bans', [
                'id' => $this->id('ip_bans'), 'ip_address' => '203.0.113.'.mt_rand(1, 254), 'banned_by' => mt_rand(0, 1) ? 1 : null,
                'reason' => $this->pick(['Force brute détectée', 'Spam', 'Comportement abusif']),
                'expires_at' => mt_rand(0, 3) ? $this->date($at + 86400 * mt_rand(1, 30)) : null,
                'is_active' => $revoked ? 0 : 1, 'revoked_by' => $revoked ? 1 : null, 'revoked_at' => $revoked ? $this->date($at + 3600) : null,
                'created_at' => $this->date($at),
            ]);
        }
        foreach ($this->sample($this->userIds, $this->n(400)) as $userId) {
            if (in_array($userId, $this->staffIds, true)) {
                continue;
            }
            $at = $this->pastTime(self::YEARS * 365);
            $expires = $at + 86400 * mt_rand(1, 60);
            $this->push('user_bans', [
                'id' => $this->id('user_bans'), 'user_id' => $userId, 'banned_by' => 1,
                'reason' => $this->pick(['Propos injurieux', 'Triche signalée', 'Multi-comptes']),
                'expires_at' => $this->date($expires), 'is_active' => $expires > $this->now ? 1 : 0,
                'revoked_by' => null, 'revoked_at' => null, 'created_at' => $this->date($at),
            ]);
        }
    }

    private function seedNotifications(): void
    {
        $types = [
            ['space.invite', 'Invitation à un espace', 'Vous avez été invité à rejoindre un espace.'],
            ['space.invite_accepted', 'Invitation acceptée', 'Un joueur a rejoint votre espace.'],
            ['space.invite_declined', 'Invitation refusée', 'Un joueur a décliné votre invitation.'],
            ['lobby.invite', 'Invitation à un salon', 'Vous êtes invité à une partie de morpion.'],
            ['lobby.join', 'Nouveau joueur', 'Un joueur a rejoint votre salon.'],
            ['lobby.launch', 'Partie lancée', 'La partie a commencé !'],
        ];
        $targets = array_merge(array_fill(0, 2000, 1), $this->userIds);
        for ($i = 0, $m = $this->n(300000); $i < $m; $i++) {
            $userId = $i < 2000 ? 1 : $this->pick($targets);
            [$type, $title, $message] = $this->pick($types);
            $at = $this->pastTime(self::YEARS * 365);
            $this->push('notifications', [
                'id' => $this->id('notifications'), 'user_id' => $userId, 'type' => $type, 'title' => $title, 'message' => $message,
                'url' => '/spaces', 'is_read' => $this->now - $at > 86400 * 7 ? 1 : mt_rand(0, 1), 'created_at' => $this->date($at),
            ]);
        }
    }

    private function seedActivityLogs(): void
    {
        $spaceIds = array_column($this->spaces, 'id');
        for ($i = 0, $m = $this->n(1200000); $i < $m; $i++) {
            [$scope, $action] = $this->pick(self::LOG_ACTIONS);
            $at = $this->pastTime(self::YEARS * 365);
            $this->push('activity_logs', [
                'id' => $this->id('activity_logs'), 'scope' => $scope,
                'scope_id' => in_array($scope, ['space', 'competition'], true) ? $this->pick($spaceIds) : null,
                'action' => $action, 'entity_type' => $scope === 'space' ? $this->pick(['game', 'round', 'player']) : null,
                'entity_id' => $scope === 'space' ? mt_rand(1, 100000) : null, 'user_id' => $this->pick($this->userIds),
                'session_id' => null, 'ip_address' => $this->ip(),
                'details' => mt_rand(0, 1) ? json_encode(['source' => $this->pick(['web', 'api', 'mobile'])]) : null,
                'created_at' => $this->date($at),
            ]);
        }
    }

    private function archiveLogs(): void
    {
        DB::statement("INSERT IGNORE INTO archive_config (key_name, key_value) VALUES ('log_encryption_key', SHA2(CONCAT(UUID(), '-', RAND(), '-', NOW(6)), 256))");
        $before = (int) DB::table('activity_logs_archive')->count();
        DB::unprepared('CALL archive_activity_logs()');
        $this->counts['activity_logs_archive'] = (int) DB::table('activity_logs_archive')->count() - $before;
    }

    // ----------------------------------------------------------------
    // Outils
    // ----------------------------------------------------------------

    /** @param callable(): void $fn */
    private function step(string $label, callable $fn): void
    {
        $t = microtime(true);
        $this->line("→ {$label}…");
        $fn();
        $this->line(sprintf('  fait en %.1f s (mémoire max %d Mo)', microtime(true) - $t, intdiv(memory_get_peak_usage(true), 1048576)));
    }

    /** @param array<string, mixed> $row */
    private function push(string $table, array $row): void
    {
        $this->buffers[$table][] = $row;
        $max = intdiv(60000, max(1, count($row)));
        if (count($this->buffers[$table]) >= min(2000, $max)) {
            $this->flush($table);
        }
    }

    private function flush(string $table): void
    {
        $rows = $this->buffers[$table] ?? [];
        if ($rows === []) {
            return;
        }
        DB::table($table)->insert($rows);
        $this->counts[$table] = ($this->counts[$table] ?? 0) + count($rows);
        $this->buffers[$table] = [];
    }

    private function flushAll(): void
    {
        // Ordre parent → enfant (les clés étrangères sont désactivées, mais on reste propre).
        foreach (array_keys($this->buffers) as $table) {
            $this->flush($table);
        }
    }

    private function id(string $table): int
    {
        $this->nextId[$table] ??= (int) DB::table($table)->max('id') + 1;

        return $this->nextId[$table]++;
    }

    private function n(int $base): int
    {
        return max(1, (int) round($base * $this->scale));
    }

    /**
     * @template T
     * @param list<T> $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        return $items[mt_rand(0, count($items) - 1)];
    }

    /**
     * @template T
     * @param list<T> $items
     * @return list<T>
     */
    private function sample(array $items, int $count): array
    {
        $count = min($count, count($items));
        if ($count <= 0) {
            return [];
        }
        $keys = (array) array_rand($items, $count);

        return array_values(array_map(fn ($k) => $items[$k], $keys));
    }

    private function pastTime(int $days): int
    {
        return $this->now - mt_rand(60, $days * 86400);
    }

    private function date(int $ts): string
    {
        return date('Y-m-d H:i:s', $ts);
    }

    private function ip(): string
    {
        return mt_rand(1, 223).'.'.mt_rand(0, 255).'.'.mt_rand(0, 255).'.'.mt_rand(1, 254);
    }

    private function ascii(string $s): string
    {
        return strtolower((string) preg_replace('/[^A-Za-z]/', '', (string) iconv('UTF-8', 'ASCII//TRANSLIT', $s)));
    }

    /** @return array<string, mixed> */
    private function gameTypeRow(int $id, ?int $spaceId, int $global, string $name, string $win, int $min, int $max, int $created): array
    {
        return [
            'id' => $id, 'space_id' => $spaceId, 'is_global' => $global, 'name' => $name, 'description' => null,
            'win_condition' => $win, 'min_players' => $min, 'max_players' => $max,
            'created_at' => $this->date($created), 'updated_at' => $this->date($created),
        ]
        ;
    }
}
