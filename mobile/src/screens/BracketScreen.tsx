import { useCallback, useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Badge, BottomSheet, Button, Card, Chip, EmptyState, Icon, InlineAlert, ListRow, Pressable, Screen, ScreenHeader, Section, Text } from "../components/ui";
import type { Tone } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { useConfirm } from "../hooks/useConfirm";
import { useNavigation, useRefocusEffect } from "../navigation/Navigator";
import { ApiError } from "../services/api";
import { deleteBracket, fetchBracket, generateBracket, setBracketWinner, startBracketMatch } from "../services/features";
import type { AppTheme } from "../styles";
import type { Space } from "../types/api";
import type { BracketMatch, BracketMatchState, BracketResponse } from "../types/features";

const STATE_META: Record<BracketMatchState, { label: string; tone: Tone }> = {
  waiting: { label: "En attente", tone: "neutral" },
  ready: { label: "Prêt", tone: "info" },
  playing: { label: "En cours", tone: "success" },
  done: { label: "Terminé", tone: "primary" },
  bye: { label: "Exempt", tone: "neutral" },
};

const formatScore = (value: BracketMatch["score1"]) => {
  if (value === null || value === undefined || value === "") return "";
  const n = Number(value);
  return Number.isInteger(n) ? String(n) : n.toFixed(1);
};

type Props = { token: string; space: Space; competitionId: number; competitionName: string };

