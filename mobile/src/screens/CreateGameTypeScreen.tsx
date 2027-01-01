import { useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Button, Card, ChipGroup, InlineAlert, Screen, ScreenHeader, Section, TextField } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { ApiError, createGameType } from "../services/api";
import type { AppTheme } from "../styles";
import type { GameType, Space } from "../types/api";
import { FormTips } from "./FormTips";
import { WIN_CONDITIONS, winConditionLabel } from "./space/meta";
import { useSpaceData } from "./space/useSpaceData";

type Props = {
  token: string;
  space: Space;
  onBack: () => void;
  onCreated: () => void;
};

const NAME_MAX = 100;

const TIPS = [
  "Définissez un nom clair pour retrouver rapidement ce format.",
  "Le minimum de joueurs doit être supérieur ou égal à 1.",
  "Laissez le maximum vide pour autoriser un nombre illimité de joueurs.",
];

const WIN_CONDITION_HINTS: Record<GameType["win_condition"], string> = {
  highest_score: "Le joueur qui marque le plus de points gagne la manche.",
  lowest_score: "Le joueur qui marque le moins de points gagne (golf, rami…).",
  ranking: "Chaque manche attribue une place : 1er, 2e, 3e…",
  win_loss: "Chaque manche est simplement gagnée ou perdue.",
};

function parseCount(value: string): number | null {
  const parsed = Number(value.trim());
  return value.trim() && Number.isInteger(parsed) && parsed >= 1 ? parsed : null;
}

export function CreateGameTypeScreen({ token, space, onBack, onCreated }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const data = useSpaceData(token, space.id);

  const [name, setName] = useState("");
  const [description, setDescription] = useState("");
  const [winCondition, setWinCondition] = useState<GameType["win_condition"]>("highest_score");
  const [minPlayers, setMinPlayers] = useState("1");
  const [maxPlayers, setMaxPlayers] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [nameError, setNameError] = useState<string | null>(null);

  const submit = async () => {
    const trimmed = name.trim();
    if (trimmed.length < 2) {
      setNameError(trimmed ? "Le nom doit contenir au moins 2 caractères." : "Le nom du type de jeu est requis.");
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
      await createGameType(token, space.id, { name: trimmed, description, winCondition, minPlayers: min, maxPlayers: max });
      void data.reload();
      onCreated();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de créer le type de jeu. Veuillez réessayer.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <Screen
      keyboard
      header={<ScreenHeader eyebrow={space.name} title="Nouveau type de jeu" onBack={onBack} />}
      footer={<Button label="Créer le type" icon="checkmark" loading={saving} disabled={name.trim().length < 2} onPress={() => void submit()} />}
    >
      {error ? <InlineAlert message={error} /> : null}
      <Card>
        <TextField
          label="Nom du type"
          value={name}
          onChangeText={(value) => {
            setName(value);
            if (nameError) setNameError(null);
          }}
          placeholder="Ex : Scrabble classique, Rapid chess…"
          maxLength={NAME_MAX}
          showCount
          error={nameError}
          autoFocus
        />
        <TextField label="Description (optionnelle)" value={description} onChangeText={setDescription} placeholder="Règles particulières, variante…" multiline />
      </Card>

      <Section title="Condition de victoire" hint={WIN_CONDITION_HINTS[winCondition]}>
        <ChipGroup options={WIN_CONDITIONS.map((value) => ({ value, label: winConditionLabel(value) }))} value={winCondition} onChange={setWinCondition} />
      </Section>

      <Section title="Nombre de joueurs">
        <View style={styles.counts}>
          <View style={styles.flex}>
            <TextField label="Minimum" value={minPlayers} onChangeText={setMinPlayers} keyboardType="number-pad" />
          </View>
          <View style={styles.flex}>
            <TextField label="Maximum" value={maxPlayers} onChangeText={setMaxPlayers} keyboardType="number-pad" placeholder="Illimité" />
          </View>
        </View>
      </Section>

      <FormTips tips={TIPS} />
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    counts: {
      flexDirection: "row",
      gap: theme.spacing.md,
    },
    flex: {
      flex: 1,
    },
  });
