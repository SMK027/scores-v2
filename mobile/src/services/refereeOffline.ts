/**
 * Arbitrage hors connexion : saisie complète (parties, manches, scores, corrections, suppression,
 * finalisation) appliquée localement puis envoyée dans l'ordre au retour du réseau.
 *
 * L'état local est rangé sous les mêmes clés de cache que les lectures du serveur
 * (/api/referee/dashboard, /api/referee/games/{id}) : un écran relu hors ligne retrouve ses modifications.
 * Tant que des actions attendent, le classement affiché est calculé sur le téléphone (« provisoire »).
 */

import { refereeDashboard, refereeGetGame, responseCacheKey } from "./api";
import { getCachedResponse, listSyncEntries, putCachedResponse } from "./db";
import { idRef, newLocalId, performMutation, requestSync, resolvedId, tokenScope, type MutationResult } from "./offline";
import type { RefereeDashboardResponse, RefereeGame, RefereeGameDetail, RefereeGamePlayer, RefereeRound, RefereeRoundScore } from "../types/api";

/** Partie telle qu'affichée : éventuellement modifiée localement. */
export type LocalRefereeGame = RefereeGameDetail & {
  /** Modifications locales pas encore confirmées par le serveur. */
  _provisional?: boolean;
  /** Manches touchées hors ligne (marqueur « En attente »). */
  _pendingRounds?: number[];
};

export type LocalRefereeDashboard = Omit<RefereeDashboardResponse, "games"> & { games: (RefereeGame & { _pending?: boolean })[] };

const DASHBOARD_PATH = "/api/referee/dashboard";
const gamePath = (gameId: number) => `/api/referee/games/${gameId}`;

async function readLocal<T>(token: string, path: string): Promise<T | null> {
  const key = responseCacheKey(path, token);
  if (!key) return null;
  return (await getCachedResponse<T>(key))?.data ?? null;
}

async function writeLocal(token: string, path: string, data: unknown): Promise<void> {
  const key = responseCacheKey(path, token);
  if (key) await putCachedResponse(key, data);
}

export async function hasPendingActions(token: string): Promise<boolean> {
  const scope = tokenScope(token);
  if (!scope) return false;
  return (await listSyncEntries([scope], "pending")).length > 0;
}

/**
 * Tableau de bord : le serveur si rien n'attend, sinon l'état local (le serveur ne connaît pas
 * encore les actions en file). Coupure réseau : le cache, servi par api.ts.
 */
export async function loadDashboard(token: string): Promise<{ data: LocalRefereeDashboard; local: boolean }> {
  if (await hasPendingActions(token)) {
    const local = await readLocal<LocalRefereeDashboard>(token, DASHBOARD_PATH);
    requestSync();
    if (local) return { data: local, local: true };
  }
  return { data: await refereeDashboard(token), local: false };
}

/** Partie : même règle ; un identifiant local déjà synchronisé est remplacé par le vrai. */
export async function loadGame(token: string, gameId: number): Promise<{ game: LocalRefereeGame; gameId: number; local: boolean }> {
  let id = gameId;
  if (id < 0) id = (await resolvedId(id)) ?? id;
  const pending = await hasPendingActions(token);
  if (id < 0 || pending) {
    const local = await readLocal<LocalRefereeGame>(token, gamePath(id));
    if (pending) requestSync();
    if (local) return { game: local, gameId: id, local: true };
    if (id < 0) throw new Error("Partie locale introuvable sur ce téléphone.");
  }
  const res = await refereeGetGame(token, id);
  return { game: res.game, gameId: id, local: false };
}

// ─── Classement provisoire ────────────────────────────────────────────────────

export function recomputeStandings(game: RefereeGameDetail): RefereeGameDetail {
  const wc = game.win_condition;
  const done = (game.rounds ?? []).filter((r) => r.status === "completed");
  const players: RefereeGamePlayer[] = game.players.map((p): RefereeGamePlayer => {
    if (done.length === 0) return { ...p, total_score: null, wins: null, rank: null };
    let total = 0;
    let wins = 0;
    for (const r of done) {
      const s = r.scores.find((x) => x.player_id === p.player_id);
      if (!s || s.score === null) continue;
      if (wc === "win_loss") {
        if (s.score > 0) wins++;
      } else {
        total += s.score;
      }
    }
    return wc === "win_loss" ? { ...p, total_score: wins, wins, rank: null } : { ...p, total_score: total, wins: null, rank: null };
  });

  if (done.length > 0) {
    const desc = wc === "highest_score" || wc === "win_loss";
    const sorted = [...players].sort((a, b) => (desc ? (b.total_score ?? 0) - (a.total_score ?? 0) : (a.total_score ?? 0) - (b.total_score ?? 0)));
    sorted.forEach((p, index) => {
      const prev = sorted[index - 1];
      p.rank = prev && prev.total_score === p.total_score ? prev.rank : index + 1;
    });
  }
  return { ...game, players, round_count: (game.rounds ?? []).length, player_count: game.players.length };
}

