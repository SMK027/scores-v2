import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { ActivityIndicator, FlatList, RefreshControl, StyleSheet, View } from "react-native";
import { Badge, BottomSheet, Button, Card, Chip, ChipGroup, EmptyState, IconButton, InlineAlert, ListRow, Screen, Section, Text } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useNetwork } from "../../context/NetworkContext";
import { useNavigation, useRefocusEffect } from "../../navigation/Navigator";
import { ApiError, fetchSpaceGames } from "../../services/api";
import { cacheGames, getCachedGames } from "../../services/db";
import { pendingLocalGames } from "./useSpaceData";
import type { AppTheme } from "../../styles";
import type { Game } from "../../types/api";
import { SectionHeader } from "./common";
import type { SectionProps } from "./common";
import { formatShortDate, gameStatusMeta } from "./meta";

type StatusFilter = "all" | Game["status"];
type PeriodFilter = "all" | "week" | "month" | "year";
type Filters = { status: StatusFilter; period: PeriodFilter; gameTypeId: number | null };

const NO_FILTERS: Filters = { status: "all", period: "all", gameTypeId: null };

const STATUS_OPTIONS = [
  { value: "all", label: "Toutes" },
  { value: "in_progress", label: "En cours" },
  { value: "paused", label: "En pause" },
  { value: "pending", label: "En attente" },
  { value: "completed", label: "Terminées" },
] as const;

const PERIOD_OPTIONS = [
  { value: "all", label: "Toutes" },
  { value: "week", label: "7 derniers jours" },
  { value: "month", label: "30 derniers jours" },
  { value: "year", label: "Cette année" },
] as const;

