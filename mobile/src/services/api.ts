import { API_BASE_URL } from "../config/constants";
import type {
  ApiErrorPayload,
  Comment,
  Game,
  GameDetailsResponse,
  GameType,
  GamesResponse,
  LeaderboardEntry,
  LeaderboardResponse,
  MemberCard,
  NotificationChannel,
  NotificationPreferenceCategory,
  Player,
  ProfileStats,
  SpaceSearchResponse,
  SpaceMember,
  Competition,
  CompetitionDetailsResponse,
  ContactTicket,
  ContactMessage,
  TicketsResponse,
  Space,
  SpacesResponse,
  User,
  Invitation,
  RefereeLoginResponse,
  RefereeAssignedSession,
  RefereeDashboardResponse,
  RefereeGameDetail,
  RefereeRound,
  RefereeRoundScore,
  NotificationItem,
  NotificationsResponse,
  SiteStatus,
  TicketCategory,
} from "../types/api";
import { getCachedResponse, putCachedResponse } from "./db";
import { emitOfflineEvent, isOnlineNow, registerSender, tokenScope } from "./offline";

class ApiError extends Error {
  readonly status: number;
  /** « maintenance » ou « feature_disabled » quand le serveur le précise. */
  readonly code?: string;
  /** Corps JSON de la réponse d'erreur (ex. { paused, pause_until } pour l'arbitrage). */
  readonly data?: Record<string, unknown>;

  constructor(message: string, status: number, code?: string, data?: Record<string, unknown>) {
    super(message);
    this.status = status;
    this.code = code;
    this.data = data;
  }
}

// Écouteurs prévenus quand le serveur répond « maintenance » (503) : l'écran de maintenance s'affiche.
type MaintenanceListener = () => void;
const maintenanceListeners = new Set<MaintenanceListener>();

export function onMaintenanceResponse(listener: MaintenanceListener): () => void {
  maintenanceListeners.add(listener);
  return () => {
    maintenanceListeners.delete(listener);
  };
}

// Lectures jamais mises en cache : données volatiles, sensibles ou volumineuses.
const NO_CACHE = [/^\/api\/notifications\/poll/, /\/search/, /\/export/, /^\/api\/site-status/, /^\/api\/health/, /^\/api\/profile\/security/, /^\/api\/moderation/, /^\/api\/admin/];

function cacheKeyFor(path: string, token?: string): string | null {
  const scope = tokenScope(token);
  if (!scope || NO_CACHE.some((re) => re.test(path))) return null;
  return `${scope}|${path}`;
}

/** Clé de cache d'une lecture (les écrans d'arbitrage hors ligne y écrivent leur état local). */
export function responseCacheKey(path: string, token: string): string | null {
  return cacheKeyFor(path, token);
}

const GET_TIMEOUT_MS = 15_000;
const WRITE_TIMEOUT_MS = 20_000;

async function fetchWithTimeout(url: string, init: RequestInit, timeoutMs: number): Promise<Response> {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), timeoutMs);
  try {
    return await fetch(url, { ...init, signal: controller.signal });
  } catch (err) {
    // Délai dépassé ou pas de réseau : même erreur pour tout le monde (voir isNetworkError).
    throw err instanceof TypeError ? err : new TypeError(err instanceof Error ? err.message : "Network request failed");
  } finally {
    clearTimeout(timer);
  }
}

type RequestExtras = { idempotencyKey?: string };

