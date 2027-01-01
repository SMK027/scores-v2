import { useCallback, useMemo, useState } from "react";
import { FlatList, Linking, RefreshControl, StyleSheet, View } from "react-native";
import { Button, EmptyState, Icon, Pressable, Screen, ScreenHeader, Text } from "../components/ui";
import type { IconName } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { useNotifications } from "../context/NotificationContext";
import { useNavigation } from "../navigation/Navigator";
import { openTarget, toSitePath } from "../navigation/openTarget";
import { API_BASE_URL } from "../config/constants";
import { pushTarget } from "../services/pushNavigation";
import type { AppTheme } from "../styles";
import type { NotificationItem } from "../types/api";

function getTypeIcon(type: string): IconName {
  // Le serveur envoie « lobby.join », d'anciennes versions « lobby_join » : on accepte les deux.
  switch (type.replace(".", "_")) {
    case "lobby_join":
      return "game-controller-outline";
    case "lobby_invite":
    case "space_invite":
      return "mail-unread-outline";
    case "lobby_invite_accepted":
    case "space_invite_accepted":
      return "checkmark-circle-outline";
    case "space_invite_declined":
      return "close-circle-outline";
    case "lobby_launch":
      return "rocket-outline";
    default:
      return "notifications-outline";
  }
}

function formatRelativeDate(dateStr: string): string {
  const diff = Math.floor((Date.now() - new Date(dateStr).getTime()) / 1000);
  if (diff < 60) return "À l'instant";
  if (diff < 3600) return `Il y a ${Math.floor(diff / 60)} min`;
  if (diff < 86400) return `Il y a ${Math.floor(diff / 3600)} h`;
  if (diff < 604800) return `Il y a ${Math.floor(diff / 86400)} j`;
  return new Date(dateStr).toLocaleDateString("fr-FR", { day: "2-digit", month: "short" });
}

/** Regroupe par jour : « Aujourd'hui », « Hier », puis « Plus tôt ». */
function dayBucket(dateStr: string): string {
  const date = new Date(dateStr);
  const today = new Date();
  const startOfToday = new Date(today.getFullYear(), today.getMonth(), today.getDate()).getTime();
  if (date.getTime() >= startOfToday) return "Aujourd'hui";
  if (date.getTime() >= startOfToday - 86400000) return "Hier";
  return "Plus tôt";
}

type Props = {
  token: string;
};

/** Onglet Notifications : toucher une notification ouvre l'écran concerné dans l'appli. */
export function NotificationsScreen({ token }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const { notifications, unreadCount, markRead, markAllRead, refresh } = useNotifications();
  const [refreshing, setRefreshing] = useState(false);

  const handlePress = useCallback(
    async (item: NotificationItem) => {
      if (!item.is_read) {
        await markRead(item.id);
      }
      const path = toSitePath(item.url);
      const opened = await openTarget(nav, token, pushTarget({ type: item.type, url: path })).catch(() => false);
      if (!opened && item.url) {
        await Linking.openURL(item.url.startsWith("/") ? `${API_BASE_URL}${item.url}` : item.url);
      }
    },
    [markRead, nav, token]
  );

  const rows = useMemo(() => {
    const list: Array<{ kind: "header"; label: string } | { kind: "item"; item: NotificationItem }> = [];
    let current = "";
    notifications.forEach((item) => {
      const bucket = dayBucket(item.created_at);
      if (bucket !== current) {
        current = bucket;
        list.push({ kind: "header", label: bucket });
      }
      list.push({ kind: "item", item });
    });
    return list;
  }, [notifications]);

  return (
    <Screen
      scroll={false}
      header={
        <ScreenHeader
          title="Notifications"
          subtitle={unreadCount > 0 ? `${unreadCount} non lue${unreadCount > 1 ? "s" : ""}` : null}
          actions={unreadCount > 0 ? <Button label="Tout lire" variant="ghost" size="sm" icon="checkmark-done" onPress={() => void markAllRead()} /> : undefined}
        />
      }
    >
      <FlatList
        data={rows}
        keyExtractor={(row) => (row.kind === "header" ? `h-${row.label}` : String(row.item.id))}
        contentContainerStyle={styles.list}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={async () => {
              setRefreshing(true);
              await refresh();
              setRefreshing(false);
            }}
            colors={[theme.colors.primary]}
            tintColor={theme.colors.primary}
          />
        }
        ListEmptyComponent={
          <EmptyState icon="notifications-off-outline" title="Aucune notification" message="Vous serez prévenu des invitations, parties et compétitions qui vous concernent." />
        }
        renderItem={({ item: row }) => {
          if (row.kind === "header") {
            return <Text style={styles.bucket}>{row.label}</Text>;
          }
          const item = row.item;
          const unread = !item.is_read;
          return (
            <Pressable
              style={[styles.item, unread && styles.itemUnread]}
              onPress={() => void handlePress(item)}
              accessibilityRole="button"
              accessibilityLabel={`${unread ? "Non lue. " : ""}${item.title}. ${item.message}`}
            >
              <View style={[styles.icon, unread && styles.iconUnread]}>
                <Icon name={getTypeIcon(item.type)} size={18} color={unread ? theme.colors.primary : theme.colors.mutedText} />
              </View>
              <View style={styles.content}>
                <View style={styles.titleRow}>
                  <Text style={[styles.title, unread && styles.titleUnread]} numberOfLines={1}>{item.title}</Text>
                  {unread ? <View style={styles.dot} /> : null}
                </View>
                <Text style={styles.message} numberOfLines={3}>{item.message}</Text>
                <Text style={styles.date}>{formatRelativeDate(item.created_at)}</Text>
              </View>
            </Pressable>
          );
        }}
      />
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
    bucket: {
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.xs,
      textTransform: "uppercase",
      letterSpacing: 0.8,
      marginTop: theme.spacing.md,
      paddingHorizontal: 2,
    },
    item: {
      flexDirection: "row",
      gap: theme.spacing.md,
      padding: theme.spacing.md,
      borderRadius: theme.radius.lg,
      backgroundColor: theme.colors.card,
      borderWidth: 1,
      borderColor: theme.colors.border,
    },
    itemUnread: {
      borderColor: theme.colors.primary + "55",
      backgroundColor: theme.colors.primarySoft,
    },
    icon: {
      width: 36,
      height: 36,
      borderRadius: 18,
      alignItems: "center",
      justifyContent: "center",
      backgroundColor: theme.colors.backgroundSoft,
    },
    iconUnread: {
      backgroundColor: theme.colors.card,
    },
    content: {
      flex: 1,
      gap: 2,
    },
    titleRow: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
    },
    title: {
      flex: 1,
      color: theme.colors.text,
      fontFamily: theme.font.family.medium,
      fontSize: theme.font.size.md,
    },
    titleUnread: {
      fontFamily: theme.font.family.bold,
    },
    dot: {
      width: 8,
      height: 8,
      borderRadius: 4,
      backgroundColor: theme.colors.primary,
    },
    message: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      lineHeight: 19,
    },
    date: {
      color: theme.colors.mutedText,
      fontSize: 11,
      marginTop: 2,
    },
  });