/** Tableau à élimination directe : consultation, et arbitrage pour les organisateurs. */
export function BracketScreen({ token, space, competitionId, competitionName }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const { confirm, dialog } = useConfirm();
  const [data, setData] = useState<BracketResponse | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [gameTypeId, setGameTypeId] = useState<number | null>(null);
  const [thirdPlace, setThirdPlace] = useState(false);
  const [selected, setSelected] = useState<BracketMatch | null>(null);

  const load = useCallback(async () => {
    try {
      setError(null);
      const response = await fetchBracket(token, space.id, competitionId);
      setData(response);
      setGameTypeId((current) => current ?? response.allowed_game_types[0]?.id ?? null);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de charger le tableau.");
    }
  }, [competitionId, space.id, token]);

  useEffect(() => {
    void load();
  }, [load]);

  // Retour d'une partie de match : le vainqueur a pu être qualifié automatiquement.
  useRefocusEffect(() => {
    void load();
  });

  const run = async (key: string, action: () => Promise<BracketResponse>) => {
    setBusy(key);
    setError(null);
    try {
      const response = await action();
      setData(response);
      return response;
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Action impossible.");
      return null;
    } finally {
      setBusy(null);
    }
  };

  const openGame = (gameId: number) => nav.push({ name: "game", space, gameId });

  const startMatch = async (match: BracketMatch) => {
    const response = await run(`start-${match.id}`, () => startBracketMatch(token, space.id, competitionId, match.id));
    setSelected(null);
    if (response?.game_id) openGame(response.game_id);
  };

  const pickWinner = async (match: BracketMatch, playerId: number) => {
    await run(`winner-${match.id}`, () => setBracketWinner(token, space.id, competitionId, match.id, playerId));
    setSelected(null);
  };

  const bracket = data?.bracket ?? null;
  const canOrganize = data?.can_organize ?? false;

  const side = (match: BracketMatch, slot: 1 | 2) => {
    const id = slot === 1 ? match.player1_id : match.player2_id;
    const name = slot === 1 ? match.player1_name : match.player2_name;
    const score = formatScore(slot === 1 ? match.score1 : match.score2);
    const winner = id !== null && match.winner_id === id;
    const loser = match.winner_id !== null && id !== null && !winner;
    return (
      <View style={styles.side}>
        {winner ? <Icon name="checkmark-circle" size={16} color={theme.colors.success} /> : <View style={styles.dot} />}
        <Text style={[styles.player, winner && styles.winner, loser && styles.loser, id === null && styles.tbd]} numberOfLines={1}>
          {name ?? (match.state === "bye" ? "—" : "À déterminer")}
        </Text>
        {score ? <Text style={[styles.score, winner && styles.winner]}>{score}</Text> : null}
      </View>
    );
  };

  const matchCard = (match: BracketMatch) => {
    const meta = STATE_META[match.state];
    const interactive = canOrganize ? match.state !== "waiting" && match.state !== "bye" : match.game_id !== null;
    const body = (
      <Card style={styles.match}>
        <View style={styles.matchHead}>
          <Text style={styles.matchLabel}>Match {match.position + 1}</Text>
          <Badge label={meta.label} tone={meta.tone} dot={match.state === "playing"} />
        </View>
        {side(match, 1)}
        <View style={styles.divider} />
        {side(match, 2)}
      </Card>
    );
    if (!interactive) return <View key={match.id}>{body}</View>;
    return (
      <Pressable
        key={match.id}
        onPress={() => (canOrganize ? setSelected(match) : match.game_id && openGame(match.game_id))}
        accessibilityRole="button"
        accessibilityLabel={`Match ${match.position + 1} : ${match.player1_name ?? "à déterminer"} contre ${match.player2_name ?? "à déterminer"}, ${meta.label}`}
      >
        {body}
      </Pressable>
    );
  };

  return (
    <Screen
      header={<ScreenHeader title="Tableau" eyebrow={competitionName} onBack={nav.pop} />}
      loading={!data && !error}
      refreshing={false}
      onRefresh={() => void load()}
    >
      {error ? <InlineAlert message={error} actionLabel={!data ? "Réessayer" : undefined} onAction={!data ? () => void load() : undefined} /> : null}

      {data && !bracket ? (
        canOrganize ? (
          <Section title="Créer le tableau" hint="Les têtes de série suivent le classement de l'espace.">
            <Card>
              {data.allowed_game_types.length === 0 ? (
                <Text style={styles.muted}>Aucun type de jeu n'est autorisé dans cette compétition.</Text>
              ) : (
                <>
                  <Text style={styles.label}>Type de jeu des matchs</Text>
                  <View style={styles.chips}>
                    {data.allowed_game_types.map((type) => (
                      <Chip key={type.id} label={type.name} selected={gameTypeId === type.id} onPress={() => setGameTypeId(type.id)} />
                    ))}
                  </View>
                  <Chip label="Match pour la 3e place" icon={thirdPlace ? "checkbox" : "square-outline"} selected={thirdPlace} onPress={() => setThirdPlace(!thirdPlace)} />
                  <Button
                    label={`Créer avec ${data.seeds.length} joueur${data.seeds.length > 1 ? "s" : ""}`}
                    icon="git-network-outline"
                    loading={busy === "generate"}
                    disabled={gameTypeId === null || data.seeds.length < 2}
                    onPress={() => gameTypeId !== null && void run("generate", () => generateBracket(token, space.id, competitionId, gameTypeId, thirdPlace))}
                  />
                </>
              )}
            </Card>
            {data.seeds.length > 0 ? (
              <Card flush>
                {data.seeds.map((seed, index) => (
                  <ListRow
                    key={seed.id}
                    leading={<Text style={styles.seed}>{index + 1}</Text>}
                    title={seed.name}
                    subtitle={seed.played > 0 ? `${seed.won} / ${seed.played} manches gagnées` : "Pas encore classé"}
                    last={index === data.seeds.length - 1}
                  />
                ))}
              </Card>
            ) : null}
          </Section>
        ) : (
          <Card>
            <EmptyState icon="git-network-outline" title="Pas de tableau" message="Les organisateurs n'ont pas encore créé de tableau à élimination pour cette compétition." />
          </Card>
        )
      ) : null}

      {bracket ? (
        <>
          {bracket.podium.length > 0 ? (
            <Card highlighted>
              <View style={styles.championRow}>
                <Icon name="trophy" size={28} color={theme.colors.gold} />
                <View style={styles.flex}>
                  <Text style={styles.muted}>Vainqueur</Text>
                  <Text style={styles.champion}>{bracket.champion?.name}</Text>
                </View>
              </View>
              <Text style={styles.muted}>{bracket.podium.map((p) => `${p.place}. ${p.name}`).join("   ")}</Text>
            </Card>
          ) : null}

          {bracket.rounds.map((round) => (
            <Section key={round.round} title={round.name}>
              {round.matches.map(matchCard)}
            </Section>
          ))}
          {bracket.third_place ? <Section title="Match pour la 3e place">{matchCard(bracket.third_place)}</Section> : null}

          {canOrganize ? (
            <Button
              label="Supprimer le tableau"
              icon="trash-outline"
              variant="dangerGhost"
              onPress={() =>
                confirm(
                  "Supprimer le tableau ?",
                  "Les parties déjà jouées restent dans la compétition.",
                  () => void run("delete", () => deleteBracket(token, space.id, competitionId)),
                  { confirmText: "Supprimer", destructive: true }
                )
              }
            />
          ) : null}
        </>
      ) : null}

      <BottomSheet visible={selected !== null} title={selected ? `${selected.label} · match ${selected.position + 1}` : ""} onClose={() => setSelected(null)}>
        {selected ? (
          <>
            {selected.state === "ready" ? (
              <Button label="Lancer la partie" icon="play" loading={busy === `start-${selected.id}`} onPress={() => void startMatch(selected)} block />
            ) : null}
            {selected.game_id ? (
              <Button
                label="Voir la partie"
                icon="game-controller-outline"
                variant="secondary"
                onPress={() => {
                  setSelected(null);
                  openGame(selected.game_id as number);
                }}
                block
              />
            ) : null}
            {selected.player1_id !== null && selected.player2_id !== null ? (
              <>
                <Text style={styles.label}>Désigner le vainqueur</Text>
                {([1, 2] as const).map((slot) => {
                  const id = (slot === 1 ? selected.player1_id : selected.player2_id) as number;
                  const name = slot === 1 ? selected.player1_name : selected.player2_name;
                  return (
                    <ListRow
                      key={slot}
                      icon={selected.winner_id === id ? "checkmark-circle" : "person-outline"}
                      iconTone={selected.winner_id === id ? "success" : "neutral"}
                      title={name ?? "?"}
                      subtitle={selected.winner_id === id ? "Qualifié(e)" : "Qualifier ce joueur"}
                      onPress={() => selected.winner_id !== id && void pickWinner(selected, id)}
                      last={slot === 2}
                    />
                  );
                })}
              </>
            ) : null}
            {selected.winner_id !== null && selected.state !== "bye" ? (
              <Button label="Annuler le résultat" variant="dangerGhost" icon="arrow-undo-outline" onPress={() => void pickWinner(selected, 0)} block />
            ) : null}
            <Text style={styles.muted}>À la fin d'une partie lancée d'ici, le vainqueur est qualifié automatiquement.</Text>
          </>
        ) : null}
      </BottomSheet>
      {dialog}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    muted: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    label: {
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.xs,
      textTransform: "uppercase",
      letterSpacing: 0.5,
    },
    chips: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    seed: {
      width: 28,
      textAlign: "center",
      color: theme.colors.primary,
      fontFamily: theme.font.family.bold,
    },
    match: {
      gap: theme.spacing.sm,
    },
    matchHead: {
      flexDirection: "row",
      justifyContent: "space-between",
      alignItems: "center",
    },
    matchLabel: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    side: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
    },
    dot: {
      width: 16,
    },
    player: {
      flex: 1,
      color: theme.colors.text,
      fontFamily: theme.font.family.medium,
      fontSize: theme.font.size.md,
    },
    winner: {
      fontFamily: theme.font.family.bold,
      color: theme.colors.text,
    },
    loser: {
      color: theme.colors.mutedText,
    },
    tbd: {
      color: theme.colors.mutedText,
      fontStyle: "italic",
    },
    score: {
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    divider: {
      height: StyleSheet.hairlineWidth,
      backgroundColor: theme.colors.border,
    },
    championRow: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.md,
    },
    champion: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.lg,
    },
    flex: {
      flex: 1,
    },
  });