async function request<T>(
  path: string,
  options: RequestInit = {},
  token?: string,
  extras: RequestExtras = {}
): Promise<T> {
  const headers: Record<string, string> = {
    "Content-Type": "application/json",
    ...(options.headers as Record<string, string> | undefined),
  };

  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }
  if (extras.idempotencyKey) {
    headers["Idempotency-Key"] = extras.idempotencyKey;
  }

  const method = (options.method ?? "GET").toUpperCase();
  const cacheKey = method === "GET" ? cacheKeyFor(path, token) : null;

  const fromCache = async (): Promise<T | null> => {
    if (!cacheKey) return null;
    const cached = await getCachedResponse<T>(cacheKey).catch(() => null);
    if (!cached) return null;
    emitOfflineEvent({ type: "cache-served", cachedAt: cached.cachedAt });
    return cached.data;
  };

  // Hors ligne connu : lecture directe du cache, sans attendre l'échec du réseau.
  if (cacheKey && !isOnlineNow()) {
    const cached = await fromCache();
    if (cached !== null) return cached;
  }

  let response: Response;
  try {
    response = await fetchWithTimeout(`${API_BASE_URL}${path}`, { ...options, headers }, method === "GET" ? GET_TIMEOUT_MS : WRITE_TIMEOUT_MS);
  } catch (err) {
    const cached = await fromCache();
    if (cached !== null) return cached;
    throw err;
  }

  const raw = await response.text();
  let payload: unknown = null;
  try {
    payload = raw ? (JSON.parse(raw) as unknown) : null;
  } catch {
    // Réponse non JSON (proxy, page d'erreur HTML) : traitée comme une erreur générique.
    if (response.ok) {
      throw new ApiError("Réponse invalide du serveur.", response.status);
    }
  }

  if (!response.ok) {
    const errorPayload = (payload || {}) as ApiErrorPayload;
    const message =
      errorPayload.message ||
      (errorPayload.errors && errorPayload.errors.join("\n")) ||
      "Une erreur est survenue.";
    if (response.status === 503 && errorPayload.code === "maintenance") {
      maintenanceListeners.forEach((listener) => listener());
    }
    // Serveur injoignable derrière le proxy : le cache vaut mieux qu'une erreur.
    if (cacheKey && response.status >= 502 && response.status <= 504 && errorPayload.code !== "maintenance") {
      const cached = await fromCache();
      if (cached !== null) return cached;
    }
    throw new ApiError(message, response.status, errorPayload.code, (payload && typeof payload === "object" ? payload : undefined) as Record<string, unknown> | undefined);
  }

  if (cacheKey) {
    void putCachedResponse(cacheKey, payload).catch(() => undefined);
    emitOfflineEvent({ type: "network-ok" });
  }

  return payload as T;
}

registerSender(<T,>(method: string, path: string, body: unknown, token: string, idempotencyKey: string) =>
  request<T>(path, { method, body: body === undefined ? undefined : JSON.stringify(body) }, token, { idempotencyKey })
);

/** Synchronisation groupée (voir services/sync.ts). */
export type SyncBatchResult = {
  success: boolean;
  results: { key: string; status: number; body: Record<string, unknown> | null; replayed: boolean }[];
  refs: Record<string, number>;
  stopped: boolean;
};

export async function postSyncBatch(
  token: string,
  actions: { key: string; method: string; path: string; body?: unknown; produces?: { ref: string; field: string } }[],
  refs: Record<string, number>
): Promise<SyncBatchResult> {
  return request<SyncBatchResult>("/api/sync", { method: "POST", body: JSON.stringify({ actions, refs }) }, token);
}

/** Mot de passe vérifié : session ouverte, ou jeton de défi si la double authentification est activée. */
export type LoginResult =
  | { token: string; user: User; two_factor_required?: false }
  | { two_factor_required: true; challenge_token: string };

export async function login(email: string, password: string): Promise<LoginResult> {
  return request<LoginResult>("/api/login", {
    method: "POST",
    body: JSON.stringify({ email, password }),
  });
}

export async function loginTwoFactor(challengeToken: string, code: string): Promise<{ token: string; user: User }> {
  return request<{ token: string; user: User }>("/api/login/two-factor", {
    method: "POST",
    body: JSON.stringify({ challenge_token: challengeToken, code }),
  });
}

