/**
 * Service SQLite local — cache hors connexion
 *
 * Tables :
 *  - cached_spaces       : liste des espaces + rôle utilisateur
 *  - cached_game_types   : types de jeux (space_id NULL = global)
 *  - cached_players      : joueurs par espace
 *  - offline_queue       : actions en attente de synchronisation
 */

import * as SQLite from "expo-sqlite";
import type { Game, GameDetailsResponse, GameType, Player, Space, User } from "../types/api";

// ─── Types session offline ────────────────────────────────────────────────────

export type AuthSession = {
  token: string;
  refreshToken: string | null;
  expiresAt: number; // timestamp ms
  user: User;
  savedAt: number;   // timestamp ms
};

// ─── Types internes ───────────────────────────────────────────────────────────

export type QueueAction =
  | { type: "create_game"; spaceId: number; gameTypeId: number; playerIds: number[]; notes?: string; tempId: string }
  | { type: "create_round"; spaceId: number; gameId: number | string; tempId: string }
  | { type: "update_scores"; spaceId: number; gameId: number | string; roundId: number | string; scores: Record<number, number | null>; durationSeconds?: number };

export type QueueEntry = {
  id: number;
  action: QueueAction;
  createdAt: number;
  attempts: number;
};

// ─── Initialisation ───────────────────────────────────────────────────────────

let _db: SQLite.SQLiteDatabase | null = null;

export async function getDb(): Promise<SQLite.SQLiteDatabase> {
  if (_db) return _db;
  _db = await SQLite.openDatabaseAsync("scores_offline.db");
  await initSchema(_db);
  return _db;
}

async function initSchema(db: SQLite.SQLiteDatabase): Promise<void> {
  await db.execAsync(`
    PRAGMA journal_mode = WAL;

    CREATE TABLE IF NOT EXISTS cached_spaces (
      id         INTEGER PRIMARY KEY,
      name       TEXT    NOT NULL,
      user_role  TEXT    NOT NULL,
      data_json  TEXT    NOT NULL,
      cached_at  INTEGER NOT NULL
    );

    CREATE TABLE IF NOT EXISTS cached_game_types (
      id         INTEGER PRIMARY KEY,
      space_id   INTEGER,
      data_json  TEXT    NOT NULL,
      cached_at  INTEGER NOT NULL
    );

    CREATE TABLE IF NOT EXISTS cached_players (
      id         INTEGER PRIMARY KEY,
      space_id   INTEGER NOT NULL,
      data_json  TEXT    NOT NULL,
      cached_at  INTEGER NOT NULL
    );

    CREATE TABLE IF NOT EXISTS cached_games (
      id         INTEGER PRIMARY KEY,
      space_id   INTEGER NOT NULL,
      data_json  TEXT    NOT NULL,
      cached_at  INTEGER NOT NULL
    );

    CREATE TABLE IF NOT EXISTS cached_game_details (
      game_id    INTEGER PRIMARY KEY,
      space_id   INTEGER NOT NULL,
      data_json  TEXT    NOT NULL,
      cached_at  INTEGER NOT NULL
    );

    CREATE TABLE IF NOT EXISTS offline_queue (
      id          INTEGER PRIMARY KEY AUTOINCREMENT,
      action_json TEXT    NOT NULL,
      created_at  INTEGER NOT NULL,
      attempts    INTEGER NOT NULL DEFAULT 0
    );

    CREATE TABLE IF NOT EXISTS sync_queue (
      id             INTEGER PRIMARY KEY AUTOINCREMENT,
      scope          TEXT    NOT NULL,
      idem_key       TEXT    NOT NULL,
      label          TEXT    NOT NULL,
      method         TEXT    NOT NULL,
      path           TEXT    NOT NULL,
      body_json      TEXT,
      produces_ref   TEXT,
      produces_field TEXT,
      status         TEXT    NOT NULL DEFAULT 'pending',
      attempts       INTEGER NOT NULL DEFAULT 0,
      last_error     TEXT,
      error_status   INTEGER,
      context_json   TEXT,
      created_at     INTEGER NOT NULL
    );
    CREATE INDEX IF NOT EXISTS sync_queue_scope ON sync_queue (scope, status, id);

    CREATE TABLE IF NOT EXISTS id_map (
      ref        TEXT    PRIMARY KEY,
      real_id    INTEGER NOT NULL,
      scope      TEXT    NOT NULL,
      created_at INTEGER NOT NULL
    );

    CREATE TABLE IF NOT EXISTS cached_responses (
      cache_key  TEXT    PRIMARY KEY,
      data_json  TEXT    NOT NULL,
      cached_at  INTEGER NOT NULL
    );

    CREATE TABLE IF NOT EXISTS referee_tokens (
      scope        TEXT    PRIMARY KEY,
      token        TEXT    NOT NULL,
      session_json TEXT    NOT NULL,
      expires_at   INTEGER NOT NULL
    );

    CREATE TABLE IF NOT EXISTS auth_session (
      id            INTEGER PRIMARY KEY CHECK (id = 1),
      token         TEXT    NOT NULL,
      refresh_token TEXT,
      expires_at    INTEGER NOT NULL,
      user_json     TEXT    NOT NULL,
      saved_at      INTEGER NOT NULL
    );
  `);
}

