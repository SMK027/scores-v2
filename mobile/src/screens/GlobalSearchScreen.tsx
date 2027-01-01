import { useEffect, useRef, useState } from "react";
import { ActivityIndicator, Linking } from "react-native";
import { API_BASE_URL } from "../config/constants";
import { Card, EmptyState, InlineAlert, ListRow, Screen, ScreenHeader, Section, TextField } from "../components/ui";
import type { IconName } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { useNavigation } from "../navigation/Navigator";
import { openTarget } from "../navigation/openTarget";
import type { OpenTarget } from "../navigation/openTarget";
import { ApiError } from "../services/api";
import { globalSearch } from "../services/features";
import type { GlobalSearchGroup, GlobalSearchItem } from "../types/features";

const GROUP_ICONS: Record<string, IconName> = {
  spaces: "albums-outline",
  players: "person-outline",
  game_types: "extension-puzzle-outline",
  competitions: "flag-outline",
  games: "game-controller-outline",
};

function toOpenTarget(item: GlobalSearchItem): OpenTarget | null {
  const { type, space_id: spaceId, id } = item.target;
  if (spaceId === null) return null;
  switch (type) {
    case "space":
      return { screen: "space", spaceId };
    case "game":
      return { screen: "game", spaceId, gameId: id };
    case "competition":
      return { screen: "competition", spaceId, competitionId: id };
    case "player":
      return { screen: "section", spaceId, section: "players", highlightId: id };
    case "game_type":
      return { screen: "section", spaceId, section: "gameTypes", highlightId: id };
    default:
      return null;
  }
}

/** Recherche dans tous les espaces du compte : espaces, joueurs, types de jeu, compétitions, parties. */
export function GlobalSearchScreen({ token }: { token: string }) {
  const { theme } = useAppTheme();
  const nav = useNavigation();
  const [query, setQuery] = useState("");
  const [groups, setGroups] = useState<GlobalSearchGroup[] | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const requestId = useRef(0);

  useEffect(() => {
    const q = query.trim();
    if (q.length < 2) {
      setGroups(null);
      setLoading(false);
      return;
    }
    const id = ++requestId.current;
    setLoading(true);
    const timer = setTimeout(() => {
      globalSearch(token, q)
        .then((result) => {
          if (id === requestId.current) {
            setGroups(result);
            setError(null);
          }
        })
        .catch((err) => {
          if (id === requestId.current) setError(err instanceof ApiError ? err.message : "Recherche impossible.");
        })
        .finally(() => {
          if (id === requestId.current) setLoading(false);
        });
    }, 300);
    return () => clearTimeout(timer);
  }, [query, token]);

  const open = async (item: GlobalSearchItem) => {
    const target = toOpenTarget(item);
    const opened = target ? await openTarget(nav, token, target).catch(() => false) : false;
    if (!opened) {
      void Linking.openURL(`${API_BASE_URL}${item.url}`);
    }
  };

  return (
    <Screen header={<ScreenHeader title="Rechercher" onBack={nav.pop} />} keyboard>
      <TextField
        value={query}
        onChangeText={setQuery}
        placeholder="Joueur, jeu, compétition, n° de partie…"
        icon="search-outline"
        autoFocus
        autoCorrect={false}
        returnKeyType="search"
        trailing={loading ? <ActivityIndicator size="small" color={theme.colors.primary} /> : undefined}
      />
      {error ? <InlineAlert message={error} /> : null}

      {groups === null ? (
        <Card>
          <EmptyState icon="search-outline" title="Tous vos espaces" message="Saisissez au moins deux caractères. « #45 » retrouve la partie n° 45." />
        </Card>
      ) : groups.length === 0 && !loading ? (
        <Card>
          <EmptyState icon="file-tray-outline" title="Aucun résultat" message={`Rien ne correspond à « ${query.trim()} ».`} />
        </Card>
      ) : (
        groups.map((group) => (
          <Section key={group.key} title={group.label}>
            <Card flush>
              {group.items.map((item, index) => (
                <ListRow
                  key={`${group.key}-${item.target.id}-${index}`}
                  icon={GROUP_ICONS[group.key] ?? "search-outline"}
                  title={item.label}
                  subtitle={item.hint || null}
                  onPress={() => void open(item)}
                  last={index === group.items.length - 1}
                />
              ))}
            </Card>
          </Section>
        ))
      )}
    </Screen>
  );
}
