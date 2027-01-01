// Types des fonctionnalités arrivées avec la version Laravel du site :
// records, badges, saisons, tableau à élimination, recherche globale, exports,
// double authentification et modération des tickets.

export type RecordHolder = { player: string; player_id: number; value: number; date?: string | null };

export type GameTypeRecords = {
  game_type_id: number;
  name: string;
  win_condition: string;
  games: number;
  best_round: RecordHolder | null;
  best_game: RecordHolder | null;
  most_wins: RecordHolder | null;
  longest_streak: RecordHolder | null;
};

export type SpaceRecords = {
  by_type: GameTypeRecords[];
  space: {
    longest_streak: RecordHolder | null;
    most_games: RecordHolder | null;
    most_wins: RecordHolder | null;
  };
  computed_at: string;
};

export type BadgeTier = "bronze" | "silver" | "gold" | "platinum";

export type AccountBadge = {
  key: string;
  label: string;
  /** Nom d'icône Bootstrap Icons (site) : converti côté appli. */
  icon: string;
  tier: BadgeTier | null;
  tier_label: string | null;
  value: number;
  description: string;
  next: number | null;
};

export type SeasonState = "past" | "current" | "upcoming";

export type SeasonStanding = {
  id: number;
  name: string;
  rounds_played: number;
  rounds_won: number;
  win_rate: number;
};

export type Season = {
  id: number;
  space_id: number;
  name: string;
  starts_on: string;
  ends_on: string;
  state: SeasonState;
  podium?: SeasonStanding[];
};

export type SeasonsResponse = { success: boolean; seasons: Season[]; standings?: SeasonStanding[] };

export type BracketMatchState = "waiting" | "ready" | "playing" | "done" | "bye";

export type BracketMatch = {
  id: number;
  round: number;
  position: number;
  is_third_place: number | boolean;
  player1_id: number | null;
  player2_id: number | null;
  player1_name: string | null;
  player2_name: string | null;
  winner_id: number | null;
  game_id: number | null;
  game_status: string | null;
  score1: number | string | null;
  score2: number | string | null;
  state: BracketMatchState;
  label: string;
};

export type Bracket = {
  settings: { size: number; game_type_id: number; third_place: number | boolean };
  rounds: { round: number; name: string; matches: BracketMatch[] }[];
  third_place: BracketMatch | null;
  champion: { id: number; name: string } | null;
  podium: { place: number; id: number; name: string }[];
};

export type BracketResponse = {
  success: boolean;
  bracket: Bracket | null;
  can_organize: boolean;
  allowed_game_types: { id: number; name: string }[];
  seeds: { id: number; name: string; played: number; won: number }[];
  game_id?: number;
};

export type GlobalSearchTarget = {
  type: "space" | "player" | "game_type" | "competition" | "game" | "user";
  space_id: number | null;
  id: number;
};

export type GlobalSearchItem = { label: string; hint: string; url: string; target: GlobalSearchTarget };

export type GlobalSearchGroup = { key: string; label: string; items: GlobalSearchItem[] };

export type ExportRequest =
  | { kind: "game"; format: "csv" | "pdf"; space_id: number; game_id: number }
  | { kind: "ranking"; format: "csv" | "pdf"; space_id: number; season?: number }
  | { kind: "leaderboard"; format: "csv" | "pdf"; period?: string }
  | { kind: "competitions_ics"; space_id: number }
  | { kind: "competition_ics"; space_id: number; competition_id: number };

export type SecurityKey = { id: number; name: string; created_at: string; last_used_at: string | null };

export type SecurityState = {
  status: { totp: boolean; keys: number; recovery_left: number };
  required: boolean;
  keys: SecurityKey[];
  recovery_codes?: string[] | null;
};

export type TicketPriority = "urgent" | "high" | "normal" | "low";

export type TicketTag = { id: number; name: string; color?: string | null };

export type ModerationTicket = {
  id: number;
  space_id: number;
  user_id: number;
  category: string;
  category_label: string;
  category_color: string;
  subject: string;
  status: "open" | "in_progress" | "closed";
  priority: TicketPriority;
  assigned_to: number | null;
  assignee_username?: string | null;
  author_username?: string | null;
  username?: string | null;
  space_name?: string | null;
  message_count?: number;
  tags: TicketTag[];
  created_at: string;
  updated_at: string;
};

export type ModerationOptions = {
  statuses: { value: string; label: string }[];
  priorities: { value: TicketPriority; label: string }[];
  categories: { value: string; label: string; color: string }[];
  tags: TicketTag[];
  staff: { id: number; username: string }[];
};

export type ModerationListResponse = {
  success: boolean;
  data: ModerationTicket[];
  total: number;
  page: number;
  perPage: number;
  lastPage: number;
  summary: { by_priority: Partial<Record<TicketPriority, number>>; unassigned: number };
  options: ModerationOptions;
};

export type ModerationDetailResponse = {
  success: boolean;
  ticket: ModerationTicket;
  messages: { id: number; user_id: number; body: string; created_at: string; username?: string; global_role?: string }[];
  options: ModerationOptions;
};