export async function refreshAuthToken(token: string): Promise<{ token: string; user: User }> {
  return request<{ success: boolean; token: string; user: User }>("/api/refresh-token", {
    method: "POST",
  }, token);
}

export async function registerDevicePushToken(
  token: string,
  pushToken: string,
  platform: string
): Promise<void> {
  await request<{ success: boolean }>(
    "/api/me/push-token",
    {
      method: "POST",
      body: JSON.stringify({ token: pushToken, platform }),
    },
    token
  );
}

export async function unregisterDevicePushToken(token: string, pushToken: string): Promise<void> {
  await request<{ success: boolean }>(
    "/api/me/push-token",
    {
      method: "DELETE",
      body: JSON.stringify({ token: pushToken }),
    },
    token
  );
}

export async function fetchProfile(token: string): Promise<User> {
  const response = await request<{ success: boolean; user: User }>("/api/profile", {}, token);
  return response.user;
}

export async function fetchProfileStats(token: string): Promise<ProfileStats> {
  const response = await request<{ success: boolean; stats: ProfileStats }>("/api/profile/stats", {}, token);
  return response.stats;
}

export async function updateProfile(
  token: string,
  payload: { username?: string; email?: string; bio?: string }
): Promise<User> {
  const response = await request<{ success: boolean; user: User }>("/api/profile", {
    method: "PUT",
    body: JSON.stringify(payload),
  }, token);
  return response.user;
}

export async function fetchSpaces(token: string): Promise<SpacesResponse> {
  const response = await request<SpacesResponse>("/api/spaces", {}, token);
  return response;
}

export async function acceptInvitation(token: string, invitationId: number): Promise<void> {
  await request<{ success: boolean; message: string }>(
    `/api/invitations/${invitationId}/accept`,
    { method: "POST" },
    token
  );
}

export async function declineInvitation(token: string, invitationId: number): Promise<void> {
  await request<{ success: boolean; message: string }>(
    `/api/invitations/${invitationId}/decline`,
    { method: "POST" },
    token
  );
}

export async function createSpace(
  token: string,
  payload: { name: string; description?: string }
): Promise<Space> {
  const response = await request<{ success: boolean; space: Space }>(
    "/api/spaces",
    {
      method: "POST",
      body: JSON.stringify({
        name: payload.name,
        description: payload.description ?? "",
      }),
    },
    token
  );
  return response.space;
}

export async function deleteSpace(token: string, spaceId: number): Promise<void> {
  await request<{ success: boolean; message?: string }>(`/api/spaces/${spaceId}`, {
    method: "DELETE",
  }, token);
}

export async function leaveSpace(token: string, spaceId: number): Promise<void> {
  await request<{ success: boolean; message?: string }>(`/api/spaces/${spaceId}/leave`, {
    method: "POST",
  }, token);
}

export async function fetchSpaceGames(
  token: string,
  spaceId: number,
  params?: {
    status?: Game["status"];
    game_type_id?: number;
    period?: "week" | "month" | "year";
    page?: number;
  }
): Promise<GamesResponse> {
  const qs = new URLSearchParams();
  if (params?.status) qs.set("status", params.status);
  if (params?.game_type_id) qs.set("game_type_id", String(params.game_type_id));
  if (params?.period) qs.set("period", params.period);
  if (params?.page && params.page > 1) qs.set("page", String(params.page));
  const query = qs.toString() ? `?${qs.toString()}` : "";
  return request<GamesResponse>(`/api/spaces/${spaceId}/games${query}`, {}, token);
}

export async function fetchPlayers(token: string, spaceId: number): Promise<Player[]> {
  const response = await request<{ success: boolean; players: Player[] }>(
    `/api/spaces/${spaceId}/players`,
    {},
    token
  );
  return response.players;
}

export async function fetchGameTypes(token: string, spaceId: number): Promise<GameType[]> {
  const response = await request<{ success: boolean; game_types: GameType[] }>(
    `/api/spaces/${spaceId}/game-types`,
    {},
    token
  );
  return response.game_types;
}

