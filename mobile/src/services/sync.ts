/**
 * Synchronisation de la file d'attente hors connexion (sync_queue) via POST /api/sync.
 *
 * - Les actions d'une même portée (compte ou session d'arbitrage) partent dans l'ordre, par lots.
 * - Chaque action porte sa clé d'idempotence : un renvoi après coupure ne crée aucun doublon.
 * - Échec passager (réseau, 401, 5xx, pause d'arbitrage) : la synchronisation s'arrête, l'action reste en attente.
 * - Refus définitif (conflit, validation) : l'action passe dans la liste des échecs, visible dans la page
 *   Synchronisation (Réessayer / Supprimer). Les actions qui en dépendent échouent aussi (424).
 */

import { ApiError, postSyncBatch, type SyncBatchResult } from "./api";
import {
  clearLegacyQueue,
  deleteSyncEntries,
  getQueue,
  insertSyncEntry,
  getIdMappings,
  listSyncEntries,
  markSyncEntryFailed,
  noteSyncEntryRetry,
  putIdMappings,
  resetSyncEntries,
  type SyncEntry,
} from "./db";
import { emitOfflineEvent, idRef, isNetworkError, newIdempotencyKey, newLocalId, refName, refsIn } from "./offline";

const BATCH_SIZE = 25;

export type ScopeSyncOutcome = {
  scope: string;
  synced: number;
  failed: number;
  /** La synchronisation s'est arrêtée sur une erreur passagère (réseau, serveur, session). */
  stoppedReason: string | null;
  /** Le jeton de cette portée n'est plus accepté : reconnexion nécessaire. */
  authRequired: boolean;
};

function isTransient(status: number, body: Record<string, unknown> | null): boolean {
  if ([401, 408, 423, 425, 429].includes(status) || status >= 500) return true;
  if (status === 409 && body?.code === "idempotency_in_progress") return true;
  if (status === 403 && (body?.paused === true || body?.competition_paused === true)) return true;
  return false;
}

function messageOf(status: number, body: Record<string, unknown> | null): string {
  const msg = typeof body?.message === "string" ? body.message : null;
  const errors = Array.isArray(body?.errors) ? (body.errors as unknown[]).filter((e) => typeof e === "string").join(" ") : null;
  if (msg || errors) return (msg ?? errors) as string;
  if (status === 424) return "Dépend d'une action qui n'a pas pu être envoyée.";
  if (status === 401) return "Session expirée : reconnectez-vous pour envoyer cette action.";
  if (status === 403 && body?.paused === true) return "Session d'arbitrage en pause.";
  if (status === 403 && body?.competition_paused === true) return "Compétition en pause.";
  if (status >= 500) return "Serveur indisponible.";
  return `Refusé par le serveur (${status}).`;
}

function entryRefs(entry: SyncEntry): string[] {
  return refsIn(entry.path + (entry.body === undefined ? "" : JSON.stringify(entry.body)));
}

/** Envoie les actions en attente d'une portée avec le jeton correspondant. */
export async function syncScope(scope: string, token: string): Promise<ScopeSyncOutcome> {
  const outcome: ScopeSyncOutcome = { scope, synced: 0, failed: 0, stoppedReason: null, authRequired: false };

  // Boucle par lots : chaque tour relit la file (des actions ont pu s'ajouter entre-temps).
  for (let guard = 0; guard < 40; guard++) {
    const pending = await listSyncEntries([scope], "pending");
    if (pending.length === 0) break;
    const batch = pending.slice(0, BATCH_SIZE);

    const neededRefs = Array.from(new Set(batch.flatMap(entryRefs)));
    const knownRefs = await getIdMappings(neededRefs);

    let res: SyncBatchResult;
    try {
      res = await postSyncBatch(
        token,
        batch.map((e) => ({
          key: e.key,
          method: e.method,
          path: e.path,
          ...(e.body === undefined ? {} : { body: e.body }),
          ...(e.producesRef && e.producesField ? { produces: { ref: e.producesRef, field: e.producesField } } : {}),
        })),
        knownRefs
      );
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        outcome.authRequired = true;
        outcome.stoppedReason = "Session expirée : reconnectez-vous pour envoyer les actions en attente.";
      } else if (err instanceof ApiError && err.status === 404) {
        outcome.stoppedReason = "Le serveur ne prend pas encore en charge la synchronisation.";
      } else if (err instanceof ApiError && err.status < 500 && err.status !== 429) {
        outcome.stoppedReason = err.message;
      } else {
        outcome.stoppedReason = isNetworkError(err) ? "Réseau indisponible." : "Serveur indisponible.";
      }
      break;
    }

    if (res.refs && Object.keys(res.refs).length > 0) {
      await putIdMappings(scope, res.refs);
    }

    const done: SyncEntry[] = [];
    let stopped = false;
    for (let i = 0; i < res.results.length; i++) {
      const entry = batch[i];
      const result = res.results[i];
      if (!entry || !result || result.key !== entry.key) break;
      if (result.status >= 200 && result.status < 300) {
        done.push(entry);
        continue;
      }
      const message = messageOf(result.status, result.body);
      if (isTransient(result.status, result.body)) {
        await noteSyncEntryRetry(entry.id, message, result.status);
        outcome.stoppedReason = message;
        outcome.authRequired = result.status === 401;
        stopped = true;
        break;
      }
      await markSyncEntryFailed(entry.id, message, result.status);
      outcome.failed++;
    }

    await deleteSyncEntries(done.map((e) => e.id));
    outcome.synced += done.length;
    if (done.length > 0 || outcome.failed > 0) {
      emitOfflineEvent({ type: "sync-applied", scope, entries: done, refs: res.refs ?? {} });
      emitOfflineEvent({ type: "queue-changed" });
    }

    // Résultats incomplets sans arrêt explicite : on ne boucle pas indéfiniment.
    if (stopped || res.stopped || res.results.length < batch.length) {
      if (!outcome.stoppedReason && res.stopped) outcome.stoppedReason = "Synchronisation interrompue.";
      break;
    }
  }

  return outcome;
}

