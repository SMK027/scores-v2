import { useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Avatar, Button, Card, Icon, IconButton, InlineAlert, Pressable, Screen, ScreenHeader, Section, Text, TextField } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useBackHandler } from "../../navigation/Navigator";
import { refereeVerifyCard } from "../../services/api";
import type { AppTheme } from "../../styles";
import type { RefereePlayer } from "../../types/api";
import { errorMessage } from "./utils";

type Props = {
  refereeToken: string;
  players: RefereePlayer[];
  onBack: () => void;
};

type Result = { valid: boolean; title: string; detail: string | null };

const normalize = (value: string) =>
  value
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase();

/** Contrôle d'une carte de membre : joueur + référence, résultat bien visible. */
export function RefereeVerifyCardView({ refereeToken, players, onBack }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  const [player, setPlayer] = useState<RefereePlayer | null>(null);
  const [query, setQuery] = useState("");
  const [reference, setReference] = useState("");
  const [checking, setChecking] = useState(false);
  const [result, setResult] = useState<Result | null>(null);
  const [error, setError] = useState<string | null>(null);

  useBackHandler(onBack, true);

  const matches = useMemo(() => {
    const q = normalize(query.trim());
    if (!q) return players.slice(0, 8);
    return players.filter((p) => normalize(p.name).includes(q) || normalize(p.linked_username ?? "").includes(q)).slice(0, 8);
  }, [players, query]);

  const verify = async () => {
    if (!player || !reference.trim()) return;
    setChecking(true);
    setError(null);
    setResult(null);
    try {
      const res = await refereeVerifyCard(refereeToken, player.id, reference.trim());
      setResult(
        res.valid
          ? { valid: true, title: "Carte valide", detail: `${res.card?.player_name ?? player.name} · ${res.card?.reference ?? reference.trim()}` }
          : { valid: false, title: "Carte refusée", detail: res.message ?? res.reason ?? "Cette carte ne correspond pas au joueur." }
      );
    } catch (err) {
      setError(errorMessage(err, "Vérification impossible."));
    } finally {
      setChecking(false);
    }
  };

  const reset = () => {
    setPlayer(null);
    setQuery("");
    setReference("");
    setResult(null);
    setError(null);
  };

  return (
    <Screen
      keyboard
      header={<ScreenHeader eyebrow="Arbitrage" title="Vérifier une carte" onBack={onBack} />}
      footer={
        result ? (
          <Button label="Vérifier une autre carte" icon="refresh" variant="secondary" block onPress={reset} />
        ) : (
          <Button label="Vérifier" icon="shield-checkmark" block loading={checking} disabled={!player || !reference.trim() || checking} onPress={() => void verify()} />
        )
      }
    >
      {result ? (
        <View style={[styles.result, { backgroundColor: result.valid ? theme.colors.successSoft : theme.colors.dangerSoft }]} accessibilityLiveRegion="polite">
          <Icon name={result.valid ? "checkmark-circle" : "close-circle"} size={64} color={result.valid ? theme.colors.success : theme.colors.danger} />
          <Text style={[styles.resultTitle, { color: result.valid ? theme.colors.success : theme.colors.danger }]}>{result.title}</Text>
          {result.detail ? <Text style={styles.resultDetail}>{result.detail}</Text> : null}
        </View>
      ) : null}
      {error ? <InlineAlert message={error} actionLabel="Réessayer" onAction={() => void verify()} /> : null}

      <Section title="Joueur">
        {player ? (
          <Card>
            <View style={styles.chosen}>
              <Avatar label={player.name} size={40} />
              <View style={styles.flex}>
                <Text style={styles.name}>{player.name}</Text>
                {player.linked_username ? <Text style={styles.meta}>@{player.linked_username}</Text> : null}
              </View>
              <IconButton icon="close" label="Changer de joueur" onPress={reset} />
            </View>
          </Card>
        ) : (
          <>
            <TextField icon="search" placeholder="Nom du joueur" value={query} onChangeText={setQuery} autoCorrect={false} autoFocus />
            <Card flush>
              {matches.length === 0 ? (
                <Text style={styles.empty}>Aucun participant ne correspond.</Text>
              ) : (
                matches.map((p, index) => (
                  <Pressable
                    key={p.id}
                    onPress={() => {
                      setPlayer(p);
                      setResult(null);
                    }}
                    style={[styles.row, index < matches.length - 1 && styles.separator]}
                    accessibilityRole="button"
                  >
                    <Avatar label={p.name} size={32} />
                    <Text style={[styles.name, styles.flex]} numberOfLines={1}>
                      {p.name}
                    </Text>
                    <Icon name="chevron-forward" size={18} color={theme.colors.mutedText} />
                  </Pressable>
                ))
              )}
            </Card>
          </>
        )}
      </Section>

      {player ? (
        <Section title="Référence de la carte">
          <TextField
            icon="card-outline"
            placeholder="Ex. SCR-2026-0042"
            value={reference}
            onChangeText={(v) => {
              setReference(v);
              setResult(null);
            }}
            autoCapitalize="characters"
            autoCorrect={false}
            autoFocus
            returnKeyType="done"
            onSubmitEditing={() => void verify()}
          />
        </Section>
      ) : null}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    flex: { flex: 1 },
    result: {
      alignItems: "center",
      gap: theme.spacing.xs,
      paddingVertical: theme.spacing.xl,
      paddingHorizontal: theme.spacing.lg,
      borderRadius: theme.radius.lg,
    },
    resultTitle: {
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.xxl,
    },
    resultDetail: {
      color: theme.colors.text,
      fontSize: theme.font.size.md,
      textAlign: "center",
    },
    chosen: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.md,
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
    row: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.md,
      paddingHorizontal: theme.spacing.lg,
      minHeight: 52,
    },
    separator: {
      borderBottomWidth: StyleSheet.hairlineWidth,
      borderBottomColor: theme.colors.border,
    },
    empty: {
      padding: theme.spacing.lg,
      color: theme.colors.mutedText,
      textAlign: "center",
    },
  });
