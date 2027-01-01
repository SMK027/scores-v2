import { useRef, useState } from "react";
import { Card, ChipGroup, EmptyState, InlineAlert, ListRow, Screen, Section, TextField } from "../../components/ui";
import type { IconName } from "../../components/ui";
import { useNetwork } from "../../context/NetworkContext";
import { useNavigation } from "../../navigation/Navigator";
import { ApiError, fetchSpaceSearch } from "../../services/api";
import type { SearchResults } from "../../types/api";
import { SectionHeader } from "./common";
import type { SectionProps } from "./common";
import { formatShortDate } from "./meta";

type Filter = "all" | "players" | "game_types" | "games" | "comments";

const FILTERS = [
  { value: "all", label: "Tout" },
  { value: "players", label: "Joueurs" },
  { value: "game_types", label: "Types" },
  { value: "games", label: "Parties" },
  { value: "comments", label: "Commentaires" },
] as const;

type Row = { key: string; icon: IconName; title: string; subtitle: string; onPress?: () => void };

export function SearchSection({ token, space, data }: SectionProps) {
  const nav = useNavigation();
  const { isOnline } = useNetwork();
  const [query, setQuery] = useState("");
  const [filter, setFilter] = useState<Filter>("all");
  const [results, setResults] = useState<SearchResults | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const requestId = useRef(0);

  const submit = async () => {
    const q = query.trim();
    if (!q) return;

    if (!isOnline) {
      // Hors connexion : recherche dans les données déjà chargées.
      const lower = q.toLowerCase();
      setResults({
        players: data.players.filter((p) => p.name.toLowerCase().includes(lower)),
        game_types: data.gameTypes.filter((gt) => gt.name.toLowerCase().includes(lower)),
        games: data.recentGames.filter((g) => g.game_type_name?.toLowerCase().includes(lower) || g.notes?.toLowerCase().includes(lower)),
        comments: [],
      });
      return;
    }

    const id = ++requestId.current;
    try {
      setLoading(true);
      setError(null);
      const response = await fetchSpaceSearch(token, space.id, q);
      if (id === requestId.current) setResults(response);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de lancer la recherche.");
      setResults(null);
    } finally {
      if (id === requestId.current) setLoading(false);
    }
  };

  const groups: Array<{ key: Exclude<Filter, "all">; title: string; rows: Row[] }> = results
    ? [
        {
          key: "players",
          title: "Joueurs",
          rows: results.players.map((p) => ({
            key: `p${p.id}`,
            icon: "person-outline",
            title: p.name,
            subtitle: "Joueur",
            onPress: () => nav.push({ name: "space-section", space, section: "players", highlightId: p.id }),
          })),
        },
        {
          key: "game_types",
          title: "Types de jeu",
          rows: results.game_types.map((gt) => ({
            key: `t${gt.id}`,
            icon: "extension-puzzle-outline",
            title: gt.name,
            subtitle: "Type de jeu",
            onPress: () => nav.push({ name: "space-section", space, section: "gameTypes", highlightId: gt.id }),
          })),
        },
        {
          key: "games",
          title: "Parties",
          rows: results.games.map((g) => ({
            key: `g${g.id}`,
            icon: "game-controller-outline",
            title: g.game_type_name || `Partie #${g.id}`,
            subtitle: `Créée le ${formatShortDate(g.created_at)}`,
            onPress: () => nav.push({ name: "game", space, gameId: g.id }),
          })),
        },
        {
          key: "comments",
          title: "Commentaires",
          rows: results.comments.map((c) => ({
            key: `c${c.id}`,
            icon: "chatbubble-outline",
            title: c.content,
            subtitle: c.username || "Auteur inconnu",
            onPress: typeof c.game_id === "number" ? () => nav.push({ name: "game", space, gameId: c.game_id as number }) : undefined,
          })),
        },
      ]
    : [];

  const visibleGroups = groups.filter((group) => (filter === "all" ? group.rows.length > 0 : group.key === filter));
  const total = groups.reduce((sum, group) => sum + group.rows.length, 0);

  return (
    <Screen header={<SectionHeader space={space} section="search" />} keyboard>
      <TextField
        icon="search-outline"
        value={query}
        onChangeText={setQuery}
        placeholder="Joueurs, jeux, parties, commentaires…"
        returnKeyType="search"
        onSubmitEditing={() => void submit()}
        autoFocus
        autoCorrect={false}
        hint={loading ? "Recherche…" : results ? `${total} résultat${total > 1 ? "s" : ""}` : "Validez avec la touche Entrée du clavier."}
      />
      <ChipGroup options={FILTERS} value={filter} onChange={setFilter} scroll />
      {error ? <InlineAlert message={error} /> : null}

      {results && visibleGroups.every((group) => group.rows.length === 0) ? (
        <EmptyState icon="search-outline" title="Aucun résultat" message={`Rien ne correspond à « ${query.trim()} ».`} />
      ) : null}

      {visibleGroups.map((group) =>
        group.rows.length > 0 ? (
          <Section key={group.key} title={`${group.title} · ${group.rows.length}`}>
            <Card flush>
              {group.rows.map((row, index) => (
                <ListRow
                  key={row.key}
                  icon={row.icon}
                  iconTone="neutral"
                  title={row.title}
                  subtitle={row.subtitle}
                  onPress={row.onPress}
                  numberOfLines={2}
                  last={index === group.rows.length - 1}
                />
              ))}
            </Card>
          </Section>
        ) : null
      )}
    </Screen>
  );
}