/** Actions qui citent l'objet créé par `entry` (directement ou en cascade). */
function dependentsOf(entry: SyncEntry, all: SyncEntry[]): SyncEntry[] {
  const produced = new Set<string>(entry.producesRef ? [entry.producesRef] : []);
  const out: SyncEntry[] = [];
  for (const e of all) {
    if (e.id <= entry.id) continue;
    if (entryRefs(e).some((r) => produced.has(r))) {
      out.push(e);
      if (e.producesRef) produced.add(e.producesRef);
    }
  }
  return out;
}

/** Remet une action en échec dans la file, avec celles qui en dépendaient. */
export async function retrySyncEntry(entry: SyncEntry): Promise<void> {
  const all = await listSyncEntries([entry.scope]);
  const deps = dependentsOf(entry, all).filter((e) => e.status === "failed" && e.errorStatus === 424);
  await resetSyncEntries([entry.id, ...deps.map((e) => e.id)]);
  emitOfflineEvent({ type: "queue-changed" });
}

export async function retryAllFailed(scopes: string[]): Promise<void> {
  const failed = await listSyncEntries(scopes, "failed");
  await resetSyncEntries(failed.map((e) => e.id));
  emitOfflineEvent({ type: "queue-changed" });
}

/** Supprime une action et celles qui en dépendent (elles ne pourraient plus aboutir). */
export async function deleteSyncEntry(entry: SyncEntry): Promise<number> {
  const all = await listSyncEntries([entry.scope]);
  const ids = [entry.id, ...dependentsOf(entry, all).map((e) => e.id)];
  await deleteSyncEntries(ids);
  emitOfflineEvent({ type: "queue-changed" });
  return ids.length;
}

export function countDependents(entry: SyncEntry, all: SyncEntry[]): number {
  return dependentsOf(entry, all).length;
}

/**
 * Anciennes versions : la file « offline_queue » n'était liée à aucun compte.
 * Ses actions sont reprises une fois dans sync_queue, sous le compte connecté.
 */
export async function migrateLegacyQueue(scope: string): Promise<void> {
  const legacy = await getQueue().catch(() => []);
  if (legacy.length === 0) return;
  const locals = new Map<string, number>();
  const ref = (id: number | string): number | string => {
    if (typeof id === "number") return id;
    const local = locals.get(id);
    return local === undefined ? id : idRef(local);
  };
  for (const { action } of legacy) {
    const key = newIdempotencyKey();
    if (action.type === "create_game") {
      const localId = newLocalId();
      locals.set(action.tempId, localId);
      await insertSyncEntry({
        scope,
        key,
        label: "Nouvelle partie",
        method: "POST",
        path: `/api/spaces/${action.spaceId}/games`,
        body: { game_type_id: action.gameTypeId, player_ids: action.playerIds, notes: action.notes ?? "" },
        producesRef: refName(localId),
        producesField: "game.id",
        context: { spaceId: action.spaceId, gameId: localId },
      });
    } else if (action.type === "create_round") {
      const localId = newLocalId();
      locals.set(action.tempId, localId);
      await insertSyncEntry({
        scope,
        key,
        label: "Nouvelle manche",
        method: "POST",
        path: `/api/spaces/${action.spaceId}/games/${ref(action.gameId)}/rounds`,
        body: {},
        producesRef: refName(localId),
        producesField: "round.id",
        context: { spaceId: action.spaceId, roundId: localId },
      });
    } else if (action.type === "update_scores") {
      const scores: Record<number, number> = {};
      for (const [pid, score] of Object.entries(action.scores)) if (score !== null) scores[Number(pid)] = score;
      await insertSyncEntry({
        scope,
        key,
        label: "Scores d'une manche",
        method: "PUT",
        path: `/api/spaces/${action.spaceId}/games/${ref(action.gameId)}/rounds/${ref(action.roundId)}/scores`,
        body: action.durationSeconds !== undefined ? { scores, duration_seconds: action.durationSeconds } : { scores },
        context: { spaceId: action.spaceId },
      });
    }
  }
  await clearLegacyQueue();
  emitOfflineEvent({ type: "queue-changed" });
}