export async function createGameType(
  token: string,
  spaceId: number,
  payload: {
    name: string;
    description?: string;
    winCondition: GameType["win_condition"];
    minPlayers?: number;
    maxPlayers?: number | null;
  }
): Promise<GameType> {
  const response = await request<{ success: boolean; game_type: GameType }>(`/api/spaces/${spaceId}/game-types`, {
    method: "POST",
    body: JSON.stringify({
      name: payload.name,
      description: payload.description ?? "",
      win_condition: payload.winCondition,
      min_players: payload.minPlayers ?? 1,
      max_players: payload.maxPlayers ?? null,
    }),
  }, token);

  return response.game_type;
}

export async function updateGameType(
  token: string,
  spaceId: number,
  gameTypeId: number,
  payload: {
    name: string;
    description?: string;
    winCondition: GameType["win_condition"];
    minPlayers?: number;
    maxPlayers?: number | null;
  }
): Promise<GameType> {
  const response = await request<{ success: boolean; game_type: GameType }>(
    `/api/spaces/${spaceId}/game-types/${gameTypeId}`,
    {
      method: "PUT",
      body: JSON.stringify({
        name: payload.name,
        description: payload.description ?? "",
        win_condition: payload.winCondition,
        min_players: payload.minPlayers ?? 1,
        max_players: payload.maxPlayers ?? null,
      }),
    },
    token
  );

  return response.game_type;
}

export async function deleteGameType(token: string, spaceId: number, gameTypeId: number): Promise<void> {
  await request<{ success: boolean }>(`/api/spaces/${spaceId}/game-types/${gameTypeId}`, {
    method: "DELETE",
  }, token);
}

export async function fetchSpaceMembers(token: string, spaceId: number): Promise<SpaceMember[]> {
  const response = await request<{ success: boolean; members: SpaceMember[] }>(
    `/api/spaces/${spaceId}/members`,
    {},
    token
  );
  return response.members;
}

export async function inviteMember(
  token: string,
  spaceId: number,
  username: string,
  role: SpaceMember["role"] = "member"
): Promise<void> {
  await request<{ success: boolean }>(
    `/api/spaces/${spaceId}/members`,
    {
      method: "POST",
      body: JSON.stringify({ username, role }),
    },
    token
  );
}

export async function updateMemberRole(
  token: string,
  spaceId: number,
  memberId: number,
  role: SpaceMember["role"]
): Promise<void> {
  await request<{ success: boolean }>(
    `/api/spaces/${spaceId}/members/${memberId}/role`,
    {
      method: "PUT",
      body: JSON.stringify({ role }),
    },
    token
  );
}

export async function removeSpaceMember(
  token: string,
  spaceId: number,
  memberId: number
): Promise<void> {
  await request<{ success: boolean }>(
    `/api/spaces/${spaceId}/members/${memberId}`,
    { method: "DELETE" },
    token
  );
}

export async function createInviteLink(
  token: string,
  spaceId: number
): Promise<string> {
  const response = await request<{ success: boolean; token: string }>(
    `/api/spaces/${spaceId}/invite-link`,
    { method: "POST" },
    token
  );
  return response.token;
}

export async function createGame(
  token: string,
  spaceId: number,
  payload: { gameTypeId: number; playerIds: number[]; notes?: string }
): Promise<Game> {
  const response = await request<{ success: boolean; game: Game }>(`/api/spaces/${spaceId}/games`, {
    method: "POST",
    body: JSON.stringify({
      game_type_id: payload.gameTypeId,
      player_ids: payload.playerIds,
      notes: payload.notes ?? "",
    }),
  }, token);

  return response.game;
}

