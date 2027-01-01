import { useCallback, useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Badge, Button, Card, EmptyState, InlineAlert, Screen, ScreenHeader, Section, Text } from "../components/ui";
import { useNetwork } from "../context/NetworkContext";
import { useAppTheme } from "../context/ThemeContext";
import { useConfirm } from "../hooks/useConfirm";
import { useNavigation } from "../navigation/Navigator";
import { listRefereeTokens, listSyncEntries, type SyncEntry } from "../services/db";
import { onOfflineEvent } from "../services/offline";
import { countDependents, deleteSyncEntry, retryAllFailed, retrySyncEntry } from "../services/sync";
import type { AppTheme } from "../styles";

export function formatStamp(ms: number): string {
  const d = new Date(ms);
  const day = d.toLocaleDateString("fr-FR", { day: "2-digit", month: "2-digit" });
  const time = d.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" });
  return `${day} à ${time}`;
}

/** Page Synchronisation : actions en attente, échecs, envoi manuel. */
export function SyncScreen() {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const { confirm, dialog } = useConfirm();
  const { isOnline, isSyncing, lastSyncError, lastSyncAt, authRequired, staleSince, scopes, sessionExpiresAt, syncNow } = useNetwork();

  const [entries, setEntries] = useState<SyncEntry[]>([]);
  const [scopeLabels, setScopeLabels] = useState<Record<string, string>>({});
  const [loaded, setLoaded] = useState(false);

  const load = useCallback(async () => {
    const [list, referees] = await Promise.all([listSyncEntries(scopes), listRefereeTokens()]);
    setEntries(list);
    const labels: Record<string, string> = {};
    for (const r of referees) {
      const s = r.session as { session_number?: number; competition_name?: string } | null;
      labels[r.scope] = `Arbitrage · ${s?.competition_name ?? "compétition"}${s?.session_number ? ` · session n°${s.session_number}` : ""}`;
    }
    setScopeLabels(labels);
    setLoaded(true);
  }, [scopes]);

  useEffect(() => {
    void load();
    return onOfflineEvent((e) => {
      if (e.type === "queue-changed" || e.type === "sync-applied") void load();
    });
  }, [load]);

  const pending = entries.filter((e) => e.status === "pending");
  const failed = entries.filter((e) => e.status === "failed");
  const showScope = new Set(entries.map((e) => e.scope)).size > 1 || entries.some((e) => e.scope.startsWith("referee:"));

  const remove = (entry: SyncEntry) => {
    const deps = countDependents(entry, entries);
    confirm(
      "Supprimer l'action ?",
      deps > 0
        ? `« ${entry.label} » ne sera jamais envoyée, ni ${deps > 1 ? `les ${deps} actions qui en dépendent` : "l'action qui en dépend"}.`
        : `« ${entry.label} » ne sera jamais envoyée au serveur.`,
      () => void deleteSyncEntry(entry),
      { confirmText: "Supprimer", destructive: true }
    );
  };

  const expiresSoon = sessionExpiresAt !== null && sessionExpiresAt - Date.now() < 48 * 3600_000;

  return (
    <Screen
      header={<ScreenHeader title="Synchronisation" onBack={nav.pop} />}
      loading={!loaded}
      footer={
        <Button
          label={isSyncing ? "Synchronisation…" : "Synchroniser maintenant"}
          icon="sync"
          loading={isSyncing}
          disabled={!isOnline || isSyncing || pending.length === 0}
          onPress={() => void syncNow()}
        />
      }
    >
      <Card>
        <View style={styles.statusRow}>
          <Badge label={isOnline ? "En ligne" : "Hors connexion"} tone={isOnline ? "success" : "warning"} dot />
          <Text style={styles.muted}>{lastSyncAt ? `Dernier envoi : ${formatStamp(lastSyncAt)}` : "Aucun envoi pendant cette session"}</Text>
        </View>
        <Text style={styles.summary}>
          {pending.length === 0 && failed.length === 0
            ? "Tout est synchronisé."
            : [pending.length > 0 ? `${pending.length} en attente` : null, failed.length > 0 ? `${failed.length} en échec` : null].filter(Boolean).join(" · ")}
        </Text>
        {staleSince ? <Text style={styles.muted}>Données affichées du {formatStamp(staleSince)}.</Text> : null}
      </Card>

      {authRequired ? <InlineAlert tone="warning" message="Session refusée par le serveur : reconnectez-vous pour envoyer les actions en attente. Elles sont conservées." /> : null}
      {lastSyncError && !authRequired && isOnline ? <InlineAlert tone="warning" message={`Envoi interrompu : ${lastSyncError}`} /> : null}
      {expiresSoon && !isOnline ? (
        <InlineAlert
          tone="warning"
          message={`Votre session expire le ${formatStamp(sessionExpiresAt)}. Reconnectez-vous au réseau avant pour la prolonger et envoyer vos actions.`}
        />
      ) : null}

      {failed.length > 0 ? (
        <Section title={`Échecs · ${failed.length}`} hint="Refusées par le serveur : corrigez puis réessayez, ou supprimez-les.">
          {failed.map((e) => (
            <Card key={e.id}>
              <EntryHead entry={e} scopeLabel={showScope ? (scopeLabels[e.scope] ?? "Compte") : null} />
              {e.lastError ? <Text style={styles.error}>{e.lastError}</Text> : null}
              <View style={styles.actions}>
                <Button label="Réessayer" icon="refresh" size="sm" variant="secondary" onPress={() => void retrySyncEntry(e)} />
                <Button label="Supprimer" icon="trash-outline" size="sm" variant="dangerGhost" onPress={() => remove(e)} />
              </View>
            </Card>
          ))}
          {failed.length > 1 ? <Button label="Tout réessayer" icon="refresh" variant="ghost" onPress={() => void retryAllFailed(scopes)} /> : null}
        </Section>
      ) : null}

      <Section title={`En attente · ${pending.length}`} hint="Envoyées dans l'ordre, automatiquement au retour du réseau.">
        {pending.length === 0 ? (
          <Card>
            <EmptyState icon="cloud-done-outline" title="Rien à envoyer" message="Les actions faites hors connexion apparaîtront ici." />
          </Card>
        ) : (
          pending.map((e) => (
            <Card key={e.id}>
              <EntryHead entry={e} scopeLabel={showScope ? (scopeLabels[e.scope] ?? "Compte") : null} />
              {e.lastError ? <Text style={styles.muted}>Dernier essai : {e.lastError}</Text> : null}
            </Card>
          ))
        )}
      </Section>
      {dialog}
    </Screen>
  );
}

