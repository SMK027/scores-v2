import { useMemo } from "react";
import { StyleSheet } from "react-native";
import { Badge, Button, Card, EmptyState, IconButton, InlineAlert, ListRow, Screen, ScreenHeader, Section, StatGrid, Text } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useSiteStatus } from "../../context/SiteStatusContext";
import { useNavigation, useRefocusEffect } from "../../navigation/Navigator";
import type { SpaceSection } from "../../navigation/routes";
import type { AppTheme } from "../../styles";
import type { Space, User } from "../../types/api";
import { getRoleLabel } from "../../utils/roles";
import { SECTION_META, formatShortDate, gameStatusMeta } from "./meta";
import { useCompetitions } from "./useCompetitions";
import { useSpaceData } from "./useSpaceData";

type Props = {
  token: string;
  user: User;
  space: Space;
};

const ACTIVE_STATUSES = new Set(["in_progress", "paused", "pending"]);

/** Accueil d'un espace : parties en cours, lancement rapide, accès à toutes les sections. */
export function SpaceHomeScreen({ token, user, space }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const { isFeatureEnabled } = useSiteStatus();
  const competitionsEnabled = isFeatureEnabled("competitions");
  const memberCardsEnabled = isFeatureEnabled("member_cards");

  const data = useSpaceData(token, space.id);
  const competitions = useCompetitions(token, space.id, competitionsEnabled);

  // Retour d'une partie ou d'une section : les compteurs et statuts ont pu changer.
  useRefocusEffect(() => {
    void data.reload();
  });

  const canManage = space.user_role === "admin" || space.user_role === "manager";
  const linkedPlayer = data.players.find((player) => player.user_id === user.id) ?? null;
  const activeGames = data.recentGames.filter((game) => ACTIVE_STATUSES.has(game.status)).slice(0, 4);

  const open = (section: SpaceSection) => nav.push({ name: "space-section", space, section });

  const exploreSections: SpaceSection[] = [
    "leaderboard",
    "stats",
    "records",
    "seasons",
    ...(competitionsEnabled ? (["competitions"] as const) : []),
    ...(linkedPlayer && memberCardsEnabled ? (["card"] as const) : []),
  ];
  const manageSections: SpaceSection[] = ["players", "gameTypes", ...(canManage ? (["members", "contact"] as const) : [])];

  const sectionSubtitle = (section: SpaceSection): string => {
    switch (section) {
      case "players":
        return `${data.players.length} joueur${data.players.length > 1 ? "s" : ""}`;
      case "gameTypes":
        return `${data.gameTypes.length} type${data.gameTypes.length > 1 ? "s" : ""}`;
      case "members":
        return `${data.members.length} membre${data.members.length > 1 ? "s" : ""}`;
      case "competitions":
        return competitions.loaded
          ? `${competitions.competitions.length} compétition${competitions.competitions.length > 1 ? "s" : ""}`
          : SECTION_META.competitions.hint;
      default:
        return SECTION_META[section].hint;
    }
  };

  return (
    <Screen
      header={
        <ScreenHeader
          title={space.name}
          subtitle={space.user_role ? getRoleLabel(space.user_role) : null}
          onBack={nav.pop}
          backLabel="Retour aux espaces"
          actions={<IconButton icon="search-outline" label="Rechercher dans l'espace" onPress={() => open("search")} />}
        />
      }
      loading={!data.loaded}
      refreshing={data.loading && data.loaded}
      onRefresh={() => void data.reload()}
    >
      {data.error ? <InlineAlert message={data.error} tone={data.loaded && data.players.length > 0 ? "warning" : "danger"} /> : null}

      {space.description ? <Text style={styles.description}>{space.description}</Text> : null}

      <Button label="Nouvelle partie" icon="add" onPress={() => open("create")} />

      <StatGrid
        items={[
          { label: "Parties", value: data.gamesTotal, onPress: () => open("games") },
          { label: "Joueurs", value: data.players.length, onPress: () => open("players") },
          { label: "Types", value: data.gameTypes.length, onPress: () => open("gameTypes") },
          ...(competitionsEnabled
            ? [{ label: "Compét.", value: competitions.loaded ? competitions.competitions.length : "–", onPress: () => open("competitions") }]
            : []),
        ]}
      />

      <Section title="Parties en cours" actionLabel="Tout voir" onAction={() => open("games")}>
        {activeGames.length === 0 ? (
          <Card>
            <EmptyState
              icon="game-controller-outline"
              title="Aucune partie en cours"
              message="Lancez une partie pour commencer à compter les points."
            />
          </Card>
        ) : (
          <Card flush>
            {activeGames.map((game, index) => {
              const status = gameStatusMeta(game.status);
              return (
                <ListRow
                  key={game.id}
                  icon="game-controller-outline"
                  title={game.game_type_name || "Partie"}
                  subtitle={`${game.player_count ?? "–"} joueurs · ${formatShortDate(game.created_at)}`}
                  trailing={<Badge label={status.label} tone={status.tone} dot />}
                  onPress={() => nav.push({ name: "game", space, gameId: game.id })}
                  last={index === activeGames.length - 1}
                />
              );
            })}
          </Card>
        )}
      </Section>

      <Section title="Explorer">
        <Card flush>
          {exploreSections.map((section, index) => (
            <ListRow
              key={section}
              icon={SECTION_META[section].icon}
              title={SECTION_META[section].title}
              subtitle={sectionSubtitle(section)}
              onPress={() => open(section)}
              last={index === exploreSections.length - 1}
            />
          ))}
        </Card>
      </Section>

      <Section title={canManage ? "Gérer" : "Espace"}>
        <Card flush>
          {manageSections.map((section, index) => (
            <ListRow
              key={section}
              icon={SECTION_META[section].icon}
              iconTone="neutral"
              title={SECTION_META[section].title}
              subtitle={sectionSubtitle(section)}
              onPress={() => open(section)}
              last={index === manageSections.length - 1}
            />
          ))}
        </Card>
      </Section>
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    description: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.md,
      lineHeight: 22,
    },
  });
