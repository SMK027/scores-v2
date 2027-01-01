import { useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { AutocompleteSelect } from "../../components/AutocompleteSelect";
import { Button, Card, Chip, InlineAlert, Screen, Section, Text, TextField } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useNetwork } from "../../context/NetworkContext";
import { useNavigation } from "../../navigation/Navigator";
import { ApiError, createGame } from "../../services/api";
import { cacheGameDetails, cacheGames, enqueue } from "../../services/db";
import type { AppTheme } from "../../styles";
import type { Game, GameDetailsResponse, GamePlayer } from "../../types/api";
import { SectionHeader } from "./common";
import type { SectionProps } from "./common";
import { winConditionLabel } from "./meta";

export function CreateGameSection({ token, space, data }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const { isOnline, refreshQueueLength } = useNetwork();

  const [gameTypeQuery, setGameTypeQuery] = useState("");
  const [gameTypeId, setGameTypeId] = useState<number | null>(null);
  const [playerQuery, setPlayerQuery] = useState("");
  const [playerIds, setPlayerIds] = useState<number[]>([]);
  const [notes, setNotes] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const restrictedUserIds = useMemo(
    () => new Set(data.members.filter((member) => member.games_participation_restricted).map((member) => member.user_id)),
    [data.members]
  );
  const availablePlayers = useMemo(
    () => data.players.filter((player) => !player.user_id || !restrictedUserIds.has(player.user_id)),
    [data.players, restrictedUserIds]
  );
  const restrictedCount = data.players.length - availablePlayers.length;
  const selectedPlayers = availablePlayers.filter((player) => playerIds.includes(player.id));
  const selectablePlayers = availablePlayers.filter((player) => !playerIds.includes(player.id));
  const gameType = data.gameTypes.find((item) => item.id === gameTypeId) ?? null;

  // Un joueur devenu restreint entre-temps sort de la sélection.
  useEffect(() => {
    const allowed = new Set(availablePlayers.map((player) => player.id));
    setPlayerIds((current) => current.filter((id) => allowed.has(id)));
  }, [availablePlayers]);

  const playersHint = gameType
    ? `${gameType.min_players ?? 1} joueur${(gameType.min_players ?? 1) > 1 ? "s" : ""} minimum${gameType.max_players ? `, ${gameType.max_players} maximum` : ""}`
    : undefined;

  const submit = async () => {
    if (!gameTypeId) {
      setError("Choisissez un type de jeu.");
      return;
    }
    if (playerIds.length === 0) {
      setError("Ajoutez au moins un joueur.");
      return;
    }

    try {
      setSaving(true);
      setError(null);

      if (!isOnline) {
        // Hors connexion : mise en file d'attente et partie locale à identifiant négatif.
        const tempId = `offline_game_${Date.now()}_${Math.random().toString(36).slice(2)}`;
        const localId = -(Date.now() % 2000000000);
        await enqueue({ type: "create_game", spaceId: space.id, gameTypeId, playerIds, notes, tempId });
        await refreshQueueLength();

        const now = new Date().toISOString();
        const fakeGame: Game = {
          id: localId,
          space_id: space.id,
          game_type_id: gameTypeId,
          game_type_name: gameType?.name ?? "Type inconnu",
          status: "in_progress",
          created_at: now,
          notes: notes || null,
          _offlineTempId: tempId,
        };
        const fakePlayers: GamePlayer[] = selectedPlayers.map((player, index) => ({
          id: -(index + 1),
          game_id: localId,
          player_id: player.id,
          player_name: player.name,
          total_score: 0,
          is_winner: 0,
          rank: null,
        }));
        const fakeDetails: GameDetailsResponse = {
          success: true,
          game: { ...fakeGame, win_condition: gameType?.win_condition ?? "highest_score" },
          players: fakePlayers,
          rounds: [],
          round_scores: {},
          comments: [],
          can_comment: false,
        };
        await cacheGameDetails(fakeDetails, space.id);
        const updated = [fakeGame, ...data.recentGames];
        data.patch({ recentGames: updated, gamesTotal: data.gamesTotal + 1 });
        void cacheGames(updated, space.id);
        nav.replace({ name: "game", space, gameId: localId });
        return;
      }

      const created = await createGame(token, space.id, { gameTypeId, playerIds, notes });
      void data.reload();
      nav.replace({ name: "game", space, gameId: created.id });
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de créer la partie.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <Screen
      keyboard
      header={<SectionHeader space={space} section="create" />}
      footer={
        <Button
          label={selectedPlayers.length > 0 ? `Lancer la partie · ${selectedPlayers.length} joueur${selectedPlayers.length > 1 ? "s" : ""}` : "Lancer la partie"}
          icon="play"
          loading={saving}
          disabled={!gameTypeId || playerIds.length === 0}
          onPress={() => void submit()}
        />
      }
    >
      {!isOnline ? <InlineAlert tone="warning" message="Hors connexion : la partie sera envoyée au retour du réseau." /> : null}
      {error ? <InlineAlert message={error} /> : null}

      <Section title="1. Jeu">
        <Card>
          <AutocompleteSelect
            label="Type de jeu"
            query={gameTypeQuery}
            onQueryChange={(value) => {
              setGameTypeQuery(value);
              if (gameType && value !== gameType.name) setGameTypeId(null);
            }}
            options={data.gameTypes.map((item) => ({ id: item.id, label: item.name }))}
            onSelect={(id) => {
              setGameTypeId(id);
              setGameTypeQuery(data.gameTypes.find((item) => item.id === id)?.name ?? "");
            }}
            placeholder="Rechercher un type de jeu"
          />
          {gameType ? <Text style={styles.hint}>{winConditionLabel(gameType.win_condition)}</Text> : null}
          {data.gameTypes.length === 0 ? (
            <Button
              label="Créer un type de jeu"
              variant="secondary"
              size="sm"
              icon="add"
              onPress={() => nav.push({ name: "create-game-type", space })}
            />
          ) : null}
        </Card>
      </Section>

      <Section title="2. Joueurs" hint={playersHint}>
        <Card>
          <AutocompleteSelect
            label="Ajouter un joueur"
            query={playerQuery}
            onQueryChange={setPlayerQuery}
            options={selectablePlayers.map((item) => ({ id: item.id, label: item.name }))}
            onSelect={(id) => {
              setPlayerIds((current) => (current.includes(id) ? current : [...current, id]));
              setPlayerQuery("");
            }}
            placeholder="Rechercher un joueur"
          />
          {selectedPlayers.length > 0 ? (
            <View style={styles.chips}>
              {selectedPlayers.map((player) => (
                <Chip key={player.id} label={player.name} selected removable onPress={() => setPlayerIds((current) => current.filter((id) => id !== player.id))} />
              ))}
            </View>
          ) : (
            <Text style={styles.hint}>Aucun joueur sélectionné.</Text>
          )}
          {selectablePlayers.length > 0 && selectedPlayers.length === 0 ? (
            <Button
              label="Ajouter tous les joueurs"
              variant="ghost"
              size="sm"
              onPress={() => setPlayerIds(availablePlayers.map((player) => player.id))}
            />
          ) : null}
          {restrictedCount > 0 ? (
            <Text style={styles.hint}>
              {restrictedCount} joueur{restrictedCount > 1 ? "s" : ""} lié{restrictedCount > 1 ? "s" : ""} à un compte restreint, exclu{restrictedCount > 1 ? "s" : ""} de la sélection.
            </Text>
          ) : null}
        </Card>
      </Section>

      <Section title="3. Notes">
        <TextField value={notes} onChangeText={setNotes} placeholder="Notes optionnelles" multiline />
      </Section>
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    hint: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
    chips: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
  });
