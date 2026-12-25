<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CompetitionSession;
use App\Models\Competition;
use App\Models\User;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameType;
use App\Models\Player;
use App\Models\Round;
use App\Models\RoundScore;
use App\Models\RoundPause;
use App\Models\MemberCard;
use App\Models\ActivityLog;
use App\Services\RoundService;
use App\Services\CompetitionSessionService;
use App\Exceptions\RefereeActionException;

/**
 * Contrôleur pour l'interface arbitre des sessions de compétition.
 * Pas d'authentification utilisateur requise – authentification par session/mot de passe.
 */
class CompetitionSessionController extends Controller
{

    private CompetitionSession $sessionModel;
    private Competition $competition;
    private Game $game;
    private GamePlayer $gamePlayer;
    private GameType $gameType;
    private Player $player;
    private Round $round;
    private RoundScore $roundScore;
    private RoundService $rounds;
    private CompetitionSessionService $sessions;

    public function __construct()
    {
        $this->sessionModel = new CompetitionSession();
        $this->competition  = new Competition();
        $this->game         = new Game();
        $this->gamePlayer   = new GamePlayer();
        $this->gameType     = new GameType();
        $this->player       = new Player();
        $this->round        = new Round();
        $this->roundScore   = new RoundScore();
        $this->rounds       = new RoundService();
        $this->sessions     = new CompetitionSessionService();
    }

    /**
     * Retourne les données de session de compétition en cours, ou null.
     */
    private function getSessionData(): ?array
    {
        return session()->get('competition_session');
    }

    /**
     * Vérifie l'authentification de la session arbitre.
     */
    private function requireSession(): array
    {
        $data = $this->getSessionData();
        if (!$data) {
            $this->redirect('/competition/login');
        }

        $sessionId = (int) $data['session_id'];
        $this->sessionModel->reactivateIfPauseExpired($sessionId);

        // Revérifier que la session est toujours active
        $session = $this->sessionModel->findRow($sessionId);
        if (!$session || !$session['is_active']) {
            if ($session && !empty($session['pause_until']) && strtotime((string) $session['pause_until']) > time()) {
                $remainingSeconds = max(1, strtotime((string) $session['pause_until']) - time());
                $this->halt($this->render('competitions/session_on_break', [
                    'title' => 'Session en pause',
                    'session' => $data,
                    'pauseUntil' => $session['pause_until'],
                    'remainingSeconds' => $remainingSeconds,
                ]));
            }

            session()->forget('competition_session');
            $message = ($session && !empty($session['closed_at']))
                ? 'Cette session a été fermée définitivement.'
                : 'Cette session a été désactivée.';
            $this->setFlash('warning', $message);
            $this->redirect('/competition/login');
        }

        // Vérifier que la compétition n'est pas en pause ou clôturée
        $competition = (new Competition())->findRow($data['competition_id']);
        if ($competition && $competition['status'] === 'paused') {
            $this->halt($this->render('competitions/session_paused', [
                'title'   => 'Compétition en pause',
                'session' => $data,
            ]));
        }
        if ($competition && $competition['status'] === 'closed') {
            session()->forget('competition_session');
            $this->setFlash('warning', 'Cette compétition est clôturée.');
            $this->redirect('/competition/login');
        }

        return $data;
    }

    // ================================================================
    // Connexion / Déconnexion
    // ================================================================

    /**
     * Formulaire de connexion arbitre.
     */
    public function loginForm()
    {
        return $this->render('competitions/session_login', [
            'title' => 'Connexion session',
        ]);
    }

