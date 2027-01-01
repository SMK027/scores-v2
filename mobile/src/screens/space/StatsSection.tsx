import { useCallback, useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Card, EmptyState, InlineAlert, Screen, Section, StatGrid, Text } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { ApiError, fetchGameDetails } from "../../services/api";
import type { AppTheme } from "../../styles";
import type { GameDetailsResponse } from "../../types/api";
import { SectionHeader } from "./common";
import type { SectionProps } from "./common";

type PlayerStats = {
  playerId: number;
  playerName: string;
  roundsPlayed: number;
  roundsWon: number;
  gamesPlayed: number;
  wins: number;
  winRate: number;
};

function scoreOf(raw: unknown): number | null {
  if (typeof raw === "number") {
    return Number.isFinite(raw) ? raw : null;
  }
  if (raw && typeof raw === "object" && "score" in raw) {
    const score = (raw as { score?: unknown }).score;
    const value = typeof score === "string" ? Number(score) : score;
    return typeof value === "number" && Number.isFinite(value) ? value : null;
  }
  return null;
}

/** Manches jouées et gagnées par joueur, d'après le détail de chaque partie. */
function computeStats(players: SectionProps["data"]["players"], details: GameDetailsResponse[]): PlayerStats[] {
  const byId = new Map<number, PlayerStats>();
  const ensure = (playerId: number, playerName: string) => {
    let stats = byId.get(playerId);
    if (!stats) {
      stats = { playerId, playerName, roundsPlayed: 0, roundsWon: 0, gamesPlayed: 0, wins: 0, winRate: 0 };
      byId.set(playerId, stats);
    }
    return stats;
  };
  players.forEach((player) => ensure(player.id, player.name));

  details.forEach((detail) => {
    detail.players.forEach((gamePlayer) => {
      const stats = ensure(gamePlayer.player_id, gamePlayer.player_name);
      stats.gamesPlayed += 1;
      if (Number(gamePlayer.is_winner ?? 0) === 1) stats.wins += 1;
    });

    const winCondition = detail.game.win_condition ?? "highest_score";
    detail.rounds.forEach((round) => {
      const scores = detail.round_scores?.[String(round.id)] || {};
      const entries = Object.keys(scores)
        .map((id) => ({ playerId: Number(id), value: scoreOf(scores[id]) }))
        .filter((entry): entry is { playerId: number; value: number } => entry.value !== null);
      if (entries.length === 0) return;

      let winners: Set<number>;
      if (winCondition === "win_loss" || winCondition === "ranking") {
        winners = new Set(entries.filter((e) => e.value === 1).map((e) => e.playerId));
      } else {
        const target = winCondition === "lowest_score" ? Math.min(...entries.map((e) => e.value)) : Math.max(...entries.map((e) => e.value));
        winners = new Set(entries.filter((e) => e.value === target).map((e) => e.playerId));
      }

      entries.forEach(({ playerId }) => {
        const stats = byId.get(playerId);
        if (!stats) return;
        stats.roundsPlayed += 1;
        if (winners.has(playerId)) stats.roundsWon += 1;
      });
    });
  });

  return Array.from(byId.values())
    .map((stats) => ({ ...stats, winRate: stats.roundsPlayed > 0 ? (stats.roundsWon / stats.roundsPlayed) * 100 : 0 }))
    .sort(
      (a, b) =>
        b.winRate - a.winRate || b.roundsWon - a.roundsWon || b.gamesPlayed - a.gamesPlayed || a.playerName.localeCompare(b.playerName)
    );
}

export function StatsSection({ token, space, data }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const [stats, setStats] = useState<PlayerStats[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      setLoading(true);
      setError(null);
      const details = await Promise.all(data.recentGames.filter((game) => game.id > 0).map((game) => fetchGameDetails(token, space.id, game.id)));
      setStats(computeStats(data.players, details));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de charger les statistiques de l'espace.");
    } finally {
      setLoading(false);
    }
  }, [data.players, data.recentGames, space.id, token]);

  useEffect(() => {
    if (data.loaded) void load();
  }, [data.loaded, load]);

  const mostActive = useMemo(
    () => [...stats].sort((a, b) => b.roundsPlayed - a.roundsPlayed || a.playerName.localeCompare(b.playerName))[0] ?? null,
    [stats]
  );
  const totalRounds = stats.reduce((sum, s) => sum + s.roundsPlayed, 0);
  const ranked = stats.filter((s) => s.roundsPlayed > 0);

  return (
    <Screen header={<SectionHeader space={space} section="stats" />} loading={loading && stats.length === 0} refreshing={loading} onRefresh={() => void load()}>
      {error ? <InlineAlert message={error} actionLabel="Réessayer" onAction={() => void load()} /> : null}

      <StatGrid
        items={[
          { label: "Parties analysées", value: data.recentGames.length },
          { label: "Participations", value: totalRounds },
          { label: "Plus actif", value: mostActive && mostActive.roundsPlayed > 0 ? mostActive.playerName : "–", accent: true },
        ]}
      />

      <Section title="Taux de victoire par manche" hint="Calculé sur les parties les plus récentes de l'espace.">
        {ranked.length === 0 ? (
          <Card>
            <EmptyState icon="stats-chart-outline" title="Pas encore de statistiques" message="Jouez quelques manches pour voir apparaître le classement." />
          </Card>
        ) : (
          <Card flush>
            {ranked.map((item, index) => (
              <View key={item.playerId} style={[styles.row, index < ranked.length - 1 && styles.separator]}>
                <Text style={[styles.rank, index < 3 && { color: [theme.colors.gold, theme.colors.silver, theme.colors.bronze][index] }]}>{index + 1}</Text>
                <View style={styles.main}>
                  <View style={styles.nameRow}>
                    <Text style={styles.name} numberOfLines={1}>{item.playerName}</Text>
                    <Text style={styles.rate}>{item.winRate.toFixed(0)} %</Text>
                  </View>
                  <View style={styles.track}>
                    <View style={[styles.fill, { width: `${Math.max(2, item.winRate)}%` }]} />
                  </View>
                  <Text style={styles.meta}>
                    {item.roundsWon} / {item.roundsPlayed} manches gagnées · {item.gamesPlayed} partie{item.gamesPlayed > 1 ? "s" : ""}
                  </Text>
                </View>
              </View>
            ))}
          </Card>
        )}
      </Section>
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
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
      width: 24,
      textAlign: "center",
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.lg,
    },
    main: {
      flex: 1,
      gap: 6,
    },
    nameRow: {
      flexDirection: "row",
      justifyContent: "space-between",
      gap: theme.spacing.sm,
    },
    name: {
      flex: 1,
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    rate: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.md,
    },
    track: {
      height: 6,
      borderRadius: 3,
      backgroundColor: theme.colors.backgroundSoft,
      overflow: "hidden",
    },
    fill: {
      height: 6,
      borderRadius: 3,
      backgroundColor: theme.colors.primary,
    },
    meta: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
  });
