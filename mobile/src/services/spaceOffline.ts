/**
 * Parties des espaces personnels hors connexion : création de partie, manches, scores, pause,
 * suppression de manche, finalisation et modification de joueur, appliquées localement puis
 * envoyées dans l'ordre (voir offline.ts / sync.ts).
 */

import { fetchGameDetails } from "./api";
import { cacheGameDetails, getCachedGameDetails, listSyncEntries } from "./db";
import { idRef, newLocalId, performMutation, requestSync, resolvedId, tokenScope, type MutationResult } from "./offline";
import type { Game, GameDetailsResponse, GamePlayer, Player, Round } from "../types/api";

/** Détails affichés : éventuellement modifiés sur le téléphone. */
export type LocalGameDetails = GameDetailsResponse & {
  _provisional?: boolean;
  /** Manches touchées hors ligne (marqueur « En attente »). */
  _pendingRounds?: number[];
};

export async function hasPending(token: string): Promise<boolean> {
  const scope = tokenScope(token);
  return scope ? (await listSyncEntries([scope], "pending")).length > 0 : false;
}

/**
 * Détails d'une partie : le serveur si rien n'attend, sinon l'état local. Une partie locale
 * déjà synchronisée est rouverte sous son vrai numéro.
 */
export async function loadGameDetails(
  token: string,
  spaceId: number,
  gameId: number
): Promise<{ details: LocalGameDetails; gameId: number; fromCache: boolean }> {
  let id = gameId;
  if (id < 0) id = (await resolvedId(id)) ?? id;
  const pending = await hasPending(token);
  if (id < 0 || pending) {
    const cached = (await getCachedGameDetails(spaceId, id)) as LocalGameDetails | null;
    if (pending) requestSync();
    if (cached) return { details: cached, gameId: id, fromCache: true };
    if (id < 0) throw new Error("Partie en attente de synchronisation introuvable sur ce téléphone.");
  }
  try {
    const details = await fetchGameDetails(token, spaceId, id);
    void cacheGameDetails(details, spaceId);
    return { details, gameId: id, fromCache: false };
  } catch (err) {
    const cached = (await getCachedGameDetails(spaceId, id)) as LocalGameDetails | null;
    if (cached && err instanceof TypeError) return { details: cached, gameId: id, fromCache: true };
    throw err;
  }
}

// ─── Classement provisoire ────────────────────────────────────────────────────

export function recomputeTotals(details: GameDetailsResponse): GameDetailsResponse {
  const wc = details.game.win_condition ?? "highest_score";
  const done = details.rounds.filter((r) => r.status === "completed");
  const players: GamePlayer[] = details.players.map((p) => {
    let total = 0;
    for (const r of done) {
      const v = details.round_scores[String(r.id)]?.[String(p.player_id)];
      if (typeof v === "number") total += wc === "win_loss" ? (v > 0 ? 1 : 0) : v;
    }
    return { ...p, total_score: total, rank: null };
  });
  if (done.length > 0) {
    const desc = wc === "highest_score" || wc === "win_loss";
    const sorted = [...players].sort((a, b) => (desc ? b.total_score - a.total_score : a.total_score - b.total_score));
    sorted.forEach((p, index) => {
      const prev = sorted[index - 1];
      p.rank = prev && prev.total_score === p.total_score ? prev.rank : index + 1;
    });
  }
  const completed = details.game.status === "completed";
  return { ...details, players: players.map((p) => ({ ...p, is_winner: completed && p.rank === 1 ? 1 : 0 })) };
}

function markPending(details: GameDetailsResponse & LocalGameDetails, roundIds: number[]): LocalGameDetails {
  return { ...details, _provisional: true, _pendingRounds: Array.from(new Set([...(details._pendingRounds ?? []), ...roundIds])) };
}

const gamePath = (spaceId: number, gameId: number) => `/api/spaces/${spaceId}/games/${idRef(gameId)}`;
const gameLabel = (details: GameDetailsResponse) =>
  `${details.game.game_type_name ?? "Partie"}${details.game.id > 0 ? ` n°${details.game.id}` : " (locale)"}`;

async function mutate<T>(
  token: string,
  spaceId: number,
  spec: Omit<Parameters<typeof performMutation>[0], "token">,
  local: () => LocalGameDetails
): Promise<{ result: MutationResult<T>; details: LocalGameDetails | null }> {
  const result = await performMutation<T>({ ...spec, token, context: { spaceId, ...(spec.context ?? {}) } });
  if (!result.queued) return { result, details: null };
  const details = local();
  await cacheGameDetails(details, spaceId);
  return { result, details };
}

// ─── Actions ──────────────────────────────────────────────────────────────────

export async function createGame(
  token: string,
  spaceId: number,
  payload: { gameTypeId: number; gameTypeName: string; winCondition: string; players: Player[]; notes?: string }
): Promise<{ gameId: number; queued: boolean; localGame?: Game; localDetails?: LocalGameDetails }> {
  const localId = newLocalId();
  const result = await performMutation<{ game: Game }>({
    token,
    method: "POST",
    path: `/api/spaces/${spaceId}/games`,
    body: { game_type_id: payload.gameTypeId, player_ids: payload.players.map((p) => p.id), notes: payload.notes ?? "" },
    label: `Nouvelle partie · ${payload.gameTypeName}`,
    produces: { localId, field: "game.id" },
    context: { spaceId, gameId: localId, kind: "game" },
  });
  if (!result.queued) return { gameId: result.data.game.id, queued: false };

  const now = new Date().toISOString();
  const game: Game = {
    id: localId,
    space_id: spaceId,
    game_type_id: payload.gameTypeId,
    game_type_name: payload.gameTypeName,
    status: "in_progress",
    created_at: now,
    notes: payload.notes || null,
    player_count: payload.players.length,
  };
  const details: LocalGameDetails = {
    success: true,
    game: { ...game, win_condition: payload.winCondition },
    players: payload.players.map((player, index) => ({
      id: -(index + 1),
      game_id: localId,
      player_id: player.id,
      player_name: player.name,
      total_score: 0,
      is_winner: 0,
      rank: null,
    })),
    rounds: [],
    round_scores: {},
    comments: [],
    can_comment: false,
    _provisional: true,
  };
  await cacheGameDetails(details, spaceId);
  return { gameId: localId, queued: true, localGame: game, localDetails: details };
}

