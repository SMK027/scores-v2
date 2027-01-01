import { useCallback, useEffect, useMemo, useState } from "react";
import { ActivityIndicator, StyleSheet, View } from "react-native";
import { Badge, Button, Card, ChipGroup, EmptyState, IconButton, InlineAlert, Screen, ScreenHeader, Text, TextField } from "../components/ui";
import {
  ApiError,
  refereeGetAssigned,
  refereeLogin,
  refereeOpenAssigned,
} from "../services/api";
import { useAppTheme } from "../context/ThemeContext";
import type { AppTheme } from "../styles";
import type { RefereeAssignedSession, RefereeSession } from "../types/api";

type Props = {
  token: string | null;
  initialCompetitionId?: number;
  onLogin: (refereeToken: string, session: RefereeSession) => void;
  onBack: () => void;
};

function formatSessionStatus(s: RefereeAssignedSession): string {
  if (!s.is_active) return "Inactive";
  if (s.pause_until && new Date(s.pause_until) > new Date()) return "En pause";
  if (s.is_locked) return "Verrouillée";
  return "Active";
}

export function RefereeLoginScreen({
  token,
  initialCompetitionId,
  onLogin,
  onBack,
}: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  const [tab, setTab] = useState<"free" | "assigned">(
    token ? "assigned" : "free"
  );

  const [competitionId, setCompetitionId] = useState(
    initialCompetitionId ? String(initialCompetitionId) : ""
  );
  const [sessionNumber, setSessionNumber] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [loading, setLoading] = useState(false);
  const [loadingSessionId, setLoadingSessionId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  const [assignedSessions, setAssignedSessions] = useState<RefereeAssignedSession[]>([]);
  const [loadingAssigned, setLoadingAssigned] = useState(false);
  const [assignedError, setAssignedError] = useState<string | null>(null);

  const fetchAssigned = useCallback(async () => {
    if (!token) return;
    setLoadingAssigned(true);
    setAssignedError(null);
    try {
      const result = await refereeGetAssigned(token);
      setAssignedSessions(result.sessions ?? []);
    } catch (err) {
      setAssignedError(
        err instanceof ApiError ? err.message : "Impossible de charger les sessions."
      );
    } finally {
      setLoadingAssigned(false);
    }
  }, [token]);

  useEffect(() => {
    if (tab === "assigned" && token) {
      void fetchAssigned();
    }
  }, [tab, fetchAssigned, token]);

  const handleFreeLogin = async () => {
    setError(null);
    const cid = parseInt(competitionId.trim(), 10);
    const sn = parseInt(sessionNumber.trim(), 10);
    if (!cid || !sn || !password.trim()) {
      setError("Remplissez tous les champs.");
      return;
    }
    setLoading(true);
    try {
      const result = await refereeLogin(cid, sn, password.trim());
      onLogin(result.token, result.session);
    } catch (err) {
      setError(
        err instanceof ApiError ? err.message : "Connexion impossible pour le moment."
      );
    } finally {
      setLoading(false);
    }
  };

  const handleOpenAssigned = async (sessionId: number) => {
    if (!token) return;
    setError(null);
    setLoadingSessionId(sessionId);
    try {
      const result = await refereeOpenAssigned(token, sessionId);
      onLogin(result.token, result.session);
    } catch (err) {
      setError(
        err instanceof ApiError ? err.message : "Connexion impossible pour le moment."
      );
    } finally {
      setLoadingSessionId(null);
    }
  };

  const switchTab = (next: "free" | "assigned") => {
    setTab(next);
    setError(null);
  };

  return (
    <Screen keyboard header={<ScreenHeader title="Accès arbitrage" subtitle="Gérer une session de compétition" onBack={onBack} />}>
      {token ? (
        <ChipGroup
          options={[
            { value: "assigned", label: "Mes sessions" },
            { value: "free", label: "Accès par identifiants" },
          ]}
          value={tab}
          onChange={(next) => switchTab(next as "free" | "assigned")}
        />
      ) : null}

      {error ? <InlineAlert message={error} /> : null}

      {tab === "free" ? (
        <Card>
          <TextField label="ID de la compétition" value={competitionId} onChangeText={setCompetitionId} keyboardType="number-pad" placeholder="Ex : 12" editable={!loading} />
          <TextField label="Numéro de session" value={sessionNumber} onChangeText={setSessionNumber} keyboardType="number-pad" placeholder="Ex : 1" editable={!loading} />
          <TextField
            label="Mot de passe"
            value={password}
            onChangeText={setPassword}
            secureTextEntry={!showPassword}
            placeholder="Mot de passe de la session"
            editable={!loading}
            onSubmitEditing={() => void handleFreeLogin()}
            trailing={
              <IconButton
                icon={showPassword ? "eye-off-outline" : "eye-outline"}
                label={showPassword ? "Masquer le mot de passe" : "Afficher le mot de passe"}
                variant="ghost"
                size={36}
                onPress={() => setShowPassword((v) => !v)}
              />
            }
          />
          <Button label="Se connecter" icon="log-in-outline" loading={loading} onPress={() => void handleFreeLogin()} />
        </Card>
      ) : null}

      {tab === "assigned" ? (
        loadingAssigned ? (
          <ActivityIndicator color={theme.colors.primary} />
        ) : assignedError ? (
          <InlineAlert message={assignedError} actionLabel="Réessayer" onAction={() => void fetchAssigned()} />
        ) : assignedSessions.length === 0 ? (
          <Card>
            <EmptyState icon="flag-outline" title="Aucune session assignée" message="Demandez à votre administrateur de vous assigner une session d'arbitrage." />
          </Card>
        ) : (
          assignedSessions.map((s) => {
            const statusLabel = formatSessionStatus(s);
            const isActive = s.is_active && !s.is_locked;
            return (
              <Card key={s.session_id}>
                <View style={styles.sessionTop}>
                  <View style={styles.flex}>
                    <Text style={styles.sessionName}>{s.competition_name}</Text>
                    <Text style={styles.sessionMeta}>
                      Session n°{s.session_number} · {s.space_name}
                    </Text>
                    <Text style={styles.sessionMeta}>
                      {s.game_count} partie{s.game_count !== 1 ? "s" : ""} · {s.referee_name}
                    </Text>
                  </View>
                  <Badge label={statusLabel} tone={isActive ? "success" : "neutral"} dot={isActive} />
                </View>
                <Button
                  label="Accéder à la session"
                  size="sm"
                  loading={loadingSessionId === s.session_id}
                  disabled={loadingSessionId !== null}
                  onPress={() => void handleOpenAssigned(s.session_id)}
                  block
                />
              </Card>
            );
          })
        )
      ) : null}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    flex: {
      flex: 1,
    },
    sessionTop: {
      flexDirection: "row",
      alignItems: "flex-start",
      gap: theme.spacing.sm,
    },
    sessionName: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.md,
    },
    sessionMeta: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
  });
