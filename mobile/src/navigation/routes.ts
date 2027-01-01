import type { RefereeSession, Space } from "../types/api";

/** Sections d'un espace, ouvertes depuis son accueil. */
export type SpaceSection =
  | "games"
  | "create"
  | "stats"
  | "players"
  | "gameTypes"
  | "members"
  | "contact"
  | "search"
  | "leaderboard"
  | "competitions"
  | "card"
  | "records"
  | "seasons";

export type Route =
  // Hors connexion
  | { name: "welcome" }
  | { name: "login" }
  // Racines des onglets
  | { name: "home" }
  | { name: "spaces" }
  | { name: "notifications" }
  | { name: "profile" }
  // Écrans empilés
  | { name: "create-space" }
  | { name: "space"; space: Space }
  | { name: "space-section"; space: Space; section: SpaceSection; highlightId?: number }
  | { name: "create-player"; space: Space }
  | { name: "create-game-type"; space: Space }
  | { name: "game"; space: Space; gameId: number }
  | { name: "competition"; space: Space; competitionId: number }
  | { name: "bracket"; space: Space; competitionId: number; competitionName: string }
  | { name: "global-search" }
  | { name: "security" }
  | { name: "moderation" }
  | { name: "moderation-ticket"; ticketId: number }
  | { name: "referee-login"; competitionId?: number }
  | { name: "referee-dashboard"; refereeToken: string; session: RefereeSession }
  | { name: "sync" };

export type TabKey = "home" | "spaces" | "notifications" | "profile";

/** Pile hors connexion (accueil, connexion, arbitre invité) : sans barre d'onglets. */
export type StackKey = TabKey | "guest";

export const TAB_ROOTS: Record<TabKey, Route> = {
  home: { name: "home" },
  spaces: { name: "spaces" },
  notifications: { name: "notifications" },
  profile: { name: "profile" },
};

/** Écrans plein écran : formulaires, saisie de scores, arbitrage. La barre d'onglets s'efface. */
export const FULLSCREEN_ROUTES: ReadonlySet<Route["name"]> = new Set([
  "create-space",
  "create-player",
  "create-game-type",
  "game",
  "referee-login",
  "referee-dashboard",
  "sync",
]);
