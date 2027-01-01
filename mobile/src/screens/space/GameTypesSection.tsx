import { useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Badge, BottomSheet, Button, Card, ChipGroup, EmptyState, IconButton, InlineAlert, Screen, Section, Text, TextField } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useConfirm } from "../../hooks/useConfirm";
import { useNavigation, useRefocusEffect } from "../../navigation/Navigator";
import { ApiError, deleteGameType, updateGameType } from "../../services/api";
import type { AppTheme } from "../../styles";
import type { GameType } from "../../types/api";
import { SectionHeader } from "./common";
import type { SectionProps } from "./common";
import { WIN_CONDITIONS, winConditionLabel } from "./meta";

function parseCount(value: string): number | null {
  const parsed = Number(value.trim());
  return value.trim() && Number.isInteger(parsed) && parsed >= 1 ? parsed : null;
}

export function GameTypesSection({ token, space, data, highlightId }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const { confirm, dialog } = useConfirm();

  const [error, setError] = useState<string | null>(null);
  const [editing, setEditing] = useState<GameType | null>(null);
  const [name, setName] = useState("");
  const [description, setDescription] = useState("");
  const [winCondition, setWinCondition] = useState<GameType["win_condition"]>("highest_score");
  const [minPlayers, setMinPlayers] = useState("1");
  const [maxPlayers, setMaxPlayers] = useState("");
  const [saving, setSaving] = useState(false);

  useRefocusEffect(() => void data.reload());

  const startEdit = (gameType: GameType) => {
    setEditing(gameType);
    setName(gameType.name);
    setDescription(gameType.description ?? "");
    setWinCondition(gameType.win_condition);
    setMinPlayers(String(gameType.min_players ?? 1));
    setMaxPlayers(gameType.max_players ? String(gameType.max_players) : "");
    setError(null);
  };

  const save = async () => {
    if (!editing) return;
    const trimmed = name.trim();
    if (!trimmed) {
      setError("Le nom du type de jeu est requis.");
      return;
    }
    const min = parseCount(minPlayers) ?? 1;
    const max = parseCount(maxPlayers);
    if (max !== null && max < min) {
      setError("Le nombre maximum de joueurs doit être supérieur ou égal au minimum.");
      return;
    }
    try {
      setSaving(true);
      setError(null);
      await updateGameType(token, space.id, editing.id, { name: trimmed, description, winCondition, minPlayers: min, maxPlayers: max });
      setEditing(null);
      await data.reload();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de mettre à jour le type de jeu.");
    } finally {
      setSaving(false);
    }
  };

  const remove = (gameType: GameType) =>
    confirm(
      "Supprimer le type de jeu",
      `Confirmer la suppression de ${gameType.name} ?`,
      async () => {
        try {
          setError(null);
          await deleteGameType(token, space.id, gameType.id);
          await data.reload();
        } catch (err) {
          setError(err instanceof ApiError ? err.message : "Impossible de supprimer le type de jeu.");
        }
      },
      { confirmText: "Supprimer", destructive: true }
    );

  return (
    <Screen
      header={
        <SectionHeader
          space={space}
          section="gameTypes"
          actions={<IconButton icon="add" label="Ajouter un type de jeu" variant="primary" onPress={() => nav.push({ name: "create-game-type", space })} />}
        />
      }
      refreshing={data.loading}
      onRefresh={() => void data.reload()}
    >
      {error && !editing ? <InlineAlert message={error} /> : null}

      {data.gameTypes.length === 0 ? (
        <Card>
          <EmptyState
            icon="extension-puzzle-outline"
            title="Aucun type de jeu"
            message="Un type de jeu définit les règles de score d'une partie."
            actionLabel="Ajouter un type"
            onAction={() => nav.push({ name: "create-game-type", space })}
          />
        </Card>
      ) : null}

      {data.gameTypes.map((gameType) => {
        const games = gameType.game_count ?? 0;
        return (
          <Card key={gameType.id} highlighted={gameType.id === highlightId}>
            <View style={styles.titleRow}>
              <View style={styles.titleMain}>
                <Text style={styles.title} numberOfLines={2}>{gameType.name}</Text>
                {gameType.is_global ? <Badge label="Global" tone="info" /> : null}
              </View>
              {!gameType.is_global ? (
                <View style={styles.actions}>
                  <IconButton icon="create-outline" label={`Modifier ${gameType.name}`} variant="ghost" size={36} onPress={() => startEdit(gameType)} />
                  <IconButton icon="trash-outline" label={`Supprimer ${gameType.name}`} variant="ghost" size={36} onPress={() => remove(gameType)} />
                </View>
              ) : null}
            </View>
            {gameType.description ? <Text style={styles.description}>{gameType.description}</Text> : null}
            <View style={styles.tags}>
              <Badge label={winConditionLabel(gameType.win_condition)} tone="primary" />
              <Badge label={`${gameType.min_players ?? 1}–${gameType.max_players ?? "∞"} joueurs`} />
              <Badge label={`${games} partie${games !== 1 ? "s" : ""}`} />
              {gameType.avg_round_duration != null ? <Badge label={`${Math.round(gameType.avg_round_duration / 60)} min / manche`} /> : null}
            </View>
          </Card>
        );
      })}

      <BottomSheet
        visible={!!editing}
        title="Modifier le type de jeu"
        onClose={() => setEditing(null)}
        footer={
          <>
            <Button label="Annuler" variant="secondary" onPress={() => setEditing(null)} style={styles.flex} />
            <Button label="Enregistrer" loading={saving} onPress={() => void save()} style={styles.flex} />
          </>
        }
      >
        {error ? <InlineAlert message={error} /> : null}
        <TextField label="Nom" value={name} onChangeText={setName} maxLength={100} />
        <TextField label="Description" value={description} onChangeText={setDescription} placeholder="Description optionnelle" multiline />
        <Section title="Condition de victoire">
          <ChipGroup options={WIN_CONDITIONS.map((value) => ({ value, label: winConditionLabel(value) }))} value={winCondition} onChange={setWinCondition} />
        </Section>
        <View style={styles.counts}>
          <View style={styles.flex}>
            <TextField label="Joueurs min." value={minPlayers} onChangeText={setMinPlayers} keyboardType="number-pad" />
          </View>
          <View style={styles.flex}>
            <TextField label="Joueurs max." value={maxPlayers} onChangeText={setMaxPlayers} keyboardType="number-pad" placeholder="Illimité" />
          </View>
        </View>
      </BottomSheet>
      {dialog}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    titleRow: {
      flexDirection: "row",
      alignItems: "flex-start",
      gap: theme.spacing.sm,
    },
    titleMain: {
      flex: 1,
      gap: 6,
    },
    title: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.lg,
    },
    actions: {
      flexDirection: "row",
      marginTop: -6,
      marginRight: -8,
    },
    description: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      lineHeight: 20,
    },
    tags: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: 6,
      marginTop: theme.spacing.xs,
    },
    counts: {
      flexDirection: "row",
      gap: theme.spacing.md,
    },
    flex: {
      flex: 1,
    },
  });