    /**
     * Traite la connexion arbitre.
     */
    public function login()
    {

        $competitionId = (int) ($this->request()->post()['competition_id'] ?? 0);
        $sessionNumber = (int) ($this->request()->post()['session_number'] ?? 0);
        $password      = trim($this->request()->post()['password'] ?? '');

        if ($competitionId <= 0 || $sessionNumber <= 0 || $password === '') {
            $this->setFlash('danger', 'Tous les champs sont requis.');
            $this->redirect('/competition/login');
            return;
        }

        $connectedUserId = current_user_id();
        if (!empty($connectedUserId)) {
            $userModel = new User();
            if ($userModel->isRestricted((int) $connectedUserId, 'competitions_participation') || $userModel->isRestricted((int) $connectedUserId, 'arbitration_access')) {
                $user = $userModel->findRow((int) $connectedUserId);
                $reason = trim((string) ($user['restriction_reason'] ?? ''));
                $message = 'Votre compte n\'est pas autorisé à accéder à l\'arbitrage pour le moment.';
                if ($reason !== '') {
                    $message .= ' Motif: ' . $reason;
                }
                $this->setFlash('danger', $message);
                $this->redirect('/competition/login');
                return;
            }
        }

        // Vérifier si la session existe et si elle est verrouillée
        $targetSession = $this->sessionModel->findByCompetitionAndNumber($competitionId, $sessionNumber);
        if ($targetSession) {
            $this->sessionModel->reactivateIfPauseExpired((int) $targetSession['id']);
            $targetSession = $this->sessionModel->findByCompetitionAndNumber($competitionId, $sessionNumber);
        }
        if ($targetSession && $targetSession['is_locked']) {
            $this->setFlash('danger', 'Cette session est verrouillée suite à trop de tentatives échouées. Contactez un membre de l\'équipe.');
            $this->redirect('/competition/login');
            return;
        }

        if ($targetSession && !empty($targetSession['closed_at'])) {
            $this->setFlash('danger', 'Cette session est fermée définitivement.');
            $this->redirect('/competition/login');
            return;
        }

        $session = $this->sessionModel->authenticate($competitionId, $sessionNumber, $password);
        if (!$session) {
            // Enregistrer la tentative échouée si la session existe
            if ($targetSession) {
                $ip = get_client_ip();
                $this->sessionModel->recordFailedAttempt((int) $targetSession['id'], $ip);
                // Verrouiller après 3 tentatives en 15 minutes
                $recentAttempts = $this->sessionModel->countRecentFailedAttempts((int) $targetSession['id'], 15);
                if ($recentAttempts >= 3) {
                    $this->sessionModel->lock((int) $targetSession['id']);
                    $this->setFlash('danger', 'Session verrouillée : trop de tentatives échouées. Contactez un membre de l\'équipe pour la réinitialiser.');
                    $this->redirect('/competition/login');
                    return;
                }
            }
            $this->setFlash('danger', 'Identifiants invalides ou session désactivée.');
            $this->redirect('/competition/login');
            return;
        }

        // Vérifier que la compétition est active
        if ($session['competition_status'] !== 'active') {
            $this->setFlash('warning', 'Cette compétition n\'est pas active.');
            $this->redirect('/competition/login');
            return;
        }

        session()->put('competition_session', [
            'session_id'     => (int) $session['id'],
            'competition_id' => (int) $session['competition_id'],
            'session_number' => (int) $session['session_number'],
            'referee_user_id' => !empty($session['referee_user_id']) ? (int) $session['referee_user_id'] : null,
            'referee_name'   => $session['referee_name'],
            'space_id'       => (int) $session['space_id'],
            'competition_name' => $session['competition_name'],
        ]);

        ActivityLog::logCompetition((int) $session['competition_id'], 'session.login', null, 'competition_session', (int) $session['id'], (int) $session['id'], ['referee' => $session['referee_name'], 'session_number' => (int) $session['session_number']]);

        $this->redirect('/competition/dashboard');
    }

    /**
     * Déconnexion de session.
     */
    public function logout()
    {
        $data = $this->getSessionData();
        if ($data) {
            ActivityLog::logCompetition($data['competition_id'], 'session.logout', null, 'competition_session', $data['session_id'], $data['session_id'], ['referee' => $data['referee_name']]);
        }
        session()->forget('competition_session');
        $this->setFlash('success', 'Session terminée.');
        $this->redirect('/competition/login');
    }

