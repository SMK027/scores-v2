export type ApiErrorPayload = {
  success?: boolean;
  message?: string;
  errors?: string[];
  /** « maintenance » (503) ou « feature_disabled » (403). */
  code?: string;
  feature?: string;
};

// ─── État global du site (GET /api/site-status) ──────────────────────────────

export type SiteFeature =
  | "registration"
  | "space_creation"
  | "interactive_games"
  | "lobbies"
  | "competitions"
  | "member_cards"
  | "contact"
  | "comments"
  | "space_transfer"
  | "avatar_upload";

export type SiteAnnouncement = {
  id: number;
  title: string | null;
  message: string;
  type: "info" | "success" | "warning" | "maintenance";
  link_url: string | null;
  link_label: string | null;
  dismissible: boolean;
  dismiss_key: string;
  starts_at: string | null;
  ends_at: string | null;
};

export type MaintenanceState = {
  active: boolean;
  scheduled: boolean;
  message: string;
  starts_at: string | null;
  ends_at: string | null;
};

export type SiteStatus = {
  success: boolean;
  is_staff: boolean;
  maintenance: MaintenanceState;
  announcements: SiteAnnouncement[];
  features: Partial<Record<SiteFeature, boolean>>;
};

export type TicketCategory = {
  slug: string;
  label: string;
  description: string | null;
  color: string;
};

export type User = {
  id: number;
  username: string;
  email: string;
  global_role: string;
  avatar?: string | null;
  bio?: string | null;
  created_at?: string;
};

export type Space = {
  id: number;
  name: string;
  description?: string | null;
  created_by?: number;
  user_role?: string;
  games_count?: number;
};

export type Invitation = {
  id: number;
  space_id: number;
  invited_user_id: number;
  invited_by: number;
  role: string;
  status: 'pending' | 'accepted' | 'declined';
  created_at: string;
  space_name: string;
  invited_by_name: string;
};

export type SpacesResponse = {
  success: boolean;
  spaces: Space[];
  pending_invitations: Invitation[];
};

export type GameType = {
  id: number;
  space_id: number;
  name: string;
  description?: string;
  win_condition: "highest_score" | "lowest_score" | "ranking" | "win_loss";
  min_players?: number;
  max_players?: number | null;
  is_global?: number;
  game_count?: number;
  avg_round_duration?: number | null;
};

export type Player = {
  id: number;
  space_id: number;
  name: string;
  user_id?: number | null;
  linked_username?: string | null;
};

export type SpaceMember = {
  id: number;
  space_id: number;
  user_id: number;
  role: "admin" | "manager" | "member" | "guest";
  username: string;
  email?: string;
  avatar?: string | null;
  games_participation_restricted?: boolean;
};

export type Game = {
  id: number;
  space_id: number;
  game_type_id: number;
  game_type_name?: string;
  status: "pending" | "in_progress" | "paused" | "completed";
  created_at?: string;
  started_at?: string | null;
  ended_at?: string | null;
  notes?: string | null;
  player_count?: number;
  competition_id?: number | null;
  /** ID temporaire côté client pour les parties créées hors connexion (non envoyé au serveur) */
  _offlineTempId?: string;
};

export type GamesResponse = {
  success: boolean;
  data: Game[];
  total: number;
  page: number;
  perPage: number;
  lastPage: number;
};

export type GamePlayer = {
  id: number;
  game_id: number;
  player_id: number;
  player_name: string;
  total_score: number;
  is_winner?: number;
  rank?: number | null;
};

export type Round = {
  id: number;
  game_id: number;
  round_number: number;
  status: "in_progress" | "paused" | "completed";
  notes?: string | null;
  /** ID temporaire côté client pour les manches créées hors connexion (non envoyé au serveur) */
  _offlineTempId?: string;
  /** Timestamp ms du début de la manche — utilisé hors connexion pour calculer la durée réelle */
  _offlineStartedAt?: number;
};

export type ProfileStats = {
  total_rounds: number;
  rounds_won: number;
  win_rate: number;
  total_spaces: number;
};

export type Comment = {
  id: number;
  game_id: number;
  user_id: number;
  content: string;
  created_at: string;
  updated_at?: string;
  username: string;
  avatar?: string | null;
};

export type GameDetailsResponse = {
  success: boolean;
  game: Game & { win_condition?: string };
  players: GamePlayer[];
  rounds: Round[];
  round_scores: Record<string, Record<string, number>>;
  round_durations?: Record<string, { raw: number; pause: number; play: number }>;
  total_play_seconds?: number;
  comments: Comment[];
  can_comment: boolean;
};

export type SearchComment = {
  id: number;
  content: string;
  created_at?: string;
  username?: string;
  game_id?: number;
};

export type SearchResults = {
  players: Player[];
  game_types: GameType[];
  games: Game[];
  comments: SearchComment[];
};

export type SpaceSearchResponse = {
  success: boolean;
  query: string;
  results: SearchResults;
  total: number;
};

export type LeaderboardEntry = {
  rank: number;
  user_id: number;
  username: string;
  avatar?: string | null;
  rounds_played: number;
  rounds_won: number;
  win_rate: number;
};

export type LeaderboardResponse = {
  success: boolean;
  period: "all" | "7d" | "30d" | "3m" | "6m" | "1y" | "custom";
  custom_from?: string;
  custom_to?: string;
  criteria: {
    min_rounds_played: number;
    min_spaces_played: number;
  };
  leaderboard: LeaderboardEntry[];
  total: number;
};