export async function createPlayer(
  token: string,
  spaceId: number,
  payload: { name: string; userId?: number | null }
): Promise<Player> {
  const response = await request<{ success: boolean; player: Player }>(`/api/spaces/${spaceId}/players`, {
    method: "POST",
    body: JSON.stringify({
      name: payload.name,
      user_id: payload.userId ?? null,
    }),
  }, token);

  return response.player;
}

export async function updatePlayer(
  token: string,
  spaceId: number,
  playerId: number,
  payload: { name: string; userId?: number | null }
): Promise<Player> {
  const response = await request<{ success: boolean; player: Player }>(
    `/api/spaces/${spaceId}/players/${playerId}`,
    {
      method: "PUT",
      body: JSON.stringify({
        name: payload.name,
        user_id: payload.userId ?? null,
      }),
    },
    token
  );

  return response.player;
}

export async function deletePlayer(token: string, spaceId: number, playerId: number): Promise<void> {
  await request<{ success: boolean }>(`/api/spaces/${spaceId}/players/${playerId}`, {
    method: "DELETE",
  }, token);
}

export async function linkSelfToPlayer(
  token: string,
  spaceId: number,
  playerId: number
): Promise<Player> {
  const response = await request<{ success: boolean; player: Player }>(
    `/api/spaces/${spaceId}/players/${playerId}/link`,
    { method: "POST" },
    token
  );
  return response.player;
}

export async function fetchGameDetails(
  token: string,
  spaceId: number,
  gameId: number
): Promise<GameDetailsResponse> {
  return request<GameDetailsResponse>(`/api/spaces/${spaceId}/games/${gameId}`, {}, token);
}

export async function addComment(
  token: string,
  spaceId: number,
  gameId: number,
  content: string
): Promise<Comment> {
  const response = await request<{ success: boolean; comment_id: number }>(
    `/api/spaces/${spaceId}/games/${gameId}/comments`,
    { method: "POST", body: JSON.stringify({ content }) },
    token
  );
  // Le backend retourne uniquement comment_id; on recharge les détails après
  return { id: response.comment_id } as Comment;
}

export async function deleteComment(
  token: string,
  spaceId: number,
  gameId: number,
  commentId: number
): Promise<void> {
  await request<{ success: boolean }>(
    `/api/spaces/${spaceId}/games/${gameId}/comments/${commentId}`,
    { method: "DELETE" },
    token
  );
}

export async function createRound(token: string, spaceId: number, gameId: number): Promise<number> {
  const response = await request<{ success: boolean; round: { id: number } }>(
    `/api/spaces/${spaceId}/games/${gameId}/rounds`,
    { method: "POST", body: JSON.stringify({}) },
    token
  );

  return response.round.id;
}

export async function updateRoundScores(
  token: string,
  spaceId: number,
  gameId: number,
  roundId: number,
  scores: Record<number, number>,
  durationSeconds?: number
): Promise<void> {
  await request<{ success: boolean }>(
    `/api/spaces/${spaceId}/games/${gameId}/rounds/${roundId}/scores`,
    {
      method: "PUT",
      body: JSON.stringify(
        durationSeconds !== undefined
          ? { scores, duration_seconds: durationSeconds }
          : { scores }
      ),
    },
    token
  );
}

export async function completeGame(token: string, spaceId: number, gameId: number): Promise<void> {
  await request<{ success: boolean }>(`/api/spaces/${spaceId}/games/${gameId}/status`, {
    method: "PUT",
    body: JSON.stringify({ status: "completed" }),
  }, token);
}

export async function updateGameStatus(
  token: string,
  spaceId: number,
  gameId: number,
  status: "pending" | "in_progress" | "paused" | "completed"
): Promise<void> {
  await request<{ success: boolean }>(`/api/spaces/${spaceId}/games/${gameId}/status`, {
    method: "PUT",
    body: JSON.stringify({ status }),
  }, token);
}

