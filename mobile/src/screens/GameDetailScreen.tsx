import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { StyleSheet, View } from "react-native";
import { ExportButton } from "../components/ExportButton";
import { Avatar, Badge, Button, Card, EmptyState, Icon, IconButton, InlineAlert, Pressable, Screen, ScreenHeader, Section, Text, TextField, TextInput } from "../components/ui";
import { ApiError, addComment, deleteComment } from "../services/api";
import { onOfflineEvent, refName, tokenScope } from "../services/offline";
import * as offline from "../services/spaceOffline";
import type { LocalGameDetails } from "../services/spaceOffline";
import { useConfirm } from "../hooks/useConfirm";
import { useNetwork } from "../context/NetworkContext";
import { useAppTheme } from "../context/ThemeContext";
import { useSiteStatus } from "../context/SiteStatusContext";
import { getAvatarUri } from "../utils/avatar";
import type { AppTheme } from "../styles";
import type { Comment, Round, Space, User } from "../types/api";
import { gameStatusMeta } from "./space/meta";

type Props = {
  token: string;
  user: User | null;
  space: Space;
  gameId: number;
  onBack: () => void;
};

function extractScoreValue(entry: unknown): number | null {
  if (typeof entry === "number") {
    return entry;
  }

  if (entry && typeof entry === "object" && "score" in entry) {
    const raw = (entry as { score?: unknown }).score;
    if (typeof raw === "number") {
      return raw;
    }
    if (typeof raw === "string") {
      const parsed = Number(raw);
      return Number.isNaN(parsed) ? null : parsed;
    }
  }

  return null;
}

function formatRoundValue(value: number | null, winCondition: string): string {
  if (value === null) {
    return "Non saisi";
  }

  if (winCondition === "win_loss") {
    return value === 1 ? "Gagnant" : "Défaite";
  }

  if (winCondition === "ranking") {
    return Number.isInteger(value) && value === 1 ? "1er" : `${value}e`;
  }

  return String(value);
}

function formatDuration(seconds: number): string {
  const safe = Math.max(0, Math.floor(seconds));
  const h = Math.floor(safe / 3600);
  const m = Math.floor((safe % 3600) / 60);
  const s = safe % 60;

  if (h > 0) {
    return `${h}h ${m}m ${s}s`;
  }
  if (m > 0) {
    return `${m}m ${s}s`;
  }
  return `${s}s`;
}

const QUEUED = "Enregistré sur le téléphone : envoi automatique au retour du réseau.";