function summarize(game: LocalRefereeGame): RefereeGame & { _pending?: boolean } {
  const rounds = game.rounds ?? [];
  const open = [...rounds].reverse().find((r) => r.status !== "completed");
  const leader = [...game.players].sort((a, b) => (a.rank ?? 99) - (b.rank ?? 99))[0];
  return {
    id: game.id,
    game_type_id: game.game_type_id,
    game_type_name: game.game_type_name,
    win_condition: game.win_condition,
    status: game.status,
    notes: game.notes,
    created_at: game.created_at,
    ended_at: game.ended_at,
    player_count: game.players.length,
    round_count: rounds.length,
    active_round: open ? { id: open.id, round_number: open.round_number, status: open.status as "in_progress" | "paused" } : null,
    leader: leader && leader.rank !== null ? { name: leader.name, total_score: leader.total_score } : null,
    _pending: true,
  };
}

/** Enregistre l'état local de la partie et sa ligne du tableau de bord. */
async function storeLocal(token: string, game: LocalRefereeGame): Promise<void> {
  await writeLocal(token, gamePath(game.id), game);
  const dash = await readLocal<LocalRefereeDashboard>(token, DASHBOARD_PATH);
  if (dash) {
    const summary = summarize(game);
    const exists = dash.games.some((g) => g.id === game.id);
    const games = exists ? dash.games.map((g) => (g.id === game.id ? summary : g)) : [summary, ...dash.games];
    await writeLocal(token, DASHBOARD_PATH, { ...dash, games });
  }
}

const nowIso = () => new Date().toISOString();

function markPending(game: LocalRefereeGame, roundIds: number[]): LocalRefereeGame {
  return { ...game, _provisional: true, _pendingRounds: Array.from(new Set([...(game._pendingRounds ?? []), ...roundIds])) };
}

/** Écriture d'arbitrage : en ligne, renvoie la réponse ; en file, applique `local` et l'enregistre. */
async function mutate<T>(
  token: string,
  spec: Omit<Parameters<typeof performMutation>[0], "token">,
  local: () => LocalRefereeGame | null
): Promise<{ result: MutationResult<T>; game: LocalRefereeGame | null }> {
  const result = await performMutation<T>({ ...spec, token });
  if (!result.queued) return { result, game: null };
  const game = local();
  if (game) await storeLocal(token, game);
  return { result, game };
}

// ─── Actions ──────────────────────────────────────────────────────────────────

export async function createGame(
  token: string,
  dashboard: RefereeDashboardResponse,
  gameTypeId: number,
  playerIds: number[],
  notes?: string
): Promise<{ gameId: number; queued: boolean }> {
  const localId = newLocalId();
  const type = dashboard.game_types.find((t) => t.id === gameTypeId);
  const result = await performMutation<{ game: RefereeGameDetail }>({
    token,
    method: "POST",
    path: "/api/referee/games",
    body: { game_type_id: gameTypeId, player_ids: playerIds, notes: notes ?? "" },
    label: `Nouvelle partie · ${type?.name ?? "jeu"}`,
    produces: { localId, field: "game.id" },
    context: { kind: "referee-game", gameId: localId },
  });
  if (!result.queued) return { gameId: result.data.game.id, queued: false };

  const game: LocalRefereeGame = {
    id: localId,
    game_type_id: gameTypeId,
    game_type_name: type?.name ?? "Partie",
    win_condition: type?.win_condition ?? "highest_score",
    status: "in_progress",
    notes: notes ?? null,
    created_at: nowIso(),
    ended_at: null,
    player_count: playerIds.length,
    round_count: 0,
    players: playerIds.map((id) => ({
      player_id: id,
      name: dashboard.players.find((p) => p.id === id)?.name ?? `Joueur ${id}`,
      total_score: null,
      wins: null,
      rank: null,
    })),
    rounds: [],
    _provisional: true,
  };
  await storeLocal(token, game);
  return { gameId: localId, queued: true };
}

