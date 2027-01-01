import { useMemo, useRef } from "react";
import { StyleSheet, View } from "react-native";
import type { TextInputInstance } from "react-native";
import { Icon, Pressable, Text, TextInput } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import type { RefereeGamePlayer } from "../../types/api";
import { formatScore } from "./utils";
import type { WinCondition } from "./utils";

export type ScoreDraft = Record<number, string>;

type Props = {
  players: RefereeGamePlayer[];
  winCondition: WinCondition;
  values: ScoreDraft;
  onChange: (next: ScoreDraft) => void;
  /** Touche « OK » du clavier sur le dernier joueur. */
  onSubmit?: () => void;
  /** Affiche le total actuel et le total après la manche (saisie de la manche en cours). */
  showTotals?: boolean;
  disabled?: boolean;
};

const NUMBER_RE = /^-?\d*([.,]\d*)?$/;

export function parseScore(raw: string | undefined): number | null {
  if (raw === undefined) return null;
  const clean = raw.trim().replace(",", ".");
  if (clean === "" || clean === "-" || clean === ".") return null;
  const n = Number(clean);
  return Number.isFinite(n) ? n : null;
}

/** Joueurs sans valeur saisie. */
export function missingPlayers(players: RefereeGamePlayer[], values: ScoreDraft): RefereeGamePlayer[] {
  return players.filter((p) => parseScore(values[p.player_id]) === null);
}

/** Brouillon initial : scores existants de la manche, victoire/défaite à « défaite » par défaut. */
export function initialDraft(players: RefereeGamePlayer[], winCondition: WinCondition, existing: { player_id: number; score: number | null; won?: boolean | null }[] = []): ScoreDraft {
  const draft: ScoreDraft = {};
  for (const p of players) {
    const found = existing.find((s) => s.player_id === p.player_id);
    if (winCondition === "win_loss") {
      draft[p.player_id] = found?.won === true || found?.score === 1 ? "1" : "0";
    } else {
      draft[p.player_id] = found && found.score !== null ? formatScore(found.score) : "";
    }
  }
  return draft;
}

