<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\RefereeActionException;
use App\Models\Competition;
use App\Models\CompetitionSession;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameType;
use App\Models\MemberCard;
use App\Models\Player;
use Illuminate\Support\Facades\DB;

/**
 * Actions d'une session d'arbitrage, communes à l'interface web et à l'API mobile.
 *
 * Le contexte $session décrit la session authentifiée :
 * session_id, competition_id, space_id, et referee_user_id (compte arbitre, facultatif).
 */
class CompetitionSessionService
{
    public const PAUSE_MIN_MINUTES = 5;
    public const PAUSE_MAX_MINUTES = 30;
    public const PAUSE_DEFAULT_MINUTES = 15;

    public function __construct(
        private readonly Competition $competitions = new Competition(),
        private readonly CompetitionSession $sessions = new CompetitionSession(),
        private readonly Game $games = new Game(),
        private readonly GameType $gameTypes = new GameType(),
        private readonly Player $players = new Player(),
    ) {
    }

    /**
     * Crée une partie de compétition rattachée à la session.
     *
     * @param  list<int|string>  $playerIds
     * @throws RefereeActionException
     */
    public function createGame(array $session, int $gameTypeId, array $playerIds, ?string $notes = null): int
    {
        $playerIds = array_values(array_unique(array_map('intval', $playerIds)));
        if ($gameTypeId <= 0 || empty($playerIds)) {
            throw new RefereeActionException('Le type de jeu et les joueurs sont requis.');
        }

        $competitionId = (int) $session['competition_id'];
        $spaceId = (int) $session['space_id'];

        if (!in_array($gameTypeId, $this->competitions->getAllowedGameTypeIds($competitionId), true)) {
            throw new RefereeActionException('Type de jeu non autorisé pour cette compétition.', 403);
        }

        $gameType = $this->gameTypes->findRow($gameTypeId);
        if (!$gameType || !$this->gameTypes->isAccessibleInSpace($gameTypeId, $spaceId)) {
            throw new RefereeActionException('Type de jeu invalide pour cet espace.', 404);
        }

        $count = count($playerIds);
        $minPlayers = (int) ($gameType['min_players'] ?? 1);
        $maxPlayers = $gameType['max_players'] !== null ? (int) $gameType['max_players'] : null;
        if ($count < $minPlayers) {
            throw new RefereeActionException("Ce jeu nécessite au minimum {$minPlayers} joueur(s).");
        }
        if ($maxPlayers !== null && $count > $maxPlayers) {
            throw new RefereeActionException("Ce jeu autorise au maximum {$maxPlayers} joueur(s).");
        }

        $selected = $this->players->findActiveInSpace($spaceId, $playerIds);
        if (count($selected) !== $count) {
            throw new RefereeActionException('Sélection de joueurs invalide pour cette compétition.');
        }

        $registered = array_flip(array_map(static fn (array $p): int => (int) $p['id'], $this->competitions->getRegisteredPlayers($competitionId)));
        foreach ($playerIds as $playerId) {
            if (!isset($registered[$playerId])) {
                throw new RefereeActionException('Tous les joueurs doivent être inscrits à la compétition.');
            }
        }

        $blocked = array_flip($this->players->restrictedForCompetitionIds($spaceId));
        $blockedNames = array_map(
            static fn (array $p): string => (string) $p['name'],
            array_values(array_filter($selected, static fn (array $p): bool => isset($blocked[(int) $p['id']])))
        );
        if ($blockedNames !== []) {
            throw new RefereeActionException('Impossible de rattacher à une partie : ' . implode(', ', $blockedNames) . '.', 403);
        }

        return DB::transaction(function () use ($session, $competitionId, $spaceId, $gameTypeId, $playerIds, $notes): int {
            $gameId = $this->games->insertRow([
                'space_id'       => $spaceId,
                'competition_id' => $competitionId,
                'session_id'     => (int) $session['session_id'],
                'game_type_id'   => $gameTypeId,
                'status'         => 'in_progress',
                'started_at'     => now(),
                'notes'          => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'created_by'     => !empty($session['referee_user_id']) ? (int) $session['referee_user_id'] : null,
            ]);

            try {
                (new GamePlayer())->addPlayers($gameId, $playerIds);
            } catch (\DomainException $e) {
                throw new RefereeActionException($e->getMessage());
            }

            return $gameId;
        });
    }

    /**
     * Pause temporaire de la session par l'arbitre (5 à 30 minutes).
     *
     * @throws RefereeActionException
     */
    public function pause(array $session, mixed $minutes): int
    {
        $raw = is_int($minutes) ? (string) $minutes : (is_string($minutes) ? trim($minutes) : '');
        if ($raw === '' || !ctype_digit($raw)) {
            throw new RefereeActionException('Veuillez saisir une durée de pause en minutes.');
        }

        $value = (int) $raw;
        if ($value > self::PAUSE_MAX_MINUTES) {
            throw new RefereeActionException('Pour une pause supérieure à 30 minutes, merci de contacter un membre de l\'équipe pour suspendre la session.', 422, 'warning');
        }
        if ($value < self::PAUSE_MIN_MINUTES) {
            throw new RefereeActionException('La durée de pause doit être comprise entre 5 et 30 minutes.');
        }

        $this->sessions->pauseTemporarily((int) $session['session_id'], $value);

        return $value;
    }

    /**
     * Fermeture définitive de la session par l'arbitre.
     */
    public function close(array $session): void
    {
        $this->sessions->closePermanently((int) $session['session_id']);
    }

    /**
     * Vérifie qu'une carte de membre appartient à un compétiteur inscrit.
     *
     * @return array La carte vérifiée
     * @throws RefereeActionException
     */
    public function verifyCard(array $session, int $playerId, string $reference): array
    {
        $reference = strtoupper(trim($reference));
        if ($playerId <= 0 || $reference === '') {
            throw new RefereeActionException('Veuillez sélectionner un compétiteur et une référence de carte.');
        }

        if (!$this->competitions->isPlayerRegistered((int) $session['competition_id'], $playerId)) {
            throw new RefereeActionException('Ce joueur n\'est pas inscrit à cette compétition.', 404);
        }

        $card = (new MemberCard())->findByReference($reference);
        if (!$card || (int) ($card['space_id'] ?? 0) !== (int) $session['space_id']) {
            throw new RefereeActionException('Aucune carte valide trouvée avec cette référence dans cet espace.', 200);
        }
        if ((int) ($card['player_id'] ?? 0) !== $playerId) {
            throw new RefereeActionException('Association invalide : ce numéro de carte n\'appartient pas au compétiteur sélectionné.', 200);
        }
        if (!MemberCard::verify($card)) {
            throw new RefereeActionException('Carte invalide : signature numérique incorrecte.', 200);
        }
        if ((int) $card['is_active'] !== 1) {
            throw new RefereeActionException('Carte invalide : cette carte est désactivée.', 200);
        }

        return $card;
    }
}
