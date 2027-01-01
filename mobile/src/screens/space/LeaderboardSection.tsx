import { useCallback, useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { ExportButton } from "../../components/ExportButton";
import { Card, ChipGroup, EmptyState, InlineAlert, Screen, Text } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { ApiError, fetchLeaderboard } from "../../services/api";
import type { AppTheme } from "../../styles";
import type { LeaderboardEntry } from "../../types/api";
import { SectionHeader } from "./common";
import type { SectionProps } from "./common";

type Period = "all" | "7d" | "30d" | "3m" | "6m" | "1y";

const PERIODS = [
  { value: "all", label: "Tout" },
  { value: "7d", label: "7 jours" },
  { value: "30d", label: "30 jours" },
  { value: "3m", label: "3 mois" },
  { value: "6m", label: "6 mois" },
  { value: "1y", label: "1 an" },
] as const;

export function LeaderboardSection({ token, user, space }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const [period, setPeriod] = useState<Period>("all");
  const [entries, setEntries] = useState<LeaderboardEntry[]>([]);
  const [criteria, setCriteria] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      setError(null);
      setLoading(true);
      const data = await fetchLeaderboard(token, period);
      setEntries(data.entries);
      setCriteria(`Éligibilité : au moins ${data.criteria.min_rounds_played} manches sur ${data.criteria.min_spaces_played} espaces.`);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de charger le classement.");
    } finally {
      setLoading(false);
    }
  }, [period, token]);

  useEffect(() => {
    void load();
  }, [load]);

  const medal = [theme.colors.gold, theme.colors.silver, theme.colors.bronze];

  return (
    <Screen
      header={
        <SectionHeader
          space={space}
          section="leaderboard"
          actions={<ExportButton token={token} title="Exporter le classement" request={{ kind: "leaderboard", period }} />}
        />
      } refreshing={loading && entries.length > 0} onRefresh={() => void load()}>
      <ChipGroup options={PERIODS} value={period} onChange={setPeriod} scroll />
      {criteria ? <Text style={styles.criteria}>{criteria}</Text> : null}
      {error ? <InlineAlert message={error} actionLabel="Réessayer" onAction={() => void load()} /> : null}

      {!loading && entries.length === 0 ? (
        <Card>
          <EmptyState icon="trophy-outline" title="Classement vide" message="Aucun joueur ne remplit encore les conditions sur cette période." />
        </Card>
      ) : entries.length > 0 ? (
        <Card flush>
          {entries.map((entry, index) => {
            const isMe = entry.user_id === user.id;
            return (
              <View key={entry.user_id} style={[styles.row, index < entries.length - 1 && styles.separator, isMe && styles.me]}>
                <View style={[styles.rankBubble, entry.rank <= 3 && { backgroundColor: medal[entry.rank - 1] }]}>
                  <Text style={[styles.rankText, entry.rank <= 3 && styles.rankTextMedal]}>{entry.rank}</Text>
                </View>
                <View style={styles.main}>
                  <Text style={styles.name} numberOfLines={1}>
                    {entry.username}
                    {isMe ? " (vous)" : ""}
                  </Text>
                  <Text style={styles.meta}>
                    {entry.rounds_won} / {entry.rounds_played} manches
                  </Text>
                </View>
                <Text style={styles.rate}>{entry.win_rate.toFixed(1)} %</Text>
              </View>
            );
          })}
        </Card>
      ) : null}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    criteria: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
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
    me: {
      backgroundColor: theme.colors.primarySoft,
    },
    rankBubble: {
      width: 32,
      height: 32,
      borderRadius: 16,
      alignItems: "center",
      justifyContent: "center",
      backgroundColor: theme.colors.backgroundSoft,
    },
    rankText: {
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.sm,
    },
    rankTextMedal: {
      color: "#ffffff",
    },
    main: {
      flex: 1,
      gap: 2,
    },
    name: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    meta: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    rate: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.md,
    },
  });