export async function createRound(token: string, spaceId: number, details: LocalGameDetails) {
  const localId = newLocalId();
  const number = (details.rounds[details.rounds.length - 1]?.round_number ?? 0) + 1;
  return mutate<{ round: { id: number } }>(
    token,
    spaceId,
    {
      method: "POST",
      path: `${gamePath(spaceId, details.game.id)}/rounds`,
      body: {},
      label: `${gameLabel(details)} · nouvelle manche`,
      produces: { localId, field: "round.id" },
      context: { gameId: details.game.id, roundId: localId },
    },
    () => {
      const round: Round = { id: localId, game_id: details.game.id, round_number: number, status: "in_progress", _offlineStartedAt: Date.now() };
      return markPending({ ...details, rounds: [...details.rounds, round], game: { ...details.game, status: "in_progress" } }, [localId]);
    }
  ).then((r) => ({ ...r, roundId: r.result.queued ? localId : r.result.data.round.id }));
}

export async function saveScores(token: string, spaceId: number, details: LocalGameDetails, round: Round, scores: Record<number, number>) {
  const durationSeconds = round._offlineStartedAt ? Math.max(1, Math.floor((Date.now() - round._offlineStartedAt) / 1000)) : undefined;
  return mutate<unknown>(
    token,
    spaceId,
    {
      method: "PUT",
      path: `${gamePath(spaceId, details.game.id)}/rounds/${idRef(round.id)}/scores`,
      body: durationSeconds !== undefined && round.status !== "completed" ? { scores, duration_seconds: durationSeconds } : { scores },
      label: `${gameLabel(details)} · scores de la manche ${round.round_number}`,
      context: { gameId: details.game.id, roundId: round.id },
    },
    () =>
      markPending(
        recomputeTotals({
          ...details,
          rounds: details.rounds.map((r) => (r.id === round.id ? { ...r, status: "completed" } : r)),
          round_scores: { ...details.round_scores, [String(round.id)]: Object.fromEntries(Object.entries(scores).map(([k, v]) => [String(k), v])) },
        }),
        [round.id]
      )
  );
}

export async function setGameStatus(token: string, spaceId: number, details: LocalGameDetails, status: "in_progress" | "paused" | "completed") {
  const verb = status === "completed" ? "finalisation" : status === "paused" ? "mise en pause" : "reprise";
  return mutate<unknown>(
    token,
    spaceId,
    {
      method: "PUT",
      path: `${gamePath(spaceId, details.game.id)}/status`,
      body: { status },
      label: `${gameLabel(details)} · ${verb}`,
      context: { gameId: details.game.id },
    },
    () => {
      const next = { ...details, game: { ...details.game, status, ...(status === "completed" ? { ended_at: new Date().toISOString() } : {}) } };
      return markPending(status === "completed" ? recomputeTotals(next) : next, []);
    }
  );
}

export async function setRoundStatus(token: string, spaceId: number, details: LocalGameDetails, round: Round, status: "in_progress" | "paused") {
  return mutate<unknown>(
    token,
    spaceId,
    {
      method: "PUT",
      path: `${gamePath(spaceId, details.game.id)}/rounds/${idRef(round.id)}/status`,
      body: { status },
      label: `${gameLabel(details)} · manche ${round.round_number} ${status === "paused" ? "en pause" : "reprise"}`,
      context: { gameId: details.game.id, roundId: round.id },
    },
    () => markPending({ ...details, rounds: details.rounds.map((r) => (r.id === round.id ? { ...r, status } : r)) }, [round.id])
  );
}

export async function deleteRound(token: string, spaceId: number, details: LocalGameDetails, round: Round) {
  return mutate<unknown>(
    token,
    spaceId,
    {
      method: "DELETE",
      path: `${gamePath(spaceId, details.game.id)}/rounds/${idRef(round.id)}`,
      label: `${gameLabel(details)} · suppression de la manche ${round.round_number}`,
      context: { gameId: details.game.id, roundId: round.id },
    },
    () => {
      const roundScores = { ...details.round_scores };
      delete roundScores[String(round.id)];
      return markPending(recomputeTotals({ ...details, rounds: details.rounds.filter((r) => r.id !== round.id), round_scores: roundScores }), []);
    }
  );
}

export async function updatePlayer(token: string, spaceId: number, player: Player, payload: { name: string; userId?: number | null }) {
  return performMutation<{ player: Player }>({
    token,
    method: "PUT",
    path: `/api/spaces/${spaceId}/players/${player.id}`,
    body: { name: payload.name, user_id: payload.userId ?? null },
    label: `Joueur « ${payload.name} » modifié`,
    context: { spaceId, playerId: player.id, kind: "player" },
  });
}
