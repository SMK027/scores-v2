import { useCallback, useEffect, useMemo, useState } from "react";
import { ActivityIndicator, StyleSheet, View } from "react-native";
import { ExportButton } from "../../components/ExportButton";
import { Badge, BottomSheet, Button, Card, EmptyState, IconButton, InlineAlert, ListRow, Screen, Section, Text, TextField } from "../../components/ui";
import type { Tone } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useConfirm } from "../../hooks/useConfirm";
import { ApiError } from "../../services/api";
import { deleteSeason, fetchSeasons, saveSeason } from "../../services/features";
import type { AppTheme } from "../../styles";
import type { Season, SeasonStanding, SeasonState } from "../../types/features";
import { SectionHeader, canManageSpace } from "./common";
import type { SectionProps } from "./common";

const STATE_META: Record<SeasonState, { label: string; tone: Tone }> = {
  current: { label: "En cours", tone: "success" },
  upcoming: { label: "À venir", tone: "info" },
  past: { label: "Terminée", tone: "neutral" },
};

const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;

function formatDay(day: string): string {
  const [y, m, d] = day.split("-");
  return `${d}/${m}/${y}`;
}

type Draft = { id?: number; name: string; starts_on: string; ends_on: string };

/** Saisons de l'espace : podiums, classement d'une saison, gestion par les gestionnaires. */
export function SeasonsSection({ token, space }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const canManage = canManageSpace(space);
  const { confirm, dialog } = useConfirm();

  const [seasons, setSeasons] = useState<Season[]>([]);
  const [loaded, setLoaded] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const [selected, setSelected] = useState<Season | null>(null);
  const [standings, setStandings] = useState<SeasonStanding[] | null>(null);

  const [draft, setDraft] = useState<Draft | null>(null);
  const [draftError, setDraftError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    try {
      setError(null);
      setLoading(true);
      setSeasons((await fetchSeasons(token, space.id)).seasons);
      setLoaded(true);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de charger les saisons.");
    } finally {
      setLoading(false);
    }
  }, [space.id, token]);

  useEffect(() => {
    void load();
  }, [load]);

  const openSeason = async (season: Season) => {
    setSelected(season);
    setStandings(null);
    try {
      setStandings((await fetchSeasons(token, space.id, season.id)).standings ?? []);
    } catch {
      setStandings([]);
    }
  };

  const submitDraft = async () => {
    if (!draft) return;
    if (!draft.name.trim()) return setDraftError("Le nom est obligatoire.");
    if (!DATE_RE.test(draft.starts_on) || !DATE_RE.test(draft.ends_on)) return setDraftError("Dates au format AAAA-MM-JJ.");
    setSaving(true);
    setDraftError(null);
    try {
      await saveSeason(token, space.id, { name: draft.name.trim(), starts_on: draft.starts_on, ends_on: draft.ends_on }, draft.id);
      setDraft(null);
      setSelected(null);
      await load();
    } catch (err) {
      setDraftError(err instanceof ApiError ? err.message : "Enregistrement impossible.");
    } finally {
      setSaving(false);
    }
  };

  const removeSeason = (season: Season) =>
    confirm(
      "Supprimer la saison ?",
      `« ${season.name} » disparaît des filtres. Les parties ne sont pas touchées.`,
      async () => {
        try {
          await deleteSeason(token, space.id, season.id);
          setSelected(null);
          await load();
        } catch (err) {
          setError(err instanceof ApiError ? err.message : "Suppression impossible.");
        }
      },
      { confirmText: "Supprimer", destructive: true }
    );

  const groups: { title: string; items: Season[] }[] = [
    { title: "En cours", items: seasons.filter((s) => s.state === "current") },
    { title: "À venir", items: seasons.filter((s) => s.state === "upcoming") },
    { title: "Archives", items: seasons.filter((s) => s.state === "past") },
  ].filter((group) => group.items.length > 0);

  const medal = [theme.colors.gold, theme.colors.silver, theme.colors.bronze];

  const standingRows = (rows: SeasonStanding[]) => (
    <Card flush>
      {rows.map((row, index) => (
        <View key={row.id} style={[styles.standing, index < rows.length - 1 && styles.separator]}>
          <View style={[styles.rank, index < 3 && { backgroundColor: medal[index] }]}>
            <Text style={[styles.rankText, index < 3 && styles.rankTextMedal]}>{index + 1}</Text>
          </View>
          <View style={styles.standingMain}>
            <Text style={styles.standingName} numberOfLines={1}>
              {row.name}
            </Text>
            <Text style={styles.meta}>
              {row.rounds_won} / {row.rounds_played} manches
            </Text>
          </View>
          <Text style={styles.rate}>{Number(row.win_rate).toFixed(1)} %</Text>
        </View>
      ))}
    </Card>
  );

  return (
    <Screen
      header={
        <SectionHeader
          space={space}
          section="seasons"
          actions={canManage ? <IconButton icon="add" label="Nouvelle saison" onPress={() => setDraft({ name: "", starts_on: "", ends_on: "" })} /> : undefined}
        />
      }
      refreshing={loading && loaded}
      onRefresh={() => void load()}
      loading={!loaded && loading}
    >
      {error ? <InlineAlert message={error} actionLabel="Réessayer" onAction={() => void load()} /> : null}

      {loaded && seasons.length === 0 ? (
        <Card>
          <EmptyState
            icon="calendar-number-outline"
            title="Aucune saison"
            message="Une saison regroupe les parties d'une période : classement, statistiques et records dédiés."
            actionLabel={canManage ? "Créer une saison" : undefined}
            onAction={canManage ? () => setDraft({ name: "", starts_on: "", ends_on: "" }) : undefined}
          />
        </Card>
      ) : null}

      {groups.map((group) => (
        <Section key={group.title} title={group.title}>
          <Card flush>
            {group.items.map((season, index) => {
              const meta = STATE_META[season.state];
              const podium = (season.podium ?? []).map((p, i) => `${i + 1}. ${p.name}`).join("   ");
              return (
                <ListRow
                  key={season.id}
                  icon="calendar-number-outline"
                  iconTone={meta.tone}
                  title={season.name}
                  subtitle={`${formatDay(season.starts_on)} → ${formatDay(season.ends_on)}${podium ? `\n${podium}` : ""}`}
                  numberOfLines={2}
                  trailing={<Badge label={meta.label} tone={meta.tone} />}
                  onPress={() => void openSeason(season)}
                  last={index === group.items.length - 1}
                />
              );
            })}
          </Card>
        </Section>
      ))}

      <Section title="Classement complet">
        <Card>
          <Text style={styles.meta}>Toutes les parties de l'espace, en CSV ou PDF.</Text>
          <View style={styles.exportRow}>
            <ExportButton token={token} title="Exporter le classement" request={{ kind: "ranking", space_id: space.id }} asButton />
          </View>
        </Card>
      </Section>

      <BottomSheet
        visible={selected !== null && draft === null}
        title={selected?.name ?? ""}
        onClose={() => setSelected(null)}
        footer={
          selected ? (
            <View style={styles.sheetActions}>
              <ExportButton token={token} title="Exporter ce classement" request={{ kind: "ranking", space_id: space.id, season: selected.id }} asButton />
              {canManage ? (
                <>
                  <Button label="Modifier" icon="create-outline" variant="secondary" size="sm" onPress={() => setDraft({ ...selected })} />
                  <Button label="Supprimer" icon="trash-outline" variant="dangerGhost" size="sm" onPress={() => removeSeason(selected)} />
                </>
              ) : null}
            </View>
          ) : undefined
        }
      >
        {selected ? (
          <Text style={styles.meta}>
            Du {formatDay(selected.starts_on)} au {formatDay(selected.ends_on)} · {STATE_META[selected.state].label}
          </Text>
        ) : null}
        {standings === null ? (
          <ActivityIndicator color={theme.colors.primary} />
        ) : standings.length === 0 ? (
          <EmptyState icon="podium-outline" title="Classement vide" message="Aucune manche jouée pendant cette saison." />
        ) : (
          standingRows(standings)
        )}
      </BottomSheet>

      <BottomSheet
        visible={draft !== null}
        title={draft?.id ? "Modifier la saison" : "Nouvelle saison"}
        onClose={() => setDraft(null)}
        footer={<Button label="Enregistrer" onPress={() => void submitDraft()} loading={saving} block />}
      >
        {draft ? (
          <>
            {draftError ? <InlineAlert message={draftError} /> : null}
            <TextField label="Nom" value={draft.name} onChangeText={(name) => setDraft({ ...draft, name })} maxLength={100} placeholder="Saison d'hiver" />
            <TextField
              label="Début"
              value={draft.starts_on}
              onChangeText={(starts_on) => setDraft({ ...draft, starts_on })}
              placeholder="AAAA-MM-JJ"
              keyboardType="numbers-and-punctuation"
              maxLength={10}
            />
            <TextField
              label="Fin (incluse)"
              value={draft.ends_on}
              onChangeText={(ends_on) => setDraft({ ...draft, ends_on })}
              placeholder="AAAA-MM-JJ"
              keyboardType="numbers-and-punctuation"
              maxLength={10}
              hint="Deux saisons ne peuvent pas se chevaucher."
            />
          </>
        ) : null}
      </BottomSheet>
      {dialog}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    meta: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    exportRow: {
      flexDirection: "row",
      marginTop: theme.spacing.md,
    },
    sheetActions: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    standing: {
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
      width: 28,
      height: 28,
      borderRadius: 14,
      alignItems: "center",
      justifyContent: "center",
      backgroundColor: theme.colors.backgroundSoft,
    },
    rankText: {
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.xs,
    },
    rankTextMedal: {
      color: "#ffffff",
    },
    standingMain: {
      flex: 1,
      gap: 2,
    },
    standingName: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    rate: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.sm,
    },
  });
