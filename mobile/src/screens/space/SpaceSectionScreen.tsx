import type { SpaceSection } from "../../navigation/routes";
import type { Space, User } from "../../types/api";
import { CompetitionsSection } from "./CompetitionsSection";
import { ContactSection } from "./ContactSection";
import { CreateGameSection } from "./CreateGameSection";
import { GameTypesSection } from "./GameTypesSection";
import { GamesSection } from "./GamesSection";
import { LeaderboardSection } from "./LeaderboardSection";
import { MemberCardSection } from "./MemberCardSection";
import { MembersSection } from "./MembersSection";
import { PlayersSection } from "./PlayersSection";
import { RecordsSection } from "./RecordsSection";
import { SearchSection } from "./SearchSection";
import { SeasonsSection } from "./SeasonsSection";
import { StatsSection } from "./StatsSection";
import { useSpaceData } from "./useSpaceData";

type Props = {
  token: string;
  user: User;
  space: Space;
  section: SpaceSection;
  highlightId?: number;
};

const SECTIONS = {
  games: GamesSection,
  create: CreateGameSection,
  stats: StatsSection,
  players: PlayersSection,
  gameTypes: GameTypesSection,
  members: MembersSection,
  contact: ContactSection,
  search: SearchSection,
  leaderboard: LeaderboardSection,
  competitions: CompetitionsSection,
  card: MemberCardSection,
  records: RecordsSection,
  seasons: SeasonsSection,
} satisfies Record<SpaceSection, unknown>;

/** Section d'un espace, ouverte depuis son accueil : données partagées via useSpaceData. */
export function SpaceSectionScreen({ token, user, space, section, highlightId }: Props) {
  const data = useSpaceData(token, space.id);
  const Component = SECTIONS[section];
  return <Component token={token} user={user} space={space} data={data} highlightId={highlightId} />;
}
