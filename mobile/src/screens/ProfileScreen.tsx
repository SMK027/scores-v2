import { useCallback, useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import Constants from "expo-constants";
import { BadgesCard } from "../components/BadgesCard";
import { NotificationPreferencesCard } from "../components/NotificationPreferencesCard";
import { Avatar, Badge, Button, Card, ChipGroup, InlineAlert, ListRow, Pressable, Screen, ScreenHeader, Section, StatGrid, Text, TextField } from "../components/ui";
import type { Tone } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { useSiteStatus } from "../context/SiteStatusContext";
import { useConfirm } from "../hooks/useConfirm";
import { useNavigation } from "../navigation/Navigator";
import { ApiError, fetchProfile, fetchProfileStats, updateProfile } from "../services/api";
import { STAFF_ROLES } from "../services/features";
import type { AppTheme, ThemePreference } from "../styles";
import type { ProfileStats, User } from "../types/api";
import { getAvatarUri } from "../utils/avatar";
import { getRoleLabel } from "../utils/roles";

function roleTone(role?: string): Tone {
  switch (role) {
    case "superadmin":
      return "danger";
    case "admin":
    case "moderator":
      return "primary";
    case "manager":
      return "success";
    case "guest":
      return "warning";
    default:
      return "neutral";
  }
}

function formatDate(value?: string): string {
  if (!value) return "date inconnue";
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat("fr-FR", { day: "numeric", month: "long", year: "numeric" }).format(date);
}

function maskEmail(email: string): string {
  const [local, domain] = email.split("@");
  if (!local || !domain) return email;
  return local.length <= 2 ? `${local[0] ?? "*"}***@${domain}` : `${local.slice(0, 3)}***@${domain}`;
}

const THEME_OPTIONS = [
  { value: "system", label: "Système" },
  { value: "light", label: "Clair" },
  { value: "dark", label: "Sombre" },
] as const;

type Props = {
  token: string;
  fallbackUser: User;
  onLogout: () => void;
};

/** Onglet Profil : identité, statistiques, bio, préférences, apparence, déconnexion. */
export function ProfileScreen({ token, fallbackUser, onLogout }: Props) {
  const { theme, preference, setPreference } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const refereeEnabled = useSiteStatus().isFeatureEnabled("competitions");
  const { confirm, dialog } = useConfirm();

  const [profile, setProfile] = useState<User>(fallbackUser);
  const [stats, setStats] = useState<ProfileStats | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [editingBio, setEditingBio] = useState(false);
  const [bioDraft, setBioDraft] = useState(fallbackUser.bio ?? "");
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    try {
      setError(null);
      const [user, globalStats] = await Promise.all([fetchProfile(token), fetchProfileStats(token)]);
      setProfile(user);
      setBioDraft(user.bio ?? "");
      setStats(globalStats);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de charger le profil.");
    }
  }, [token]);

  useEffect(() => {
    void load();
  }, [load]);

  const saveBio = async () => {
    try {
      setSaving(true);
      setError(null);
      const updated = await updateProfile(token, { bio: bioDraft.trim() });
      setProfile(updated);
      setBioDraft(updated.bio ?? "");
      setEditingBio(false);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de mettre à jour la bio.");
    } finally {
      setSaving(false);
    }
  };

  const version = Constants.expoConfig?.version;

  return (
    <Screen
      header={<ScreenHeader title="Profil" />}
      refreshing={refreshing}
      onRefresh={async () => {
        setRefreshing(true);
        await load();
        setRefreshing(false);
      }}
    >
      {error ? <InlineAlert message={error} /> : null}

      <Card>
        <View style={styles.identity}>
          <Avatar uri={getAvatarUri(profile.avatar)} label={profile.username || profile.email} size={64} />
          <View style={styles.identityText}>
            <Text style={styles.username} numberOfLines={1}>{profile.username}</Text>
            <Text style={styles.muted} numberOfLines={1}>{maskEmail(profile.email)}</Text>
            <View style={styles.badges}>
              <Badge label={getRoleLabel(profile.global_role)} tone={roleTone(profile.global_role)} />
            </View>
          </View>
        </View>
        <Text style={styles.muted}>Inscrit depuis le {formatDate(profile.created_at)}</Text>
      </Card>

      {stats ? (
        <StatGrid
          items={[
            { label: "Manches", value: stats.total_rounds },
            { label: "Victoires", value: stats.rounds_won },
            { label: "Taux", value: `${stats.win_rate} %`, accent: true },
            { label: "Espaces", value: stats.total_spaces },
          ]}
        />
      ) : null}

      <BadgesCard token={token} />

      <Section title="Bio" actionLabel={!editingBio ? "Modifier" : undefined} onAction={() => setEditingBio(true)}>
        {editingBio ? (
          <Card>
            <TextField value={bioDraft} onChangeText={setBioDraft} placeholder="Parlez un peu de vous" multiline autoFocus />
            <View style={styles.row}>
              <Button
                label="Annuler"
                variant="secondary"
                onPress={() => {
                  setBioDraft(profile.bio ?? "");
                  setEditingBio(false);
                }}
                style={styles.flex}
              />
              <Button label="Enregistrer" loading={saving} onPress={() => void saveBio()} style={styles.flex} />
            </View>
          </Card>
        ) : (
          <Pressable onPress={() => setEditingBio(true)} accessibilityRole="button" accessibilityLabel="Modifier la bio">
            <Card>
              <Text style={profile.bio?.trim() ? styles.bio : styles.muted}>{profile.bio?.trim() ? profile.bio : "Aucune bio renseignée. Touchez pour en ajouter une."}</Text>
            </Card>
          </Pressable>
        )}
      </Section>

      <Section title="Compte">
        <Card flush>
          <ListRow
            icon="shield-checkmark-outline"
            title="Sécurité du compte"
            subtitle="Double authentification, codes de secours"
            onPress={() => nav.push({ name: "security" })}
            last={!STAFF_ROLES.includes(profile.global_role)}
          />
          {STAFF_ROLES.includes(profile.global_role) ? (
            <ListRow icon="file-tray-full-outline" iconTone="warning" title="Modération" subtitle="Tickets de contact de tous les espaces" onPress={() => nav.push({ name: "moderation" })} last />
          ) : null}
        </Card>
      </Section>

      <Section title="Apparence">
        <ChipGroup options={THEME_OPTIONS} value={preference} onChange={(value: ThemePreference) => setPreference(value)} />
      </Section>

      <NotificationPreferencesCard token={token} />

      {refereeEnabled ? (
        <Card flush>
          <ListRow icon="flag-outline" iconTone="success" title="Mode arbitre" subtitle="Saisir les scores d'une session" onPress={() => nav.push({ name: "referee-login" })} last />
        </Card>
      ) : null}

      <Button
        label="Se déconnecter"
        variant="dangerGhost"
        icon="log-out-outline"
        onPress={() => confirm("Se déconnecter ?", "Voulez-vous vraiment vous déconnecter de l'application ?", onLogout, { confirmText: "Déconnexion", destructive: true })}
      />
      {version ? <Text style={styles.version}>Scores · version {version}</Text> : null}
      {dialog}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    identity: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.lg,
    },
    identityText: {
      flex: 1,
      gap: 2,
    },
    username: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.xl,
    },
    badges: {
      flexDirection: "row",
      marginTop: 4,
    },
    muted: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      lineHeight: 20,
    },
    bio: {
      color: theme.colors.text,
      fontSize: theme.font.size.md,
      lineHeight: 22,
    },
    row: {
      flexDirection: "row",
      gap: theme.spacing.sm,
    },
    flex: {
      flex: 1,
    },
    version: {
      textAlign: "center",
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
  });
