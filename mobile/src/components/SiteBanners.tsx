import { useMemo } from "react";
import { Linking, StyleSheet, View } from "react-native";
import { API_BASE_URL } from "../config/constants";
import { useAppTheme } from "../context/ThemeContext";
import { useSiteStatus } from "../context/SiteStatusContext";
import type { AppTheme } from "../styles";
import type { SiteAnnouncement } from "../types/api";
import { Icon, IconButton, Pressable, Text } from "./ui";
import type { IconName } from "./ui";

const ICONS: Record<SiteAnnouncement["type"], IconName> = {
  info: "information-circle-outline",
  success: "sparkles-outline",
  warning: "warning-outline",
  maintenance: "construct-outline",
};

function formatDate(iso: string | null): string | null {
  if (!iso) return null;
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return null;
  return date.toLocaleString("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" });
}

function openLink(url: string) {
  // Lien interne du site (/…) : ouvert sur le serveur de l'API.
  const absolute = url.startsWith("/") ? `${API_BASE_URL}${url}` : url;
  void Linking.openURL(absolute).catch(() => undefined);
}

/** Bandeaux du site (maintenance programmée ou en cours pour le staff, annonces), sous la barre d'état. */
export function SiteBanners() {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const { maintenance, announcements, isStaff, dismissAnnouncement } = useSiteStatus();

  const palette = (type: SiteAnnouncement["type"]) => {
    switch (type) {
      case "maintenance":
        return { bg: theme.colors.dangerSoft, fg: theme.colors.danger };
      case "warning":
        return { bg: theme.colors.warningSoft, fg: theme.colors.warning };
      case "success":
        return { bg: theme.colors.successSoft, fg: theme.colors.success };
      default:
        return { bg: theme.colors.infoSoft, fg: theme.colors.info };
    }
  };

  const items: { key: string; type: SiteAnnouncement["type"]; title: string | null; message: string; announcement?: SiteAnnouncement }[] = [];

  if (maintenance?.active && isStaff) {
    items.push({ key: "maintenance-active", type: "maintenance", title: "Mode maintenance actif", message: "Le site est fermé au public ; vous gardez l'accès en tant que staff." });
  } else if (maintenance?.scheduled) {
    const start = formatDate(maintenance.starts_at);
    const end = formatDate(maintenance.ends_at);
    items.push({
      key: "maintenance-scheduled",
      type: "warning",
      title: start ? `Maintenance prévue le ${start}` : "Maintenance prévue",
      message: `Le service sera temporairement indisponible${end ? ` (retour estimé ${end})` : ""}.`,
    });
  }
  for (const a of announcements) {
    items.push({ key: `a-${a.dismiss_key}`, type: a.type, title: a.title, message: a.message, announcement: a });
  }

  if (items.length === 0) return null;

  return (
    <View>
      {items.map((item) => {
        const { bg, fg } = palette(item.type);
        const a = item.announcement;
        return (
          <View
            key={item.key}
            accessibilityRole={item.type === "maintenance" || item.type === "warning" ? "alert" : "summary"}
            style={[styles.banner, { backgroundColor: bg, borderLeftColor: fg }]}
          >
            <Icon name={ICONS[item.type]} size={18} color={fg} />
            <View style={styles.body}>
              {item.title ? <Text style={[styles.title, { color: fg }]}>{item.title}</Text> : null}
              <Text style={[styles.message, { color: theme.colors.text }]}>{item.message}</Text>
              {a?.link_url ? (
                <Pressable onPress={() => openLink(a.link_url as string)} accessibilityRole="link" hitSlop={8}>
                  <Text style={[styles.link, { color: fg }]}>{a.link_label || "En savoir plus"}</Text>
                </Pressable>
              ) : null}
            </View>
            {a?.dismissible ? (
              <IconButton icon="close" label="Masquer cette annonce" variant="ghost" size={32} onPress={() => dismissAnnouncement(a.dismiss_key)} />
            ) : null}
          </View>
        );
      })}
    </View>
  );
}

/** Écran affiché à la place de l'application pendant une maintenance (hors staff). */
export function MaintenanceScreen({ onStaffLogin }: { onStaffLogin?: () => void }) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const { maintenance, refresh } = useSiteStatus();
  const end = formatDate(maintenance?.ends_at ?? null);

  return (
    <View style={styles.maintenance} accessibilityRole="alert">
      <Icon name="construct-outline" size={56} color={theme.colors.primary} />
      <Text style={styles.maintenanceTitle}>Maintenance en cours</Text>
      <Text style={styles.maintenanceMessage}>{maintenance?.message}</Text>
      {end ? <Text style={styles.maintenanceEta}>Retour estimé : {end}</Text> : null}
      <Pressable onPress={() => void refresh()} accessibilityRole="button" style={styles.retryButton}>
        <Text style={styles.retryText}>Réessayer</Text>
      </Pressable>
      {onStaffLogin ? (
        <Pressable onPress={onStaffLogin} accessibilityRole="button" hitSlop={8}>
          <Text style={styles.staffLink}>Accès équipe</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    banner: {
      flexDirection: "row",
      alignItems: "flex-start",
      gap: theme.spacing.sm,
      paddingVertical: theme.spacing.sm,
      paddingHorizontal: theme.spacing.md,
      borderLeftWidth: 4,
      borderBottomWidth: 1,
      borderBottomColor: theme.colors.border,
    },
    body: {
      flex: 1,
      gap: 2,
    },
    title: {
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.sm,
    },
    message: {
      fontSize: theme.font.size.sm,
    },
    link: {
      marginTop: 2,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.sm,
      textDecorationLine: "underline",
    },
    maintenance: {
      flex: 1,
      alignItems: "center",
      justifyContent: "center",
      padding: theme.spacing.xl,
      gap: theme.spacing.md,
    },
    maintenanceTitle: {
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.xl,
      color: theme.colors.text,
      textAlign: "center",
    },
    maintenanceMessage: {
      fontSize: theme.font.size.md,
      color: theme.colors.text,
      textAlign: "center",
    },
    maintenanceEta: {
      fontSize: theme.font.size.sm,
      color: theme.colors.mutedText,
    },
    retryButton: {
      minHeight: theme.touch.min,
      justifyContent: "center",
      paddingHorizontal: theme.spacing.xl,
      borderRadius: theme.radius.pill,
      backgroundColor: theme.colors.primary,
    },
    retryText: {
      color: theme.colors.onPrimary,
      fontFamily: theme.font.family.semibold,
    },
    staffLink: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      textDecorationLine: "underline",
    },
  });
