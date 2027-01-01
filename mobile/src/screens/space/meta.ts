import type { IconName, Tone } from "../../components/ui";
import type { SpaceSection } from "../../navigation/routes";
import type { Competition, ContactTicket, Game, GameType } from "../../types/api";

export const SECTION_META: Record<SpaceSection, { title: string; hint: string; icon: IconName }> = {
  games: { title: "Parties", hint: "Toutes les parties de l'espace", icon: "game-controller-outline" },
  create: { title: "Nouvelle partie", hint: "Choisissez le jeu et les joueurs", icon: "add-circle-outline" },
  stats: { title: "Statistiques", hint: "Taux de victoire des joueurs", icon: "stats-chart-outline" },
  players: { title: "Joueurs", hint: "Joueurs et comptes rattachés", icon: "people-outline" },
  gameTypes: { title: "Types de jeu", hint: "Règles et conditions de victoire", icon: "extension-puzzle-outline" },
  members: { title: "Membres", hint: "Rôles et invitations", icon: "shield-half-outline" },
  contact: { title: "Contact modération", hint: "Tickets envoyés à l'équipe", icon: "mail-outline" },
  search: { title: "Recherche", hint: "Joueurs, jeux, parties, commentaires", icon: "search-outline" },
  leaderboard: { title: "Classement", hint: "Classement global des joueurs", icon: "trophy-outline" },
  competitions: { title: "Compétitions", hint: "Tournois et sessions", icon: "flag-outline" },
  card: { title: "Ma carte de membre", hint: "Carte numérique pour cet espace", icon: "id-card-outline" },
  records: { title: "Records", hint: "Meilleures manches, séries et victoires", icon: "ribbon-outline" },
  seasons: { title: "Saisons", hint: "Classements et podiums par période", icon: "calendar-number-outline" },
};

export function gameStatusMeta(status: Game["status"]): { label: string; tone: Tone } {
  switch (status) {
    case "in_progress":
      return { label: "En cours", tone: "success" };
    case "completed":
      return { label: "Terminée", tone: "primary" };
    case "paused":
      return { label: "En pause", tone: "warning" };
    case "pending":
    default:
      return { label: "En attente", tone: "neutral" };
  }
}

export function competitionStatusMeta(status: Competition["status"]): { label: string; tone: Tone } {
  switch (status) {
    case "active":
      return { label: "Active", tone: "success" };
    case "paused":
      return { label: "En pause", tone: "warning" };
    case "planned":
      return { label: "Planifiée", tone: "neutral" };
    case "closed":
    default:
      return { label: "Clôturée", tone: "primary" };
  }
}

export function winConditionLabel(winCondition: GameType["win_condition"]): string {
  switch (winCondition) {
    case "highest_score":
      return "Score le plus élevé";
    case "lowest_score":
      return "Score le plus bas";
    case "ranking":
      return "Classement";
    case "win_loss":
      return "Victoire/Défaite";
    default:
      return winCondition;
  }
}

export const WIN_CONDITIONS: GameType["win_condition"][] = ["highest_score", "lowest_score", "ranking", "win_loss"];

export function formatShortDate(value?: string | null): string {
  if (!value) {
    return "Date inconnue";
  }
  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) {
    return "Date inconnue";
  }
  return parsed.toLocaleDateString("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric" });
}

// Catégories historiques : repli tant que GET /api/ticket-categories n'a pas répondu.
export const TICKET_CATEGORY_LABELS: Record<string, string> = {
  assistance: "Demande d'assistance",
  competition_request: "Demande de compétition",
  restriction_contest: "Contestation de restriction",
  member_report: "Signalement de membre(s)",
  bug_report: "Signalement de bug",
};

export const TICKET_STATUS: Record<ContactTicket["status"], { label: string; tone: Tone }> = {
  open: { label: "Ouvert", tone: "success" },
  in_progress: { label: "En cours", tone: "warning" },
  closed: { label: "Fermé", tone: "neutral" },
};
