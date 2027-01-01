/**
 * Cible de navigation d'une notification push touchée, d'après ses données (url du site et
 * identifiants joints par le serveur). Les liens web sont traduits en écrans de l'appli.
 */
export type PushTarget =
  | { screen: "game"; spaceId: number; gameId: number }
  | { screen: "competition"; spaceId: number; competitionId: number }
  | { screen: "space"; spaceId: number }
  | { screen: "dashboard" }
  | { screen: "moderation-ticket"; ticketId: number }
  | { screen: "notifications" };

function toId(value: unknown): number | null {
  const id = typeof value === "number" ? value : typeof value === "string" ? Number(value) : NaN;
  return Number.isInteger(id) && id > 0 ? id : null;
}

export function pushTarget(data: Record<string, unknown> | null | undefined): PushTarget {
  if (!data) {
    return { screen: "notifications" };
  }
  const type = typeof data.type === "string" ? data.type : "";
  // Invitations d'espace (ancien type « space_invitation » compris) : à accepter depuis l'accueil.
  if (type === "space.invite" || type === "space_invitation") {
    return { screen: "dashboard" };
  }

  const url = typeof data.url === "string" ? data.url : "";
  // Ticket assigné (staff du site) : écran de modération.
  const ticket = url.match(/^\/admin\/contact\/(\d+)/);
  if (ticket) {
    return { screen: "moderation-ticket", ticketId: Number(ticket[1]) };
  }
  const game = url.match(/^\/spaces\/(\d+)\/games\/(\d+)/);
  if (game) {
    return { screen: "game", spaceId: Number(game[1]), gameId: Number(game[2]) };
  }
  const competition = url.match(/^\/spaces\/(\d+)\/competitions\/(\d+)/);
  if (competition) {
    return { screen: "competition", spaceId: Number(competition[1]), competitionId: Number(competition[2]) };
  }

  const spaceId = toId(data.space_id);
  const gameId = toId(data.game_id);
  const competitionId = toId(data.competition_id);
  if (spaceId && gameId) {
    return { screen: "game", spaceId, gameId };
  }
  if (spaceId && competitionId) {
    return { screen: "competition", spaceId, competitionId };
  }
  const space = url.match(/^\/spaces\/(\d+)/);
  if (space) {
    return { screen: "space", spaceId: Number(space[1]) };
  }
  return { screen: "notifications" };
}
