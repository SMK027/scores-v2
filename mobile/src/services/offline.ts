/**
 * Mode hors connexion : portée des actions, identifiants locaux, écritures mises en file.
 *
 * Chaque écriture passe par performMutation() :
 *  - en ligne et sans action plus ancienne en attente → envoyée tout de suite (avec une clé d'idempotence) ;
 *  - hors ligne, coupure réseau, ou action dépendant d'un objet pas encore créé → mise en file (sync_queue).
 * Les objets créés hors ligne reçoivent un identifiant local négatif (-N), cité dans les chemins et
 * les corps sous la forme « {{LN}} ». Le serveur (/api/sync) remplace ces marqueurs par les vrais
 * identifiants ; la correspondance est aussi gardée dans SQLite (id_map).
 */

import {
  getIdMappings,
  insertSyncEntry,
  listSyncEntries,
  putIdMappings,
  saveRefereeToken,
  type SyncEntry,
} from "./db";

// ─── Portée : compte utilisateur ou session d'arbitrage ───────────────────────

type JwtPayload = { user_id?: number; type?: string; session_id?: number; exp?: number };

function decodeJwt(token: string): JwtPayload | null {
  const part = token.split(".")[1];
  if (!part) return null;
  try {
    const base64 = part.replace(/-/g, "+").replace(/_/g, "/");
    const padded = base64 + "===".slice((base64.length + 3) % 4);
    return JSON.parse(atob(padded)) as JwtPayload;
  } catch {
    return null;
  }
}

export function tokenScope(token: string | null | undefined): string | null {
  if (!token) return null;
  const payload = decodeJwt(token);
  if (!payload) return null;
  if (payload.type === "referee" && payload.session_id) return `referee:${payload.session_id}`;
  if (payload.user_id) return `user:${payload.user_id}`;
  return null;
}

export const userScope = (userId: number) => `user:${userId}`;

/** Expiration du jeton (ms), ou null si illisible. */
export function tokenExpiry(token: string): number | null {
  const exp = decodeJwt(token)?.exp;
  return typeof exp === "number" ? exp * 1000 : null;
}

/** Garde le jeton d'une session d'arbitrage : ses actions en attente pourront partir plus tard. */
export async function rememberRefereeToken(token: string, session: unknown): Promise<void> {
  const scope = tokenScope(token);
  if (!scope) return;
  await saveRefereeToken(scope, token, session, tokenExpiry(token) ?? Date.now() + 24 * 3600_000).catch(() => undefined);
  emitOfflineEvent({ type: "queue-changed" });
}

// ─── Identifiants locaux ──────────────────────────────────────────────────────

let localCounter = 0;

/** Identifiant négatif unique pour un objet créé hors ligne. */
export function newLocalId(): number {
  localCounter = (localCounter + 1) % 100;
  return -(Date.now() * 100 + localCounter);
}

export const isLocalId = (id: number | string | null | undefined) => typeof id === "number" && id < 0;

export const refName = (localId: number) => `L${-localId}`;

/** Segment de chemin ou valeur de corps : l'identifiant réel, ou un marqueur si l'objet n'existe que localement. */
export function idRef(id: number): number | string {
  return id < 0 ? `{{${refName(id)}}}` : id;
}

export function newIdempotencyKey(): string {
  const rand = Math.random().toString(36).slice(2, 12);
  return `m${Date.now().toString(36)}${rand}`.replace(/[^A-Za-z0-9]/g, "").padEnd(16, "0");
}

const REF_PATTERN = /\{\{(L\d+)\}\}/g;

export function refsIn(text: string): string[] {
  return Array.from(text.matchAll(REF_PATTERN), (m) => m[1]);
}

/** Remplace les marqueurs connus ; renvoie aussi ceux qui restent inconnus. */
export async function resolveRefs(path: string, body: unknown): Promise<{ path: string; body: unknown; unresolved: string[] }> {
  const bodyText = body === undefined ? "" : JSON.stringify(body);
  const refs = Array.from(new Set([...refsIn(path), ...refsIn(bodyText)]));
  if (refs.length === 0) return { path, body, unresolved: [] };
  const known = await getIdMappings(refs);
  const unresolved = refs.filter((r) => known[r] === undefined);
  const replace = (text: string, quoted: boolean) =>
    text.replace(quoted ? /"\{\{(L\d+)\}\}"/g : REF_PATTERN, (match, ref: string) => (known[ref] !== undefined ? String(known[ref]) : match));
  return {
    path: replace(path, false),
    body: body === undefined ? undefined : (JSON.parse(replace(replace(bodyText, true), false)) as unknown),
    unresolved,
  };
}

/** Identifiant réel d'un objet local, s'il a déjà été synchronisé. */
export async function resolvedId(id: number): Promise<number | null> {
  if (id >= 0) return id;
  const map = await getIdMappings([refName(id)]);
  return map[refName(id)] ?? null;
}

