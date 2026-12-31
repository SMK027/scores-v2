<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use App\Models\Space;
use Illuminate\Support\Facades\Gate;
use App\Models\User;
use App\Models\ActivityLog;
use App\Models\Comment;
use App\Models\Competition;
use App\Models\CompetitionSession;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameType;
use App\Models\MemberCard;
use App\Models\Player;
use App\Models\Round;
use App\Models\RoundPause;
use App\Models\RoundScore;
use App\Models\SpaceInvitation;
use App\Models\SpaceInvite;

/**
 * Export / import complet d'un espace.
 */
class SpaceTransferController extends Controller
{
    private const CHECKSUM_FAIL_LIMIT = 3;
    private const CHECKSUM_FAIL_WINDOW_MINUTES = 60;

    private Space $spaceModel;

    public function __construct()
    {
        $this->spaceModel = new Space();
    }

    /**
     * Exporte toutes les donnees d'un espace en JSON avec checksum.
     */
    public function export(string $id)
    {
        $this->requireAuth();

        $spaceId = (int) $id;
        if (Gate::denies('space.settings', $spaceId)) {
            $this->setFlash('danger', 'Permissions insuffisantes.');
            $this->redirect('/spaces/' . $id);
            return;
        }

        $space = $this->spaceModel->findRow($spaceId);
        if (!$space) {
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/spaces');
            return;
        }

        $payloadCore = [
            'format'      => 'scores-space-export-v1',
            'exported_at' => date('c'),
            'space'       => [
                'name'                  => $space['name'],
                'description'           => $space['description'],
                'restrictions'          => $this->spaceModel->getRestrictions($spaceId),
                'restriction_reason'    => $space['restriction_reason'] ?? null,
                'restricted_at'         => $space['restricted_at'] ?? null,
                'scheduled_deletion_at' => $space['scheduled_deletion_at'] ?? null,
                'deletion_reason'       => $space['deletion_reason'] ?? null,
            ],
            'data'        => $this->buildExportData($spaceId),
        ];

        $full = $payloadCore;
        $full['checksum'] = [
            'algorithm' => 'sha256',
            'value'     => $this->computeChecksum($payloadCore),
        ];

        $safeName = preg_replace('/[^a-zA-Z0-9-_]+/', '-', (string) $space['name']);
        $filename = sprintf('space-export-%s-%s.json', trim((string) $safeName, '-'), date('Ymd-His'));

        ActivityLog::logSpace($spaceId, 'space.export', (int) $this->getCurrentUserId(), 'space', $spaceId, [
            'filename' => $filename,
        ]);

        return response()->json($full, 200, [
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Importe un export JSON et ecrase les donnees de l'espace (sauf membres).
     */
    public function import(string $id)
    {
        $this->requireAuth();

        $spaceId = (int) $id;
        $currentUserId = (int) $this->getCurrentUserId();

        if (Gate::denies('space.settings', $spaceId)) {
            $this->setFlash('danger', 'Permissions insuffisantes.');
            $this->redirect('/spaces/' . $id);
            return;
        }

        // Peut etre bloque automatiquement apres trop d'echecs checksum.
        $this->checkSpaceRestriction($spaceId, 'imports');

        $space = $this->spaceModel->findRow($spaceId);
        if (!$space) {
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/spaces');
            return;
        }

        if (!isset($this->uploadedFiles()['space_import']) || !is_array($this->uploadedFiles()['space_import'])) {
            $this->setFlash('danger', 'Aucun fichier fourni.');
            $this->redirect('/spaces/' . $id . '/edit');
            return;
        }

        $file = $this->uploadedFiles()['space_import'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->setFlash('danger', 'Erreur lors de l\'upload du fichier.');
            $this->redirect('/spaces/' . $id . '/edit');
            return;
        }

        $raw = @file_get_contents((string) $file['tmp_name']);
        if ($raw === false || $raw === '') {
            $this->setFlash('danger', 'Fichier vide ou illisible.');
            $this->redirect('/spaces/' . $id . '/edit');
            return;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $this->setFlash('danger', 'Format JSON invalide.');
            $this->redirect('/spaces/' . $id . '/edit');
            return;
        }

        if (($decoded['format'] ?? '') !== 'scores-space-export-v1') {
            $this->setFlash('danger', 'Format d\'export non reconnu.');
            $this->redirect('/spaces/' . $id . '/edit');
            return;
        }

        $checksum = $decoded['checksum']['value'] ?? null;
        if (!is_string($checksum) || $checksum === '') {
            $this->setFlash('danger', 'Checksum manquante dans le fichier.');
            $this->redirect('/spaces/' . $id . '/edit');
            return;
        }

        $payloadCore = $decoded;
        unset($payloadCore['checksum']);
        $computed = $this->computeChecksum($payloadCore);
        if (!hash_equals($checksum, $computed)) {
            $lockInfo = $this->registerChecksumFailureAndMaybeRestrict($spaceId, $currentUserId);
            if (!empty($lockInfo['restricted_now'])) {
                $this->setFlash('danger', 'Checksum invalide. Import automatiquement restreint après 3 tentatives échouées en 1 heure. Un administrateur du site doit réautoriser l\'import.');
            } else {
                $remaining = max(0, self::CHECKSUM_FAIL_LIMIT - (int) $lockInfo['recent_failures']);
                $this->setFlash('danger', 'Checksum invalide : le fichier a été altéré ou est corrompu.'
                    . ($remaining > 0
                        ? ' Encore ' . $remaining . ' tentative(s) avant blocage automatique de l\'import.'
                        : ''));
            }
            $this->redirect('/spaces/' . $id . '/edit');
            return;
        }

        $data = $decoded['data'] ?? null;
        if (!is_array($data)) {
            $this->setFlash('danger', 'Données d\'export manquantes.');
            $this->redirect('/spaces/' . $id . '/edit');
            return;
        }

        try {
            DB::beginTransaction();

            $this->applySpaceMetadataFromImport($spaceId, $decoded['space'] ?? [], $currentUserId);
            $this->wipeSpaceData($spaceId);
            $this->importAllData($spaceId, $data, $currentUserId);

            DB::commit();

            ActivityLog::logSpace($spaceId, 'space.import', $currentUserId, 'space', $spaceId, [
                'source_exported_at' => $decoded['exported_at'] ?? null,
            ]);

            $this->setFlash('success', 'Import terminé avec succès. Les données de l\'espace ont été remplacées (membres conservés).');
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            $detail = ($e instanceof \InvalidArgumentException || $e instanceof \DomainException || config('app.debug'))
                ? $e->getMessage()
                : 'le fichier est incomplet ou incompatible.';
            $this->setFlash('danger', 'Import impossible : ' . $detail);
        }

        $this->redirect('/spaces/' . $id . '/edit');
    }

    private function applySpaceMetadataFromImport(int $spaceId, array $spaceData, int $currentUserId): void
    {
        $restrictions = $spaceData['restrictions'] ?? [];
        if (!is_array($restrictions)) {
            $restrictions = [];
        }
        $restrictions = array_filter($restrictions);

        $scheduledDeletionAt = $this->normalizeDateTime($spaceData['scheduled_deletion_at'] ?? null);

        $this->spaceModel->updateRow($spaceId, [
            'name'                  => (string) ($spaceData['name'] ?? 'Espace importé'),
            'description'           => (string) ($spaceData['description'] ?? ''),
            'restrictions'          => empty($restrictions) ? null : json_encode($restrictions, JSON_UNESCAPED_UNICODE),
            'restriction_reason'    => empty($restrictions) ? null : ($spaceData['restriction_reason'] ?? null),
            'restricted_by'         => empty($restrictions) ? null : $currentUserId,
            'restricted_at'         => empty($restrictions) ? null : $this->normalizeDateTime($spaceData['restricted_at'] ?? null),
            'scheduled_deletion_at' => $scheduledDeletionAt,
            'deletion_reason'       => $scheduledDeletionAt ? ($spaceData['deletion_reason'] ?? null) : null,
            'deletion_scheduled_by' => $scheduledDeletionAt ? $currentUserId : null,
        ]);
    }

    private function wipeSpaceData(int $spaceId): void
    {
        // Les membres (space_members) ne sont pas touches volontairement.
        foreach ([SpaceInvitation::class, SpaceInvite::class, MemberCard::class, Game::class, Competition::class, GameType::class, Player::class] as $model) {
            $model::query()->where('space_id', $spaceId)->delete();
        }
    }

    private function importAllData(int $spaceId, array $data, int $currentUserId): void
    {
        \App\Services\PlayerStats::markSpace($spaceId);
        $gameTypeMap = $this->importGameTypes($spaceId, $data['game_types'] ?? []);
        $playerMap = $this->importPlayers($spaceId, $data['players'] ?? []);

        [$competitionMap, $sessionMap] = $this->importCompetitions($spaceId, $currentUserId, $data['competitions'] ?? []);

        $this->importGames(
            $spaceId,
            $currentUserId,
            $data['games'] ?? [],
            $gameTypeMap,
            $playerMap,
            $competitionMap,
            $sessionMap
        );
    }

    private function importGameTypes(int $spaceId, array $rows): array
    {
        $map = [];

        // Charger les types globaux existants pour le remapping
        $existingGlobals = GameType::rows(GameType::query()->where('is_global', 1)->select('id', 'name', 'win_condition'));

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $oldId = (int) ($row['id'] ?? 0);
            if ($oldId <= 0) {
                continue;
            }

            // Type global : remapper vers le global existant par nom + win_condition
            if (!empty($row['is_global'])) {
                $matched = null;
                foreach ($existingGlobals as $eg) {
                    if ($eg['name'] === ($row['name'] ?? '') && $eg['win_condition'] === ($row['win_condition'] ?? '')) {
                        $matched = (int) $eg['id'];
                        break;
                    }
                }
                if ($matched !== null) {
                    $map[$oldId] = $matched;
                }
                // Si aucun global correspondant n'existe, on ignore (le type n'est pas disponible)
                continue;
            }

            // Type local : créer dans l'espace
            $map[$oldId] = (int) GameType::query()->insertGetId([
                'space_id'      => $spaceId,
                'name'          => (string) ($row['name'] ?? 'Type importé'),
                'description'   => $row['description'] ?? null,
                'win_condition' => (string) ($row['win_condition'] ?? 'highest_score'),
                'min_players'   => (int) ($row['min_players'] ?? 1),
                'max_players'   => isset($row['max_players']) ? (int) $row['max_players'] : null,
                'created_at'    => $this->normalizeDateTime($row['created_at'] ?? null) ?? date('Y-m-d H:i:s'),
                'updated_at'    => $this->normalizeDateTime($row['updated_at'] ?? null) ?? date('Y-m-d H:i:s'),
            ]);
        }

        return $map;
    }

    private function importPlayers(int $spaceId, array $rows): array
    {
        $map = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $oldId = (int) ($row['id'] ?? 0);
            if ($oldId <= 0) {
                continue;
            }

            $map[$oldId] = (int) Player::query()->insertGetId([
                'space_id'   => $spaceId,
                'name'       => (string) ($row['name'] ?? 'Joueur importé'),
                'user_id'    => null,
                'created_at' => $this->normalizeDateTime($row['created_at'] ?? null) ?? date('Y-m-d H:i:s'),
                'updated_at' => $this->normalizeDateTime($row['updated_at'] ?? null) ?? date('Y-m-d H:i:s'),
            ]);
        }

        return $map;
    }

    private function importCompetitions(int $spaceId, int $currentUserId, array $rows): array
    {
        $competitionMap = [];
        $sessionMap = [];

        foreach ($rows as $competition) {
            if (!is_array($competition)) {
                continue;
            }
            $oldCompetitionId = (int) ($competition['id'] ?? 0);
            if ($oldCompetitionId <= 0) {
                continue;
            }

            $newCompetitionId = (int) Competition::query()->insertGetId([
                'space_id'    => $spaceId,
                'name'        => (string) ($competition['name'] ?? 'Compétition importée'),
                'description' => $competition['description'] ?? null,
                'status'      => (string) ($competition['status'] ?? 'planned'),
                'starts_at'   => $this->normalizeDateTime($competition['starts_at'] ?? null) ?? date('Y-m-d H:i:s'),
                'ends_at'     => $this->normalizeDateTime($competition['ends_at'] ?? null) ?? date('Y-m-d H:i:s'),
                'created_by'  => $currentUserId,
                'created_at'  => $this->normalizeDateTime($competition['created_at'] ?? null) ?? date('Y-m-d H:i:s'),
                'updated_at'  => $this->normalizeDateTime($competition['updated_at'] ?? null) ?? date('Y-m-d H:i:s'),
            ]);
            $competitionMap[$oldCompetitionId] = $newCompetitionId;

            $sessions = $competition['sessions'] ?? [];
            foreach ($sessions as $session) {
                if (!is_array($session)) {
                    continue;
                }
                $oldSessionId = (int) ($session['id'] ?? 0);
                if ($oldSessionId <= 0) {
                    continue;
                }

                $sessionMap[$oldSessionId] = (int) CompetitionSession::query()->insertGetId([
                    'competition_id' => $newCompetitionId,
                    'session_number' => (int) ($session['session_number'] ?? 1),
                    'referee_name'   => (string) ($session['referee_name'] ?? 'Arbitre'),
                    'referee_email'  => $session['referee_email'] ?? null,
                    // Les mots de passe ne sont pas exportés : l'organisateur les réinitialise après import.
                    'password'       => CompetitionSession::hashPassword(CompetitionSession::generatePassword()),
                    'is_active'      => isset($session['is_active']) ? (int) $session['is_active'] : 1,
                    'is_locked'      => isset($session['is_locked']) ? (int) $session['is_locked'] : 0,
                    'created_at'     => $this->normalizeDateTime($session['created_at'] ?? null) ?? date('Y-m-d H:i:s'),
                ]);
            }
        }

        return [$competitionMap, $sessionMap];
    }

    private function importGames(
        int $spaceId,
        int $currentUserId,
        array $rows,
        array $gameTypeMap,
        array $playerMap,
        array $competitionMap,
        array $sessionMap
    ): void {
        $userModel = new User();

        foreach ($rows as $game) {
            if (!is_array($game)) {
                continue;
            }

            $oldGameTypeId = (int) ($game['game_type_id'] ?? 0);
            if (!isset($gameTypeMap[$oldGameTypeId])) {
                continue;
            }

            $oldCompetitionId = isset($game['competition_id']) ? (int) $game['competition_id'] : 0;
            $oldSessionId = isset($game['session_id']) ? (int) $game['session_id'] : 0;

            $newGameId = (int) Game::query()->insertGetId([
                'space_id'       => $spaceId,
                'competition_id' => $oldCompetitionId > 0 && isset($competitionMap[$oldCompetitionId]) ? $competitionMap[$oldCompetitionId] : null,
                'session_id'     => $oldSessionId > 0 && isset($sessionMap[$oldSessionId]) ? $sessionMap[$oldSessionId] : null,
                'game_type_id'   => $gameTypeMap[$oldGameTypeId],
                'status'         => (string) ($game['status'] ?? 'in_progress'),
                'started_at'     => $this->normalizeDateTime($game['started_at'] ?? null),
                'ended_at'       => $this->normalizeDateTime($game['ended_at'] ?? null),
                'notes'          => $game['notes'] ?? null,
                'created_by'     => $currentUserId,
                'created_at'     => $this->normalizeDateTime($game['created_at'] ?? null) ?? date('Y-m-d H:i:s'),
                'updated_at'     => $this->normalizeDateTime($game['updated_at'] ?? null) ?? date('Y-m-d H:i:s'),
            ]);

            // Joueurs de la partie
            foreach (($game['players'] ?? []) as $gp) {
                if (!is_array($gp)) {
                    continue;
                }
                $oldPlayerId = (int) ($gp['player_id'] ?? 0);
                if (!isset($playerMap[$oldPlayerId])) {
                    continue;
                }

                GamePlayer::query()->insert([
                    'game_id'      => $newGameId,
                    'player_id'    => $playerMap[$oldPlayerId],
                    'total_score'  => (float) ($gp['total_score'] ?? 0),
                    'rank'         => isset($gp['rank']) ? (int) $gp['rank'] : null,
                    'is_winner'    => isset($gp['is_winner']) ? (int) $gp['is_winner'] : 0,
                ]);
            }

            // Manches
            foreach (($game['rounds'] ?? []) as $round) {
                if (!is_array($round)) {
                    continue;
                }

                $newRoundId = (int) Round::query()->insertGetId([
                    'game_id'       => $newGameId,
                    'round_number'  => (int) ($round['round_number'] ?? 1),
                    'status'        => (string) ($round['status'] ?? 'in_progress'),
                    'started_at'    => $this->normalizeDateTime($round['started_at'] ?? null),
                    'ended_at'      => $this->normalizeDateTime($round['ended_at'] ?? null),
                    'created_at'    => $this->normalizeDateTime($round['created_at'] ?? null) ?? date('Y-m-d H:i:s'),
                    'updated_at'    => $this->normalizeDateTime($round['updated_at'] ?? null) ?? date('Y-m-d H:i:s'),
                ]);

                foreach (($round['scores'] ?? []) as $score) {
                    if (!is_array($score)) {
                        continue;
                    }
                    $oldPlayerId = (int) ($score['player_id'] ?? 0);
                    if (!isset($playerMap[$oldPlayerId])) {
                        continue;
                    }

                    RoundScore::query()->insert([
                        'round_id'  => $newRoundId,
                        'player_id' => $playerMap[$oldPlayerId],
                        'score'     => (float) ($score['score'] ?? 0),
                    ]);
                }

                foreach (($round['pauses'] ?? []) as $pause) {
                    if (!is_array($pause)) {
                        continue;
                    }
                    RoundPause::query()->insert([
                        'round_id'         => $newRoundId,
                        'paused_at'        => $this->normalizeDateTime($pause['paused_at'] ?? null) ?? date('Y-m-d H:i:s'),
                        'resumed_at'       => $this->normalizeDateTime($pause['resumed_at'] ?? null),
                        'duration_seconds' => isset($pause['duration_seconds']) ? (int) $pause['duration_seconds'] : null,
                    ]);
                }
            }

            // Commentaires
            foreach (($game['comments'] ?? []) as $comment) {
                if (!is_array($comment)) {
                    continue;
                }

                $username = trim((string) ($comment['author_username'] ?? ''));
                $userId = $currentUserId;
                $authorFound = false;
                if ($username !== '') {
                    $found = $userModel->findByUsername($username);
                    if ($found && !empty($found['id'])) {
                        $userId = (int) $found['id'];
                        $authorFound = true;
                    }
                }

                $content = (string) ($comment['content'] ?? '');
                if ($content === '') {
                    continue;
                }

                // Auteur inconnu sur cette instance : le commentaire est attribué à l'importateur, avec mention.
                if ($username !== '' && !$authorFound) {
                    $content = '[Importé - ' . $username . '] ' . $content;
                }

                Comment::query()->insert([
                    'game_id'     => $newGameId,
                    'user_id'     => $userId,
                    'content'     => $content,
                    'created_at'  => $this->normalizeDateTime($comment['created_at'] ?? null) ?? date('Y-m-d H:i:s'),
                    'updated_at'  => $this->normalizeDateTime($comment['updated_at'] ?? null) ?? date('Y-m-d H:i:s'),
                ]);
            }
        }
    }

    private function buildExportData(int $spaceId): array
    {
        // Types locaux de l'espace, puis types globaux utilisés par ses parties (sans doublons)
        $typeColumns = ['id', 'name', 'description', 'win_condition', 'min_players', 'max_players', 'is_global', 'created_at', 'updated_at'];
        $allGameTypes = GameType::rows(GameType::query()->where('space_id', $spaceId)->orderBy('id')->select($typeColumns));
        $existingIds = array_column($allGameTypes, 'id');
        $globalTypes = GameType::rows(GameType::query()
            ->from('game_types as gt')
            ->join('games as g', 'g.game_type_id', '=', 'gt.id')
            ->where('g.space_id', $spaceId)
            ->where('gt.is_global', 1)
            ->distinct()
            ->orderBy('gt.id')
            ->select(array_map(static fn (string $c): string => 'gt.' . $c, $typeColumns)));
        foreach ($globalTypes as $gt) {
            if (!in_array((int) $gt['id'], $existingIds, true)) {
                $allGameTypes[] = $gt;
            }
        }

        $players = Player::rows(Player::query()->where('space_id', $spaceId)->orderBy('id')->select('id', 'name', 'created_at', 'updated_at'));

        $competitions = Competition::rows(Competition::query()->where('space_id', $spaceId)->orderBy('id'));
        $sessionsByCompetition = collect(CompetitionSession::rows(CompetitionSession::query()
            ->whereIn('competition_id', array_column($competitions, 'id'))
            ->orderBy('session_number')
            ->orderBy('id')))
            ->groupBy('competition_id');
        foreach ($competitions as &$competition) {
            unset($competition['screen_token']); // lien secret de l'écran géant : jamais exporté
            $competition['sessions'] = $sessionsByCompetition->get($competition['id'], collect())
                ->map(static function (array $session): array {
                    unset($session['password']);
                    return $session;
                })
                ->values()
                ->all();
        }
        unset($competition);

        $games = Game::rows(Game::query()
            ->from('games as g')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->where('g.space_id', $spaceId)
            ->orderBy('g.id')
            ->select('g.*', 'gt.name as game_type_name', 'gt.win_condition')
            ->selectSub(GamePlayer::query()->from('game_players as gp')->selectRaw('COUNT(*)')->whereColumn('gp.game_id', 'g.id'), 'player_count'));
        $gameIds = array_column($games, 'id');

        $playersByGame = collect(GamePlayer::rows(GamePlayer::query()
            ->from('game_players as gp')
            ->join('players as p', 'p.id', '=', 'gp.player_id')
            ->whereIn('gp.game_id', $gameIds)
            ->orderBy('gp.id')
            ->select('gp.*', 'p.name as player_name')))
            ->groupBy('game_id');
        $rounds = Round::rows(Round::query()->whereIn('game_id', $gameIds)->orderBy('round_number')->orderBy('id'));
        $roundIds = array_column($rounds, 'id');
        $roundsByGame = collect($rounds)->groupBy('game_id');
        $scoresByRound = collect(RoundScore::rows(RoundScore::query()
            ->from('round_scores as rs')
            ->join('players as p', 'p.id', '=', 'rs.player_id')
            ->whereIn('rs.round_id', $roundIds)
            ->orderBy('rs.id')
            ->select('rs.*', 'p.name as player_name')))
            ->groupBy('round_id');
        $pausesByRound = collect(RoundPause::rows(RoundPause::query()->whereIn('round_id', $roundIds)->orderBy('paused_at')->orderBy('id')))
            ->groupBy('round_id');
        $commentsByGame = collect(Comment::rows(Comment::query()
            ->from('comments as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->whereIn('c.game_id', $gameIds)
            ->orderBy('c.id')
            ->select('c.id', 'c.game_id', 'c.content', 'c.created_at', 'c.updated_at', 'u.username as author_username')))
            ->groupBy('game_id');

        foreach ($games as &$game) {
            $gameId = $game['id'];
            $playersInGame = $playersByGame->get($gameId, collect())->values()->all();
            $game['players'] = $playersInGame;

            $gameRounds = $roundsByGame->get($gameId, collect())->values()->all();
            foreach ($gameRounds as &$round) {
                $scores = $scoresByRound->get($round['id'], collect())->values()->all();
                $round['scores'] = $scores;
                $round['pauses'] = $pausesByRound->get($round['id'], collect())->values()->all();
                $round['participants'] = array_map(
                    static fn(array $p): array => [
                        'player_id'   => (int) $p['player_id'],
                        'player_name' => $p['player_name'],
                    ],
                    $playersInGame
                );
                $round['ranking'] = $this->computeRoundRanking($scores, (string) $game['win_condition']);
            }
            unset($round);
            $game['rounds'] = $gameRounds;

            $game['comments'] = array_map(static function (array $comment): array {
                unset($comment['game_id']);
                return $comment;
            }, $commentsByGame->get($gameId, collect())->values()->all());
        }
        unset($game);

        return [
            'game_types'   => $allGameTypes,
            'players'      => $players,
            'competitions' => $competitions,
            'games'        => $games,
        ];
    }

    /**
     * Calcule un classement de manche a partir des scores exportes.
     */
    private function computeRoundRanking(array $scores, string $winCondition): array
    {
        if (empty($scores)) {
            return [];
        }

        usort($scores, function (array $a, array $b) use ($winCondition): int {
            $sa = (float) ($a['score'] ?? 0);
            $sb = (float) ($b['score'] ?? 0);
            if ($sa === $sb) {
                return strcmp((string) ($a['player_name'] ?? ''), (string) ($b['player_name'] ?? ''));
            }
            if ($winCondition === 'lowest_score' || $winCondition === 'ranking') {
                return $sa <=> $sb;
            }
            return $sb <=> $sa;
        });

        $ranked = [];
        $lastScore = null;
        $rank = 0;
        foreach ($scores as $idx => $s) {
            $score = (float) ($s['score'] ?? 0);
            if ($lastScore === null || $score !== $lastScore) {
                $rank = $idx + 1;
            }
            $lastScore = $score;

            $ranked[] = [
                'rank'        => $rank,
                'player_id'   => (int) ($s['player_id'] ?? 0),
                'player_name' => $s['player_name'] ?? '',
                'score'       => $score,
            ];
        }

        return $ranked;
    }

    private function computeChecksum(array $payloadCore): string
    {
        $normalized = $this->normalizeForChecksum($payloadCore);
        $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return hash('sha256', (string) $json);
    }

    /**
     * Enregistre un echec checksum et applique une restriction automatique
     * si 3 echecs sont detectes sur une fenetre d'1 heure.
     *
     * @return array{recent_failures:int,restricted_now:bool}
     */
    private function registerChecksumFailureAndMaybeRestrict(int $spaceId, int $userId): array
    {
        ActivityLog::logSpace(
            $spaceId,
            'space.import.checksum_invalid',
            $userId,
            'space',
            $spaceId,
            ['window_minutes' => self::CHECKSUM_FAIL_WINDOW_MINUTES]
        );

        $recentFailures = ActivityLog::query()
            ->where('scope', 'space')
            ->where('scope_id', $spaceId)
            ->where('action', 'space.import.checksum_invalid')
            ->where('created_at', '>=', now()->subMinutes(self::CHECKSUM_FAIL_WINDOW_MINUTES))
            ->count();
        $restrictedNow = false;

        if ($recentFailures >= self::CHECKSUM_FAIL_LIMIT) {
            $currentRestrictions = $this->spaceModel->getRestrictions($spaceId);
            if (empty($currentRestrictions['imports'])) {
                $currentRestrictions['imports'] = true;

                $space = $this->spaceModel->findRow($spaceId);
                $baseReason = trim((string) ($space['restriction_reason'] ?? ''));
                $autoReason = 'Blocage automatique de l\'import après 3 checksums invalides en 1 heure. Réactivation requise par l\'administration du site.';
                $reason = $baseReason !== '' ? ($baseReason . ' | ' . $autoReason) : $autoReason;

                $this->spaceModel->setRestrictions($spaceId, $currentRestrictions, $reason, $userId);

                ActivityLog::logSpace(
                    $spaceId,
                    'space.import.auto_restriction',
                    $userId,
                    'space',
                    $spaceId,
                    [
                        'recent_checksum_failures' => $recentFailures,
                        'threshold' => self::CHECKSUM_FAIL_LIMIT,
                        'window_minutes' => self::CHECKSUM_FAIL_WINDOW_MINUTES,
                    ]
                );

                $restrictedNow = true;
            }
        }

        return [
            'recent_failures' => $recentFailures,
            'restricted_now' => $restrictedNow,
        ];
    }

    private function normalizeForChecksum(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }

        if ($this->isAssoc($data)) {
            ksort($data);
            foreach ($data as $k => $v) {
                $data[$k] = $this->normalizeForChecksum($v);
            }
            return $data;
        }

        foreach ($data as $i => $v) {
            $data[$i] = $this->normalizeForChecksum($v);
        }
        return $data;
    }

    private function isAssoc(array $arr): bool
    {
        if ($arr === []) {
            return false;
        }
        return array_keys($arr) !== range(0, count($arr) - 1);
    }

    private function normalizeDateTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }
        try {
            $dt = new \DateTimeImmutable($str);
            return $dt->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
