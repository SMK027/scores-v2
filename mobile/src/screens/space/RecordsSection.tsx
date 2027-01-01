import { useCallback, useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Card, ChipGroup, EmptyState, Icon, InlineAlert, Screen, Section, Text } from "../../components/ui";
import type { IconName } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { ApiError } from "../../services/api";
import { fetchSeasons, fetchSpaceRecords } from "../../services/features";
import type { AppTheme } from "../../styles";
import type { RecordHolder, Season, SpaceRecords } from "../../types/features";
import { SectionHeader } from "./common";
import type { SectionProps } from "./common";
import { formatShortDate } from "./meta";

const formatScore = (value: number) => (Number.isInteger(value) ? String(value) : value.toFixed(2).replace(/\.?0+$/, ""));

/** Records de l'espace (toute la période ou une saison), par type de jeu et globaux. */
export function RecordsSection({ token, space }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const [seasons, setSeasons] = useState<Season[]>([]);
  const [seasonId, setSeasonId] = useState<string>("all");
  const [records, setRecords] = useState<SpaceRecords | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    fetchSeasons(token, space.id)
      .then((response) => setSeasons(response.seasons.filter((season) => season.state !== "upcoming")))
      .catch(() => setSeasons([]));
  }, [space.id, token]);

  const load = useCallback(async () => {
    try {
      setError(null);
      setLoading(true);
      setRecords(await fetchSpaceRecords(token, space.id, seasonId === "all" ? null : Number(seasonId)));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de charger les records.");
    } finally {
      setLoading(false);
    }
  }, [seasonId, space.id, token]);

  useEffect(() => {
    void load();
  }, [load]);

  const seasonOptions = useMemo(
    () => [{ value: "all", label: "Tout l'historique" }, ...seasons.map((season) => ({ value: String(season.id), label: season.name }))],
    [seasons]
  );

  const holder = (icon: IconName, label: string, record: RecordHolder | null, unit: (value: number) => string, last = false) => (
    <View key={label} style={[styles.recordRow, !last && styles.separator]}>
      <View style={styles.recordIcon}>
        <Icon name={icon} size={16} color={theme.colors.primary} />
      </View>
      <View style={styles.recordMain}>
        <Text style={styles.recordLabel}>{label}</Text>
        {record ? (
          <Text style={styles.recordHolder} numberOfLines={1}>
            {record.player}
            {record.date ? <Text style={styles.recordDate}> · {formatShortDate(record.date)}</Text> : null}
          </Text>
        ) : (
          <Text style={styles.recordDate}>Pas encore de record</Text>
        )}
      </View>
      {record ? <Text style={styles.recordValue}>{unit(record.value)}</Text> : null}
    </View>
  );

  const plural = (word: string) => (value: number) => `${value} ${word}${value > 1 ? "s" : ""}`;
  const empty = records !== null && records.by_type.length === 0;

  return (
    <Screen header={<SectionHeader space={space} section="records" />} refreshing={loading && records !== null} onRefresh={() => void load()} loading={loading && records === null}>
      {seasonOptions.length > 1 ? <ChipGroup options={seasonOptions} value={seasonId} onChange={setSeasonId} scroll /> : null}
      {error ? <InlineAlert message={error} actionLabel="Réessayer" onAction={() => void load()} /> : null}

      {empty ? (
        <Card>
          <EmptyState icon="ribbon-outline" title="Aucun record" message="Les records apparaissent dès qu'une partie est terminée sur cette période." />
        </Card>
      ) : records ? (
        <>
          <Section title="Tout l'espace">
            <Card flush>
              {holder("flame-outline", "Plus longue série de victoires", records.space.longest_streak, plural("victoire"))}
              {holder("trophy-outline", "Plus de parties gagnées", records.space.most_wins, plural("victoire"))}
              {holder("game-controller-outline", "Plus de parties jouées", records.space.most_games, plural("partie"), true)}
            </Card>
          </Section>

          {records.by_type.map((type) => {
            const scored = type.win_condition !== "ranking" && type.win_condition !== "win_loss";
            const lowest = type.win_condition === "lowest_score";
            const rows = [
              ...(scored
                ? [
                    { icon: "flash-outline" as IconName, label: lowest ? "Plus petit score en une manche" : "Meilleure manche", record: type.best_round, unit: formatScore },
                    { icon: "podium-outline" as IconName, label: lowest ? "Plus petit total en une partie" : "Meilleure partie", record: type.best_game, unit: formatScore },
                  ]
                : []),
              { icon: "trophy-outline" as IconName, label: "Plus de victoires", record: type.most_wins, unit: plural("victoire") },
              { icon: "flame-outline" as IconName, label: "Plus longue série", record: type.longest_streak, unit: plural("victoire") },
            ];
            return (
              <Section key={type.game_type_id} title={type.name} hint={`${type.games} partie${type.games > 1 ? "s" : ""} terminée${type.games > 1 ? "s" : ""}`}>
                <Card flush>{rows.map((row, index) => holder(row.icon, row.label, row.record, row.unit, index === rows.length - 1))}</Card>
              </Section>
            );
          })}

          <Text style={styles.footnote}>Records recalculés toutes les 10 minutes environ.</Text>
        </>
      ) : null}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    recordRow: {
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
    recordIcon: {
      width: 32,
      height: 32,
      borderRadius: theme.radius.md,
      alignItems: "center",
      justifyContent: "center",
      backgroundColor: theme.colors.primarySoft,
    },
    recordMain: {
      flex: 1,
      gap: 2,
    },
    recordLabel: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    recordHolder: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    recordDate: {
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.regular,
      fontSize: theme.font.size.xs,
    },
    recordValue: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.md,
    },
    footnote: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
      textAlign: "center",
    },
  });