// ─── Cache : espaces ──────────────────────────────────────────────────────────

export async function cacheSpaces(spaces: Space[]): Promise<void> {
  const db = await getDb();
  const now = Date.now();
  await db.withTransactionAsync(async () => {
    await db.runAsync("DELETE FROM cached_spaces");
    for (const space of spaces) {
      await db.runAsync(
        "INSERT OR REPLACE INTO cached_spaces (id, name, user_role, data_json, cached_at) VALUES (?, ?, ?, ?, ?)",
        space.id,
        space.name,
        space.user_role ?? "member",
        JSON.stringify(space),
        now,
      );
    }
  });
}

export async function getCachedSpaces(): Promise<Space[]> {
  const db = await getDb();
  const rows = await db.getAllAsync<{ data_json: string }>("SELECT data_json FROM cached_spaces");
  return rows.map((r) => JSON.parse(r.data_json) as Space);
}

// ─── Cache : types de jeux ────────────────────────────────────────────────────

export async function cacheGameTypes(gameTypes: GameType[], spaceId: number | null): Promise<void> {
  const db = await getDb();
  const now = Date.now();
  await db.withTransactionAsync(async () => {
    if (spaceId !== null) {
      await db.runAsync("DELETE FROM cached_game_types WHERE space_id = ?", spaceId);
    } else {
      await db.runAsync("DELETE FROM cached_game_types WHERE space_id IS NULL");
    }
    for (const gt of gameTypes) {
      await db.runAsync(
        "INSERT OR REPLACE INTO cached_game_types (id, space_id, data_json, cached_at) VALUES (?, ?, ?, ?)",
        gt.id,
        spaceId,
        JSON.stringify(gt),
        now,
      );
    }
  });
}

export async function getCachedGameTypes(spaceId: number | null): Promise<GameType[]> {
  const db = await getDb();
  let rows: { data_json: string }[];
  if (spaceId !== null) {
    rows = await db.getAllAsync<{ data_json: string }>(
      "SELECT data_json FROM cached_game_types WHERE space_id = ?",
      spaceId,
    );
  } else {
    rows = await db.getAllAsync<{ data_json: string }>(
      "SELECT data_json FROM cached_game_types WHERE space_id IS NULL",
    );
  }
  return rows.map((r) => JSON.parse(r.data_json) as GameType);
}

// ─── Cache : joueurs ──────────────────────────────────────────────────────────

export async function cachePlayers(players: Player[], spaceId: number): Promise<void> {
  const db = await getDb();
  const now = Date.now();
  await db.withTransactionAsync(async () => {
    await db.runAsync("DELETE FROM cached_players WHERE space_id = ?", spaceId);
    for (const player of players) {
      await db.runAsync(
        "INSERT OR REPLACE INTO cached_players (id, space_id, data_json, cached_at) VALUES (?, ?, ?, ?)",
        player.id,
        spaceId,
        JSON.stringify(player),
        now,
      );
    }
  });
}

