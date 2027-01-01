import { useCallback, useEffect, useMemo, useState } from "react";
import { FlatList, RefreshControl, StyleSheet, View } from "react-native";
import { Avatar, Badge, BottomSheet, Button, Card, EmptyState, IconButton, InlineAlert, ListRow, Screen, ScreenHeader, Section, Text, TextField } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { useSiteStatus } from "../context/SiteStatusContext";
import { useConfirm } from "../hooks/useConfirm";
import { useNavigation, useRefocusEffect } from "../navigation/Navigator";
import { ApiError, acceptInvitation, declineInvitation, deleteSpace, fetchSpaces, leaveSpace } from "../services/api";
import { cacheSpaces, getCachedSpaces } from "../services/db";
import type { AppTheme } from "../styles";
import type { Invitation, Space, User } from "../types/api";
import { getRoleLabel } from "../utils/roles";

type Props = {
  token: string;
  user: User;
};

/** Onglet Espaces : invitations en attente, recherche et liste des espaces. */
export function SpacesScreen({ token, user }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const canCreateSpace = useSiteStatus().isFeatureEnabled("space_creation");
  const { confirm, dialog } = useConfirm();

  const [spaces, setSpaces] = useState<Space[]>([]);
  const [invitations, setInvitations] = useState<Invitation[]>([]);
  const [query, setQuery] = useState("");
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [actionsFor, setActionsFor] = useState<Space | null>(null);

  const load = useCallback(async () => {
    try {
      setError(null);
      const response = await fetchSpaces(token);
      setSpaces(response.spaces);
      setInvitations(response.pending_invitations || []);
      void cacheSpaces(response.spaces);
    } catch (err) {
      const cached = await getCachedSpaces();
      if (cached.length > 0) {
        setSpaces(cached);
        setError("Espaces chargés depuis le cache (mode hors connexion).");
      } else {
        setError(err instanceof ApiError ? err.message : "Impossible de charger vos espaces.");
      }
    } finally {
      setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    void load();
  }, [load]);

  // Retour d'un espace ou de la création : compteurs et liste à jour.
  useRefocusEffect(() => void load());

  const refresh = async () => {
    setRefreshing(true);
    await load();
    setRefreshing(false);
  };

  const guarded = async (id: number, action: () => Promise<unknown>, failure: string) => {
    try {
      setBusyId(id);
      setError(null);
      await action();
      await load();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : failure);
    } finally {
      setBusyId(null);
    }
  };

  const decline = (invitation: Invitation) =>
    confirm(
      "Refuser l'invitation ?",
      `Refuser l'invitation pour « ${invitation.space_name} » ?`,
      () => void guarded(invitation.id, () => declineInvitation(token, invitation.id), "Impossible de refuser l'invitation."),
      { confirmText: "Refuser", destructive: true }
    );

  const removeOrLeave = (space: Space) => {
    setActionsFor(null);
    const owner = space.created_by === user.id;
    confirm(
      owner ? "Supprimer cet espace ?" : "Quitter cet espace ?",
      owner
        ? `Cette action supprimera définitivement « ${space.name} » et toutes ses données.`
        : `Vous ne verrez plus « ${space.name} » tant qu'on ne vous aura pas réinvité.`,
      () =>
        void guarded(
          space.id,
          () => (owner ? deleteSpace(token, space.id) : leaveSpace(token, space.id)),
          owner ? "Impossible de supprimer cet espace." : "Impossible de quitter cet espace."
        ),
      { confirmText: owner ? "Supprimer" : "Quitter", destructive: true }
    );
  };

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    return q ? spaces.filter((space) => space.name.toLowerCase().includes(q)) : spaces;
  }, [query, spaces]);

  const header = (
    <View style={styles.listHeader}>
      {spaces.length > 4 ? (
        <TextField icon="search-outline" value={query} onChangeText={setQuery} placeholder="Rechercher un espace" autoCorrect={false} returnKeyType="search" />
      ) : null}
      {error ? <InlineAlert message={error} tone={spaces.length > 0 ? "warning" : "danger"} actionLabel="Réessayer" onAction={() => void refresh()} /> : null}
      {invitations.length > 0 ? (
        <Section title={`Invitations · ${invitations.length}`}>
          {invitations.map((invitation) => (
            <Card key={invitation.id}>
              <View style={styles.invitationRow}>
                <Avatar label={invitation.space_name} size={40} square />
                <View style={styles.flex}>
                  <Text style={styles.invitationName} numberOfLines={1}>{invitation.space_name}</Text>
                  <Text style={styles.muted}>Invité par {invitation.invited_by_name}</Text>
                </View>
              </View>
              <View style={styles.invitationActions}>
                <Button label="Refuser" variant="secondary" size="sm" disabled={busyId === invitation.id} onPress={() => decline(invitation)} style={styles.flex} />
                <Button
                  label="Accepter"
                  size="sm"
                  loading={busyId === invitation.id}
                  onPress={() => void guarded(invitation.id, () => acceptInvitation(token, invitation.id), "Impossible d'accepter l'invitation.")}
                  style={styles.flex}
                />
              </View>
            </Card>
          ))}
        </Section>
      ) : null}
      {filtered.length > 0 ? <Text style={styles.count}>{filtered.length} espace{filtered.length > 1 ? "s" : ""}</Text> : null}
    </View>
  );

  return (
    <Screen
      scroll={false}
      loading={loading}
      header={
        <ScreenHeader
          title="Espaces"
          actions={canCreateSpace ? <IconButton icon="add" label="Créer un espace" variant="primary" onPress={() => nav.push({ name: "create-space" })} /> : undefined}
        />
      }
    >
      <FlatList
        data={filtered}
        keyExtractor={(item) => String(item.id)}
        contentContainerStyle={styles.list}
        keyboardShouldPersistTaps="handled"
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void refresh()} colors={[theme.colors.primary]} tintColor={theme.colors.primary} />}
        ListHeaderComponent={header}
        ListEmptyComponent={
          <EmptyState
            icon="grid-outline"
            title={query.trim() ? "Aucun résultat" : "Aucun espace"}
            message={query.trim() ? "Aucun espace ne correspond à votre recherche." : "Un espace regroupe vos joueurs, vos jeux et vos parties."}
            actionLabel={!query.trim() && canCreateSpace ? "Créer mon premier espace" : undefined}
            onAction={!query.trim() && canCreateSpace ? () => nav.push({ name: "create-space" }) : undefined}
          />
        }
        extraData={busyId}
        renderItem={({ item }) => (
          <Card flush>
            <ListRow
              leading={<Avatar label={item.name} size={44} square />}
              title={item.name}
              subtitle={[item.user_role ? getRoleLabel(item.user_role) : null, item.description].filter(Boolean).join(" · ") || null}
              trailing={
                <View style={styles.trailing}>
                  {(item.games_count ?? 0) > 0 ? <Badge label={`${item.games_count}`} tone="success" dot /> : null}
                  <IconButton icon="ellipsis-vertical" label={`Actions pour ${item.name}`} variant="ghost" size={36} onPress={() => setActionsFor(item)} />
                </View>
              }
              onPress={() => nav.push({ name: "space", space: item })}
              last
            />
          </Card>
        )}
      />

      <BottomSheet visible={!!actionsFor} title={actionsFor?.name ?? ""} onClose={() => setActionsFor(null)}>
        {actionsFor ? (
          <Card flush>
            <ListRow
              icon="open-outline"
              title="Ouvrir l'espace"
              onPress={() => {
                const space = actionsFor;
                setActionsFor(null);
                nav.push({ name: "space", space });
              }}
            />
            <ListRow
              icon={actionsFor.created_by === user.id ? "trash-outline" : "exit-outline"}
              title={actionsFor.created_by === user.id ? "Supprimer l'espace" : "Quitter l'espace"}
              destructive
              onPress={() => removeOrLeave(actionsFor)}
              last
            />
          </Card>
        ) : null}
      </BottomSheet>
      {dialog}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    list: {
      paddingHorizontal: theme.spacing.lg,
      paddingBottom: theme.spacing.xxl,
      gap: theme.spacing.sm,
      flexGrow: 1,
    },
    listHeader: {
      gap: theme.spacing.md,
      paddingTop: theme.spacing.xs,
      paddingBottom: theme.spacing.xs,
    },
    flex: {
      flex: 1,
    },
    invitationRow: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.md,
    },
    invitationName: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    invitationActions: {
      flexDirection: "row",
      gap: theme.spacing.sm,
      marginTop: theme.spacing.xs,
    },
    muted: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
    count: {
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.xs,
      textTransform: "uppercase",
      letterSpacing: 0.8,
      paddingHorizontal: 2,
    },
    trailing: {
      flexDirection: "row",
      alignItems: "center",
      gap: 2,
    },
  });
