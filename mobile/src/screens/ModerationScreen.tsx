import { useCallback, useEffect, useMemo, useState } from "react";
import { FlatList, RefreshControl, StyleSheet, View } from "react-native";
import { Badge, Button, Card, ChipGroup, EmptyState, InlineAlert, ListRow, Screen, ScreenHeader, StatGrid, Text } from "../components/ui";
import type { Tone } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { useNavigation, useRefocusEffect } from "../navigation/Navigator";
import { ApiError } from "../services/api";
import { fetchModerationTickets } from "../services/features";
import type { AppTheme } from "../styles";
import type { ModerationListResponse, ModerationTicket, TicketPriority } from "../types/features";
import { formatShortDate } from "./space/meta";

export const PRIORITY_TONE: Record<TicketPriority, Tone> = { urgent: "danger", high: "warning", normal: "info", low: "neutral" };
export const PRIORITY_LABEL: Record<TicketPriority, string> = { urgent: "Urgente", high: "Haute", normal: "Normale", low: "Basse" };
export const STATUS_META: Record<ModerationTicket["status"], { label: string; tone: Tone }> = {
  open: { label: "Ouvert", tone: "warning" },
  in_progress: { label: "En cours", tone: "info" },
  closed: { label: "Fermé", tone: "neutral" },
};

const STATUS_FILTERS = [
  { value: "active", label: "À traiter" },
  { value: "open", label: "Ouverts" },
  { value: "in_progress", label: "En cours" },
  { value: "closed", label: "Fermés" },
  { value: "", label: "Tous" },
] as const;

const ASSIGNEE_FILTERS = [
  { value: "", label: "Tout le monde" },
  { value: "me", label: "Moi" },
  { value: "none", label: "Sans responsable" },
] as const;

type StatusFilter = (typeof STATUS_FILTERS)[number]["value"];
type AssigneeFilter = (typeof ASSIGNEE_FILTERS)[number]["value"];

/** Modération (staff du site) : tickets de contact de tous les espaces. */
export function ModerationScreen({ token }: { token: string }) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const [status, setStatus] = useState<StatusFilter>("active");
  const [assignee, setAssignee] = useState<AssigneeFilter>("");
  const [priority, setPriority] = useState<TicketPriority | "">("");
  const [tickets, setTickets] = useState<ModerationTicket[]>([]);
  const [meta, setMeta] = useState<Pick<ModerationListResponse, "summary" | "lastPage" | "total"> | null>(null);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(
    async (nextPage = 1) => {
      try {
        setError(null);
        setLoading(true);
        // « À traiter » : tickets ouverts et en cours, chargés ensemble côté serveur par statut.
        const statuses = status === "active" ? ["open", "in_progress"] : [status];
        const responses = await Promise.all(statuses.map((s) => fetchModerationTickets(token, { status: s, assignee, priority, page: nextPage })));
        const merged = responses.flatMap((r) => r.data);
        setTickets((previous) => (nextPage === 1 ? merged : [...previous, ...merged]));
        setMeta({
          summary: responses[0].summary,
          lastPage: Math.max(...responses.map((r) => r.lastPage)),
          total: responses.reduce((sum, r) => sum + r.total, 0),
        });
        setPage(nextPage);
      } catch (err) {
        setError(err instanceof ApiError ? err.message : "Impossible de charger les tickets.");
      } finally {
        setLoading(false);
      }
    },
    [assignee, priority, status, token]
  );

  useEffect(() => {
    void load(1);
  }, [load]);

  useRefocusEffect(() => {
    void load(1);
  });

  const summary = meta?.summary;
  const header = (
    <View style={styles.header}>
      {error ? <InlineAlert message={error} actionLabel="Réessayer" onAction={() => void load(1)} /> : null}
      {summary ? (
        <StatGrid
          items={(["urgent", "high", "normal"] as TicketPriority[])
            .map((p) => ({
              label: PRIORITY_LABEL[p],
              value: summary.by_priority[p] ?? 0,
              accent: priority === p,
              onPress: () => setPriority(priority === p ? "" : p),
            }))
            .concat([{ label: "Sans resp.", value: summary.unassigned, accent: assignee === "none", onPress: () => setAssignee(assignee === "none" ? "" : "none") }])}
        />
      ) : null}
      <ChipGroup options={STATUS_FILTERS} value={status} onChange={setStatus} scroll />
      <ChipGroup options={ASSIGNEE_FILTERS} value={assignee} onChange={setAssignee} scroll />
      {priority ? <Text style={styles.muted}>Priorité : {PRIORITY_LABEL[priority]} (touchez la tuile pour retirer le filtre)</Text> : null}
    </View>
  );

  return (
    <Screen scroll={false} header={<ScreenHeader title="Modération" subtitle={meta ? `${meta.total} ticket${meta.total > 1 ? "s" : ""}` : null} onBack={nav.pop} />}>
      <FlatList
        data={tickets}
        keyExtractor={(item) => `${item.id}`}
        contentContainerStyle={styles.content}
        ListHeaderComponent={header}
        refreshControl={<RefreshControl refreshing={loading && tickets.length > 0} onRefresh={() => void load(1)} tintColor={theme.colors.primary} />}
        ListEmptyComponent={
          !loading ? (
            <Card>
              <EmptyState icon="checkmark-done-outline" title="Rien à traiter" message="Aucun ticket ne correspond à ces filtres." />
            </Card>
          ) : undefined
        }
        renderItem={({ item }) => (
          <Card flush style={styles.item}>
            <ListRow
              icon="mail-outline"
              iconTone={PRIORITY_TONE[item.priority]}
              title={`#${item.id} · ${item.subject}`}
              subtitle={`${item.space_name ?? "Espace"} · ${item.author_username ?? ""} · ${formatShortDate(item.updated_at)}\n${item.category_label}${item.assignee_username ? ` · ${item.assignee_username}` : " · sans responsable"}`}
              numberOfLines={2}
              trailing={
                <View style={styles.badges}>
                  <Badge label={PRIORITY_LABEL[item.priority]} tone={PRIORITY_TONE[item.priority]} />
                  <Badge label={STATUS_META[item.status].label} tone={STATUS_META[item.status].tone} dot />
                </View>
              }
              onPress={() => nav.push({ name: "moderation-ticket", ticketId: item.id })}
              last
            />
          </Card>
        )}
        ListFooterComponent={
          meta && page < meta.lastPage ? (
            <Button label="Charger plus" variant="secondary" onPress={() => void load(page + 1)} loading={loading} />
          ) : undefined
        }
      />
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    content: {
      paddingHorizontal: theme.spacing.lg,
      flexGrow: 1,
      gap: theme.spacing.sm,
      paddingBottom: theme.spacing.xxl,
    },
    header: {
      gap: theme.spacing.md,
      marginBottom: theme.spacing.sm,
    },
    item: {
      overflow: "hidden",
    },
    badges: {
      alignItems: "flex-end",
      gap: 4,
    },
    muted: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
  });
