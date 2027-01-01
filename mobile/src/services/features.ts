import { Linking } from "react-native";
import type {
  AccountBadge,
  BracketResponse,
  ExportRequest,
  GlobalSearchGroup,
  ModerationDetailResponse,
  ModerationListResponse,
  Season,
  SeasonsResponse,
  SecurityState,
  SpaceRecords,
  TicketPriority,
} from "../types/features";
import { apiRequest as request } from "./api";

const json = (method: string, body?: unknown): RequestInit => ({
  method,
  body: body === undefined ? undefined : JSON.stringify(body),
});

// ─── Records, badges et saisons ──────────────────────────────────────────────

export async function fetchSpaceRecords(token: string, spaceId: number, seasonId?: number | null): Promise<SpaceRecords> {
  const query = seasonId ? `?season=${seasonId}` : "";
  const response = await request<{ records: SpaceRecords }>(`/api/spaces/${spaceId}/records${query}`, {}, token);
  return response.records;
}

export async function fetchBadges(token: string): Promise<AccountBadge[]> {
  const response = await request<{ badges: AccountBadge[] }>("/api/profile/badges", {}, token);
  return response.badges;
}

export async function fetchSeasons(token: string, spaceId: number, seasonId?: number | null): Promise<SeasonsResponse> {
  const query = seasonId ? `?season=${seasonId}` : "";
  return request<SeasonsResponse>(`/api/spaces/${spaceId}/seasons${query}`, {}, token);
}

export type SeasonInput = { name: string; starts_on: string; ends_on: string };

export async function saveSeason(token: string, spaceId: number, input: SeasonInput, seasonId?: number): Promise<Season> {
  const path = seasonId ? `/api/spaces/${spaceId}/seasons/${seasonId}` : `/api/spaces/${spaceId}/seasons`;
  const response = await request<{ season: Season }>(path, json(seasonId ? "PUT" : "POST", input), token);
  return response.season;
}

export async function deleteSeason(token: string, spaceId: number, seasonId: number): Promise<void> {
  await request(`/api/spaces/${spaceId}/seasons/${seasonId}`, json("DELETE"), token);
}

// ─── Tableau à élimination et écran géant ────────────────────────────────────

const bracketPath = (spaceId: number, competitionId: number) => `/api/spaces/${spaceId}/competitions/${competitionId}/bracket`;

export function fetchBracket(token: string, spaceId: number, competitionId: number): Promise<BracketResponse> {
  return request<BracketResponse>(bracketPath(spaceId, competitionId), {}, token);
}

export function generateBracket(token: string, spaceId: number, competitionId: number, gameTypeId: number, thirdPlace: boolean): Promise<BracketResponse> {
  return request<BracketResponse>(bracketPath(spaceId, competitionId), json("POST", { game_type_id: gameTypeId, third_place: thirdPlace }), token);
}

export function deleteBracket(token: string, spaceId: number, competitionId: number): Promise<BracketResponse> {
  return request<BracketResponse>(bracketPath(spaceId, competitionId), json("DELETE"), token);
}

export function startBracketMatch(token: string, spaceId: number, competitionId: number, matchId: number): Promise<BracketResponse> {
  return request<BracketResponse>(`${bracketPath(spaceId, competitionId)}/matches/${matchId}/start`, json("POST"), token);
}

/** playerId 0 : annule le résultat. */
export function setBracketWinner(token: string, spaceId: number, competitionId: number, matchId: number, playerId: number): Promise<BracketResponse> {
  return request<BracketResponse>(`${bracketPath(spaceId, competitionId)}/matches/${matchId}/winner`, json("POST", { player_id: playerId }), token);
}

export async function setCompetitionScreen(token: string, spaceId: number, competitionId: number, enabled: boolean): Promise<string | null> {
  const response = await request<{ screen_url: string | null }>(
    `/api/spaces/${spaceId}/competitions/${competitionId}/screen`,
    json(enabled ? "POST" : "DELETE"),
    token
  );
  return response.screen_url;
}

// ─── Recherche globale ───────────────────────────────────────────────────────

export async function globalSearch(token: string, query: string): Promise<GlobalSearchGroup[]> {
  const response = await request<{ groups: GlobalSearchGroup[] }>(`/api/search?q=${encodeURIComponent(query)}`, {}, token);
  return response.groups;
}

// ─── Exports ─────────────────────────────────────────────────────────────────

/** Demande un lien signé de quelques minutes et l'ouvre dans le navigateur (téléchargement, agenda). */
export async function openExport(token: string, input: ExportRequest): Promise<void> {
  const response = await request<{ url: string }>("/api/exports/link", json("POST", input), token);
  await Linking.openURL(response.url);
}

// ─── Double authentification ─────────────────────────────────────────────────

export function fetchSecurity(token: string): Promise<SecurityState> {
  return request<SecurityState>("/api/profile/security", {}, token);
}

export function setupTotp(token: string): Promise<{ secret: string; uri: string }> {
  return request<{ secret: string; uri: string }>("/api/profile/security/totp/setup", json("POST"), token);
}

export function confirmTotp(token: string, code: string): Promise<SecurityState> {
  return request<SecurityState>("/api/profile/security/totp", json("POST", { code }), token);
}

export function disableTotp(token: string, password: string): Promise<SecurityState> {
  return request<SecurityState>("/api/profile/security/totp/disable", json("POST", { password }), token);
}

export function regenerateRecoveryCodes(token: string, password: string): Promise<SecurityState> {
  return request<SecurityState>("/api/profile/security/recovery", json("POST", { password }), token);
}

export function deleteSecurityKey(token: string, keyId: number, password: string): Promise<SecurityState> {
  return request<SecurityState>(`/api/profile/security/keys/${keyId}/delete`, json("POST", { password }), token);
}

// ─── Modération (staff du site) ──────────────────────────────────────────────

export type ModerationFilters = { status?: string; priority?: string; category?: string; assignee?: string; tag?: string; page?: number };

export function fetchModerationTickets(token: string, filters: ModerationFilters = {}): Promise<ModerationListResponse> {
  const params = Object.entries(filters)
    .filter(([, value]) => value !== undefined && value !== "")
    .map(([key, value]) => `${key}=${encodeURIComponent(String(value))}`)
    .join("&");
  return request<ModerationListResponse>(`/api/moderation/tickets${params ? `?${params}` : ""}`, {}, token);
}

export function fetchModerationTicket(token: string, ticketId: number): Promise<ModerationDetailResponse> {
  return request<ModerationDetailResponse>(`/api/moderation/tickets/${ticketId}`, {}, token);
}

export function replyModerationTicket(token: string, ticketId: number, body: string): Promise<ModerationDetailResponse> {
  return request<ModerationDetailResponse>(`/api/moderation/tickets/${ticketId}/reply`, json("POST", { body }), token);
}

export function setModerationTicketStatus(token: string, ticketId: number, status: string): Promise<ModerationDetailResponse> {
  return request<ModerationDetailResponse>(`/api/moderation/tickets/${ticketId}/status`, json("PUT", { status }), token);
}

export type TriageInput = { category: string; priority: TicketPriority; assigned_to: number | null; tags: number[] };

export function triageModerationTicket(token: string, ticketId: number, input: TriageInput): Promise<ModerationDetailResponse> {
  return request<ModerationDetailResponse>(`/api/moderation/tickets/${ticketId}/triage`, json("PUT", input), token);
}

export const STAFF_ROLES = ["superadmin", "admin", "moderator"];