export async function getCachedPlayers(spaceId: number): Promise<Player[]> {
  const db = await getDb();
  const rows = await db.getAllAsync<{ data_json: string }>(
    "SELECT data_json FROM cached_players WHERE space_id = ?",
    spaceId,
  );
  return rows.map((r) => JSON.parse(r.data_json) as Player);
}

// ─── Cache : parties ─────────────────────────────────────────────────────────

export async function cacheGames(games: Game[], spaceId: number): Promise<void> {
  const db = await getDb();
  const now = Date.now();
  await db.withTransactionAsync(async () => {
    await db.runAsync("DELETE FROM cached_games WHERE space_id = ?", spaceId);
    for (const game of games) {
      await db.runAsync(
        "INSERT OR REPLACE INTO cached_games (id, space_id, data_json, cached_at) VALUES (?, ?, ?, ?)",
        game.id,
        spaceId,
        JSON.stringify(game),
        now,
      );
    }
  });
}

export async function getCachedGames(spaceId: number): Promise<Game[]> {
  const db = await getDb();
  const rows = await db.getAllAsync<{ data_json: string }>(
    "SELECT data_json FROM cached_games WHERE space_id = ? ORDER BY id DESC",
    spaceId,
  );
  return rows.map((r) => JSON.parse(r.data_json) as Game);
}

// ─── Cache : détails de partie ────────────────────────────────────────────────

export async function cacheGameDetails(details: GameDetailsResponse, spaceId: number): Promise<void> {
  const db = await getDb();
  await db.runAsync(
    `INSERT OR REPLACE INTO cached_game_details (game_id, space_id, data_json, cached_at)
     VALUES (?, ?, ?, ?)`,
    details.game.id,
    spaceId,
    JSON.stringify(details),
    Date.now(),
  );
}

export async function getCachedGameDetails(
  spaceId: number,
  gameId: number,
): Promise<GameDetailsResponse | null> {
  const db = await getDb();
  const row = await db.getFirstAsync<{ data_json: string }>(
    "SELECT data_json FROM cached_game_details WHERE game_id = ? AND space_id = ?",
    gameId,
    spaceId,
  );
  if (!row) return null;
  try {
    return JSON.parse(row.data_json) as GameDetailsResponse;
  } catch {
    return null;
  }
}

// ─── Ancienne file d'attente (versions précédentes) ───────────────────────────
// Lue une seule fois pour être convertie dans sync_queue (voir services/offline.ts).

/** @deprecated remplacée par sync_queue. */
export async function enqueue(action: QueueAction): Promise<number> {
  const db = await getDb();
  const result = await db.runAsync(
    "INSERT INTO offline_queue (action_json, created_at, attempts) VALUES (?, ?, 0)",
    JSON.stringify(action),
    Date.now(),
  );
  return result.lastInsertRowId;
}

export async function getQueue(): Promise<QueueEntry[]> {
  const db = await getDb();
  const rows = await db.getAllAsync<{ id: number; action_json: string; created_at: number; attempts: number }>(
    "SELECT id, action_json, created_at, attempts FROM offline_queue ORDER BY created_at ASC",
  );
  return rows.map((r) => ({
    id: r.id,
    action: JSON.parse(r.action_json) as QueueAction,
    createdAt: r.created_at,
    attempts: r.attempts,
  }));
}

export async function dequeue(id: number): Promise<void> {
  const db = await getDb();
  await db.runAsync("DELETE FROM offline_queue WHERE id = ?", id);
}

export async function incrementAttempts(id: number): Promise<void> {
  const db = await getDb();
  await db.runAsync("UPDATE offline_queue SET attempts = attempts + 1 WHERE id = ?", id);
}

export async function getQueueLength(): Promise<number> {
  const db = await getDb();
  const row = await db.getFirstAsync<{ count: number }>("SELECT COUNT(*) as count FROM offline_queue");
  return row?.count ?? 0;
}