    /**
     * Ouvre une session d'arbitrage pour un compte arbitre assigné.
     */
    public function openAssignedSession(string $sid)
    {
        $this->requireAuth();

        $userModel = new User();
        if ($userModel->isRestricted((int) $this->getCurrentUserId(), 'arbitration_access')) {
            $user = $userModel->findRow((int) $this->getCurrentUserId());
            $reason = trim((string) ($user['restriction_reason'] ?? ''));
            $message = 'Votre compte n\'est pas autorisé à accéder à l\'arbitrage pour le moment.';
            if ($reason !== '') {
                $message .= ' Motif: ' . $reason;
            }
            $this->setFlash('danger', $message);
            $this->redirect('/spaces');
            return;
        }

        $sessionId = (int) $sid;
        if ($sessionId <= 0) {
            $this->setFlash('danger', 'Session invalide.');
            $this->redirect('/spaces');
            return;
        }

        $session = $this->sessionModel->findRow($sessionId);
        if (!$session) {
            $this->setFlash('danger', 'Session introuvable.');
            $this->redirect('/spaces');
            return;
        }

        if ((int) ($session['referee_user_id'] ?? 0) !== (int) $this->getCurrentUserId()) {
            $this->setFlash('danger', 'Vous n\'êtes pas assigné à cette session.');
            $this->redirect('/spaces');
            return;
        }

        $this->sessionModel->reactivateIfPauseExpired((int) $session['id']);
        $session = $this->sessionModel->findRow((int) $session['id']) ?: $session;

        if (!empty($session['closed_at'])) {
            $this->setFlash('danger', 'Cette session est fermée définitivement.');
            $this->redirect('/spaces');
            return;
        }

        if ((int) ($session['is_active'] ?? 0) !== 1 || (int) ($session['is_locked'] ?? 0) === 1) {
            $this->setFlash('danger', 'Cette session est inactive ou verrouillée.');
            $this->redirect('/spaces');
            return;
        }

        $competition = $this->competition->findRow((int) $session['competition_id']);
        if (!$competition || !in_array((string) ($competition['status'] ?? ''), ['active', 'paused'], true)) {
            $this->setFlash('danger', 'Cette compétition n\'autorise pas l\'arbitrage actuellement.');
            $this->redirect('/spaces');
            return;
        }

        session()->put('competition_session', [
            'session_id'     => (int) $session['id'],
            'competition_id' => (int) $session['competition_id'],
            'session_number' => (int) $session['session_number'],
            'referee_user_id' => !empty($session['referee_user_id']) ? (int) $session['referee_user_id'] : null,
            'referee_name'   => (string) $session['referee_name'],
            'space_id'       => (int) $competition['space_id'],
            'competition_name' => (string) $competition['name'],
        ]);

        ActivityLog::logCompetition((int) $session['competition_id'], 'session.login.user', (int) $this->getCurrentUserId(), 'competition_session', (int) $session['id'], (int) $session['id']);

        $this->redirect('/competition/dashboard');
    }

    // ================================================================
    // Dashboard de la session
    // ================================================================

    /**
     * Tableau de bord de la session arbitre.
     */
    public function dashboard()
    {
        $data = $this->requireSession();

        // Parties de cette session
        $games = $this->game->findBySession((int) $data['session_id']);

        // Types de jeu de l'espace
        $gameTypes = $this->competition->getAllowedGameTypes((int) $data['competition_id']);

        // Joueurs inscrits à la compétition
        $players = $this->competition->getRegisteredPlayers((int) $data['competition_id']);
        $restrictedPlayerIds = $this->player->restrictedForCompetitionIds((int) $data['space_id']);
        $memberCardModel = new MemberCard();
        $participantCards = [];
        foreach ($players as $player) {
            $card = $memberCardModel->findByPlayerAndSpace((int) $player['id'], (int) $data['space_id']);
            if (!$card) {
                continue;
            }

            $card['signature_valid'] = MemberCard::verify($card);
            $participantCards[] = [
                'player_id' => (int) $player['id'],
                'player_name' => (string) ($player['name'] ?? 'Joueur'),
                'linked_username' => $player['linked_username'] ?? null,
                'reference' => (string) $card['reference'],
                'is_active' => (int) ($card['is_active'] ?? 0),
                'signature_valid' => (bool) ($card['signature_valid'] ?? false),
            ];
        }

        return $this->render('competitions/session_dashboard', [
            'title'     => 'Session #' . $data['session_number'],
            'session'   => $data,
            'games'     => $games,
            'gameTypes' => $gameTypes,
            'players'   => $players,
            'participantCards' => $participantCards,
            'pauseDurationMinutes' => CompetitionSessionService::PAUSE_DEFAULT_MINUTES,
            'pauseMinMinutes' => CompetitionSessionService::PAUSE_MIN_MINUTES,
            'pauseMaxMinutes' => CompetitionSessionService::PAUSE_MAX_MINUTES,
            'restrictedCompetitionPlayerIds' => $restrictedPlayerIds,
        ]);
    }

    /**
     * Vérifie la carte de membre d'un compétiteur depuis le dashboard arbitre.
     */
    public function verifyParticipantCard()
    {
        $data = $this->requireSession();


        $playerId = (int) ($this->request()->post()['player_id'] ?? 0);
        try {
            $card = $this->sessions->verifyCard($data, $playerId, (string) ($this->request()->post()['reference'] ?? ''));
        } catch (RefereeActionException $e) {
            $this->setFlash('danger', $e->getMessage());
            $this->redirect('/competition/dashboard#member-card-verifier');
        }

        ActivityLog::logCompetition(
            (int) $data['competition_id'],
            'competition.member_card.verify',
            null,
            'player',
            $playerId,
            (int) $data['session_id'],
            ['reference' => (string) $card['reference'], 'referee' => (string) ($data['referee_name'] ?? '')]
        );

        $this->setFlash('success', 'Identité validée : carte active et signature conforme.');
        $this->redirect('/competition/dashboard#member-card-verifier');
    }

