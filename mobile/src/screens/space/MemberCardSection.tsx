import { useCallback, useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Button, Card, EmptyState, InlineAlert, ListRow, Screen, Section, Text } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useConfirm } from "../../hooks/useConfirm";
import { ApiError, deleteMemberCard, fetchMemberCard, generateMemberCard, regenerateMemberCard, toggleMemberCard } from "../../services/api";
import type { AppTheme } from "../../styles";
import type { MemberCard } from "../../types/api";
import { getRoleLabel } from "../../utils/roles";
import { SectionHeader } from "./common";
import type { SectionProps } from "./common";
import { formatShortDate } from "./meta";

export function MemberCardSection({ token, user, space, data }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const { confirm, dialog } = useConfirm();
  const linkedPlayer = data.players.find((player) => player.user_id === user.id) ?? null;

  const [card, setCard] = useState<MemberCard | null | undefined>(undefined);
  const [loading, setLoading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const run = useCallback(
    async (action: () => Promise<MemberCard | null>, failure: string) => {
      try {
        setError(null);
        setSaving(true);
        setCard(await action());
      } catch (err) {
        setError(err instanceof ApiError ? err.message : failure);
      } finally {
        setSaving(false);
      }
    },
    []
  );

  const load = useCallback(async () => {
    if (!linkedPlayer) return;
    try {
      setError(null);
      setLoading(true);
      setCard(await fetchMemberCard(token, space.id, linkedPlayer.id));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de charger la carte.");
    } finally {
      setLoading(false);
    }
  }, [linkedPlayer, space.id, token]);

  useEffect(() => {
    if (card === undefined && !loading) void load();
  }, [card, load, loading]);

  const playerId = linkedPlayer?.id ?? 0;

  return (
    <Screen header={<SectionHeader space={space} section="card" title="Ma carte" />} loading={loading && card === undefined}>
      {error ? <InlineAlert message={error} /> : null}

      {!linkedPlayer ? (
        <Card>
          <EmptyState icon="id-card-outline" title="Aucun joueur raccordé" message="Raccordez-vous à un joueur de l'espace pour obtenir une carte." />
        </Card>
      ) : card === null ? (
        <Card>
          <EmptyState
            icon="id-card-outline"
            title="Pas encore de carte"
            message="Générez votre carte de membre numérique pour cet espace."
            actionLabel={saving ? "Génération…" : "Générer ma carte"}
            onAction={() => void run(() => generateMemberCard(token, space.id, playerId), "Impossible de générer la carte.")}
          />
        </Card>
      ) : card ? (
        <>
          <View style={[styles.widget, !card.is_active && styles.widgetInactive]} accessible accessibilityLabel={`Carte de membre de ${card.player_name ?? linkedPlayer.name}, référence ${card.reference}`}>
            <View style={styles.decor} pointerEvents="none" />
            <View style={styles.widgetHeader}>
              <Text style={styles.logo}>Scores</Text>
              <Text style={styles.spaceName}>{card.space_name ?? space.name}</Text>
            </View>
            <View style={styles.widgetBody}>
              <View style={styles.avatar}>
                <Text style={styles.avatarText}>{(card.player_name ?? linkedPlayer.name ?? "?")[0].toUpperCase()}</Text>
              </View>
              <View style={styles.info}>
                <Text style={styles.playerName}>{card.player_name ?? linkedPlayer.name}</Text>
                <Text style={styles.role}>{getRoleLabel(card.space_role ?? "member")}</Text>
                {card.player_joined_at ? <Text style={styles.joined}>Membre depuis le {formatShortDate(card.player_joined_at)}</Text> : null}
              </View>
            </View>
            <View style={styles.widgetFooter}>
              <View>
                <Text style={styles.refLabel}>RÉFÉRENCE</Text>
                <Text style={styles.reference}>{card.reference}</Text>
              </View>
              {!card.is_active ? (
                <View style={[styles.stamp, { backgroundColor: theme.colors.danger }]}>
                  <Text style={styles.stampText}>DÉSACTIVÉE</Text>
                </View>
              ) : card.signature_valid === true ? (
                <View style={[styles.stamp, { backgroundColor: theme.colors.success }]}>
                  <Text style={styles.stampText}>VALIDE</Text>
                </View>
              ) : null}
            </View>
          </View>

          <Card flush>
            <ListRow icon="calendar-outline" iconTone="neutral" title="Émise le" trailing={<Text style={styles.value}>{card.created_at ? formatShortDate(card.created_at) : "—"}</Text>} />
            <ListRow
              icon="shield-checkmark-outline"
              iconTone={card.signature_valid === false ? "danger" : "success"}
              title="Signature"
              trailing={<Text style={styles.value}>{card.signature_valid === true ? "Valide" : card.signature_valid === false ? "Invalide" : "—"}</Text>}
              last
            />
          </Card>

          <Section title="Actions">
            <View style={styles.actions}>
              <Button
                label={card.is_active ? "Désactiver" : "Activer"}
                variant={card.is_active ? "secondary" : "primary"}
                disabled={saving}
                onPress={() => void run(() => toggleMemberCard(token, space.id, playerId, !card.is_active), "Impossible de modifier la carte.")}
                style={styles.action}
              />
              <Button
                label="Régénérer"
                variant="secondary"
                disabled={saving}
                onPress={() =>
                  confirm(
                    "Régénérer la carte",
                    "La référence et la signature seront recréées. L'ancienne carte sera invalide. Continuer ?",
                    () => void run(() => regenerateMemberCard(token, space.id, playerId), "Impossible de régénérer la carte."),
                    { confirmText: "Régénérer", destructive: true }
                  )
                }
                style={styles.action}
              />
            </View>
            <Button
              label="Supprimer la carte"
              variant="dangerGhost"
              icon="trash-outline"
              disabled={saving}
              onPress={() =>
                confirm(
                  "Supprimer la carte",
                  "La carte de membre sera définitivement supprimée. Continuer ?",
                  () =>
                    void run(async () => {
                      await deleteMemberCard(token, space.id, playerId);
                      return null;
                    }, "Impossible de supprimer la carte."),
                  { confirmText: "Supprimer", destructive: true }
                )
              }
            />
          </Section>
        </>
      ) : null}
      {dialog}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    widget: {
      borderRadius: theme.radius.xl,
      padding: 20,
      backgroundColor: theme.colors.memberCard,
      overflow: "hidden",
      shadowColor: theme.colors.memberCard,
      shadowOffset: { width: 0, height: 8 },
      shadowOpacity: 0.45,
      shadowRadius: 16,
      elevation: 10,
    },
    widgetInactive: {
      opacity: 0.6,
    },
    decor: {
      position: "absolute",
      top: -40,
      right: -40,
      width: 180,
      height: 180,
      borderRadius: 999,
      backgroundColor: theme.colors.memberCardTint,
    },
    widgetHeader: {
      flexDirection: "row",
      justifyContent: "space-between",
      alignItems: "center",
      marginBottom: 20,
      opacity: 0.8,
    },
    logo: {
      color: theme.colors.onMemberCard,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.md,
    },
    spaceName: {
      color: theme.colors.onMemberCard,
      fontSize: theme.font.size.xs,
    },
    widgetBody: {
      flexDirection: "row",
      alignItems: "center",
      gap: 14,
      marginBottom: 20,
    },
    avatar: {
      width: 60,
      height: 60,
      borderRadius: 30,
      backgroundColor: theme.colors.memberCardLine,
      alignItems: "center",
      justifyContent: "center",
    },
    avatarText: {
      color: theme.colors.onMemberCard,
      fontSize: 26,
      fontFamily: theme.font.family.bold,
    },
    info: {
      flex: 1,
    },
    playerName: {
      color: theme.colors.onMemberCard,
      fontSize: theme.font.size.xl,
      fontFamily: theme.font.family.bold,
    },
    role: {
      color: theme.colors.onMemberCardMuted,
      fontSize: theme.font.size.xs,
      fontFamily: theme.font.family.bold,
      textTransform: "uppercase",
      letterSpacing: 1,
      marginTop: 3,
    },
    joined: {
      color: theme.colors.onMemberCardMuted,
      fontSize: 11,
      marginTop: 4,
    },
    widgetFooter: {
      flexDirection: "row",
      justifyContent: "space-between",
      alignItems: "flex-end",
      borderTopWidth: 1,
      borderTopColor: theme.colors.memberCardLine,
      paddingTop: 14,
      gap: 10,
    },
    refLabel: {
      color: theme.colors.onMemberCardMuted,
      fontSize: 10,
      letterSpacing: 1,
      fontFamily: theme.font.family.bold,
      marginBottom: 3,
    },
    reference: {
      color: theme.colors.onMemberCard,
      fontFamily: theme.font.family.mono,
      fontSize: theme.font.size.sm,
      letterSpacing: 0.5,
    },
    stamp: {
      borderRadius: 6,
      paddingHorizontal: 8,
      paddingVertical: 4,
    },
    stampText: {
      color: theme.colors.onMemberCard,
      fontFamily: theme.font.family.bold,
      fontSize: 10,
      letterSpacing: 0.5,
    },
    value: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
    actions: {
      flexDirection: "row",
      gap: theme.spacing.sm,
    },
    action: {
      flex: 1,
    },
  });
