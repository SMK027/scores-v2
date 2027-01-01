import { useMemo } from "react";
import { StyleSheet, View } from "react-native";
import { Icon, Pressable, Text } from "../components/ui";
import type { IconName } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { useNotifications } from "../context/NotificationContext";
import type { AppTheme } from "../styles";
import { useNavigation } from "./Navigator";
import type { TabKey } from "./routes";

const TABS: Array<{ key: TabKey; label: string; icon: IconName; iconActive: IconName }> = [
  { key: "home", label: "Accueil", icon: "home-outline", iconActive: "home" },
  { key: "spaces", label: "Espaces", icon: "grid-outline", iconActive: "grid" },
  { key: "notifications", label: "Notifications", icon: "notifications-outline", iconActive: "notifications" },
  { key: "profile", label: "Profil", icon: "person-circle-outline", iconActive: "person-circle" },
];

// Barre d'onglets persistante de l'application connectée.
export function TabBar() {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const { active, switchTab, showTabBar } = useNavigation();
  const { unreadCount } = useNotifications();

  if (!showTabBar) {
    return null;
  }

  return (
    <View style={styles.bar} accessibilityRole="tablist">
      {TABS.map((tab) => {
        const selected = active === tab.key;
        const badge = tab.key === "notifications" ? unreadCount : 0;
        const color = selected ? theme.colors.primary : theme.colors.mutedText;
        return (
          <Pressable
            key={tab.key}
            style={styles.item}
            onPress={() => switchTab(tab.key)}
            accessibilityRole="tab"
            accessibilityState={{ selected }}
            accessibilityLabel={badge > 0 ? `${tab.label}, ${badge} non lue${badge > 1 ? "s" : ""}` : tab.label}
          >
            <View style={[styles.pill, selected && styles.pillActive]}>
              <Icon name={selected ? tab.iconActive : tab.icon} size={22} color={color} />
              {badge > 0 ? (
                <View style={styles.badge}>
                  <Text style={styles.badgeText}>{badge > 99 ? "99+" : badge}</Text>
                </View>
              ) : null}
            </View>
            <Text style={[styles.label, { color }, selected && styles.labelActive]} numberOfLines={1}>
              {tab.label}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    bar: {
      flexDirection: "row",
      backgroundColor: theme.colors.card,
      borderTopWidth: StyleSheet.hairlineWidth,
      borderTopColor: theme.colors.border,
      paddingTop: 6,
      paddingBottom: 8,
    },
    item: {
      flex: 1,
      alignItems: "center",
      gap: 2,
      minHeight: theme.touch.comfortable,
    },
    pill: {
      width: 56,
      height: 30,
      borderRadius: 15,
      alignItems: "center",
      justifyContent: "center",
    },
    pillActive: {
      backgroundColor: theme.colors.primarySoft,
    },
    badge: {
      position: "absolute",
      top: -2,
      right: 8,
      minWidth: 18,
      height: 18,
      paddingHorizontal: 4,
      borderRadius: 9,
      backgroundColor: theme.colors.danger,
      borderWidth: 2,
      borderColor: theme.colors.card,
      alignItems: "center",
      justifyContent: "center",
    },
    badgeText: {
      color: theme.colors.onDanger,
      fontSize: 10,
      lineHeight: 12,
      fontFamily: theme.font.family.bold,
    },
    label: {
      fontSize: 11,
      fontFamily: theme.font.family.medium,
    },
    labelActive: {
      fontFamily: theme.font.family.semibold,
    },
  });