const gameSeg = (game: RefereeGameDetail) => `/api/referee/games/${idRef(game.id)}`;

function newRound(game: RefereeGameDetail, id: number): RefereeRound {
  const last = (game.rounds ?? [])[(game.rounds ?? []).length - 1];
  return { id, round_number: (last?.round_number ?? 0) + 1, status: "in_progress", started_at: nowIso(), ended_at: null, play_seconds: 0, scores: [] };
}

export async function createRound(token: string, game: LocalRefereeGame) {
  const localId = newLocalId();
  return mutate<{ round: RefereeRound }>(
    token,
    {
      method: "POST",
      path: `${gameSeg(game)}/rounds`,
      label: `Partie n°${game.id > 0 ? game.id : "locale"} · nouvelle manche`,
      produces: { localId, field: "round.id" },
      context: { kind: "referee-round", gameId: game.id, roundId: localId },
    },
    () => markPending(recomputeStandings({ ...game, rounds: [...(game.rounds ?? []), newRound(game, localId)] }), [localId])
  );
}

export async function saveScores(token: string, game: LocalRefereeGame, round: RefereeRound, scores: Record<number, number | null>, next: boolean) {
  const nextId = next ? newLocalId() : null;
  return mutate<{ next_round?: RefereeRound | null; scores: RefereeRoundScore[] }>(
    token,
    {
      method: "POST",
      path: `${gameSeg(game)}/rounds/${idRef(round.id)}/scores`,
      body: { scores, next_round: next },
      label: `Partie n°${game.id > 0 ? game.id : "locale"} · scores de la manche ${round.round_number}${next ? " + suivante" : ""}`,
      ...(nextId !== null ? { produces: { localId: nextId, field: "next_round.id" } } : {}),
      context: { kind: "referee-scores", gameId: game.id, roundId: round.id },
    },
    () => {
      const updated: RefereeRound = {
        ...round,
        status: "completed",
        ended_at: round.ended_at ?? nowIso(),
        scores: Object.entries(scores)
          .filter(([, v]) => v !== null)
          .map(([pid, v]) => ({ player_id: Number(pid), score: v, won: game.win_condition === "win_loss" ? (v ?? 0) > 0 : null, rank: game.win_condition === "ranking" ? v : null })),
      };
      let rounds = (game.rounds ?? []).map((r) => (r.id === round.id ? updated : r));
      const touched = [round.id];
      if (nextId !== null) {
        rounds = [...rounds, newRound({ ...game, rounds }, nextId)];
        touched.push(nextId);
      }
      return markPending(recomputeStandings({ ...game, rounds }), touched);
    }
  );
}

export async function setRoundStatus(token: string, game: LocalRefereeGame, round: RefereeRound, status: "in_progress" | "paused", playSeconds: number) {
  return mutate<{ round: RefereeRound }>(
    token,
    {
      method: "POST",
      path: `${gameSeg(game)}/rounds/${idRef(round.id)}/status`,
      body: { status },
      label: `Partie n°${game.id > 0 ? game.id : "locale"} · manche ${round.round_number} ${status === "paused" ? "en pause" : "reprise"}`,
      context: { kind: "referee-round-status", gameId: game.id, roundId: round.id },
    },
    () =>
      markPending(
        { ...game, rounds: (game.rounds ?? []).map((r) => (r.id === round.id ? { ...r, status, play_seconds: Math.floor(playSeconds) } : r)) },
        [round.id]
      )
  );
}

export async function deleteRound(token: string, game: LocalRefereeGame, round: RefereeRound, reason: string) {
  return mutate<{ message: string }>(
    token,
    {
      method: "DELETE",
      path: `${gameSeg(game)}/rounds/${idRef(round.id)}`,
      body: { reason },
      label: `Partie n°${game.id > 0 ? game.id : "locale"} · suppression de la manche ${round.round_number}`,
      context: { kind: "referee-round-delete", gameId: game.id, roundId: round.id },
    },
    () => markPending(recomputeStandings({ ...game, rounds: (game.rounds ?? []).filter((r) => r.id !== round.id) }), [])
  );
}

export async function completeGame(token: string, game: LocalRefereeGame) {
  return mutate<{ message: string }>(
    token,
    {
      method: "POST",
      path: `${gameSeg(game)}/complete`,
      label: `Partie n°${game.id > 0 ? game.id : "locale"} · finalisation`,
      context: { kind: "referee-complete", gameId: game.id },
    },
    () => markPending({ ...recomputeStandings(game), status: "completed", ended_at: nowIso() }, [])
  );
}