export type Competition = {
  id: number;
  space_id: number;
  name: string;
  description?: string | null;
  status: "planned" | "active" | "paused" | "closed";
  starts_at?: string | null;
  ends_at?: string | null;
  created_by?: number | null;
  creator_name?: string | null;
  session_count: number;
};

export type CompetitionParticipant = {
  player_id: number;
  name: string;
  linked_username?: string | null;
  rounds_played: number;
  rounds_won: number;
  win_rate: number;
};

export type CompetitionStats = {
  total_games: number;
  completed_games: number;
  total_rounds: number;
  total_play_seconds: number;
  avg_play_seconds_per_game: number;
  avg_rounds_per_competitor: number;
  avg_win_rate: number;
};

export type CompetitionDetailsResponse = {
  success: boolean;
  competition: Competition;
  participants: CompetitionParticipant[];
  stats: CompetitionStats;
  /** Staff du site : tableau et écran géant gérables. */
  can_organize?: boolean;
  has_bracket?: boolean;
  /** Lien d'écran géant (organisateurs seulement, null si désactivé). */
  screen_url?: string | null;
};

export type TicketsResponse = {
  success: boolean;
  data: ContactTicket[];
  total: number;
  page: number;
  perPage: number;
  lastPage: number;
};

export type ContactTicket = {
  id: number;
  space_id: number;
  user_id: number;
  /** Slug d'une catégorie administrable (voir GET /api/ticket-categories). */
  category: string;
  category_label?: string;
  category_color?: string;
  subject: string;
  status: "open" | "in_progress" | "closed";
  closed_by?: number | null;
  closed_at?: string | null;
  created_at: string;
  updated_at: string;
  // Champs joints
  author_username?: string;
  space_name?: string;
  message_count?: number;
};

export type ContactMessage = {
  id: number;
  ticket_id: number;
  user_id: number;
  body: string;
  created_at: string;
  // Champs joints
  username?: string;
  global_role?: string;
  avatar?: string | null;
};

export type MemberCard = {
  id: number;
  player_id: number;
  space_id: number;
  reference: string;
  signature: string;
  is_active: 0 | 1;
  created_at: string;
  updated_at: string;
  // Champs joints depuis players / spaces / space_members
  player_name?: string;
  player_joined_at?: string;
  space_name?: string;
  space_role?: string;
  signature_valid?: boolean;
};

// ─── Arbitrage (Referee) ─────────────────────────────────────────────────────

export type RefereeSession = {
  session_id: number;
  session_number: number;
  competition_id: number;
  competition_name: string;
  space_id: number;
  referee_name: string;
  is_active: boolean;
  pause_until: string | null;
  closed_at: string | null;
};

export type RefereeLoginResponse = {
  success: boolean;
  token: string;
  session: RefereeSession;
};

export type RefereeAssignedSession = {
  session_id: number;
  session_number: number;
  competition_id: number;
  competition_name: string;
  competition_status: "planned" | "active" | "paused" | "closed";
  space_id: number;
  space_name: string;
  referee_name: string;
  is_active: boolean;
  is_locked: boolean;
  pause_until: string | null;
  game_count: number;
};

export type RefereeGameType = {
  id: number;
  name: string;
  win_condition: "highest_score" | "lowest_score" | "ranking" | "win_loss";
  min_players: number;
  max_players: number | null;
};

export type RefereePlayer = {
  id: number;
  name: string;
  linked_username: string | null;
  is_restricted: boolean;
};

export type RefereeGame = {
  id: number;
  game_type_id: number;
  game_type_name: string;
  win_condition: "highest_score" | "lowest_score" | "ranking" | "win_loss";
  status: "in_progress" | "completed";
  notes: string | null;
  created_at: string;
  ended_at: string | null;
  player_count: number;
  round_count: number;
  /** Tableau de bord : manche ouverte (en cours ou en pause). */
  active_round?: { id: number; round_number: number; status: "in_progress" | "paused" } | null;
  /** Tableau de bord : joueur classé premier. */
  leader?: { name: string; total_score: number | null } | null;
};

export type RefereeRoundScore = {
  player_id: number;
  score: number | null;
  won: boolean | null;
  rank: number | null;
};

export type RefereeRound = {
  id: number;
  round_number: number;
  status: "in_progress" | "paused" | "completed";
  started_at: string | null;
  ended_at: string | null;
  play_seconds?: number;
  scores: RefereeRoundScore[];
};

export type RefereeGamePlayer = {
  player_id: number;
  name: string;
  total_score: number | null;
  wins: number | null;
  rank: number | null;
};

export type RefereeGameDetail = RefereeGame & {
  players: RefereeGamePlayer[];
  rounds: RefereeRound[];
};

export type RefereeDashboardResponse = {
  success: boolean;
  session: RefereeSession;
  games: RefereeGame[];
  game_types: RefereeGameType[];
  players: RefereePlayer[];
};

// ─── Notifications in-app ─────────────────────────────────────────────────────

export type NotificationItem = {
  id: number;
  type: string;
  title: string;
  message: string;
  url: string | null;
  is_read: number;
  created_at: string;
};

export type NotificationsResponse = {
  unread_count: number;
  notifications: NotificationItem[];
  new_items: NotificationItem[];
  max_id: number;
};

export type NotificationChannel = "in_app" | "push" | "email";

export type NotificationPreferenceCategory = {
  key: string;
  label: string;
  help: string;
} & Record<NotificationChannel, boolean>;
