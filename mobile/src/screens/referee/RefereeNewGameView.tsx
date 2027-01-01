import { useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Avatar, Badge, Button, Card, EmptyState, Icon, InlineAlert, Pressable, Screen, ScreenHeader, Section, Text, TextField } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useBackHandler } from "../../navigation/Navigator";
import { createGame } from "../../services/refereeOffline";
import type { AppTheme } from "../../styles";
import type { RefereeDashboardResponse, RefereePlayer } from "../../types/api";
import { errorMessage, winConditionLabel } from "./utils";

type Props = {
  refereeToken: string;
  dashboard: RefereeDashboardResponse | null;
  onBack: () => void;
  onCreated: (gameId: number) => void;
};

const normalize = (value: string) =>
  value
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase();

/** Création d'une partie : type, joueurs (recherche), notes. */
export function RefereeNewGameView({ refereeToken, dashboard, onBack, onCreated }: Props) {
  const gameTypes = useMemo(() => dashboard?.game_types ?? [], [dashboard]);
  const players = useMemo(() => dashboard?.players ?? [], [dashboard]);
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  const [typeId, setTypeId] = useState<number | null>(gameTypes.length === 1 ? gameTypes[0].id : null);
  const [selected, setSelected] = useState<number[]>([]);
  const [query, setQuery] = useState("");
  const [notes, setNotes] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useBackHandler(onBack, true);

  const type = gameTypes.find((t) => t.id === typeId) ?? null;
  const max = type?.max_players ?? null;
  const min = type?.min_players ?? 1;
  const count = selected.length;

  const filtered = useMemo(() => {
    const q = normalize(query.trim());
    const list = q ? players.filter((p) => normalize(p.name).includes(q) || normalize(p.linked_username ?? "").includes(q)) : players;
    // Joueurs choisis en tête, dans l'ordre de sélection.
    return [...list].sort((a, b) => {
      const ia = selected.indexOf(a.id);
      const ib = selected.indexOf(b.id);
      if (ia !== -1 || ib !== -1) return (ia === -1 ? 999 : ia) - (ib === -1 ? 999 : ib);
      return a.name.localeCompare(b.name, "fr");
    });
  }, [players, query, selected]);

  const toggle = (player: RefereePlayer) => {
    if (player.is_restricted) return;
    setError(null);
    setSelected((prev) => {
      if (prev.includes(player.id)) return prev.filter((id) => id !== player.id);
      if (max !== null && prev.length >= max) return prev;
      return [...prev, player.id];
    });
  };

  const problem = !type
    ? "Choisissez un type de jeu."
    : count < min
      ? `Sélectionnez au moins ${min} joueur${min > 1 ? "s" : ""}.`
      : max !== null && count > max
        ? `${max} joueurs au maximum pour ${type.name}.`
        : null;

  const create = async () => {
    if (problem || !type || !dashboard) {
      setError(problem);
      return;
    }
    setSaving(true);
    setError(null);
    try {
      const res = await createGame(refereeToken, dashboard, type.id, selected, notes.trim() || undefined);
      onCreated(res.gameId);
    } catch (err) {
      setError(errorMessage(err, "Impossible de créer la partie."));
    } finally {
      setSaving(false);
    }
  };

  const range = type ? (max === null ? `${min} joueur${min > 1 ? "s" : ""} minimum` : min === max ? `${min} joueurs` : `${min} à ${max} joueurs`) : null;

  return (
    <Screen
      keyboard
      header={<ScreenHeader eyebrow="Arbitrage" title="Nouvelle partie" onBack={onBack} />}
      footer={
        <>
          {error ? <InlineAlert message={error} /> : problem ? <Text style={styles.problem}>{problem}</Text> : null}
          <Button
            label={count > 0 ? `Créer la partie · ${count} joueur${count > 1 ? "s" : ""}` : "Créer la partie"}
            icon="add-circle"
            block
            loading={saving}
            disabled={saving || problem !== null}
            onPress={() => void create()}
          />
        </>
      }
    >
      <Section title="Jeu">
        {gameTypes.length === 0 ? (
          <Card>
            <EmptyState icon="dice-outline" title="Aucun jeu autorisé" message="La compétition n'autorise aucun type de jeu pour l'instant." />
          </Card>
        ) : (
          <View style={styles.types}>
            {gameTypes.map((t) => {
              const active = t.id === typeId;
              return (
                <Pressable
                  key={t.id}
                  onPress={() => {
                    setTypeId(t.id);
                    setError(null);
                    if (t.max_players !== null && selected.length > t.max_players) setSelected((prev) => prev.slice(0, t.max_players ?? prev.length));
                  }}
                  style={[styles.type, active && styles.typeActive]}
                  accessibilityRole="radio"
                  accessibilityState={{ selected: active }}
                >
                  <Text style={[styles.typeName, active && styles.typeNameActive]} numberOfLines={1}>
                    {t.name}
                  </Text>
                  <Text style={styles.typeMeta} numberOfLines={1}>
                    {winConditionLabel(t.win_condition)}
                  </Text>
                </Pressable>
              );
            })}
          </View>
        )}
      </Section>

      <Section title={`Joueurs · ${count}${max !== null ? `/${max}` : ""}`} hint={range ?? undefined}>
        {players.length > 6 ? <TextField icon="search" placeholder="Rechercher un joueur" value={query} onChangeText={setQuery} autoCorrect={false} /> : null}
        <Card flush>
          {filtered.length === 0 ? (
            <EmptyState icon="people-outline" title="Aucun joueur" message={query ? "Aucun joueur ne correspond à la recherche." : "Aucun participant inscrit."} />
          ) : (
            filtered.map((p, index) => {
              const on = selected.includes(p.id);
              const full = !on && max !== null && count >= max;
              return (
                <Pressable
                  key={p.id}
                  onPress={() => toggle(p)}
                  disabled={p.is_restricted}
                  style={[styles.player, index < filtered.length - 1 && styles.separator, (p.is_restricted || full) && styles.dim]}
                  accessibilityRole="checkbox"
                  accessibilityState={{ checked: on, disabled: p.is_restricted }}
                >
                  <Avatar label={p.name} size={36} />
                  <View style={styles.playerText}>
                    <Text style={styles.playerName} numberOfLines={1}>
                      {p.name}
                    </Text>
                    {p.linked_username ? (
                      <Text style={styles.playerMeta} numberOfLines={1}>
                        @{p.linked_username}
                      </Text>
                    ) : null}
                  </View>
                  {p.is_restricted ? <Badge label="Restreint" tone="danger" /> : null}
                  {on ? <Text style={styles.order}>{selected.indexOf(p.id) + 1}</Text> : null}
                  <Icon name={on ? "checkmark-circle" : "ellipse-outline"} size={26} color={on ? theme.colors.primary : theme.colors.border} />
                </Pressable>
              );
            })
          )}
        </Card>
      </Section>

      <Section title="Notes">
        <TextField placeholder="Table, remarques… (facultatif)" value={notes} onChangeText={setNotes} maxLength={500} multiline />
      </Section>
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    types: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    type: {
      flexBasis: "47%",
      flexGrow: 1,
      minHeight: 64,
      justifyContent: "center",
      gap: 2,
      paddingHorizontal: theme.spacing.md,
      paddingVertical: theme.spacing.sm,
      borderRadius: theme.radius.md,
      borderWidth: 1.5,
      borderColor: theme.colors.border,
      backgroundColor: theme.colors.card,
    },
    typeActive: {
      borderColor: theme.colors.primary,
      backgroundColor: theme.colors.primarySoft,
    },
    typeName: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    typeNameActive: {
      color: theme.colors.primary,
    },
    typeMeta: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    separator: {
      borderBottomWidth: StyleSheet.hairlineWidth,
      borderBottomColor: theme.colors.border,
    },
    player: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.md,
      paddingHorizontal: theme.spacing.lg,
      minHeight: 56,
    },
    dim: {
      opacity: 0.45,
    },
    playerText: {
      flex: 1,
      gap: 1,
    },
    playerName: {
      color: theme.colors.text,
      fontFamily: theme.font.family.medium,
      fontSize: theme.font.size.md,
    },
    playerMeta: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    problem: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      textAlign: "center",
    },
    order: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.sm,
    },
  });
