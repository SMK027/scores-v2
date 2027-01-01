import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Avatar, Badge, BottomSheet, Button, Card, Chip, EmptyState, Icon, IconButton, InlineAlert, Pressable, Screen, ScreenHeader, Section, Text } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useBackHandler } from "../../navigation/Navigator";
import { onOfflineEvent, refName, tokenScope } from "../../services/offline";
import * as offline from "../../services/refereeOffline";
import type { LocalRefereeGame } from "../../services/refereeOffline";
import type { AppTheme } from "../../styles";
import type { RefereeRound } from "../../types/api";
import { ScoreEntry, initialDraft, missingPlayers, parseScore } from "./ScoreEntry";
import type { ScoreDraft } from "./ScoreEntry";
import { ROUND_STATUS, errorMessage, formatClock, formatScore, useNow, winConditionLabel } from "./utils";

type Props = {
  refereeToken: string;
  gameId: number;
  onBack: () => void;
  /** Partie créée hors ligne puis synchronisée : son vrai numéro. */
  onIdResolved?: (gameId: number) => void;
};

// Victoire / défaite : le serveur compte une victoire comme 1 point (wins/won peuvent être nuls).
const winsOf = (p: { wins: number | null; total_score: number | null }) => p.wins ?? p.total_score ?? 0;

const DELETE_REASONS = ["Erreur de saisie", "Manche annulée", "Manche en double"] as const;

/** Action d'arbitrage : renvoie l'état local si elle a été mise en file, null si le serveur l'a reçue. */
type Action = () => Promise<LocalRefereeGame | null>;
type Pending = { label: string; run: Action };

const QUEUED_NOTICE = "enregistrée sur le téléphone, envoi automatique au retour du réseau.";