// ─── Session d'authentification offline ──────────────────────────────────────

// Durée de validité du token considérée par défaut : 7 jours
export const DEFAULT_TOKEN_TTL_MS = 7 * 24 * 60 * 60 * 1000;

export async function saveAuthSession(
  token: string,
  user: User,
  opts: { refreshToken?: string; expiresAt?: number } = {},
): Promise<void> {
  const db = await getDb();
  const now = Date.now();
  const expiresAt = opts.expiresAt ?? now + DEFAULT_TOKEN_TTL_MS;
  await db.runAsync(
    `INSERT INTO auth_session (id, token, refresh_token, expires_at, user_json, saved_at)
     VALUES (1, ?, ?, ?, ?, ?)
     ON CONFLICT(id) DO UPDATE SET
       token         = excluded.token,
       refresh_token = excluded.refresh_token,
       expires_at    = excluded.expires_at,
       user_json     = excluded.user_json,
       saved_at      = excluded.saved_at`,
    token,
    opts.refreshToken ?? null,
    expiresAt,
    JSON.stringify(user),
    now,
  );
}

export async function loadAuthSession(): Promise<AuthSession | null> {
  const db = await getDb();
  const row = await db.getFirstAsync<{
    token: string;
    refresh_token: string | null;
    expires_at: number;
    user_json: string;
    saved_at: number;
  }>("SELECT token, refresh_token, expires_at, user_json, saved_at FROM auth_session WHERE id = 1");
  if (!row) return null;
  try {
    return {
      token: row.token,
      refreshToken: row.refresh_token,
      expiresAt: row.expires_at,
      user: JSON.parse(row.user_json) as User,
      savedAt: row.saved_at,
    };
  } catch {
    return null;
  }
}

export async function clearAuthSession(): Promise<void> {
  const db = await getDb();
  await db.runAsync("DELETE FROM auth_session WHERE id = 1");
}

// ─── File de synchronisation (par compte) ─────────────────────────────────────

export type SyncStatus = "pending" | "failed";

export type SyncEntry = {
  id: number;
  scope: string;
  key: string;
  label: string;
  method: string;
  path: string;
  body: unknown;
  producesRef: string | null;
  producesField: string | null;
  status: SyncStatus;
  attempts: number;
  lastError: string | null;
  errorStatus: number | null;
  context: Record<string, unknown>;
  createdAt: number;
};

type SyncRow = {
  id: number;
  scope: string;
  idem_key: string;
  label: string;
  method: string;
  path: string;
  body_json: string | null;
  produces_ref: string | null;
  produces_field: string | null;
  status: SyncStatus;
  attempts: number;
  last_error: string | null;
  error_status: number | null;
  context_json: string | null;
  created_at: number;
};

function parseJson<T>(raw: string | null, fallback: T): T {
  if (!raw) return fallback;
  try {
    return JSON.parse(raw) as T;
  } catch {
    return fallback;
  }
}

function rowToEntry(r: SyncRow): SyncEntry {
  return {
    id: r.id,
    scope: r.scope,
    key: r.idem_key,
    label: r.label,
    method: r.method,
    path: r.path,
    body: parseJson<unknown>(r.body_json, undefined),
    producesRef: r.produces_ref,
    producesField: r.produces_field,
    status: r.status,
    attempts: r.attempts,
    lastError: r.last_error,
    errorStatus: r.error_status,
    context: parseJson<Record<string, unknown>>(r.context_json, {}),
    createdAt: r.created_at,
  };
}