export async function updateRoundStatus(
  token: string,
  spaceId: number,
  gameId: number,
  roundId: number,
  status: "in_progress" | "paused" | "completed"
): Promise<void> {
  await request<{ success: boolean }>(`/api/spaces/${spaceId}/games/${gameId}/rounds/${roundId}/status`, {
    method: "PUT",
    body: JSON.stringify({ status }),
  }, token);
}

export async function fetchSpaceSearch(
  token: string,
  spaceId: number,
  query: string
): Promise<SpaceSearchResponse["results"]> {
  const response = await request<SpaceSearchResponse>(
    `/api/spaces/${spaceId}/search?q=${encodeURIComponent(query)}`,
    {},
    token
  );
  return response.results;
}

export async function fetchLeaderboard(
  token: string,
  period: LeaderboardResponse["period"] = "all"
): Promise<{ entries: LeaderboardEntry[]; criteria: LeaderboardResponse["criteria"] }> {
  const response = await request<LeaderboardResponse>(`/api/leaderboard?period=${period}`, {}, token);
  return {
    entries: response.leaderboard,
    criteria: response.criteria,
  };
}

export async function fetchCompetitions(token: string, spaceId: number): Promise<Competition[]> {
  const response = await request<{ success: boolean; competitions: Competition[] }>(
    `/api/spaces/${spaceId}/competitions`,
    {},
    token
  );
  return response.competitions;
}

export async function fetchCompetitionDetails(
  token: string,
  spaceId: number,
  competitionId: number
): Promise<Omit<CompetitionDetailsResponse, "success">> {
  const response = await request<CompetitionDetailsResponse>(
    `/api/spaces/${spaceId}/competitions/${competitionId}`,
    {},
    token
  );

  return {
    competition: response.competition,
    participants: response.participants,
    stats: response.stats,
    can_organize: response.can_organize ?? false,
    has_bracket: response.has_bracket ?? false,
    screen_url: response.screen_url ?? null,
  };
}

// ─── Notifications ───────────────────────────────────────────────────────────

export async function fetchNotifications(
  token: string,
  sinceId?: number
): Promise<NotificationsResponse> {
  const path = sinceId
    ? `/api/notifications/poll?since=${sinceId}`
    : "/api/notifications/poll";
  return request<NotificationsResponse>(path, {}, token);
}

export async function markNotificationRead(token: string, id: number): Promise<void> {
  await request<{ success: boolean }>(`/api/notifications/${id}/read`, { method: "POST" }, token);
}

export async function markAllNotificationsRead(token: string): Promise<void> {
  await request<{ success: boolean }>("/api/notifications/read-all", { method: "POST" }, token);
}

export { ApiError, request as apiRequest };

// ─── État du site ─────────────────────────────────────────────────────────────

/** Maintenance, annonces et fonctionnalités actives (public, jeton facultatif). */
export async function fetchSiteStatus(token?: string | null): Promise<SiteStatus> {
  return request<SiteStatus>("/api/site-status", {}, token ?? undefined);
}

export async function fetchTicketCategories(token: string): Promise<TicketCategory[]> {
  const response = await request<{ success: boolean; categories: TicketCategory[] }>("/api/ticket-categories", {}, token);
  return response.categories;
}

// ─── Tickets de contact ────────────────────────────────────────────────────────

export async function fetchTickets(
  token: string,
  spaceId: number,
  params?: {
    status?: ContactTicket["status"];
    page?: number;
  }
): Promise<TicketsResponse> {
  const qs = new URLSearchParams();
  if (params?.status) qs.set("status", params.status);
  if (params?.page && params.page > 1) qs.set("page", String(params.page));
  const query = qs.toString() ? `?${qs.toString()}` : "";
  return request<TicketsResponse>(`/api/spaces/${spaceId}/tickets${query}`, {}, token);
}

export async function createTicket(
  token: string,
  spaceId: number,
  data: { category: string; subject: string; body: string }
): Promise<{ ticket: ContactTicket; messages: ContactMessage[] }> {
  const response = await request<{ success: boolean; ticket: ContactTicket; messages: ContactMessage[] }>(
    `/api/spaces/${spaceId}/tickets`,
    { method: "POST", body: JSON.stringify(data) },
    token
  );
  return { ticket: response.ticket, messages: response.messages };
}

