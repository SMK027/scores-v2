import type { ReactNode } from "react";
import { ScreenHeader } from "../../components/ui";
import { useNavigation } from "../../navigation/Navigator";
import type { SpaceSection } from "../../navigation/routes";
import type { Space, User } from "../../types/api";
import { SECTION_META } from "./meta";
import type { SpaceDataHandle } from "./useSpaceData";

export type SectionProps = {
  token: string;
  user: User;
  space: Space;
  data: SpaceDataHandle;
  /** Élément à mettre en avant (ouvert depuis la recherche). */
  highlightId?: number;
};

/** En-tête d'une section : nom de l'espace en surtitre, retour vers l'accueil de l'espace. */
export function SectionHeader({ space, section, actions, title }: { space: Space; section: SpaceSection; actions?: ReactNode; title?: string }) {
  const nav = useNavigation();
  return <ScreenHeader eyebrow={space.name} title={title ?? SECTION_META[section].title} onBack={nav.pop} actions={actions} />;
}

export function canManageSpace(space: Space): boolean {
  return space.user_role === "admin" || space.user_role === "manager";
}