export async function insertSyncEntry(entry: {
  scope: string;
  key: string;
  label: string;
  method: string;
  path: string;
  body?: unknown;
  producesRef?: string | null;
  producesField?: string | null;
  context?: Record<string, unknown>;
}): Promise<number> {
  const db = await getDb();
  const result = await db.runAsync(
    `INSERT INTO sync_queue (scope, idem_key, label, method, path, body_json, produces_ref, produces_field, status, attempts, context_json, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 0, ?, ?)`,
    entry.scope,
    entry.key,
    entry.label,
    entry.method,
    entry.path,
    entry.body === undefined ? null : JSON.stringify(entry.body),
    entry.producesRef ?? null,
    entry.producesField ?? null,
    JSON.stringify(entry.context ?? {}),
    Date.now(),
  );
  return result.lastInsertRowId;
}

export async function listSyncEntries(scopes?: string[], status?: SyncStatus): Promise<SyncEntry[]> {
  const db = await getDb();
  const where: string[] = [];
  const params: (string | number)[] = [];
  if (scopes) {
    if (scopes.length === 0) return [];
    where.push(`scope IN (${scopes.map(() => "?").join(",")})`);
    params.push(...scopes);
  }
  if (status) {
    where.push("status = ?");
    params.push(status);
  }
  const rows = await db.getAllAsync<SyncRow>(
    `SELECT * FROM sync_queue ${where.length ? `WHERE ${where.join(" AND ")}` : ""} ORDER BY id ASC`,
    ...params,
  );
  return rows.map(rowToEntry);
}

export async function countSyncEntries(scopes: string[]): Promise<{ pending: number; failed: number }> {
  if (scopes.length === 0) return { pending: 0, failed: 0 };
  const db = await getDb();
  const rows = await db.getAllAsync<{ status: SyncStatus; count: number }>(
    `SELECT status, COUNT(*) AS count FROM sync_queue WHERE scope IN (${scopes.map(() => "?").join(",")}) GROUP BY status`,
    ...scopes,
  );
  const out = { pending: 0, failed: 0 };
  for (const r of rows) out[r.status] = r.count;
  return out;
}

export async function listSyncScopes(): Promise<string[]> {
  const db = await getDb();
  const rows = await db.getAllAsync<{ scope: string }>("SELECT DISTINCT scope FROM sync_queue");
  return rows.map((r) => r.scope);
}

export async function markSyncEntryFailed(id: number, message: string, status: number | null): Promise<void> {
  const db = await getDb();
  await db.runAsync(
    "UPDATE sync_queue SET status = 'failed', attempts = attempts + 1, last_error = ?, error_status = ? WHERE id = ?",
    message,
    status,
    id,
  );
}

/** Échec passager (réseau, serveur, session expirée) : l'action reste en attente. */
export async function noteSyncEntryRetry(id: number, message: string, status: number | null): Promise<void> {
  const db = await getDb();
  await db.runAsync(
    "UPDATE sync_queue SET attempts = attempts + 1, last_error = ?, error_status = ? WHERE id = ?",
    message,
    status,
    id,
  );
}

export async function resetSyncEntries(ids: number[]): Promise<void> {
  if (ids.length === 0) return;
  const db = await getDb();
  await db.runAsync(
    `UPDATE sync_queue SET status = 'pending', last_error = NULL, error_status = NULL WHERE id IN (${ids.map(() => "?").join(",")})`,
    ...ids,
  );
}

export async function deleteSyncEntries(ids: number[]): Promise<void> {
  if (ids.length === 0) return;
  const db = await getDb();
  await db.runAsync(`DELETE FROM sync_queue WHERE id IN (${ids.map(() => "?").join(",")})`, ...ids);
}

// ─── Correspondance identifiant local → identifiant serveur ───────────────────

export async function putIdMappings(scope: string, refs: Record<string, number>): Promise<void> {
  const entries = Object.entries(refs).filter(([, id]) => typeof id === "number" && Number.isFinite(id));
  if (entries.length === 0) return;
  const db = await getDb();
  const now = Date.now();
  await db.withTransactionAsync(async () => {
    for (const [ref, realId] of entries) {
      await db.runAsync(
        "INSERT OR REPLACE INTO id_map (ref, real_id, scope, created_at) VALUES (?, ?, ?, ?)",
        ref,
        realId,
        scope,
        now,
      );
    }
  });
}