export async function fetchTicketDetail(
  token: string,
  spaceId: number,
  ticketId: number
): Promise<{ ticket: ContactTicket; messages: ContactMessage[] }> {
  const response = await request<{ success: boolean; ticket: ContactTicket; messages: ContactMessage[] }>(
    `/api/spaces/${spaceId}/tickets/${ticketId}`,
    {},
    token
  );
  return { ticket: response.ticket, messages: response.messages };
}

export async function replyToTicket(
  token: string,
  spaceId: number,
  ticketId: number,
  body: string
): Promise<{ ticket: ContactTicket; messages: ContactMessage[] }> {
  const response = await request<{ success: boolean; ticket: ContactTicket; messages: ContactMessage[] }>(
    `/api/spaces/${spaceId}/tickets/${ticketId}/reply`,
    { method: "POST", body: JSON.stringify({ body }) },
    token
  );
  return { ticket: response.ticket, messages: response.messages };
}

export async function fetchMemberCard(
  token: string,
  spaceId: number,
  playerId: number
): Promise<MemberCard | null> {
  const response = await request<{ success: boolean; card: MemberCard | null }>(
    `/api/spaces/${spaceId}/players/${playerId}/card`,
    {},
    token
  );
  return response.card;
}

export async function generateMemberCard(
  token: string,
  spaceId: number,
  playerId: number
): Promise<MemberCard> {
  const response = await request<{ success: boolean; card: MemberCard }>(
    `/api/spaces/${spaceId}/players/${playerId}/card`,
    { method: "POST" },
    token
  );
  return response.card;
}

export async function regenerateMemberCard(
  token: string,
  spaceId: number,
  playerId: number
): Promise<MemberCard> {
  const response = await request<{ success: boolean; card: MemberCard }>(
    `/api/spaces/${spaceId}/players/${playerId}/card/regenerate`,
    { method: "POST" },
    token
  );
  return response.card;
}

export async function toggleMemberCard(
  token: string,
  spaceId: number,
  playerId: number,
  active: boolean
): Promise<MemberCard> {
  const response = await request<{ success: boolean; card: MemberCard }>(
    `/api/spaces/${spaceId}/players/${playerId}/card`,
    { method: "PUT", body: JSON.stringify({ active }) },
    token
  );
  return response.card;
}

export async function deleteMemberCard(
  token: string,
  spaceId: number,
  playerId: number
): Promise<void> {
  await request<{ success: boolean }>(
    `/api/spaces/${spaceId}/players/${playerId}/card`,
    { method: "DELETE" },
    token
  );
}

// ─── Arbitrage (Referee) ─────────────────────────────────────────────────────

export async function refereeLogin(
  competitionId: number,
  sessionNumber: number,
  password: string
): Promise<RefereeLoginResponse> {
  return request<RefereeLoginResponse>("/api/referee/login", {
    method: "POST",
    body: JSON.stringify({ competition_id: competitionId, session_number: sessionNumber, password }),
  });
}

export async function refereeOpenAssigned(
  token: string,
  sessionId: number
): Promise<RefereeLoginResponse> {
  return request<RefereeLoginResponse>(`/api/referee/open/${sessionId}`, { method: "POST" }, token);
}

export async function refereeGetAssigned(
  token: string
): Promise<{ success: boolean; sessions: RefereeAssignedSession[] }> {
  return request<{ success: boolean; sessions: RefereeAssignedSession[] }>("/api/referee/assigned", {}, token);
}

export async function refereeDashboard(
  refereeToken: string
): Promise<RefereeDashboardResponse> {
  return request<RefereeDashboardResponse>("/api/referee/dashboard", {}, refereeToken);
}

