import { useCallback, useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Badge, BottomSheet, Button, Card, Chip, EmptyState, Icon, IconButton, InlineAlert, ListRow, Pressable, Screen, ScreenHeader, Section, StatGrid, Text } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useConfirm } from "../../hooks/useConfirm";
import { useBackHandler } from "../../navigation/Navigator";
import { useNetwork } from "../../context/NetworkContext";
import { ApiError, refereeCloseSession, refereePauseSession } from "../../services/api";
import { deleteRefereeToken } from "../../services/db";
import { onOfflineEvent, rememberRefereeToken, tokenScope } from "../../services/offline";
import * as offline from "../../services/refereeOffline";
import type { LocalRefereeDashboard } from "../../services/refereeOffline";
import type { AppTheme } from "../../styles";
import type { RefereeGame, RefereeSession } from "../../types/api";
import { RefereeGameView } from "./RefereeGameView";
import { RefereeNewGameView } from "./RefereeNewGameView";
import { RefereeVerifyCardView } from "./RefereeVerifyCardView";
import { PAUSE_DURATIONS, ROUND_STATUS, errorMessage, formatClock, formatDuration, formatScore, formatTime, parseServerDate, useNow, usePolling, winConditionLabel } from "./utils";

type Props = {
  refereeToken: string;
  session: RefereeSession;
  onClose: () => void;
};

type SubView = { name: "main" } | { name: "game"; gameId: number } | { name: "new-game" } | { name: "verify-card" };

const POLL_MS = 20_000;

