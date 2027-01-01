import { useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { AutocompleteSelect } from "../../components/AutocompleteSelect";
import { Avatar, Badge, BottomSheet, Button, Card, EmptyState, IconButton, InlineAlert, Screen, Text, TextField } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useConfirm } from "../../hooks/useConfirm";
import { useNavigation, useRefocusEffect } from "../../navigation/Navigator";
import { ApiError, deletePlayer, linkSelfToPlayer } from "../../services/api";
import { cachePlayers } from "../../services/db";
import { updatePlayer } from "../../services/spaceOffline";
import type { AppTheme } from "../../styles";
import type { Player } from "../../types/api";
import { SectionHeader, canManageSpace } from "./common";
import type { SectionProps } from "./common";

export function PlayersSection({ token, user, space, data, highlightId }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const { confirm, dialog } = useConfirm();
  const canManage = canManageSpace(space);
  const linkedPlayer = data.players.find((player) => player.user_id === user.id) ?? null;

  const [error, setError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [editing, setEditing] = useState<Player | null>(null);
  const [name, setName] = useState("");
  const [memberQuery, setMemberQuery] = useState("");
  const [userId, setUserId] = useState<number | null>(null);
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  // Retour de l'écran de création : la liste a changé.
  useRefocusEffect(() => void data.reload());

  const linkedUserIds = useMemo(() => new Set(data.players.map((p) => p.user_id).filter((id): id is number => id != null)), [data.players]);
  const memberOptions = data.members
    .filter((member) => member.user_id === userId || !linkedUserIds.has(member.user_id))
    .map((member) => ({ id: member.user_id, label: member.username }));

  const startEdit = (player: Player) => {
    setEditing(player);
    setName(player.name);
    setUserId(player.user_id ?? null);
    setMemberQuery(data.members.find((m) => m.user_id === player.user_id)?.username ?? "");
    setError(null);
  };

  const save = async () => {
    if (!editing) return;
    const trimmed = name.trim();
    if (!trimmed) {
      setError("Le nom du joueur est requis.");
      return;
    }
    if (userId !== null && data.players.some((p) => p.id !== editing.id && p.user_id === userId)) {
      setError("Ce compte est déjà rattaché à un autre joueur de cet espace.");
      return;
    }
    try {
      setSaving(true);
      setError(null);
      setNotice(null);
      const result = await updatePlayer(token, space.id, editing, { name: trimmed, userId });
      const edited = editing;
      setEditing(null);
      if (result.queued) {
        // Hors connexion : modification appliquée sur le téléphone, envoyée au retour du réseau.
        const players = data.players.map((p) => (p.id === edited.id ? { ...p, name: trimmed, user_id: userId } : p));
        data.patch({ players });
        void cachePlayers(players, space.id);
        setNotice(`${trimmed} : modification enregistrée sur le téléphone, envoi au retour du réseau.`);
      } else {
        await data.reload();
      }
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de mettre à jour le joueur.");
    } finally {
      setSaving(false);
    }
  };

  const remove = (player: Player) =>
    confirm(
      "Supprimer le joueur",
      `Confirmer la suppression de ${player.name} ?`,
      async () => {
        try {
          setBusyId(player.id);
          setError(null);
          await deletePlayer(token, space.id, player.id);
          await data.reload();
        } catch (err) {
          setError(err instanceof ApiError ? err.message : "Impossible de supprimer le joueur.");
        } finally {
          setBusyId(null);
        }
      },
      { confirmText: "Supprimer", destructive: true }
    );

  const linkSelf = (player: Player) =>
    confirm(
      "Me raccorder",
      `Vous raccorder au joueur « ${player.name} » ? Cette action est irréversible sans intervention d'un gestionnaire.`,
      async () => {
        try {
          setBusyId(player.id);
          setError(null);
          await linkSelfToPlayer(token, space.id, player.id);
          await data.reload();
        } catch (err) {
          setError(err instanceof ApiError ? err.message : "Impossible de se raccorder à ce joueur.");
        } finally {
          setBusyId(null);
        }
      },
      { confirmText: "Me raccorder" }
    );

  return (
    <Screen
      header={
        <SectionHeader
          space={space}
          section="players"
          actions={canManage ? <IconButton icon="person-add-outline" label="Ajouter un joueur" variant="primary" onPress={() => nav.push({ name: "create-player", space })} /> : undefined}
        />
      }
      refreshing={data.loading}
      onRefresh={() => void data.reload()}
    >
      {error && !editing ? <InlineAlert message={error} /> : null}
      {notice && !editing ? <InlineAlert tone="info" message={notice} /> : null}

      {data.players.length === 0 ? (
        <Card>
          <EmptyState
            icon="people-outline"
            title="Aucun joueur"
            message="Ajoutez les joueurs de l'espace pour pouvoir lancer une partie."
            actionLabel={canManage ? "Ajouter un joueur" : undefined}
            onAction={canManage ? () => nav.push({ name: "create-player", space }) : undefined}
          />
        </Card>
      ) : (
        <Card flush>
          {data.players.map((player, index) => {
            const isMe = player.user_id === user.id;
            return (
              <View key={player.id} style={[styles.row, index < data.players.length - 1 && styles.separator, player.id === highlightId && styles.highlight]}>
                <Avatar label={player.name} size={40} />
                <View style={styles.main}>
                  <View style={styles.nameRow}>
                    <Text style={styles.name} numberOfLines={1}>{player.name}</Text>
                    {isMe ? <Badge label="Vous" tone="primary" /> : null}
                  </View>
                  <Text style={styles.meta} numberOfLines={1}>
                    {player.user_id ? `Compte : ${player.linked_username || `#${player.user_id}`}` : "Aucun compte lié"}
                  </Text>
                </View>
                {canManage ? (
                  <View style={styles.actions}>
                    <IconButton icon="create-outline" label={`Modifier ${player.name}`} variant="ghost" size={36} onPress={() => startEdit(player)} />
                    <IconButton icon="trash-outline" label={`Supprimer ${player.name}`} variant="ghost" size={36} onPress={() => busyId !== player.id && remove(player)} />
                  </View>
                ) : !player.user_id && !linkedPlayer ? (
                  <Button label="Me raccorder" size="sm" variant="secondary" loading={busyId === player.id} onPress={() => linkSelf(player)} />
                ) : null}
              </View>
            );
          })}
        </Card>
      )}

      <BottomSheet
        visible={!!editing}
        title="Modifier le joueur"
        onClose={() => setEditing(null)}
        footer={
          <>
            <Button label="Annuler" variant="secondary" onPress={() => setEditing(null)} style={styles.flex} />
            <Button label="Enregistrer" loading={saving} onPress={() => void save()} style={styles.flex} />
          </>
        }
      >
        {error ? <InlineAlert message={error} /> : null}
        <TextField label="Nom" value={name} onChangeText={setName} placeholder="Nom du joueur" maxLength={100} />
        <AutocompleteSelect
          label="Compte rattaché (optionnel)"
          query={memberQuery}
          onQueryChange={setMemberQuery}
          options={memberOptions}
          onSelect={(id) => {
            setUserId(id);
            setMemberQuery(data.members.find((m) => m.user_id === id)?.username ?? "");
          }}
          placeholder="Rechercher un membre"
        />
        {userId ? (
          <Button
            label="Retirer la liaison"
            variant="dangerGhost"
            size="sm"
            icon="unlink-outline"
            onPress={() => {
              setUserId(null);
              setMemberQuery("");
            }}
          />
        ) : null}
      </BottomSheet>
      {dialog}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    row: {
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
    highlight: {
      backgroundColor: theme.colors.primarySoft,
    },
    main: {
      flex: 1,
      gap: 2,
    },
    nameRow: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
    },
    name: {
      flexShrink: 1,
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    meta: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
    actions: {
      flexDirection: "row",
      gap: 2,
    },
    flex: {
      flex: 1,
    },
  });