export async function getIdMappings(refs: string[]): Promise<Record<string, number>> {
  if (refs.length === 0) return {};
  const db = await getDb();
  const rows = await db.getAllAsync<{ ref: string; real_id: number }>(
    `SELECT ref, real_id FROM id_map WHERE ref IN (${refs.map(() => "?").join(",")})`,
    ...refs,
  );
  const out: Record<string, number> = {};
  for (const r of rows) out[r.ref] = r.real_id;
  return out;
}

/** Les correspondances anciennes ne servent plus (plus aucune action ne les cite). */
export async function purgeIdMappings(olderThanMs: number): Promise<void> {
  const db = await getDb();
  await db.runAsync("DELETE FROM id_map WHERE created_at < ?", Date.now() - olderThanMs);
}

// ─── Cache des réponses de lecture (GET) ──────────────────────────────────────

export async function putCachedResponse(key: string, data: unknown): Promise<void> {
  const db = await getDb();
  await db.runAsync(
    "INSERT OR REPLACE INTO cached_responses (cache_key, data_json, cached_at) VALUES (?, ?, ?)",
    key,
    JSON.stringify(data),
    Date.now(),
  );
}

export async function getCachedResponse<T>(key: string): Promise<{ data: T; cachedAt: number } | null> {
  const db = await getDb();
  const row = await db.getFirstAsync<{ data_json: string; cached_at: number }>(
    "SELECT data_json, cached_at FROM cached_responses WHERE cache_key = ?",
    key,
  );
  if (!row) return null;
  try {
    return { data: JSON.parse(row.data_json) as T, cachedAt: row.cached_at };
  } catch {
    return null;
  }
}

export async function deleteCachedResponses(prefix: string): Promise<void> {
  const db = await getDb();
  await db.runAsync("DELETE FROM cached_responses WHERE cache_key LIKE ?", `${prefix}%`);
}

// ─── Jetons d'arbitrage (pour synchroniser une session après coup) ────────────

export type StoredRefereeToken = { scope: string; token: string; session: unknown; expiresAt: number };

export async function saveRefereeToken(scope: string, token: string, session: unknown, expiresAt: number): Promise<void> {
  const db = await getDb();
  await db.runAsync(
    "INSERT OR REPLACE INTO referee_tokens (scope, token, session_json, expires_at) VALUES (?, ?, ?, ?)",
    scope,
    token,
    JSON.stringify(session),
    expiresAt,
  );
}

export async function listRefereeTokens(): Promise<StoredRefereeToken[]> {
  const db = await getDb();
  const rows = await db.getAllAsync<{ scope: string; token: string; session_json: string; expires_at: number }>(
    "SELECT scope, token, session_json, expires_at FROM referee_tokens",
  );
  return rows.map((r) => ({ scope: r.scope, token: r.token, session: parseJson<unknown>(r.session_json, null), expiresAt: r.expires_at }));
}

export async function deleteRefereeToken(scope: string): Promise<void> {
  const db = await getDb();
  await db.runAsync("DELETE FROM referee_tokens WHERE scope = ?", scope);
}

/** Déconnexion : efface les données d'espace en cache (la file d'attente est conservée). */
export async function clearUserCaches(scope: string | null): Promise<void> {
  const db = await getDb();
  await db.execAsync(`
    DELETE FROM cached_spaces;
    DELETE FROM cached_game_types;
    DELETE FROM cached_players;
    DELETE FROM cached_games;
    DELETE FROM cached_game_details;
  `);
  if (scope) await deleteCachedResponses(`${scope}|`);
}

export async function deleteCachedGame(spaceId: number, gameId: number): Promise<void> {
  const db = await getDb();
  await db.runAsync("DELETE FROM cached_games WHERE id = ? AND space_id = ?", gameId, spaceId);
  await db.runAsync("DELETE FROM cached_game_details WHERE game_id = ? AND space_id = ?", gameId, spaceId);
}

export async function clearLegacyQueue(): Promise<void> {
  const db = await getDb();
  await db.runAsync("DELETE FROM offline_queue");
}