/** Tableau de bord d'arbitrage : parties de la session, pause, fermeture. */
export function RefereeDashboardScreen({ refereeToken, session: initialSession, onClose }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const { confirm, dialog } = useConfirm();

  const [view, setView] = useState<SubView>({ name: "main" });
  const { isOnline, queueLength } = useNetwork();
  const [data, setData] = useState<LocalRefereeDashboard | null>(null);
  const [isLocal, setIsLocal] = useState(false);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [pauseUntil, setPauseUntil] = useState<Date | null>(() => futureDate(initialSession.pause_until));
  const [competitionPaused, setCompetitionPaused] = useState(false);
  const [actionsOpen, setActionsOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [actionError, setActionError] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      const { data: res, local } = await offline.loadDashboard(refereeToken);
      setData(res);
      setIsLocal(local);
      setError(null);
      setCompetitionPaused(false);
      setPauseUntil(futureDate(res.session.pause_until));
    } catch (err) {
      if (err instanceof ApiError && err.data?.paused === true) {
        setPauseUntil(futureDate(String(err.data.pause_until ?? "")) ?? new Date(Date.now() + Number(err.data.remaining_seconds ?? 60) * 1000));
        setError(null);
      } else if (err instanceof ApiError && err.data?.competition_paused === true) {
        setCompetitionPaused(true);
        setError(null);
      } else {
        setError(errorMessage(err, "Impossible de charger le tableau de bord."));
      }
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [refereeToken]);

  useEffect(() => {
    void load();
  }, [load]);

  // Jeton gardé sur le téléphone : les actions faites hors ligne pourront partir plus tard.
  useEffect(() => {
    void rememberRefereeToken(refereeToken, initialSession);
  }, [refereeToken, initialSession]);

  useEffect(() => {
    const scope = tokenScope(refereeToken);
    return onOfflineEvent((event) => {
      if (event.type === "sync-applied" && event.scope === scope) void load();
    });
  }, [refereeToken, load]);

  const paused = pauseUntil !== null;
  const now = useNow(1000, paused);
  const remaining = pauseUntil ? Math.max(0, Math.ceil((pauseUntil.getTime() - now) / 1000)) : 0;

  // Fin de la pause : on rouvre la session automatiquement.
  useEffect(() => {
    if (paused && remaining === 0) {
      setPauseUntil(null);
      void load();
    }
  }, [paused, remaining, load]);

  usePolling(() => void load(), POLL_MS, view.name === "main" && !paused);

  // Retour Android sur la vue principale : ferme la feuille d'actions, sinon quitte l'arbitrage.
  useBackHandler(() => (actionsOpen ? setActionsOpen(false) : onClose()), view.name === "main");

  const backToMain = () => {
    setView({ name: "main" });
    void load();
  };

  const session = data?.session ?? initialSession;
  const games = data?.games ?? [];
  const live = games.filter((g) => g.status !== "completed");
  const done = games.filter((g) => g.status === "completed");
  const roundCount = games.reduce((sum, g) => sum + g.round_count, 0);

  if (view.name === "game") {
    return (
      <RefereeGameView
        refereeToken={refereeToken}
        gameId={view.gameId}
        onBack={backToMain}
        onIdResolved={(gameId) => setView({ name: "game", gameId })}
      />
    );
  }
  if (view.name === "new-game") {
    return (
      <RefereeNewGameView
        refereeToken={refereeToken}
        dashboard={data}
        onBack={backToMain}
        onCreated={(gameId) => setView({ name: "game", gameId })}
      />
    );
  }
  if (view.name === "verify-card") {
    return <RefereeVerifyCardView refereeToken={refereeToken} players={data?.players ?? []} onBack={backToMain} />;
  }

  const pause = async (minutes: number) => {
    if (!isOnline) {
      setActionError("La pause de session nécessite le réseau.");
      return;
    }
    setBusy(true);
    setActionError(null);
    try {
      const res = await refereePauseSession(refereeToken, minutes);
      setPauseUntil(futureDate(res.pause_until) ?? new Date(Date.now() + minutes * 60_000));
      setActionsOpen(false);
    } catch (err) {
      setActionError(errorMessage(err, "Impossible de mettre la session en pause."));
    } finally {
      setBusy(false);
    }
  };

  const closeSession = () => {
    if (!isOnline) {
      setActionError("La fermeture de session nécessite le réseau.");
      return;
    }
    if (queueLength > 0) {
      setActionError("Des actions attendent encore d'être envoyées : synchronisez avant de fermer la session.");
      return;
    }
    confirm(
      "Fermer la session ?",
      "La session sera définitivement fermée : plus aucune partie ni manche ne pourra y être saisie.",
      async () => {
        setBusy(true);
        setActionError(null);
        try {
          await refereeCloseSession(refereeToken);
          const scope = tokenScope(refereeToken);
          if (scope) void deleteRefereeToken(scope);
          setActionsOpen(false);
          onClose();
        } catch (err) {
          setActionError(errorMessage(err, "Impossible de fermer la session."));
        } finally {
          setBusy(false);
        }
      },
      { confirmText: "Fermer", destructive: true }
    );
  };

  const blocked = paused || competitionPaused;

  return (
    <Screen
      loading={loading && !data}
      refreshing={refreshing}
      onRefresh={() => {
        setRefreshing(true);
        void load();
      }}
      header={
        <ScreenHeader
          eyebrow={`Session n°${session.session_number} · ${session.referee_name}`}
          title={session.competition_name}
          onBack={onClose}
          backLabel="Quitter l'arbitrage"
          actions={<IconButton icon="ellipsis-horizontal" label="Actions de la session" onPress={() => setActionsOpen(true)} />}
        />
      }
      footer={
        !blocked && data ? (
          <View style={styles.footerRow}>
            <Button label="Carte" icon="card-outline" variant="secondary" disabled={!isOnline} onPress={() => setView({ name: "verify-card" })} style={styles.flex} />
            <Button label="Nouvelle partie" icon="add-circle" onPress={() => setView({ name: "new-game" })} style={styles.flex2} />
          </View>
        ) : undefined
      }
    >
      {paused ? (
        <View style={styles.pause} accessibilityLiveRegion="polite">
          <Icon name="cafe" size={32} color={theme.colors.warning} />
          <Text style={styles.pauseTitle}>Session en pause</Text>
          <Text style={styles.pauseClock}>{formatClock(remaining)}</Text>
          <Text style={styles.pauseHint}>Reprise automatique à {pauseUntil ? formatTime(pauseUntil.toISOString()) : "–"}.</Text>
        </View>
      ) : null}
      {competitionPaused ? (
        <InlineAlert tone="warning" message="La compétition est en pause par l'organisation. La saisie reprendra dès sa réouverture." actionLabel="Vérifier" onAction={() => void load()} />
      ) : null}
      {error ? <InlineAlert message={error} actionLabel="Réessayer" onAction={() => void load()} /> : null}
      {!isOnline ? (
        <InlineAlert tone="info" message="Hors connexion : parties, manches et scores restent saisissables et partiront au retour du réseau. Pause, fermeture de session et vérification de carte attendent le réseau." />
      ) : isLocal ? (
        <InlineAlert tone="info" message="Actions en attente d'envoi : le tableau affiche l'état du téléphone." />
      ) : null}

      {data ? (
        <>
          <StatGrid
            items={[
              { label: "En cours", value: live.length, icon: "play-circle-outline", accent: live.length > 0 },
              { label: "Terminées", value: done.length, icon: "flag-outline" },
              { label: "Manches", value: roundCount, icon: "layers-outline" },
            ]}
          />

          <Section title="En cours">
            {live.length === 0 ? (
              <Card>
                <EmptyState
                  icon="dice-outline"
                  title="Aucune partie en cours"
                  message={blocked ? "La saisie est suspendue pendant la pause." : "Créez une partie pour commencer l'arbitrage."}
                  actionLabel={blocked ? undefined : "Nouvelle partie"}
                  onAction={blocked ? undefined : () => setView({ name: "new-game" })}
                />
              </Card>
            ) : (
              live.map((g) => <LiveGameCard key={g.id} game={g} disabled={blocked} onPress={() => setView({ name: "game", gameId: g.id })} />)
            )}
          </Section>

          {done.length > 0 ? (
            <Section title={`Terminées · ${done.length}`}>
              <Card flush>
                {done.map((g, index) => (
                  <ListRow
                    key={g.id}
                    icon="flag"
                    iconTone="success"
                    title={`${g.game_type_name} · ${g.id > 0 ? `n°${g.id}` : "locale"}`}
                    trailing={g._pending || g.id < 0 ? <Badge label="En attente" tone="warning" /> : undefined}
                    subtitle={[g.leader ? `Vainqueur : ${g.leader.name}` : null, `${g.round_count} manche${g.round_count > 1 ? "s" : ""}`, g.ended_at ? formatTime(g.ended_at) : null]
                      .filter(Boolean)
                      .join(" · ")}
                    onPress={() => setView({ name: "game", gameId: g.id })}
                    last={index === done.length - 1}
                  />
                ))}
              </Card>
            </Section>
          ) : null}
        </>
      ) : null}

      <BottomSheet visible={actionsOpen} title="Session" onClose={() => setActionsOpen(false)}>
        {actionError ? <InlineAlert message={actionError} /> : null}
        {!isOnline ? <InlineAlert tone="warning" message="Réseau requis pour mettre en pause ou fermer la session." /> : null}
        <Text style={styles.sheetLabel}>Pause</Text>
        {paused ? (
          <Text style={styles.sheetHint}>Pause en cours : reprise dans {formatDuration(remaining)}.</Text>
        ) : (
          <>
            <Text style={styles.sheetHint}>Suspend la saisie pour toute la session. Elle reprend automatiquement.</Text>
            <View style={styles.chips}>
              {PAUSE_DURATIONS.map((m) => (
                <Chip key={m} label={`${m} min`} icon="cafe-outline" onPress={busy || !isOnline ? undefined : () => void pause(m)} />
              ))}
            </View>
          </>
        )}
        <Text style={styles.sheetLabel}>Fin de session</Text>
        <Button label="Fermer la session" icon="lock-closed-outline" variant="dangerGhost" block disabled={busy || !isOnline} onPress={closeSession} />
      </BottomSheet>
      {dialog}
    </Screen>
  );
}