export async function refereePauseSession(
  refereeToken: string,
  minutes: number
): Promise<{ success: boolean; message: string; pause_until: string | null }> {
  return request("/api/referee/session/pause", {
    method: "POST",
    body: JSON.stringify({ minutes }),
  }, refereeToken);
}

export async function refereeCloseSession(
  refereeToken: string
): Promise<{ success: boolean; message: string }> {
  return request("/api/referee/session/close", { method: "POST" }, refereeToken);
}

export async function refereeVerifyCard(
  refereeToken: string,
  playerId: number,
  reference: string
): Promise<{ success: boolean; valid: boolean; message?: string; reason?: string; card?: { player_name: string | null; reference: string; is_active: boolean } }> {
  return request("/api/referee/participants/verify-card", {
    method: "POST",
    body: JSON.stringify({ player_id: playerId, reference }),
  }, refereeToken);
}

export async function refereeCreateGame(
  refereeToken: string,
  gameTypeId: number,
  playerIds: number[],
  notes?: string
): Promise<{ success: boolean; game: RefereeGameDetail }> {
  return request("/api/referee/games", {
    method: "POST",
    body: JSON.stringify({ game_type_id: gameTypeId, player_ids: playerIds, notes: notes ?? "" }),
  }, refereeToken);
}

export async function refereeGetGame(
  refereeToken: string,
  gameId: number
): Promise<{ success: boolean; game: RefereeGameDetail }> {
  return request(`/api/referee/games/${gameId}`, {}, refereeToken);
}

export async function refereeCreateRound(
  refereeToken: string,
  gameId: number
): Promise<{ success: boolean; round: RefereeRound }> {
  return request(`/api/referee/games/${gameId}/rounds`, { method: "POST" }, refereeToken);
}

export async function refereeUpdateRoundStatus(
  refereeToken: string,
  gameId: number,
  roundId: number,
  status: "in_progress" | "paused" | "completed"
): Promise<{ success: boolean; round: RefereeRound }> {
  return request(`/api/referee/games/${gameId}/rounds/${roundId}/status`, {
    method: "POST",
    body: JSON.stringify({ status }),
  }, refereeToken);
}

export async function refereeUpdateScores(
  refereeToken: string,
  gameId: number,
  roundId: number,
  scores: Record<number, number | null>,
  nextRound = false
): Promise<{ success: boolean; scores: RefereeRoundScore[]; next_round?: RefereeRound | null }> {
  return request(`/api/referee/games/${gameId}/rounds/${roundId}/scores`, {
    method: "POST",
    body: JSON.stringify({ scores, next_round: nextRound }),
  }, refereeToken);
}

export async function refereeDeleteRound(
  refereeToken: string,
  gameId: number,
  roundId: number,
  reason: string
): Promise<{ success: boolean; message: string }> {
  return request(`/api/referee/games/${gameId}/rounds/${roundId}`, {
    method: "DELETE",
    body: JSON.stringify({ reason }),
  }, refereeToken);
}

export async function refereeCompleteGame(
  refereeToken: string,
  gameId: number
): Promise<{ success: boolean; message: string }> {
  return request(`/api/referee/games/${gameId}/complete`, { method: "POST" }, refereeToken);
}

export async function fetchNotificationPreferences(token: string): Promise<NotificationPreferenceCategory[]> {
  const response = await request<{ success: boolean; categories: NotificationPreferenceCategory[] }>(
    "/api/profile/notification-preferences",
    {},
    token
  );
  return response.categories;
}

export async function updateNotificationPreferences(
  token: string,
  preferences: Record<string, Record<NotificationChannel, boolean>>
): Promise<NotificationPreferenceCategory[]> {
  const response = await request<{ success: boolean; categories: NotificationPreferenceCategory[] }>(
    "/api/profile/notification-preferences",
    { method: "PUT", body: JSON.stringify({ preferences }) },
    token
  );
  return response.categories;
}