export function GamesSection({ token, space, data, highlightId }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const { isOnline } = useNetwork();
  const onlineRef = useRef(isOnline);
  onlineRef.current = isOnline;

  const [games, setGames] = useState<Game[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [filters, setFilters] = useState<Filters>(NO_FILTERS);
  const [draft, setDraft] = useState<Filters>(NO_FILTERS);
  const [sheetOpen, setSheetOpen] = useState(false);

  const load = useCallback(
    async (next: Filters, nextPage = 1) => {
      const append = nextPage > 1;
      if (!onlineRef.current) {
        // Hors connexion : cache local, sans filtre ni pagination.
        setGames(await getCachedGames(space.id));
        setPage(1);
        setLastPage(1);
        setLoading(false);
        return;
      }
      try {
        setError(null);
        if (append) setLoadingMore(true);
        else setLoading(true);
        const params: NonNullable<Parameters<typeof fetchSpaceGames>[2]> = { page: nextPage };
        if (next.status !== "all") params.status = next.status;
        if (next.gameTypeId) params.game_type_id = next.gameTypeId;
        if (next.period !== "all") params.period = next.period;
        const response = await fetchSpaceGames(token, space.id, params);
        const unfiltered = next.status === "all" && !next.gameTypeId && next.period === "all";
        // Parties créées hors ligne pas encore envoyées : en tête de la première page sans filtre.
        const locals = nextPage === 1 && unfiltered ? await pendingLocalGames(space.id) : [];
        const pageGames = [...locals, ...response.data];
        setPage(nextPage);
        setLastPage(response.lastPage);
        setGames((previous) => (append ? [...previous, ...pageGames] : pageGames));
        if (nextPage === 1 && unfiltered) {
          void cacheGames(pageGames, space.id);
        }
      } catch (err) {
        const cached = await getCachedGames(space.id);
        if (cached.length > 0 && !append) {
          setGames(cached);
          setLastPage(1);
        } else {
          setError(err instanceof ApiError ? err.message : "Impossible de charger les parties.");
        }
      } finally {
        setLoading(false);
        setLoadingMore(false);
      }
    },
    [space.id, token]
  );

  useEffect(() => {
    void load(NO_FILTERS);
  }, [load]);

  useRefocusEffect(() => {
    void load(filters);
  });

  const activeFilterLabels = [
    filters.status !== "all" ? STATUS_OPTIONS.find((o) => o.value === filters.status)?.label : null,
    filters.period !== "all" ? PERIOD_OPTIONS.find((o) => o.value === filters.period)?.label : null,
    filters.gameTypeId !== null ? data.gameTypes.find((gt) => gt.id === filters.gameTypeId)?.name ?? "Type" : null,
  ].filter((label): label is string => !!label);

  const applyFilters = (next: Filters) => {
    setFilters(next);
    setSheetOpen(false);
    void load(next);
  };

  return (
    <Screen
      scroll={false}
      header={
        <SectionHeader
          space={space}
          section="games"
          actions={
            <>
              <IconButton
                icon="options-outline"
                label="Filtrer les parties"
                badge={activeFilterLabels.length}
                onPress={() => {
                  setDraft(filters);
                  setSheetOpen(true);
                }}
              />
              <IconButton icon="add" label="Nouvelle partie" variant="primary" onPress={() => nav.push({ name: "space-section", space, section: "create" })} />
            </>
          }
        />
      }
    >
      <FlatList
        data={games}
        keyExtractor={(item) => String(item.id)}
        contentContainerStyle={styles.list}
        refreshControl={<RefreshControl refreshing={loading && games.length > 0} onRefresh={() => void load(filters)} colors={[theme.colors.primary]} tintColor={theme.colors.primary} />}
        ListHeaderComponent={
          <View style={styles.headerBlock}>
            {activeFilterLabels.length > 0 ? (
              <View style={styles.filtersRow}>
                {activeFilterLabels.map((label) => (
                  <Chip key={label} label={label} selected />
                ))}
                <Chip label="Effacer" icon="close" onPress={() => applyFilters(NO_FILTERS)} />
              </View>
            ) : null}
            {error ? <InlineAlert message={error} actionLabel="Réessayer" onAction={() => void load(filters)} /> : null}
            {loading && games.length === 0 ? <ActivityIndicator color={theme.colors.primary} style={styles.loader} /> : null}
          </View>
        }
        ListEmptyComponent={
          !loading ? (
            <EmptyState
              icon="game-controller-outline"
              title={activeFilterLabels.length > 0 ? "Aucune partie pour ces filtres" : "Aucune partie pour le moment"}
              message={activeFilterLabels.length > 0 ? "Élargissez les filtres pour voir plus de parties." : "Créez la première partie de l'espace."}
              actionLabel={activeFilterLabels.length > 0 ? "Effacer les filtres" : "Nouvelle partie"}
              onAction={() =>
                activeFilterLabels.length > 0 ? applyFilters(NO_FILTERS) : nav.push({ name: "space-section", space, section: "create" })
              }
            />
          ) : undefined
        }
        renderItem={({ item }) => {
          const status = gameStatusMeta(item.status);
          return (
            <Card flush highlighted={item.id === highlightId} style={styles.item}>
              <ListRow
                icon="game-controller-outline"
                iconTone={status.tone === "success" ? "success" : "primary"}
                title={item.game_type_name || "Partie"}
                subtitle={`${item.player_count ?? "–"} joueurs · ${formatShortDate(item.created_at)}`}
                trailing={item.id < 0 ? <Badge label="En attente" tone="warning" /> : <Badge label={status.label} tone={status.tone} />}
                onPress={() => nav.push({ name: "game", space, gameId: item.id })}
                last
              />
            </Card>
          );
        }}
        ListFooterComponent={
          page < lastPage ? (
            <Button label="Charger plus" variant="secondary" loading={loadingMore} onPress={() => void load(filters, page + 1)} style={styles.more} />
          ) : games.length > 0 ? (
            <Text style={styles.end}>Fin de la liste</Text>
          ) : undefined
        }
      />

      <BottomSheet
        visible={sheetOpen}
        title="Filtrer les parties"
        onClose={() => setSheetOpen(false)}
        footer={
          <>
            <Button label="Réinitialiser" variant="secondary" onPress={() => setDraft(NO_FILTERS)} style={styles.sheetButton} />
            <Button label="Appliquer" onPress={() => applyFilters(draft)} style={styles.sheetButton} />
          </>
        }
      >
        <Section title="Statut">
          <ChipGroup options={STATUS_OPTIONS} value={draft.status} onChange={(status) => setDraft((d) => ({ ...d, status }))} />
        </Section>
        <Section title="Période">
          <ChipGroup options={PERIOD_OPTIONS} value={draft.period} onChange={(period) => setDraft((d) => ({ ...d, period }))} />
        </Section>
        {data.gameTypes.length > 0 ? (
          <Section title="Type de jeu">
            <ChipGroup
              options={[{ value: null, label: "Tous" }, ...data.gameTypes.map((gt) => ({ value: gt.id as number | null, label: gt.name }))]}
              value={draft.gameTypeId}
              onChange={(gameTypeId) => setDraft((d) => ({ ...d, gameTypeId }))}
            />
          </Section>
        ) : null}
      </BottomSheet>
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    list: {
      paddingHorizontal: theme.spacing.lg,
      paddingBottom: theme.spacing.xxl,
      gap: theme.spacing.sm,
      flexGrow: 1,
    },
    headerBlock: {
      gap: theme.spacing.sm,
      paddingTop: theme.spacing.sm,
      paddingBottom: theme.spacing.xs,
    },
    filtersRow: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    loader: {
      marginTop: theme.spacing.xl,
    },
    item: {
      marginBottom: 0,
    },
    more: {
      marginTop: theme.spacing.sm,
    },
    end: {
      textAlign: "center",
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
      paddingVertical: theme.spacing.md,
    },
    sheetButton: {
      flex: 1,
    },
  });
