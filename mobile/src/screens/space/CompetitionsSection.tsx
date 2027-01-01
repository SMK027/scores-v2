import { CalendarButton } from "../../components/ExportButton";
import { useMemo } from "react";
import { StyleSheet, View } from "react-native";
import { Badge, Card, EmptyState, Icon, InlineAlert, Screen, Text } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useNavigation } from "../../navigation/Navigator";
import type { AppTheme } from "../../styles";
import { SectionHeader } from "./common";
import type { SectionProps } from "./common";
import { competitionStatusMeta, formatShortDate } from "./meta";
import { useCompetitions } from "./useCompetitions";

export function CompetitionsSection({ token, space }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const { competitions, loading, loaded, error, canRetry, retry, reload } = useCompetitions(token, space.id, true);

  return (
    <Screen
      header={<SectionHeader space={space} section="competitions" />}
      loading={loading && !loaded}
      refreshing={loading && loaded}
      onRefresh={() => void reload()}
    >
      {error ? <InlineAlert message={error} actionLabel={canRetry ? "Réessayer" : undefined} onAction={canRetry ? retry : undefined} /> : null}

      {loaded && competitions.length === 0 ? (
        <Card>
          <EmptyState icon="flag-outline" title="Aucune compétition" message="Les compétitions de l'espace apparaîtront ici." />
        </Card>
      ) : null}

      {competitions.length > 0 ? (
        <View style={styles.calendarRow}>
          <CalendarButton token={token} request={{ kind: "competitions_ics", space_id: space.id }} label="Toutes dans mon agenda" />
        </View>
      ) : null}

      {competitions.map((competition) => {
        const status = competitionStatusMeta(competition.status);
        return (
          <Card key={competition.id} onPress={() => nav.push({ name: "competition", space, competitionId: competition.id })} accessibilityLabel={competition.name}>
            <View style={styles.titleRow}>
              <Text style={styles.title} numberOfLines={2}>{competition.name}</Text>
              <Badge label={status.label} tone={status.tone} dot={competition.status === "active"} />
            </View>
            {competition.description ? <Text style={styles.description} numberOfLines={3}>{competition.description}</Text> : null}
            <View style={styles.metaRow}>
              <View style={styles.meta}>
                <Icon name="layers-outline" size={14} color={theme.colors.mutedText} />
                <Text style={styles.metaText}>
                  {competition.session_count} session{competition.session_count > 1 ? "s" : ""}
                </Text>
              </View>
              <View style={styles.meta}>
                <Icon name="calendar-outline" size={14} color={theme.colors.mutedText} />
                <Text style={styles.metaText}>
                  {competition.starts_at ? formatShortDate(competition.starts_at) : "–"} → {competition.ends_at ? formatShortDate(competition.ends_at) : "–"}
                </Text>
              </View>
            </View>
          </Card>
        );
      })}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    calendarRow: {
      flexDirection: "row",
    },
    titleRow: {
      flexDirection: "row",
      alignItems: "flex-start",
      justifyContent: "space-between",
      gap: theme.spacing.sm,
    },
    title: {
      flex: 1,
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.lg,
    },
    description: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      lineHeight: 20,
    },
    metaRow: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.lg,
      marginTop: theme.spacing.xs,
    },
    meta: {
      flexDirection: "row",
      alignItems: "center",
      gap: 6,
    },
    metaText: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
  });