/** Arbitrage d'une partie : classement en direct, manche en cours toujours ouverte à la saisie. */
export function RefereeGameView({ refereeToken, gameId: initialGameId, onBack, onIdResolved }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  const [gameId, setGameId] = useState(initialGameId);
  const [game, setGame] = useState<LocalRefereeGame | null>(null);
  const [isLocal, setIsLocal] = useState(false);
  const isLocalRef = useRef(false);
  isLocalRef.current = isLocal;
  const [loadedAt, setLoadedAt] = useState(() => Date.now());
  const [loadError, setLoadError] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const lastAction = useRef<Pending | null>(null);

  // Brouillons par manche : conservés si l'enregistrement échoue (réseau), effacés après succès.
  const [drafts, setDrafts] = useState<Record<number, ScoreDraft>>({});
  const [correcting, setCorrecting] = useState<RefereeRound | null>(null);
  const [confirmMissing, setConfirmMissing] = useState<{ names: string[]; next: boolean } | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [finishing, setFinishing] = useState(false);

  const onIdResolvedRef = useRef(onIdResolved);
  onIdResolvedRef.current = onIdResolved;

  const load = useCallback(async () => {
    try {
      const res = await offline.loadGame(refereeToken, gameId);
      if (res.gameId !== gameId) {
        setGameId(res.gameId);
        onIdResolvedRef.current?.(res.gameId);
      }
      setGame(res.game);
      setIsLocal(res.local || res.game._provisional === true);
      setLoadedAt(Date.now());
      setLoadError(null);
    } catch (err) {
      setLoadError(errorMessage(err, "Impossible de charger la partie."));
    }
  }, [refereeToken, gameId]);

  useEffect(() => {
    void load();
  }, [load]);

  // Synchronisation : brouillons des manches locales reportés sur leur vrai numéro, puis rechargement.
  useEffect(() => {
    const scope = tokenScope(refereeToken);
    return onOfflineEvent((event) => {
      // Action en attente supprimée depuis la page Synchronisation : l'état local n'est plus à jour.
      if (event.type === "queue-changed" && isLocalRef.current) {
        void offline.hasPendingActions(refereeToken).then((pending) => !pending && void load());
        return;
      }
      if (event.type !== "sync-applied" || event.scope !== scope) return;
      setDrafts((prev) => {
        const next: Record<number, ScoreDraft> = {};
        for (const [id, draft] of Object.entries(prev)) {
          const num = Number(id);
          next[num < 0 ? (event.refs[refName(num)] ?? num) : num] = draft;
        }
        return next;
      });
      setNotice((prev) => (prev?.includes("téléphone") ? "Actions envoyées : le classement est confirmé par le serveur." : prev));
      void load();
    });
  }, [refereeToken, load]);

  // Retour Android : ferme d'abord les feuilles ouvertes, puis revient au tableau de bord.
  useBackHandler(() => {
    if (deleting) setDeleting(false);
    else if (correcting) setCorrecting(null);
    else if (confirmMissing) setConfirmMissing(null);
    else if (finishing) setFinishing(false);
    else onBack();
  }, true);

  /** Renvoie « sent », « queued » (hors ligne, appliquée localement) ou null en cas d'échec. */
  const run = async (key: string, label: string, action: Action): Promise<"sent" | "queued" | null> => {
    const pending = { label, run: action };
    lastAction.current = pending;
    setBusy(key);
    setError(null);
    setNotice(null);
    try {
      const local = await action();
      lastAction.current = null;
      if (local) {
        setGame(local);
        setIsLocal(true);
        setLoadedAt(Date.now());
        return "queued";
      }
      await load();
      return "sent";
    } catch (err) {
      setError(`${label} : ${errorMessage(err, "action impossible.")}`);
      return null;
    } finally {
      setBusy(null);
    }
  };

  // Ordre stable (celui de l'inscription à la partie) : les lignes de saisie ne bougent pas quand le classement change.
  const players = useMemo(() => [...(game?.players ?? [])].sort((a, b) => a.player_id - b.player_id), [game?.players]);
  const rounds = game?.rounds ?? [];
  const winCondition = game?.win_condition ?? "highest_score";
  const completed = game?.status === "completed";
  const openRound = [...rounds].reverse().find((r) => r.status !== "completed") ?? null;
  const history = rounds.filter((r) => r.status === "completed").reverse();
  const nextNumber = (rounds[rounds.length - 1]?.round_number ?? 0) + 1;

  const now = useNow(1000, openRound?.status === "in_progress");
  const roundSeconds = openRound ? (openRound.play_seconds ?? 0) + (openRound.status === "in_progress" ? Math.max(0, (now - loadedAt) / 1000) : 0) : 0;

  const draftFor = (round: RefereeRound): ScoreDraft => drafts[round.id] ?? initialDraft(players, winCondition, round.scores);
  const setDraft = (roundId: number, draft: ScoreDraft) => setDrafts((prev) => ({ ...prev, [roundId]: draft }));
  const clearDraft = (roundId: number) =>
    setDrafts((prev) => {
      const next = { ...prev };
      delete next[roundId];
      return next;
    });

  const toPayload = (draft: ScoreDraft): Record<number, number | null> => {
    const scores: Record<number, number | null> = {};
    for (const p of players) scores[p.player_id] = parseScore(draft[p.player_id]);
    return scores;
  };

  const saveOpenRound = async (next: boolean, force = false) => {
    if (!openRound) return;
    const draft = draftFor(openRound);
    const missing = winCondition === "win_loss" ? [] : missingPlayers(players, draft);
    if (missing.length === players.length) {
      setError("Saisissez au moins un score avant d'enregistrer.");
      return;
    }
    if (missing.length > 0 && !force) {
      setConfirmMissing({ names: missing.map((p) => p.name), next });
      return;
    }
    setConfirmMissing(null);
    let opened: RefereeRound | null = null;
    const current = game;
    if (!current) return;
    const ok = await run(next ? "save-next" : "save", `Manche ${openRound.round_number}`, async () => {
      const { result, game: local } = await offline.saveScores(refereeToken, current, openRound, toPayload(draft), next);
      if (!result.queued) opened = result.data.next_round ?? null;
      return local;
    });
    if (ok) {
      clearDraft(openRound.id);
      if (ok === "queued") {
        setNotice(`Manche ${openRound.round_number} ${QUEUED_NOTICE}`);
      } else {
        // Message d'après la réponse : un serveur sans « next_round » n'ouvre pas de manche.
        const nextRound = opened as RefereeRound | null;
        setNotice(nextRound ? `Manche ${openRound.round_number} enregistrée, manche ${nextRound.round_number} ouverte.` : `Manche ${openRound.round_number} enregistrée.`);
      }
    }
  };

  const saveCorrection = async () => {
    if (!correcting || !game) return;
    const current = game;
    const ok = await run("correct", `Correction de la manche ${correcting.round_number}`, async () =>
      (await offline.saveScores(refereeToken, current, correcting, toPayload(draftFor(correcting)), false)).game
    );
    if (ok) {
      clearDraft(correcting.id);
      setNotice(ok === "queued" ? `Correction de la manche ${correcting.round_number} ${QUEUED_NOTICE}` : `Manche ${correcting.round_number} corrigée.`);
      setCorrecting(null);
    }
  };

  const deleteRound = async (round: RefereeRound, reason: string) => {
    if (!game) return;
    const current = game;
    const ok = await run("delete", `Suppression de la manche ${round.round_number}`, async () =>
      (await offline.deleteRound(refereeToken, current, round, reason)).game
    );
    if (ok) {
      clearDraft(round.id);
      setDeleting(false);
      setCorrecting(null);
      setNotice(`Manche ${round.round_number} supprimée (${reason.toLowerCase()})${ok === "queued" ? " sur le téléphone, envoi au retour du réseau." : "."}`);
    }
  };

  const pendingRounds = new Set(game?._pendingRounds ?? []);
  const isPendingRound = (round: RefereeRound) => round.id < 0 || pendingRounds.has(round.id);
  const ranked = [...players].sort((a, b) => (a.rank ?? 99) - (b.rank ?? 99));
  const medal = [theme.colors.gold, theme.colors.silver, theme.colors.bronze];
  const scoreOf = (round: RefereeRound, playerId: number) => {
    const s = round.scores.find((x) => x.player_id === playerId);
    if (!s) return "–";
    if (winCondition === "win_loss") return (s.won ?? (s.score ?? 0) > 0) ? "V" : "D";
    return formatScore(s.score);
  };

  if (!game) {
    return (
      <Screen header={<ScreenHeader eyebrow="Arbitrage" title="Partie" onBack={onBack} />} loading={!loadError}>
        {loadError ? (
          <Card>
            <EmptyState icon="cloud-offline-outline" title="Partie indisponible" message={loadError} actionLabel="Réessayer" onAction={() => void load()} />
          </Card>
        ) : null}
      </Screen>
    );
  }

  const footer =
    !completed && openRound ? (
      <View style={styles.footerRow}>
        <Button label="Enregistrer" variant="secondary" onPress={() => void saveOpenRound(false)} loading={busy === "save"} disabled={busy !== null} style={styles.flex} />
        <Button
          label="Enregistrer + suivante"
          icon="play-forward"
          onPress={() => void saveOpenRound(true)}
          loading={busy === "save-next"}
          disabled={busy !== null}
          style={styles.flex2}
        />
      </View>
    ) : !completed ? (
      <View style={styles.footerRow}>
        <Button
          label={`Démarrer la manche ${nextNumber}`}
          icon="play"
          onPress={() => void run("create", "Nouvelle manche", async () => (await offline.createRound(refereeToken, game)).game)}
          loading={busy === "create"}
          disabled={busy !== null}
          style={styles.flex2}
        />
        {rounds.length > 0 ? <Button label="Finaliser" icon="flag" variant="secondary" onPress={() => setFinishing(true)} disabled={busy !== null} style={styles.flex} /> : null}
      </View>
    ) : undefined;

  return (
    <Screen
      keyboard
      header={
        <ScreenHeader
          eyebrow={`${game.id > 0 ? `Partie n°${game.id}` : "Partie locale"} · ${winConditionLabel(winCondition)}`}
          title={game.game_type_name ?? "Partie"}
          onBack={onBack}
          actions={<IconButton icon="refresh" label="Actualiser la partie" onPress={() => void load()} />}
        />
      }
      refreshing={false}
      onRefresh={() => void load()}
      footer={footer}
    >
      {error ? (
        <InlineAlert
          message={error}
          actionLabel={lastAction.current ? "Réessayer" : undefined}
          onAction={lastAction.current ? () => void run("retry", lastAction.current!.label, lastAction.current!.run) : undefined}
        />
      ) : null}
      {notice ? <InlineAlert tone="success" message={notice} /> : null}
      {loadError ? <InlineAlert tone="warning" message={`Données non actualisées : ${loadError}`} actionLabel="Actualiser" onAction={() => void load()} /> : null}
      {completed ? <InlineAlert tone="info" message="Partie finalisée : les résultats sont enregistrés." /> : null}

      {isLocal ? (
        <InlineAlert tone="info" message="Classement provisoire, calculé sur le téléphone : il sera confirmé par le serveur après l'envoi des actions en attente." />
      ) : null}
      <Section title={isLocal ? "Classement · provisoire" : "Classement"}>
        <Card flush>
          {ranked.map((p, index) => (
            <View key={p.player_id} style={[styles.rankRow, index < ranked.length - 1 && styles.separator]}>
              <Text style={[styles.rank, p.rank !== null && p.rank <= 3 && { color: medal[p.rank - 1] }]}>{p.rank ?? "–"}</Text>
              <Avatar label={p.name} size={32} />
              <Text style={styles.playerName} numberOfLines={1}>
                {p.name}
              </Text>
              {completed && p.rank === 1 ? <Icon name="trophy" size={18} color={theme.colors.gold} /> : null}
              <Text style={styles.total}>{winCondition === "win_loss" ? `${winsOf(p)} V` : formatScore(p.total_score ?? 0)}</Text>
            </View>
          ))}
        </Card>
      </Section>

      {!completed && openRound ? (
        <Section title={`Manche ${openRound.round_number}`}>
          <Card highlighted>
            <View style={styles.roundHead}>
              <Badge label={ROUND_STATUS[openRound.status].label} tone={ROUND_STATUS[openRound.status].tone} dot={openRound.status === "in_progress"} />
              {isPendingRound(openRound) ? <Badge label="En attente" tone="warning" /> : null}
              <View style={styles.clock}>
                <Icon name="time-outline" size={16} color={theme.colors.mutedText} />
                <Text style={styles.clockText}>{formatClock(roundSeconds)}</Text>
              </View>
              <Button
                label={openRound.status === "paused" ? "Reprendre" : "Pause"}
                icon={openRound.status === "paused" ? "play" : "pause"}
                variant="ghost"
                size="sm"
                loading={busy === "round-status"}
                disabled={busy !== null}
                onPress={() =>
                  void run("round-status", openRound.status === "paused" ? "Reprise" : "Pause", async () =>
                    (await offline.setRoundStatus(refereeToken, game, openRound, openRound.status === "paused" ? "in_progress" : "paused", roundSeconds)).game
                  )
                }
              />
            </View>
            <ScoreEntry
              players={players}
              winCondition={winCondition}
              values={draftFor(openRound)}
              onChange={(draft) => setDraft(openRound.id, draft)}
              onSubmit={() => void saveOpenRound(true)}
              showTotals
              disabled={busy !== null}
            />
            <Pressable onPress={() => setDeleting(true)} style={styles.discard} accessibilityRole="button">
              <Text style={styles.discardText}>Supprimer cette manche</Text>
            </Pressable>
          </Card>
        </Section>
      ) : null}

      {history.length > 0 ? (
        <Section
          title={`Manches jouées · ${history.length}`}
          hint={[!completed ? "Touchez une manche pour la corriger." : null, history.some(isPendingRound) ? "↑ : en attente d'envoi." : null].filter(Boolean).join(" ") || undefined}
        >
          <Card flush>
            <View style={[styles.gridRow, styles.separator]}>
              <Text style={[styles.gridRound, styles.gridHead]}>#</Text>
              {players.map((p) => (
                <Text key={p.player_id} style={[styles.gridCell, styles.gridHead]} numberOfLines={1}>
                  {p.name}
                </Text>
              ))}
            </View>
            {history.map((round, index) => (
              <Pressable
                key={round.id}
                onPress={completed ? undefined : () => setCorrecting(round)}
                disabled={completed}
                style={[styles.gridRow, index < history.length - 1 && styles.separator]}
                accessibilityRole="button"
                accessibilityLabel={`Manche ${round.round_number} : ${players.map((p) => `${p.name} ${scoreOf(round, p.player_id)}`).join(", ")}`}
              >
                <Text style={styles.gridRound}>
                  {round.round_number}
                  {isPendingRound(round) ? <Text style={styles.pendingMark}> ↑</Text> : null}
                </Text>
                {players.map((p) => (
                  <Text key={p.player_id} style={styles.gridCell}>
                    {scoreOf(round, p.player_id)}
                  </Text>
                ))}
              </Pressable>
            ))}
          </Card>
        </Section>
      ) : !openRound && !completed ? (
        <Card>
          <EmptyState icon="layers-outline" title="Aucune manche" message="Démarrez la première manche pour saisir les scores." />
        </Card>
      ) : null}

      {!completed && openRound && history.length > 0 ? (
        <Button label="Finaliser la partie" icon="flag" variant="ghost" onPress={() => setFinishing(true)} disabled={busy !== null} />
      ) : null}

      {/* Scores manquants */}
      <BottomSheet
        visible={confirmMissing !== null}
        title="Scores incomplets"
        onClose={() => setConfirmMissing(null)}
        footer={
          <View style={styles.footerRow}>
            <Button label="Compléter" variant="secondary" onPress={() => setConfirmMissing(null)} style={styles.flex} />
            <Button label="Enregistrer quand même" onPress={() => confirmMissing && void saveOpenRound(confirmMissing.next, true)} style={styles.flex2} />
          </View>
        }
      >
        <Text style={styles.body}>
          Sans score : {confirmMissing?.names.join(", ")}. {winCondition === "ranking" ? "Ces joueurs n'auront pas de place pour cette manche." : "Ces joueurs n'auront pas de points pour cette manche."}
        </Text>
      </BottomSheet>

      {/* Correction d'une manche jouée */}
      <BottomSheet
        visible={correcting !== null && !deleting}
        title={correcting ? `Corriger la manche ${correcting.round_number}` : ""}
        onClose={() => setCorrecting(null)}
        footer={
          <View style={styles.footerRow}>
            <Button label="Supprimer" icon="trash-outline" variant="dangerGhost" onPress={() => setDeleting(true)} style={styles.flex} />
            <Button label="Enregistrer" onPress={() => void saveCorrection()} loading={busy === "correct"} style={styles.flex2} />
          </View>
        }
      >
        {correcting ? (
          <ScoreEntry players={players} winCondition={winCondition} values={draftFor(correcting)} onChange={(draft) => setDraft(correcting.id, draft)} onSubmit={() => void saveCorrection()} />
        ) : null}
      </BottomSheet>

      {/* Suppression : motif obligatoire */}
      <BottomSheet visible={deleting} title="Motif de la suppression" onClose={() => setDeleting(false)}>
        <Text style={styles.body}>
          La manche {(correcting ?? openRound)?.round_number} et ses scores seront supprimés. Le motif est journalisé.
        </Text>
        <View style={styles.chips}>
          {DELETE_REASONS.map((reason) => (
            <Chip key={reason} label={reason} onPress={() => (correcting ?? openRound) && void deleteRound((correcting ?? openRound) as RefereeRound, reason)} />
          ))}
        </View>
      </BottomSheet>

      {/* Finalisation */}
      <BottomSheet
        visible={finishing}
        title="Finaliser la partie ?"
        onClose={() => setFinishing(false)}
        footer={
          <Button
            label="Finaliser définitivement"
            icon="flag"
            block
            loading={busy === "complete"}
            onPress={async () => {
              const done = await run("complete", "Finalisation", async () => {
                const { result, game: local } = await offline.completeGame(refereeToken, game);
                // Confirmé par le serveur : affiché finalisé même si le rechargement qui suit échoue.
                if (!result.queued) setGame((g) => (g ? { ...g, status: "completed" } : g));
                return local;
              });
              if (done) {
                setFinishing(false);
                setNotice(done === "queued" ? `Finalisation ${QUEUED_NOTICE}` : "Partie finalisée.");
              }
            }}
          />
        }
      >
        {openRound ? <InlineAlert tone="warning" message={`La manche ${openRound.round_number} est encore ouverte : ses scores non enregistrés seront perdus.`} /> : null}
        <Text style={styles.body}>Classement enregistré :</Text>
        {ranked.map((p) => (
          <Text key={p.player_id} style={styles.body}>
            {p.rank ?? "–"}. {p.name} · {winCondition === "win_loss" ? `${winsOf(p)} victoire(s)` : formatScore(p.total_score ?? 0)}
          </Text>
        ))}
        <Text style={styles.muted}>Les résultats ne pourront plus être modifiés depuis l'arbitrage.</Text>
      </BottomSheet>
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    flex: { flex: 1 },
    flex2: { flex: 2 },
    footerRow: {
      flexDirection: "row",
      gap: theme.spacing.sm,
    },
    body: {
      color: theme.colors.text,
      fontSize: theme.font.size.sm,
      lineHeight: 20,
    },
    muted: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    separator: {
      borderBottomWidth: StyleSheet.hairlineWidth,
      borderBottomColor: theme.colors.border,
    },
    rankRow: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.md,
      paddingHorizontal: theme.spacing.lg,
      paddingVertical: theme.spacing.sm,
      minHeight: 52,
    },
    rank: {
      width: 22,
      textAlign: "center",
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.md,
    },
    playerName: {
      flex: 1,
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    total: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.lg,
    },
    roundHead: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.md,
    },
    clock: {
      flexDirection: "row",
      alignItems: "center",
      gap: 4,
      marginRight: "auto",
    },
    clockText: {
      color: theme.colors.text,
      fontFamily: theme.font.family.mono,
      fontSize: theme.font.size.md,
    },
    discard: {
      alignSelf: "center",
      paddingVertical: theme.spacing.xs,
    },
    discardText: {
      color: theme.colors.danger,
      fontSize: theme.font.size.xs,
    },
    gridRow: {
      flexDirection: "row",
      alignItems: "center",
      paddingHorizontal: theme.spacing.md,
      minHeight: 44,
    },
    gridHead: {
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.xs,
    },
    pendingMark: {
      color: theme.colors.warning,
      fontFamily: theme.font.family.bold,
    },
    gridRound: {
      width: 36,
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.sm,
    },
    gridCell: {
      flex: 1,
      textAlign: "center",
      color: theme.colors.text,
      fontFamily: theme.font.family.medium,
      fontSize: theme.font.size.sm,
    },
    chips: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
  });