/** Saisie d'une manche adaptée à la condition de victoire : score, classement ou victoire/défaite. */
export function ScoreEntry({ players, winCondition, values, onChange, onSubmit, showTotals = false, disabled = false }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const inputs = useRef<(TextInputInstance | null)[]>([]);

  const set = (playerId: number, value: string) => onChange({ ...values, [playerId]: value });

  if (winCondition === "win_loss") {
    return (
      <View style={styles.list}>
        <Text style={styles.hint}>Touchez les gagnants de la manche.</Text>
        {players.map((p) => {
          const won = values[p.player_id] === "1";
          return (
            <Pressable
              key={p.player_id}
              onPress={() => set(p.player_id, won ? "0" : "1")}
              disabled={disabled}
              style={[styles.toggleRow, won && styles.toggleRowOn]}
              accessibilityRole="switch"
              accessibilityState={{ checked: won }}
              accessibilityLabel={`${p.name} : ${won ? "victoire" : "défaite"}`}
            >
              <Icon name={won ? "trophy" : "ellipse-outline"} size={22} color={won ? theme.colors.success : theme.colors.mutedText} />
              <Text style={styles.name} numberOfLines={1}>
                {p.name}
              </Text>
              <Text style={[styles.toggleLabel, won && styles.toggleLabelOn]}>{won ? "Victoire" : "Défaite"}</Text>
            </Pressable>
          );
        })}
      </View>
    );
  }

  if (winCondition === "ranking") {
    const ranks = players.map((_, index) => index + 1);
    return (
      <View style={styles.list}>
        <Text style={styles.hint}>Choisissez la place de chaque joueur (1 = premier).</Text>
        {players.map((p) => (
          <View key={p.player_id} style={styles.rankRow}>
            <Text style={[styles.name, styles.rankName]} numberOfLines={1}>
              {p.name}
            </Text>
            <View style={styles.rankChips}>
              {ranks.map((rank) => {
                const on = values[p.player_id] === String(rank);
                const taken = !on && Object.entries(values).some(([id, v]) => Number(id) !== p.player_id && v === String(rank));
                return (
                  <Pressable
                    key={rank}
                    onPress={() => set(p.player_id, on ? "" : String(rank))}
                    disabled={disabled}
                    style={[styles.rankChip, on && styles.rankChipOn, taken && styles.rankChipTaken]}
                    accessibilityRole="radio"
                    accessibilityState={{ selected: on }}
                    accessibilityLabel={`${p.name}, place ${rank}`}
                  >
                    <Text style={[styles.rankChipText, on && styles.rankChipTextOn]}>{rank}</Text>
                  </Pressable>
                );
              })}
            </View>
          </View>
        ))}
      </View>
    );
  }

  // Score le plus haut / le plus bas : champ numérique avec boutons − et +.
  return (
    <View style={styles.list}>
      {players.map((p, index) => {
        const raw = values[p.player_id] ?? "";
        const value = parseScore(raw);
        const step = (delta: number) => set(p.player_id, formatScore((value ?? 0) + delta));
        const after = p.total_score !== null || value !== null ? (p.total_score ?? 0) + (value ?? 0) : null;
        const last = index === players.length - 1;
        return (
          <View key={p.player_id} style={styles.scoreRow}>
            <View style={styles.scoreName}>
              <Text style={styles.name} numberOfLines={1}>
                {p.name}
              </Text>
              {showTotals ? (
                <Text style={styles.total} numberOfLines={1}>
                  {formatScore(p.total_score ?? 0)}
                  {value !== null && after !== null ? ` → ${formatScore(after)}` : ""}
                </Text>
              ) : null}
            </View>
            <Pressable onPress={() => step(-1)} disabled={disabled} style={styles.stepper} accessibilityRole="button" accessibilityLabel={`Retirer 1 à ${p.name}`} hitSlop={4}>
              <Icon name="remove" size={22} color={theme.colors.text} />
            </Pressable>
            <TextInput
              ref={(el) => {
                inputs.current[index] = el;
              }}
              value={raw}
              onChangeText={(text) => NUMBER_RE.test(text) && set(p.player_id, text)}
              keyboardType="numbers-and-punctuation"
              inputMode="decimal"
              returnKeyType={last ? "done" : "next"}
              blurOnSubmit={last}
              onSubmitEditing={() => (last ? onSubmit?.() : inputs.current[index + 1]?.focus())}
              selectTextOnFocus
              editable={!disabled}
              placeholder="0"
              placeholderTextColor={theme.colors.mutedText}
              style={styles.input}
              accessibilityLabel={`Score de ${p.name}`}
            />
            <Pressable onPress={() => step(1)} disabled={disabled} style={styles.stepper} accessibilityRole="button" accessibilityLabel={`Ajouter 1 à ${p.name}`} hitSlop={4}>
              <Icon name="add" size={22} color={theme.colors.text} />
            </Pressable>
          </View>
        );
      })}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    list: {
      gap: theme.spacing.sm,
    },
    hint: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    name: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
      flexShrink: 1,
    },
    scoreRow: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
      minHeight: 56,
    },
    scoreName: {
      flex: 1,
      gap: 2,
    },
    total: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    stepper: {
      width: 48,
      height: 48,
      borderRadius: theme.radius.md,
      alignItems: "center",
      justifyContent: "center",
      backgroundColor: theme.colors.backgroundSoft,
      borderWidth: StyleSheet.hairlineWidth,
      borderColor: theme.colors.border,
    },
    input: {
      width: 84,
      height: 48,
      borderRadius: theme.radius.md,
      borderWidth: 1,
      borderColor: theme.colors.border,
      backgroundColor: theme.colors.surfaceRaised,
      color: theme.colors.text,
      textAlign: "center",
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.lg,
      paddingHorizontal: theme.spacing.xs,
    },
    toggleRow: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.md,
      minHeight: 56,
      paddingHorizontal: theme.spacing.md,
      borderRadius: theme.radius.md,
      borderWidth: 1,
      borderColor: theme.colors.border,
      backgroundColor: theme.colors.surfaceRaised,
    },
    toggleRowOn: {
      borderColor: theme.colors.success,
      backgroundColor: theme.colors.successSoft,
    },
    toggleLabel: {
      marginLeft: "auto",
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.sm,
    },
    toggleLabelOn: {
      color: theme.colors.success,
    },
    rankRow: {
      gap: theme.spacing.xs,
    },
    rankName: {
      fontSize: theme.font.size.sm,
    },
    rankChips: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    rankChip: {
      width: 48,
      height: 48,
      borderRadius: 24,
      alignItems: "center",
      justifyContent: "center",
      borderWidth: 1,
      borderColor: theme.colors.border,
      backgroundColor: theme.colors.surfaceRaised,
    },
    rankChipOn: {
      borderColor: theme.colors.primary,
      backgroundColor: theme.colors.primary,
    },
    rankChipTaken: {
      opacity: 0.45,
    },
    rankChipText: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.md,
    },
    rankChipTextOn: {
      color: theme.colors.onPrimary,
    },
  });
