import { useMemo, useState } from "react";
import { Share, StyleSheet, View } from "react-native";
import { Avatar, Badge, BottomSheet, Button, Card, ChipGroup, EmptyState, IconButton, InlineAlert, Screen, Section, Text, TextField } from "../../components/ui";
import { API_BASE_URL } from "../../config/constants";
import { useAppTheme } from "../../context/ThemeContext";
import { useConfirm } from "../../hooks/useConfirm";
import { ApiError, createInviteLink, inviteMember, removeSpaceMember, updateMemberRole } from "../../services/api";
import type { AppTheme } from "../../styles";
import type { SpaceMember } from "../../types/api";
import { getRoleLabel } from "../../utils/roles";
import { SectionHeader } from "./common";
import type { SectionProps } from "./common";

const ROLES: SpaceMember["role"][] = ["admin", "manager", "member", "guest"];
const ROLE_OPTIONS = ROLES.map((value) => ({ value, label: getRoleLabel(value) }));

export function MembersSection({ token, user, space, data }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const { confirm, dialog } = useConfirm();
  const isAdmin = space.user_role === "admin";

  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [editing, setEditing] = useState<SpaceMember | null>(null);
  const [role, setRole] = useState<SpaceMember["role"]>("member");
  const [savingRole, setSavingRole] = useState(false);

  const [inviteUsername, setInviteUsername] = useState("");
  const [inviteRole, setInviteRole] = useState<SpaceMember["role"]>("member");
  const [inviting, setInviting] = useState(false);
  const [generatingLink, setGeneratingLink] = useState(false);
  const [inviteToken, setInviteToken] = useState<string | null>(null);
  const inviteUrl = inviteToken ? `${API_BASE_URL}/spaces/join/${inviteToken}` : null;

  const saveRole = async () => {
    if (!editing) return;
    try {
      setSavingRole(true);
      setError(null);
      await updateMemberRole(token, space.id, editing.id, role);
      setEditing(null);
      await data.reload();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de modifier le rôle.");
    } finally {
      setSavingRole(false);
    }
  };

  const remove = (member: SpaceMember) =>
    confirm(
      "Retirer le membre",
      `Confirmer le retrait de ${member.username} ?`,
      async () => {
        try {
          setError(null);
          await removeSpaceMember(token, space.id, member.id);
          setEditing(null);
          await data.reload();
        } catch (err) {
          setError(err instanceof ApiError ? err.message : "Impossible de retirer ce membre.");
        }
      },
      { confirmText: "Retirer", destructive: true }
    );

  const invite = async () => {
    const username = inviteUsername.trim();
    if (!username) {
      setError("Le nom d'utilisateur est requis.");
      return;
    }
    try {
      setInviting(true);
      setError(null);
      setNotice(null);
      await inviteMember(token, space.id, username, inviteRole);
      setInviteUsername("");
      setInviteRole("member");
      setNotice(`Invitation envoyée à ${username}.`);
      await data.reload();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible d'envoyer l'invitation.");
    } finally {
      setInviting(false);
    }
  };

  const generateLink = async () => {
    try {
      setGeneratingLink(true);
      setError(null);
      setInviteToken(await createInviteLink(token, space.id));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de générer le lien.");
    } finally {
      setGeneratingLink(false);
    }
  };

  const shareLink = async () => {
    if (!inviteUrl) return;
    try {
      await Share.share({ message: `Rejoins mon espace sur Scores : ${inviteUrl}` });
    } catch {
      setError("Impossible de partager le lien d'invitation.");
    }
  };

  return (
    <Screen header={<SectionHeader space={space} section="members" />} keyboard refreshing={data.loading} onRefresh={() => void data.reload()}>
      {error && !editing ? <InlineAlert message={error} /> : null}
      {notice ? <InlineAlert tone="success" message={notice} /> : null}

      <Section title={`Membres · ${data.members.length}`}>
        {data.members.length === 0 ? (
          <Card>
            <EmptyState icon="people-outline" title="Aucun membre" />
          </Card>
        ) : (
          <Card flush>
            {data.members.map((member, index) => (
              <View key={member.id} style={[styles.row, index < data.members.length - 1 && styles.separator]}>
                <Avatar label={member.username} size={40} />
                <View style={styles.main}>
                  <Text style={styles.name} numberOfLines={1}>
                    {member.username}
                    {member.user_id === user.id ? " (vous)" : ""}
                  </Text>
                  <Badge label={getRoleLabel(member.role)} tone={member.role === "admin" ? "primary" : member.role === "manager" ? "success" : "neutral"} />
                </View>
                {isAdmin ? (
                  <IconButton
                    icon="ellipsis-horizontal"
                    label={`Gérer ${member.username}`}
                    variant="ghost"
                    size={36}
                    onPress={() => {
                      setEditing(member);
                      setRole(member.role);
                      setError(null);
                    }}
                  />
                ) : null}
              </View>
            ))}
          </Card>
        )}
      </Section>

      <Section title="Inviter un utilisateur">
        <Card>
          <TextField value={inviteUsername} onChangeText={setInviteUsername} placeholder="Nom d'utilisateur" icon="person-outline" autoCapitalize="none" autoCorrect={false} />
          <Text style={styles.label}>Rôle attribué</Text>
          <ChipGroup options={ROLE_OPTIONS} value={inviteRole} onChange={setInviteRole} />
          <Button label="Envoyer l'invitation" icon="send-outline" loading={inviting} onPress={() => void invite()} style={styles.top} />
        </Card>
      </Section>

      <Section title="Lien d'invitation" hint="Toute personne disposant du lien peut rejoindre l'espace pendant 72 h.">
        <Card>
          {inviteUrl ? (
            <>
              <Text style={styles.link} selectable>{inviteUrl}</Text>
              <View style={styles.linkActions}>
                <Button label="Partager" icon="share-outline" onPress={() => void shareLink()} style={styles.flex} />
                <Button label="Nouveau lien" variant="secondary" loading={generatingLink} onPress={() => void generateLink()} style={styles.flex} />
              </View>
            </>
          ) : (
            <Button label="Générer un lien" icon="link-outline" variant="secondary" loading={generatingLink} onPress={() => void generateLink()} />
          )}
        </Card>
      </Section>

      <BottomSheet
        visible={!!editing}
        title={editing ? editing.username : ""}
        onClose={() => setEditing(null)}
        footer={
          <>
            <Button label="Annuler" variant="secondary" onPress={() => setEditing(null)} style={styles.flex} />
            <Button label="Enregistrer" loading={savingRole} disabled={editing?.role === role} onPress={() => void saveRole()} style={styles.flex} />
          </>
        }
      >
        {error ? <InlineAlert message={error} /> : null}
        <Section title="Rôle">
          <ChipGroup options={ROLE_OPTIONS} value={role} onChange={setRole} />
        </Section>
        {editing ? <Button label="Retirer de l'espace" icon="person-remove-outline" variant="dangerGhost" onPress={() => remove(editing)} /> : null}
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
    main: {
      flex: 1,
      gap: 4,
    },
    name: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    label: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.sm,
      marginTop: theme.spacing.xs,
    },
    top: {
      marginTop: theme.spacing.sm,
    },
    link: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.mono,
      fontSize: theme.font.size.sm,
      backgroundColor: theme.colors.backgroundSoft,
      borderRadius: theme.radius.sm,
      padding: theme.spacing.md,
    },
    linkActions: {
      flexDirection: "row",
      gap: theme.spacing.sm,
    },
    flex: {
      flex: 1,
    },
  });