export function GameDetailScreen({ token, user, space, gameId: initialGameId, onBack }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const { isOnline } = useNetwork();
  const { confirm, dialog } = useConfirm();
  const [gameId, setGameId] = useState(initialGameId);
  const [notice, setNotice] = useState<string | null>(null);
  const [fromCache, setFromCache] = useState(false);
  const provisionalRef = useRef(false);

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [finishing, setFinishing] = useState(false);
  const [updatingGameStatus, setUpdatingGameStatus] = useState(false);
  const [updatingRoundId, setUpdatingRoundId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [details, setDetails] = useState<LocalGameDetails | null>(null);

  const [editingRoundId, setEditingRoundId] = useState<number | null>(null);
  const [scores, setScores] = useState<Record<number, string>>({});
  const [winners, setWinners] = useState<Record<number, boolean>>({});
  const [expandedRoundIds, setExpandedRoundIds] = useState<number[]>([]);

  const [commentText, setCommentText] = useState("");
  const [submittingComment, setSubmittingComment] = useState(false);
  const [deletingCommentId, setDeletingCommentId] = useState<number | null>(null);
  const [commentError, setCommentError] = useState<string | null>(null);
  const commentInputRef = useRef<TextInput>(null);

  const loadDetails = useCallback(async () => {
    try {
      setError(null);
      const res = await offline.loadGameDetails(token, space.id, gameId);
      if (res.gameId !== gameId) setGameId(res.gameId);
      setDetails(res.details);
      setFromCache(res.fromCache);
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
      } else if (err instanceof Error && !(err instanceof TypeError)) {
        setError(err.message);
      } else {
        setError("Impossible de charger la partie : réseau indisponible et aucune copie sur le téléphone.");
      }
    }
  }, [gameId, space.id, token]);

  // Synchronisation terminée : identifiants locaux remplacés, données du serveur rechargées.
  useEffect(() => {
    const scope = tokenScope(token);
    return onOfflineEvent((event) => {
      // Action en attente supprimée depuis la page Synchronisation : on relit l'état.
      if (event.type === "queue-changed" && provisionalRef.current) {
        void offline.hasPending(token).then((pending) => !pending && void loadDetails());
        return;
      }
      if (event.type !== "sync-applied" || event.scope !== scope) return;
      setEditingRoundId((current) => (current !== null && current < 0 ? (event.refs[refName(current)] ?? current) : current));
      setNotice((prev) => (prev === QUEUED ? "Actions envoyées : scores confirmés par le serveur." : prev));
      void loadDetails();
    });
  }, [token, loadDetails]);

  /** Action appliquée : état local si mise en file, sinon rechargement depuis le serveur. */
  const applyResult = async (local: LocalGameDetails | null, sentNotice?: string) => {
    if (local) {
      setDetails(local);
      setNotice(QUEUED);
    } else {
      setNotice(sentNotice ?? null);
      await loadDetails();
    }
  };

  useEffect(() => {
    const run = async () => {
      setLoading(true);
      await loadDetails();
      setLoading(false);
    };
    void run();
  }, [loadDetails]);

  useEffect(() => {
    if (!details) {
      return;
    }

    const validIds = new Set(details.rounds.map((round) => round.id));
    setExpandedRoundIds((current) => current.filter((id) => validIds.has(id)));
  }, [details]);

  const playerIds = useMemo(
    () => details?.players.map((player) => player.player_id) ?? [],
    [details?.players]
  );

  const winCondition = details?.game.win_condition ?? "highest_score";

  const commentsEnabled = useSiteStatus().isFeatureEnabled("comments");
  const canComment = (details?.can_comment ?? false) && commentsEnabled;
  const gameDurations = useMemo(() => {
    if (!details) {
      return { play: 0, pause: 0, total: 0 };
    }

    const durations = details.round_durations ?? {};
    const roundIds = details.rounds.map((round) => String(round.id));
    const sumRaw = roundIds.reduce((acc, id) => acc + (durations[id]?.raw ?? 0), 0);
    const sumPause = roundIds.reduce((acc, id) => acc + (durations[id]?.pause ?? 0), 0);
    const sumPlay = roundIds.reduce((acc, id) => acc + (durations[id]?.play ?? 0), 0);

    if (sumRaw > 0) {
      return {
        play: sumPlay,
        pause: sumPause,
        total: sumRaw,
      };
    }

    const fallbackPlay = details.total_play_seconds ?? 0;
    return {
      play: fallbackPlay,
      pause: 0,
      total: fallbackPlay,
    };
  }, [details]);

  const handleSubmitComment = useCallback(async () => {
    const content = commentText.trim();
    if (!content) return;
    try {
      setSubmittingComment(true);
      setCommentError(null);
      await addComment(token, space.id, gameId, content);
      setCommentText("");
      commentInputRef.current?.blur();
      await loadDetails();
    } catch (err) {
      if (err instanceof ApiError) {
        setCommentError(err.message);
      } else {
        setCommentError("Impossible de publier le commentaire.");
      }
    } finally {
      setSubmittingComment(false);
    }
  }, [commentText, token, space.id, gameId, loadDetails]);

  const handleDeleteComment = useCallback(async (comment: Comment) => {
    try {
      setDeletingCommentId(comment.id);
      setCommentError(null);
      await deleteComment(token, space.id, gameId, comment.id);
      await loadDetails();
    } catch (err) {
      if (err instanceof ApiError) {
        setCommentError(err.message);
      } else {
        setCommentError("Impossible de supprimer le commentaire.");
      }
    } finally {
      setDeletingCommentId(null);
    }
  }, [token, space.id, gameId, loadDetails]);

  const winConditionLabel =
    winCondition === "highest_score"
      ? "Score le plus élevé"
      : winCondition === "lowest_score"
      ? "Score le plus bas"
      : winCondition === "ranking"
      ? "Classement"
      : "Victoire/Défaite";

  const gameStatus = gameStatusMeta(details?.game.status ?? "pending");

  const beginRoundScoring = (roundId: number) => {
    const currentRoundScores = (details?.round_scores?.[String(roundId)] || {}) as Record<string, unknown>;

    setEditingRoundId(roundId);

    if (winCondition === "win_loss") {
      const initialWinners: Record<number, boolean> = {};
      playerIds.forEach((id) => {
        const value = extractScoreValue(currentRoundScores[String(id)]);
        initialWinners[id] = value === 1;
      });
      setWinners(initialWinners);
      setScores({});
      return;
    }

    const initialScores: Record<number, string> = {};
    playerIds.forEach((id) => {
      const value = extractScoreValue(currentRoundScores[String(id)]);
      if (value === null) {
        initialScores[id] = winCondition === "ranking" ? "1" : "";
      } else {
        initialScores[id] = String(value);
      }
    });
    setScores(initialScores);
    setWinners({});
  };

  const toggleRoundExpanded = (roundId: number) => {
    setExpandedRoundIds((current) =>
      current.includes(roundId)
        ? current.filter((id) => id !== roundId)
        : [...current, roundId]
    );
  };

  const startRoundAndScores = async () => {
    if (!details) return;
    try {
      setSaving(true);
      setError(null);
      const { details: local, roundId } = await offline.createRound(token, space.id, details);
      await applyResult(local);
      beginRoundScoring(roundId);
      setExpandedRoundIds((current) => [...current, roundId]);
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
      } else {
        setError("Impossible de créer une manche.");
      }
    } finally {
      setSaving(false);
    }
  };

  const saveScores = async () => {
    if (!editingRoundId) {
      return;
    }

    const normalizedScores: Record<number, number> = {};

    if (winCondition === "win_loss") {
      let winnerCount = 0;
      for (const playerId of playerIds) {
        const isWinner = !!winners[playerId];
        normalizedScores[playerId] = isWinner ? 1 : 0;
        if (isWinner) {
          winnerCount += 1;
        }
      }

      if (winnerCount === 0) {
        setError("Sélectionnez au moins un gagnant pour cette manche.");
        return;
      }
    } else {
      const usedRanks: number[] = [];
      for (const playerId of playerIds) {
        const raw = (scores[playerId] || "").trim();
        if (!raw) {
          setError("Merci de renseigner une valeur pour chaque joueur.");
          return;
        }

        const value = Number(raw.replace(",", "."));
        if (Number.isNaN(value)) {
          setError("Une valeur contient un format invalide.");
          return;
        }

        if (winCondition === "ranking") {
          if (!Number.isInteger(value) || value < 1) {
            setError("Le classement doit être un entier positif (1, 2, 3...).");
            return;
          }
          if (usedRanks.includes(value)) {
            setError("Chaque place doit être unique pour le classement.");
            return;
          }
          usedRanks.push(value);
        }

        normalizedScores[playerId] = value;
      }
    }

    try {
      setSaving(true);
      setError(null);

      const round = details?.rounds.find((r) => r.id === editingRoundId);
      if (!details || !round) return;
      const { details: local } = await offline.saveScores(token, space.id, details, round, normalizedScores);
      setEditingRoundId(null);
      setScores({});
      setWinners({});
      await applyResult(local);
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
      } else {
        setError("Impossible d'enregistrer les scores.");
      }
    } finally {
      setSaving(false);
    }
  };

  const toggleNegativeScore = (playerId: number) => {
    setScores((current) => {
      const raw = (current[playerId] ?? "").trim();

      if (!raw) {
        return { ...current, [playerId]: "-" };
      }

      if (raw.startsWith("-")) {
        return { ...current, [playerId]: raw.slice(1) };
      }

      return { ...current, [playerId]: `-${raw}` };
    });
  };

  const finishGame = async () => {
    if (!details) return;
    try {
      setFinishing(true);
      setError(null);
      const { details: local } = await offline.setGameStatus(token, space.id, details, "completed");
      await applyResult(local, "Partie terminée.");
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
      } else {
        setError("Impossible de terminer la partie.");
      }
    } finally {
      setFinishing(false);
    }
  };

  const toggleGamePause = async () => {
    if (!details) {
      return;
    }

    const current = details.game.status;
    if (current !== "in_progress" && current !== "paused") {
      return;
    }

    const nextStatus = current === "paused" ? "in_progress" : "paused";

    try {
      setUpdatingGameStatus(true);
      setError(null);
      const { details: local } = await offline.setGameStatus(token, space.id, details, nextStatus);
      await applyResult(local);
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
      } else {
        setError("Impossible de mettre à jour le statut de la partie.");
      }
    } finally {
      setUpdatingGameStatus(false);
    }
  };

  const toggleRoundPause = async (round: Round) => {
    if (!details || round.status === "completed") {
      return;
    }

    const nextStatus = round.status === "paused" ? "in_progress" : "paused";

    try {
      setUpdatingRoundId(round.id);
      setError(null);
      const { details: local } = await offline.setRoundStatus(token, space.id, details, round, nextStatus);
      await applyResult(local);
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
      } else {
        setError("Impossible de mettre à jour le statut de la manche.");
      }
    } finally {
      setUpdatingRoundId(null);
    }
  };

  const askDeleteRound = (round: Round) => {
    if (!details) return;
    const current = details;
    confirm(
      `Supprimer la manche ${round.round_number} ?`,
      "La manche et ses scores seront supprimés de la partie.",
      () => {
        void (async () => {
          try {
            setUpdatingRoundId(round.id);
            setError(null);
            if (editingRoundId === round.id) {
              setEditingRoundId(null);
              setScores({});
              setWinners({});
            }
            const { details: local } = await offline.deleteRound(token, space.id, current, round);
            await applyResult(local, `Manche ${round.round_number} supprimée.`);
          } catch (err) {
            setError(err instanceof ApiError ? err.message : "Impossible de supprimer la manche.");
          } finally {
            setUpdatingRoundId(null);
          }
        })();
      },
      { confirmText: "Supprimer", destructive: true }
    );
  };

  if (loading || !details) {
    return <Screen header={<ScreenHeader eyebrow={space.name} title="Partie" onBack={onBack} />} loading />;
  }

  const userSpaceRole = space.user_role ?? "";
  const canCorrectScores =
    (userSpaceRole === "admin" || userSpaceRole === "manager") &&
    !details.game.competition_id;

  // Suppression de manche : administrateurs et gestionnaires, hors parties de compétition (règle du serveur).
  const canDeleteRounds = canCorrectScores && details.game.status !== "completed";
  const pendingRounds = new Set(details._pendingRounds ?? []);
  const isPendingRound = (round: Round) => round.id < 0 || pendingRounds.has(round.id);
  const provisional = details._provisional === true || details.game.id < 0;
  provisionalRef.current = provisional;

  const editingRound = editingRoundId
    ? (details.rounds.find((r) => r.id === editingRoundId) ?? null)
    : null;
  const isCorrection = editingRound?.status === "completed";
  const gameCompleted = details.game.status === "completed";
  const canPauseGame = details.game.status === "in_progress" || details.game.status === "paused";
  const cancelEditing = () => {
    setEditingRoundId(null);
    setScores({});
    setWinners({});
  };

  return (
    <Screen
      keyboard
      header={
        <ScreenHeader
          eyebrow={space.name}
          title={details.game.game_type_name || "Partie"}
          onBack={onBack}
          actions={
            <>
              {details.game.id > 0 ? (
                <ExportButton token={token} title="Exporter la partie" request={{ kind: "game", space_id: space.id, game_id: details.game.id }} />
              ) : null}
              <IconButton icon="refresh" label="Rafraîchir la partie" onPress={() => void loadDetails()} />
            </>
          }
        />
      }
      footer={
        !gameCompleted ? (
          <View style={styles.footerRow}>
            {canPauseGame ? (
              <Button
                label={details.game.status === "paused" ? "Reprendre" : "Pause"}
                icon={details.game.status === "paused" ? "play" : "pause"}
                variant="secondary"
                loading={updatingGameStatus}
                onPress={() => void toggleGamePause()}
                style={styles.footerSecondary}
              />
            ) : null}
            <Button label="Nouvelle manche" icon="add" loading={saving && !editingRoundId} disabled={saving} onPress={() => void startRoundAndScores()} style={styles.flex} />
          </View>
        ) : undefined
      }
    >
      <Card>
        <View style={styles.heroRow}>
          <Badge label={gameStatus.label} tone={gameStatus.tone} dot={details.game.status === "in_progress"} />
          <Text style={styles.meta}>{winConditionLabel}</Text>
        </View>
        <View style={styles.durations}>
          <View style={styles.duration}>
            <Icon name="time-outline" size={14} color={theme.colors.mutedText} />
            <Text style={styles.meta}>Jeu {formatDuration(gameDurations.play)}</Text>
          </View>
          <View style={styles.duration}>
            <Icon name="pause-circle-outline" size={14} color={theme.colors.mutedText} />
            <Text style={styles.meta}>Pause {formatDuration(gameDurations.pause)}</Text>
          </View>
          <View style={styles.duration}>
            <Icon name="hourglass-outline" size={14} color={theme.colors.mutedText} />
            <Text style={styles.meta}>Total {formatDuration(gameDurations.total)}</Text>
          </View>
        </View>
      </Card>

      {error ? <InlineAlert message={error} /> : null}
      {notice ? <InlineAlert tone={notice === QUEUED ? "info" : "success"} message={notice} /> : null}
      {provisional ? (
        <InlineAlert tone="info" message="Partie modifiée hors connexion : scores et classement provisoires, confirmés après l'envoi des actions en attente." />
      ) : fromCache && !isOnline ? (
        <InlineAlert tone="warning" message="Hors connexion : dernière copie enregistrée sur le téléphone." />
      ) : null}

      <Section title={`Scores · ${details.players.length} joueurs${provisional ? " · provisoires" : ""}`}>
        <Card flush>
          {details.players.map((player, index) => {
            // Le serveur marque gagnants les ex æquo même en cours de partie : trophée à la fin seulement.
            const winner = gameCompleted && Number(player.is_winner ?? 0) === 1;
            return (
              <View key={player.id} style={[styles.playerRow, index < details.players.length - 1 && styles.separator]}>
                <Avatar label={player.player_name} size={36} />
                <Text style={styles.playerName} numberOfLines={1}>{player.player_name}</Text>
                {winner ? <Icon name="trophy" size={16} color={theme.colors.gold} /> : null}
                <Text style={[styles.total, winner && { color: theme.colors.primary }]}>{player.total_score}</Text>
              </View>
            );
          })}
        </Card>
      </Section>

      <Section title={`Manches · ${details.rounds.length}`}>
        {details.rounds.length === 0 ? (
          <Card>
            <EmptyState icon="layers-outline" title="Aucune manche" message={gameCompleted ? undefined : "Ajoutez une manche pour saisir les premiers scores."} />
          </Card>
        ) : null}
        {details.rounds.map((round) => {
          const roundStatus = gameStatusMeta(round.status);
          const roundScores = (details.round_scores?.[String(round.id)] || {}) as Record<string, unknown>;
          const isExpanded = expandedRoundIds.includes(round.id);
          const isEditing = editingRoundId === round.id;
          const roundDuration = details.round_durations?.[String(round.id)] ?? { raw: 0, pause: 0, play: 0 };

          return (
            <Card key={round.id} flush highlighted={isEditing}>
              <Pressable
                style={styles.roundHeader}
                onPress={() => toggleRoundExpanded(round.id)}
                accessibilityRole="button"
                accessibilityState={{ expanded: isExpanded }}
                accessibilityLabel={`Manche ${round.round_number}, ${roundStatus.label}`}
              >
                <View style={styles.roundNumber}>
                  <Text style={styles.roundNumberText}>{round.round_number}</Text>
                </View>
                <View style={styles.flex}>
                  <Text style={styles.roundTitle}>Manche {round.round_number}</Text>
                  <Text style={styles.metaSmall}>
                    {formatDuration(roundDuration.play)} de jeu{roundDuration.pause > 0 ? ` · ${formatDuration(roundDuration.pause)} de pause` : ""}
                  </Text>
                </View>
                {isPendingRound(round) ? <Badge label="En attente" tone="warning" /> : null}
                <Badge label={roundStatus.label} tone={roundStatus.tone} />
                <Icon name={isExpanded ? "chevron-up" : "chevron-down"} size={18} color={theme.colors.mutedText} />
              </Pressable>

              {isExpanded ? (
                <View style={styles.roundBody}>
                  {isEditing ? (
                    <View style={styles.editor}>
                      <Text style={styles.editorTitle}>
                        {isCorrection ? "Correction des scores" : winCondition === "ranking" ? "Classement de la manche" : winCondition === "win_loss" ? "Résultats de la manche" : "Scores de la manche"}
                      </Text>
                      {details.players.map((player) => {
                        if (winCondition === "win_loss") {
                          const isWinner = !!winners[player.player_id];
                          const hasChoice = player.player_id in winners;
                          return (
                            <View key={player.id} style={styles.inputRow}>
                              <Text style={styles.inputName} numberOfLines={1}>{player.player_name}</Text>
                              <View style={styles.segment}>
                                <Pressable
                                  onPress={() => setWinners((c) => ({ ...c, [player.player_id]: true }))}
                                  style={[styles.segmentItem, isWinner && styles.segmentWin]}
                                  accessibilityRole="radio"
                                  accessibilityState={{ selected: isWinner }}
                                >
                                  <Text style={[styles.segmentText, isWinner && styles.segmentTextWin]}>Victoire</Text>
                                </Pressable>
                                <Pressable
                                  onPress={() => setWinners((c) => ({ ...c, [player.player_id]: false }))}
                                  style={[styles.segmentItem, hasChoice && !isWinner && styles.segmentLoss]}
                                  accessibilityRole="radio"
                                  accessibilityState={{ selected: hasChoice && !isWinner }}
                                >
                                  <Text style={[styles.segmentText, hasChoice && !isWinner && styles.segmentTextLoss]}>Défaite</Text>
                                </Pressable>
                              </View>
                            </View>
                          );
                        }
                        return (
                          <View key={player.id} style={styles.inputRow}>
                            <Text style={styles.inputName} numberOfLines={1}>{player.player_name}</Text>
                            {winCondition !== "ranking" ? (
                              <Pressable style={styles.signButton} onPress={() => toggleNegativeScore(player.player_id)} accessibilityRole="button" accessibilityLabel={`Changer le signe du score de ${player.player_name}`}>
                                <Text style={styles.signText}>±</Text>
                              </Pressable>
                            ) : null}
                            <TextInput
                              value={scores[player.player_id] ?? ""}
                              onChangeText={(v) => setScores((c) => ({ ...c, [player.player_id]: v }))}
                              keyboardType="numeric"
                              style={styles.scoreInput}
                              placeholder={winCondition === "ranking" ? "Place" : "0"}
                              placeholderTextColor={theme.colors.mutedText}
                              selectionColor={theme.colors.primary}
                              accessibilityLabel={`${winCondition === "ranking" ? "Place" : "Score"} de ${player.player_name}`}
                            />
                          </View>
                        );
                      })}
                      <View style={styles.footerRow}>
                        <Button label="Annuler" variant="secondary" disabled={saving} onPress={cancelEditing} style={styles.flex} />
                        <Button label={isCorrection ? "Corriger" : "Enregistrer"} loading={saving} onPress={() => void saveScores()} style={styles.flex} />
                      </View>
                    </View>
                  ) : (
                    <>
                      {details.players.map((player) => (
                        <View key={`${round.id}-${player.id}`} style={styles.scoreRow}>
                          <Text style={styles.scoreName} numberOfLines={1}>{player.player_name}</Text>
                          <Text style={styles.scoreValue}>{formatRoundValue(extractScoreValue(roundScores[String(player.player_id)]), winCondition)}</Text>
                        </View>
                      ))}
                      <View style={styles.roundActions}>
                        {round.status !== "completed" ? (
                          <>
                            <Button
                              label={round.status === "paused" ? "Reprendre" : "Pause"}
                              icon={round.status === "paused" ? "play" : "pause"}
                              variant="secondary"
                              size="sm"
                              loading={updatingRoundId === round.id}
                              onPress={() => void toggleRoundPause(round)}
                            />
                            <Button label="Saisir les scores" icon="create-outline" size="sm" onPress={() => beginRoundScoring(round.id)} />
                          </>
                        ) : canCorrectScores ? (
                          <Button label="Corriger les scores" icon="create-outline" variant="secondary" size="sm" onPress={() => beginRoundScoring(round.id)} />
                        ) : null}
                        {canDeleteRounds ? (
                          <Button label="Supprimer" icon="trash-outline" variant="dangerGhost" size="sm" disabled={updatingRoundId === round.id} onPress={() => askDeleteRound(round)} />
                        ) : null}
                      </View>
                    </>
                  )}
                </View>
              ) : null}
            </Card>
          );
        })}
      </Section>

      {!gameCompleted ? (
        <Button label="Terminer la partie" icon="flag-outline" variant="dangerGhost" loading={finishing} onPress={() => void finishGame()} />
      ) : null}

      <Section title={`Commentaires · ${details.comments.length}`}>
        {details.comments.map((comment) => {
          const isAuthor = user && comment.user_id === user.id;
          const canDelete = isAuthor || (user && (user.global_role === "admin" || user.global_role === "superadmin" || user.global_role === "moderator"));
          return (
            <Card key={comment.id}>
              <View style={styles.commentHeader}>
                <Avatar uri={getAvatarUri(comment.avatar)} label={comment.username || "?"} size={32} />
                <View style={styles.flex}>
                  <Text style={styles.commentAuthor}>{comment.username}</Text>
                  <Text style={styles.metaSmall}>
                    {new Date(comment.created_at).toLocaleDateString("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" })}
                  </Text>
                </View>
                {canDelete ? (
                  <IconButton
                    icon="trash-outline"
                    label="Supprimer le commentaire"
                    variant="ghost"
                    size={32}
                    onPress={() => deletingCommentId !== comment.id && void handleDeleteComment(comment)}
                  />
                ) : null}
              </View>
              <Text style={styles.commentContent}>{comment.content}</Text>
            </Card>
          );
        })}

        {commentError ? <InlineAlert message={commentError} /> : null}

        {canComment ? (
          <Card>
            <TextField ref={commentInputRef} placeholder="Écrire un commentaire…" value={commentText} onChangeText={setCommentText} multiline maxLength={1000} />
            <Button label="Publier" icon="send-outline" size="sm" block={false} loading={submittingComment} disabled={!commentText.trim()} onPress={() => void handleSubmitComment()} style={styles.publish} />
          </Card>
        ) : (
          <Text style={styles.restricted}>
            {details.game.id < 0
              ? "Les commentaires seront disponibles une fois la partie envoyée au serveur."
              : commentsEnabled
                ? "La publication de commentaires est désactivée sur votre compte."
                : "L'ajout de commentaires est temporairement désactivé."}
          </Text>
        )}
      </Section>
      {dialog}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) => StyleSheet.create({
  flex: {
    flex: 1,
  },
  footerRow: {
    flexDirection: "row",
    gap: theme.spacing.sm,
  },
  footerSecondary: {
    flexBasis: 120,
  },
  heroRow: {
    flexDirection: "row",
    alignItems: "center",
    justifyContent: "space-between",
    gap: theme.spacing.sm,
  },
  durations: {
    flexDirection: "row",
    flexWrap: "wrap",
    gap: theme.spacing.lg,
  },
  duration: {
    flexDirection: "row",
    alignItems: "center",
    gap: 4,
  },
  meta: {
    color: theme.colors.mutedText,
    fontSize: theme.font.size.sm,
  },
  metaSmall: {
    color: theme.colors.mutedText,
    fontSize: theme.font.size.xs,
  },
  playerRow: {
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
  playerName: {
    flex: 1,
    color: theme.colors.text,
    fontFamily: theme.font.family.semibold,
    fontSize: theme.font.size.md,
  },
  total: {
    color: theme.colors.text,
    fontFamily: theme.font.family.bold,
    fontSize: theme.font.size.xl,
    minWidth: 40,
    textAlign: "right",
  },
  roundHeader: {
    flexDirection: "row",
    alignItems: "center",
    gap: theme.spacing.md,
    paddingHorizontal: theme.spacing.lg,
    paddingVertical: theme.spacing.md,
    minHeight: 60,
  },
  roundNumber: {
    width: 32,
    height: 32,
    borderRadius: 16,
    backgroundColor: theme.colors.primarySoft,
    alignItems: "center",
    justifyContent: "center",
  },
  roundNumberText: {
    color: theme.colors.primary,
    fontFamily: theme.font.family.bold,
    fontSize: theme.font.size.sm,
  },
  roundTitle: {
    color: theme.colors.text,
    fontFamily: theme.font.family.semibold,
    fontSize: theme.font.size.md,
  },
  roundBody: {
    borderTopWidth: StyleSheet.hairlineWidth,
    borderTopColor: theme.colors.border,
    paddingHorizontal: theme.spacing.lg,
    paddingVertical: theme.spacing.md,
    gap: theme.spacing.sm,
  },
  scoreRow: {
    flexDirection: "row",
    justifyContent: "space-between",
    gap: theme.spacing.md,
  },
  scoreName: {
    flex: 1,
    color: theme.colors.text,
    fontSize: theme.font.size.md,
  },
  scoreValue: {
    color: theme.colors.text,
    fontFamily: theme.font.family.semibold,
    fontSize: theme.font.size.md,
  },
  roundActions: {
    flexDirection: "row",
    flexWrap: "wrap",
    gap: theme.spacing.sm,
    marginTop: theme.spacing.xs,
  },
  editor: {
    gap: theme.spacing.md,
  },
  editorTitle: {
    color: theme.colors.primary,
    fontFamily: theme.font.family.semibold,
    fontSize: theme.font.size.sm,
  },
  inputRow: {
    flexDirection: "row",
    alignItems: "center",
    gap: theme.spacing.sm,
  },
  inputName: {
    flex: 1,
    color: theme.colors.text,
    fontFamily: theme.font.family.medium,
    fontSize: theme.font.size.md,
  },
  signButton: {
    width: 44,
    height: 44,
    borderRadius: theme.radius.md,
    borderWidth: 1,
    borderColor: theme.colors.border,
    backgroundColor: theme.colors.backgroundSoft,
    alignItems: "center",
    justifyContent: "center",
  },
  signText: {
    color: theme.colors.text,
    fontFamily: theme.font.family.bold,
    fontSize: theme.font.size.lg,
  },
  scoreInput: {
    width: 96,
    height: 44,
    borderRadius: theme.radius.md,
    borderWidth: 1,
    borderColor: theme.colors.borderStrong,
    backgroundColor: theme.colors.card,
    color: theme.colors.text,
    fontFamily: theme.font.family.semibold,
    fontSize: theme.font.size.lg,
    textAlign: "center",
  },
  segment: {
    flexDirection: "row",
    borderRadius: theme.radius.md,
    borderWidth: 1,
    borderColor: theme.colors.border,
    overflow: "hidden",
  },
  segmentItem: {
    paddingHorizontal: theme.spacing.md,
    minHeight: 40,
    justifyContent: "center",
    backgroundColor: theme.colors.card,
  },
  segmentWin: {
    backgroundColor: theme.colors.successSoft,
  },
  segmentLoss: {
    backgroundColor: theme.colors.dangerSoft,
  },
  segmentText: {
    color: theme.colors.mutedText,
    fontFamily: theme.font.family.semibold,
    fontSize: theme.font.size.sm,
  },
  segmentTextWin: {
    color: theme.colors.success,
  },
  segmentTextLoss: {
    color: theme.colors.danger,
  },
  commentHeader: {
    flexDirection: "row",
    alignItems: "center",
    gap: theme.spacing.sm,
  },
  commentAuthor: {
    color: theme.colors.text,
    fontFamily: theme.font.family.semibold,
    fontSize: theme.font.size.sm,
  },
  commentContent: {
    color: theme.colors.text,
    fontSize: theme.font.size.md,
    lineHeight: 22,
  },
  publish: {
    alignSelf: "flex-end",
  },
  restricted: {
    color: theme.colors.mutedText,
    fontSize: theme.font.size.sm,
    fontStyle: "italic",
  },
});