    /**
     * Met la session arbitre en pause pendant une durée configurable.
     */
    public function pauseSession()
    {
        $data = $this->requireSession();


        try {
            $minutes = $this->sessions->pause($data, $this->request()->post()['pause_minutes'] ?? null);
        } catch (RefereeActionException $e) {
            $this->setFlash($e->level, $e->getMessage());
            $this->redirect('/competition/dashboard');
        }

        ActivityLog::logCompetition(
            (int) $data['competition_id'],
            'session.pause.self',
            null,
            'competition_session',
            (int) $data['session_id'],
            (int) $data['session_id'],
            ['duration_minutes' => $minutes, 'referee' => $data['referee_name']]
        );

        $this->setFlash('info', 'Session mise en pause pour ' . $minutes . ' minute(s).');
        $this->redirect('/competition/dashboard');
    }

    /**
     * Ferme définitivement la session arbitre.
     */
    public function closeSession()
    {
        $data = $this->requireSession();


        $this->sessions->close($data);

        ActivityLog::logCompetition(
            (int) $data['competition_id'],
            'session.close.self',
            null,
            'competition_session',
            (int) $data['session_id'],
            (int) $data['session_id'],
            ['referee' => $data['referee_name']]
        );

        session()->forget('competition_session');
        $this->setFlash('warning', 'Session fermée définitivement.');
        $this->redirect('/competition/login');
    }

    // ================================================================
    // Gestion des parties (via session arbitre)
    // ================================================================

    /**
     * Créer une partie depuis la session.
     */
    public function createGame()
    {
        $data = $this->requireSession();


        $post = $this->request()->post();
        try {
            $gameId = $this->sessions->createGame(
                $data,
                (int) ($post['game_type_id'] ?? 0),
                (array) ($post['player_ids'] ?? []),
                is_string($post['notes'] ?? null) ? $post['notes'] : null
            );
        } catch (RefereeActionException $e) {
            $this->setFlash('danger', $e->getMessage());
            $this->redirect('/competition/dashboard');
        }

        ActivityLog::logCompetition($data['competition_id'], 'session.game_create', null, 'game', $gameId, $data['session_id'], ['referee' => $data['referee_name']]);

        $this->setFlash('success', 'Partie créée.');
        $this->redirect("/competition/games/{$gameId}");
    }

    /**
     * Affiche une partie de la session.
     */
    public function showGame(string $gid)
    {
        $data = $this->requireSession();

        $game = $this->game->findWithDetails((int) $gid);
        if (!$game || (int) $game['session_id'] !== $data['session_id']) {
            $this->setFlash('danger', 'Partie introuvable.');
            $this->redirect('/competition/dashboard');
            return;
        }

        $gamePlayers = $this->gamePlayer->findByGame((int) $gid);
        $rounds      = $this->round->findByGame((int) $gid);

        $roundScores = [];
        foreach ($rounds as $round) {
            $roundScores[$round['id']] = $this->roundScore->findByRoundIndexed($round['id']);
        }

        $roundDurations = [];
        foreach ($rounds as $round) {
            $pauseModel = new RoundPause();
            $pauseSec = $pauseModel->getTotalPauseSeconds($round['id']);
            $roundDurations[$round['id']] = [
                'play'  => $this->round->getPlayDurationSeconds($round, $pauseSec),
                'pause' => $pauseSec,
            ];
        }

        return $this->render('competitions/session_game', [
            'title'          => 'Partie #' . $gid,
            'session'        => $data,
            'game'           => $game,
            'gamePlayers'    => $gamePlayers,
            'rounds'         => $rounds,
            'roundScores'    => $roundScores,
            'roundDurations' => $roundDurations,
        ]);
    }

    /**
     * Partie de la session courante (et manche de la partie), sinon redirection.
     *
     * @return array{0: array, 1: ?array}
     */
    private function loadSessionGameAndRound(array $data, string $gid, ?string $rid = null, bool $withDetails = false): array
    {
        $game = $withDetails ? $this->game->findWithDetails((int) $gid) : $this->game->findRow((int) $gid);
        if (!$game || (int) $game['session_id'] !== (int) $data['session_id']) {
            $this->setFlash('danger', 'Partie introuvable.');
            $this->redirect('/competition/dashboard');
        }

        $round = null;
        if ($rid !== null) {
            $round = $this->round->findRow((int) $rid);
            if (!$round || (int) $round['game_id'] !== (int) $gid) {
                $this->setFlash('danger', 'Manche introuvable.');
                $this->redirect("/competition/games/{$gid}");
            }
        }

        return [$game, $round];
    }