// ─── Événements ───────────────────────────────────────────────────────────────

export type OfflineEvent =
  | { type: "queue-changed" }
  /** Synchronisation : actions envoyées et identifiants locaux résolus (ref → id). */
  | { type: "sync-applied"; scope: string; entries: SyncEntry[]; refs: Record<string, number> }
  /** Une lecture a été servie depuis le cache local. */
  | { type: "cache-served"; cachedAt: number }
  | { type: "network-ok" };

type Listener = (event: OfflineEvent) => void;
const listeners = new Set<Listener>();

export function onOfflineEvent(listener: Listener): () => void {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

export function emitOfflineEvent(event: OfflineEvent): void {
  listeners.forEach((l) => {
    try {
      l(event);
    } catch {
      // un écouteur défaillant ne doit pas bloquer les autres
    }
  });
}

// ─── État réseau partagé (tenu à jour par NetworkContext) ─────────────────────

let online = true;
let syncRequester: (() => void) | null = null;

export function setOnlineState(value: boolean): void {
  online = value;
}

export function isOnlineNow(): boolean {
  return online;
}

export function setSyncRequester(fn: (() => void) | null): void {
  syncRequester = fn;
}

export function requestSync(): void {
  syncRequester?.();
}

/** Erreur réseau (pas de réponse du serveur) : fetch rejeté ou délai dépassé. */
export function isNetworkError(err: unknown): boolean {
  return err instanceof TypeError || (err instanceof Error && err.name === "AbortError");
}

// ─── Écritures ────────────────────────────────────────────────────────────────

export type MutationSpec = {
  token: string;
  method: "POST" | "PUT" | "PATCH" | "DELETE";
  /** Chemin avec éventuels marqueurs (voir idRef). */
  path: string;
  body?: unknown;
  /** Libellé affiché dans la page Synchronisation. */
  label: string;
  /** L'action crée un objet : identifiant local donné à l'objet, champ de la réponse contenant le vrai. */
  produces?: { localId: number; field: string };
  /** Contexte libre pour l'affichage et les marqueurs (spaceId, gameId, roundId…). */
  context?: Record<string, unknown>;
};

export type MutationResult<T> = { queued: false; data: T } | { queued: true };

type Sender = <T>(method: string, path: string, body: unknown, token: string, idempotencyKey: string) => Promise<T>;
let sender: Sender | null = null;

/** api.ts enregistre ici sa fonction d'envoi (évite une dépendance circulaire). */
export function registerSender(fn: Sender): void {
  sender = fn;
}

function readField(data: unknown, field: string): number | null {
  let cur: unknown = data;
  for (const part of field.split(".")) {
    if (!cur || typeof cur !== "object") return null;
    cur = (cur as Record<string, unknown>)[part];
  }
  return typeof cur === "number" ? cur : null;
}

async function enqueueMutation(spec: MutationSpec, scope: string, key: string): Promise<void> {
  await insertSyncEntry({
    scope,
    key,
    label: spec.label,
    method: spec.method,
    path: spec.path,
    body: spec.body,
    producesRef: spec.produces ? refName(spec.produces.localId) : null,
    producesField: spec.produces?.field ?? null,
    context: spec.context,
  });
  emitOfflineEvent({ type: "queue-changed" });
  requestSync();
}

/**
 * Envoie une écriture, ou la met en file si elle ne peut pas partir maintenant.
 * Les erreurs du serveur (4xx, refus) sont renvoyées à l'appelant telles quelles.
 */
export async function performMutation<T = unknown>(spec: MutationSpec): Promise<MutationResult<T>> {
  const scope = tokenScope(spec.token);
  if (!scope || !sender) throw new Error("Session invalide : reconnectez-vous.");
  const key = newIdempotencyKey();

  const resolved = await resolveRefs(spec.path, spec.body);
  // L'ordre compte : tant qu'une action plus ancienne attend, les suivantes attendent aussi.
  const waiting = (await listSyncEntries([scope], "pending")).length > 0;
  if (!online || waiting || resolved.unresolved.length > 0) {
    await enqueueMutation(spec, scope, key);
    return { queued: true };
  }

  try {
    const data = await sender<T>(spec.method, resolved.path, resolved.body, spec.token, key);
    if (spec.produces) {
      const realId = readField(data, spec.produces.field);
      if (realId !== null) await putIdMappings(scope, { [refName(spec.produces.localId)]: realId });
    }
    return { queued: false, data };
  } catch (err) {
    if (!isNetworkError(err)) throw err;
    // Pas de réponse : la requête a pu arriver ou non ; la même clé évite tout doublon au renvoi.
    await enqueueMutation(spec, scope, key);
    return { queued: true };
  }
}
