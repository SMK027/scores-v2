import { useCallback, useEffect, useMemo, useState } from "react";
import { Linking, Share, StyleSheet, View } from "react-native";
import { CalendarButton } from "../components/ExportButton";
import { Avatar, Badge, Button, Card, EmptyState, Icon, IconButton, InlineAlert, ListRow, Screen, ScreenHeader, Section, StatGrid, Text } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { useConfirm } from "../hooks/useConfirm";
import { useNavigation } from "../navigation/Navigator";
import { setCompetitionScreen } from "../services/features";
import { ApiError, fetchCompetitionDetails } from "../services/api";
import type { AppTheme } from "../styles";
import type { Competition, CompetitionParticipant, CompetitionStats, Space } from "../types/api";
import { competitionStatusMeta } from "./space/meta";

type Props = {
  token: string;
  space: Space;
  competitionId: number;
  onBack: () => void;
  onOpenReferee?: (competitionId: number) => void;
};

function formatDateTime(value?: string | null): string {
  if (!value) return "–";
  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) return value;
  return parsed.toLocaleString("fr-FR", { day: "2-digit", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" });
}

function formatDuration(seconds: number): string {
  const safe = Math.max(0, Math.floor(seconds));
  const h = Math.floor(safe / 3600);
  const m = Math.floor((safe % 3600) / 60);
  const s = safe % 60;
  if (h > 0) return `${h} h ${m} min`;
  if (m > 0) return `${m} min ${s} s`;
  return `${s} s`;
}

export function CompetitionDetailScreen({ token, space, competitionId, onBack, onOpenReferee }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [competition, setCompetition] = useState<Competition | null>(null);
  const [participants, setParticipants] = useState<CompetitionParticipant[]>([]);
  const [stats, setStats] = useState<CompetitionStats | null>(null);
  const [canOrganize, setCanOrganize] = useState(false);
  const [hasBracket, setHasBracket] = useState(false);
  const [screenUrl, setScreenUrl] = useState<string | null>(null);
  const [screenBusy, setScreenBusy] = useState(false);
  const nav = useNavigation();
  const { confirm, dialog } = useConfirm();

  const load = useCallback(async () => {
    try {
      setError(null);
      const data = await fetchCompetitionDetails(token, space.id, competitionId);
      setCompetition(data.competition);
      setParticipants(data.participants);
      setStats(data.stats);
      setCanOrganize(data.can_organize ?? false);
      setHasBracket(data.has_bracket ?? false);
      setScreenUrl(data.screen_url ?? null);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de charger les détails de la compétition.");
    } finally {
      setLoading(false);
    }
  }, [competitionId, space.id, token]);

  useEffect(() => {
    void load();
  }, [load]);

  const ranked = useMemo(() => [...participants].sort((a, b) => b.win_rate - a.win_rate || b.rounds_won - a.rounds_won), [participants]);
  const medal = [theme.colors.gold, theme.colors.silver, theme.colors.bronze];

  if (loading || !competition || !stats) {
    return (
      <Screen header={<ScreenHeader eyebrow={space.name} title="Compétition" onBack={onBack} />} loading={loading}>
        {!loading ? (
          <Card>
            <EmptyState icon="flag-outline" title="Compétition introuvable" message={error ?? undefined} actionLabel="Réessayer" onAction={() => void load()} />
          </Card>
        ) : null}
      </Screen>
    );
  }

  const toggleScreen = async (enabled: boolean) => {
    setScreenBusy(true);
    setError(null);
    try {
      setScreenUrl(await setCompetitionScreen(token, space.id, competition.id, enabled));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Action impossible sur l'écran géant.");
    } finally {
      setScreenBusy(false);
    }
  };

  const status = competitionStatusMeta(competition.status);
  const refereeOpen = (competition.status === "active" || competition.status === "paused") && !!onOpenReferee;

  return (
    <Screen
      header={
        <ScreenHeader
          eyebrow={space.name}
          title={competition.name}
          onBack={onBack}
          actions={<IconButton icon="refresh" label="Rafraîchir" onPress={() => void load()} />}
        />
      }
      refreshing={refreshing}
      onRefresh={async () => {
        setRefreshing(true);
        await load();
        setRefreshing(false);
      }}
      footer={refereeOpen ? <Button label="Accéder à l'arbitrage" icon="flag" onPress={() => onOpenReferee?.(competition.id)} /> : undefined}
    >
      {error ? <InlineAlert message={error} /> : null}

      <Card>
        <Badge label={status.label} tone={status.tone} dot={competition.status === "active"} />
        {competition.description ? <Text style={styles.description}>{competition.description}</Text> : null}
        <View style={styles.dates}>
          <Icon name="calendar-outline" size={14} color={theme.colors.mutedText} />
          <Text style={styles.meta}>
            {formatDateTime(competition.starts_at)} → {formatDateTime(competition.ends_at)}
          </Text>
        </View>
      </Card>

      <View style={styles.actionsRow}>
        <CalendarButton token={token} request={{ kind: "competition_ics", space_id: space.id, competition_id: competition.id }} />
      </View>

      {hasBracket || canOrganize ? (
        <Card flush>
          <ListRow
            icon="git-network-outline"
            title="Tableau à élimination"
            subtitle={hasBracket ? "Matchs, qualifiés et podium" : "Pas encore créé : le créer"}
            onPress={() => nav.push({ name: "bracket", space, competitionId: competition.id, competitionName: competition.name })}
            last
          />
        </Card>
      ) : null}

      {canOrganize ? (
        <Section title="Écran géant" hint="Classement en direct pour un projecteur ou une télévision, sans compte.">
          <Card>
            {screenUrl ? (
              <>
                <Text style={styles.link} selectable numberOfLines={2}>
                  {screenUrl}
                </Text>
                <View style={styles.actionsRow}>
                  <Button label="Partager" icon="share-outline" size="sm" variant="secondary" onPress={() => void Share.share({ message: screenUrl })} />
                  <Button label="Ouvrir" icon="open-outline" size="sm" variant="secondary" onPress={() => void Linking.openURL(screenUrl)} />
                </View>
                <View style={styles.actionsRow}>
                  <Button
                    label="Nouveau lien"
                    icon="refresh-outline"
                    size="sm"
                    variant="ghost"
                    loading={screenBusy}
                    onPress={() => confirm("Régénérer le lien ?", "L'ancien lien cessera de fonctionner.", () => void toggleScreen(true), { confirmText: "Régénérer" })}
                  />
                  <Button label="Désactiver" icon="eye-off-outline" size="sm" variant="dangerGhost" onPress={() => void toggleScreen(false)} />
                </View>
              </>
            ) : (
              <Button label="Créer le lien" icon="tv-outline" size="sm" loading={screenBusy} onPress={() => void toggleScreen(true)} />
            )}
          </Card>
        </Section>
      ) : null}

      <StatGrid
        items={[
          { label: "Participants", value: participants.length },
          { label: "Parties jouées", value: `${stats.completed_games}/${stats.total_games}` },
          { label: "Manches", value: stats.total_rounds },
        ]}
      />

      <Card flush>
        <ListRow icon="trending-up-outline" iconTone="neutral" title="Taux de victoire moyen" trailing={<Text style={styles.value}>{stats.avg_win_rate.toFixed(1)} %</Text>} />
        <ListRow icon="time-outline" iconTone="neutral" title="Temps de jeu moyen" trailing={<Text style={styles.value}>{formatDuration(stats.avg_play_seconds_per_game)}</Text>} />
        <ListRow icon="layers-outline" iconTone="neutral" title="Manches / compétiteur" trailing={<Text style={styles.value}>{stats.avg_rounds_per_competitor.toFixed(1)}</Text>} last />
      </Card>

      <Section title="Classement">
        {ranked.length === 0 ? (
          <Card>
            <EmptyState icon="people-outline" title="Aucun participant inscrit" />
          </Card>
        ) : (
          <Card flush>
            {ranked.map((participant, index) => (
              <View key={participant.player_id} style={[styles.row, index < ranked.length - 1 && styles.separator]}>
                <Text style={[styles.rank, index < 3 && { color: medal[index] }]}>{index + 1}</Text>
                <Avatar label={participant.name} size={36} />
                <View style={styles.flex}>
                  <Text style={styles.name} numberOfLines={1}>{participant.name}</Text>
                  <Text style={styles.meta}>
                    {participant.rounds_won}/{participant.rounds_played} manches
                    {participant.linked_username ? ` · ${participant.linked_username}` : ""}
                  </Text>
                </View>
                <Text style={styles.rate}>{participant.win_rate.toFixed(1)} %</Text>
              </View>
            ))}
          </Card>
        )}
      </Section>
      {dialog}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    actionsRow: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    link: {
      color: theme.colors.primary,
      fontSize: theme.font.size.sm,
    },
    flex: {
      flex: 1,
    },
    description: {
      color: theme.colors.text,
      fontSize: theme.font.size.md,
      lineHeight: 22,
    },
    dates: {
      flexDirection: "row",
      alignItems: "center",
      gap: 6,
    },
    meta: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
    value: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    row: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.md,
      paddingHorizontal: theme.spacing.lg,
      paddingVertical: theme.spacing.md,
    },
    separator: {
      borderBottomWidth: StyleSheet.hairlineWidth,
      borderBottomColor: theme.colors.border,
    },
    rank: {
      width: 20,
      textAlign: "center",
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.md,
    },
    name: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    rate: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.md,
    },
  });
