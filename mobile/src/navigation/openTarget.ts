import { fetchSpaces } from "../services/api";
import type { PushTarget } from "../services/pushNavigation";
import type { Navigation } from "./Navigator";
import type { SpaceSection } from "./routes";

/** Cible à ouvrir : notification, ou section d'un espace (résultat de recherche). */
export type OpenTarget = PushTarget | { screen: "section"; spaceId: number; section: SpaceSection; highlightId?: number };

/** Chemin d'une URL du site (« https://hote/spaces/3 » → « /spaces/3 »), pour pushTarget. */
export function toSitePath(url: string | null | undefined): string {
  if (!url) return "";
  const match = url.match(/^https?:\/\/[^/]+(\/.*)?$/i);
  return match ? match[1] ?? "/" : url;
}

/**
 * Ouvre l'écran correspondant à une cible de notification, dans l'onglet Espaces pour une
 * partie, une compétition ou un espace. Renvoie false si la cible n'a pas d'écran dans l'appli.
 */
export async function openTarget(nav: Navigation, token: string, target: OpenTarget): Promise<boolean> {
  if (target.screen === "dashboard") {
    nav.switchTab("home");
    return true;
  }
  if (target.screen === "notifications") {
    return false;
  }
  if (target.screen === "moderation-ticket") {
    nav.openInTab("profile", [{ name: "moderation" }, { name: "moderation-ticket", ticketId: target.ticketId }]);
    return true;
  }

  const { spaces } = await fetchSpaces(token);
  const space = spaces.find((item) => item.id === target.spaceId);
  if (!space) {
    return false;
  }

  if (target.screen === "game") {
    nav.openInTab("spaces", [{ name: "space", space }, { name: "game", space, gameId: target.gameId }]);
  } else if (target.screen === "section") {
    nav.openInTab("spaces", [{ name: "space", space }, { name: "space-section", space, section: target.section, highlightId: target.highlightId }]);
  } else if (target.screen === "competition") {
    nav.openInTab("spaces", [{ name: "space", space }, { name: "competition", space, competitionId: target.competitionId }]);
  } else {
    nav.openInTab("spaces", [{ name: "space", space }]);
  }
  return true;
}