function LiveGameCard({ game, disabled, onPress }: { game: RefereeGame & { _pending?: boolean }; disabled: boolean; onPress: () => void }) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const round = game.active_round ?? null;

  return (
    <Pressable onPress={onPress} disabled={disabled} style={[styles.live, disabled && styles.dim]} accessibilityRole="button">
      <View style={styles.liveHead}>
        <Text style={styles.liveTitle} numberOfLines={1}>
          {game.game_type_name}
        </Text>
        {game._pending || game.id < 0 ? <Badge label="En attente" tone="warning" /> : null}
        <Text style={styles.liveId}>{game.id > 0 ? `n°${game.id}` : "locale"}</Text>
        <Icon name="chevron-forward" size={18} color={theme.colors.mutedText} />
      </View>
      <View style={styles.liveMeta}>
        {round ? (
          <Badge label={`Manche ${round.round_number} · ${ROUND_STATUS[round.status].label.toLowerCase()}`} tone={ROUND_STATUS[round.status].tone} dot={round.status === "in_progress"} />
        ) : (
          <Badge label={game.round_count === 0 ? "À démarrer" : "Entre deux manches"} tone="neutral" />
        )}
        <Text style={styles.liveText}>
          {game.player_count} joueurs · {winConditionLabel(game.win_condition)}
        </Text>
      </View>
      {game.leader && game.round_count > 0 ? (
        <View style={styles.leader}>
          <Icon name="ribbon-outline" size={16} color={theme.colors.gold} />
          <Text style={styles.liveText} numberOfLines={1}>
            En tête : <Text style={styles.leaderName}>{game.leader.name}</Text>
            {game.leader.total_score !== null && game.win_condition !== "win_loss" && game.win_condition !== "ranking" ? ` · ${formatScore(game.leader.total_score)} pts` : ""}
          </Text>
        </View>
      ) : null}
    </Pressable>
  );
}

function futureDate(value?: string | null): Date | null {
  const date = parseServerDate(value);
  return date && date.getTime() > Date.now() ? date : null;
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    flex: { flex: 1 },
    flex2: { flex: 2 },
    footerRow: {
      flexDirection: "row",
      gap: theme.spacing.sm,
    },
    dim: { opacity: 0.5 },
    pause: {
      alignItems: "center",
      gap: theme.spacing.xs,
      paddingVertical: theme.spacing.xl,
      borderRadius: theme.radius.lg,
      backgroundColor: theme.colors.warningSoft,
    },
    pauseTitle: {
      color: theme.colors.warning,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    pauseClock: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.xxxl,
      fontVariant: ["tabular-nums"],
    },
    pauseHint: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
    live: {
      gap: theme.spacing.sm,
      padding: theme.spacing.lg,
      borderRadius: theme.radius.lg,
      borderWidth: StyleSheet.hairlineWidth,
      borderColor: theme.colors.border,
      backgroundColor: theme.colors.card,
    },
    liveHead: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
    },
    liveTitle: {
      flex: 1,
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.lg,
    },
    liveId: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    liveMeta: {
      flexDirection: "row",
      alignItems: "center",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    liveText: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
    leader: {
      flexDirection: "row",
      alignItems: "center",
      gap: 6,
    },
    leaderName: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
    },
    sheetLabel: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    sheetHint: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
    chips: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
  });