    /**
     * Ajouter une manche.
     */
    public function createRound(string $gid)
    {
        $data = $this->requireSession();
        [$game] = $this->loadSessionGameAndRound($data, $gid);

        try {
            $this->rounds->create($game);
        } catch (\DomainException $e) {
            $this->setFlash('warning', $e->getMessage());
            $this->redirect("/competition/games/{$gid}");
        }

        ActivityLog::logCompetition($data['competition_id'], 'session.round_create', null, 'game', (int) $gid, $data['session_id']);

        $this->setFlash('success', 'Manche ajoutée.');
        $this->redirect("/competition/games/{$gid}");
    }

    /**
     * Enregistrer les scores d'une manche.
     */
    public function updateScores(string $gid, string $rid)
    {
        $data = $this->requireSession();
        [$game, $round] = $this->loadSessionGameAndRound($data, $gid, $rid, withDetails: true);

        try {
            $wasCompleted = $this->rounds->saveScores($game, $round, (array) ($this->request()->post()['scores'] ?? []));
        } catch (\DomainException $e) {
            $this->setFlash('danger', $e->getMessage());
            $this->redirect("/competition/games/{$gid}");
        }

        ActivityLog::logCompetition($data['competition_id'], 'session.scores_saved', null, 'round', (int) $rid, $data['session_id'], ['game_id' => (int) $gid]);

        $msg = 'Scores enregistrés, manche terminée.';
        $nextRoundId = null;
        if (!$wasCompleted && !empty($this->request()->post()['next_round'])) {
            try {
                $nextRoundId = $this->rounds->create($game);
                ActivityLog::logCompetition($data['competition_id'], 'session.round_create', null, 'game', (int) $gid, $data['session_id']);
                $msg .= ' Manche suivante démarrée.';
            } catch (\DomainException $e) {
                $msg .= ' ' . $e->getMessage();
            }
        }

        $this->setFlash('success', $msg);
        $this->redirect("/competition/games/{$gid}" . ($nextRoundId ? "#round-{$nextRoundId}" : ''));
    }

    /**
     * Met à jour le statut d'une manche depuis la session arbitre.
     */
    public function updateRoundStatus(string $gid, string $rid)
    {
        $data = $this->requireSession();
        [, $round] = $this->loadSessionGameAndRound($data, $gid, $rid);

        $status = trim((string) ($this->request()->post()['status'] ?? ''));
        try {
            $this->rounds->changeStatus($round, $status);
        } catch (\DomainException $e) {
            $this->setFlash('warning', $e->getMessage());
            $this->redirect("/competition/games/{$gid}");
        }

        ActivityLog::logCompetition(
            (int) $data['competition_id'],
            'session.round_status_change',
            null,
            'round',
            (int) $rid,
            (int) $data['session_id'],
            ['game_id' => (int) $gid, 'status' => $status]
        );

        $this->setFlash('success', 'Manche ' . RoundService::STATUS_LABELS[$status] . '.');
        $this->redirect("/competition/games/{$gid}");
    }

    /**
     * Supprime une manche depuis la session arbitre avec motif obligatoire.
     */
    public function deleteRound(string $gid, string $rid)
    {
        $data = $this->requireSession();
        [, $round] = $this->loadSessionGameAndRound($data, $gid, $rid);

        $reason = trim((string) ($this->request()->post()['reason'] ?? ''));
        if ($reason === '') {
            $this->setFlash('danger', 'Un motif est obligatoire pour supprimer une manche.');
            $this->redirect("/competition/games/{$gid}");
        }

        $this->rounds->delete($round);

        ActivityLog::logCompetition(
            (int) $data['competition_id'],
            'session.round_delete',
            null,
            'round',
            (int) $rid,
            (int) $data['session_id'],
            ['game_id' => (int) $gid, 'round_number' => (int) ($round['round_number'] ?? 0), 'reason' => $reason]
        );

        $this->setFlash('success', 'Manche supprimée.');
        $this->redirect("/competition/games/{$gid}");
    }

    /**
     * Terminer une partie.
     */
    public function completeGame(string $gid)
    {
        $data = $this->requireSession();
        [$game] = $this->loadSessionGameAndRound($data, $gid);

        try {
            $this->rounds->completeGame($game);
        } catch (\DomainException $e) {
            $this->setFlash('warning', $e->getMessage());
            $this->redirect('/competition/dashboard');
        }

        ActivityLog::logCompetition($data['competition_id'], 'session.game_complete', null, 'game', (int) $gid, $data['session_id']);

        $this->setFlash('success', 'Partie terminée.');
        $this->redirect('/competition/dashboard');
    }
}