function EntryHead({ entry, scopeLabel }: { entry: SyncEntry; scopeLabel: string | null }) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  return (
    <View style={styles.head}>
      <View style={styles.flex}>
        <Text style={styles.title}>{entry.label}</Text>
        <Text style={styles.muted}>
          {[scopeLabel, formatStamp(entry.createdAt), entry.attempts > 0 ? `${entry.attempts} essai${entry.attempts > 1 ? "s" : ""}` : null].filter(Boolean).join(" · ")}
        </Text>
      </View>
      <Badge label={entry.status === "failed" ? (entry.errorStatus === 424 ? "Bloquée" : "Conflit") : "En attente"} tone={entry.status === "failed" ? "danger" : "warning"} />
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    flex: { flex: 1 },
    statusRow: {
      flexDirection: "row",
      alignItems: "center",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    summary: {
      marginTop: theme.spacing.sm,
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.lg,
    },
    head: {
      flexDirection: "row",
      alignItems: "flex-start",
      gap: theme.spacing.sm,
    },
    title: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    muted: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
    error: {
      marginTop: theme.spacing.xs,
      color: theme.colors.danger,
      fontSize: theme.font.size.sm,
    },
    actions: {
      flexDirection: "row",
      gap: theme.spacing.sm,
      marginTop: theme.spacing.sm,
    },
  });
