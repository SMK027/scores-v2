import { useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { useAppTheme } from "../context/ThemeContext";
import { fetchBadges } from "../services/features";
import type { AppTheme } from "../styles";
import type { AccountBadge, BadgeTier } from "../types/features";
import { Card, Icon, Section, Text } from "./ui";
import type { IconName } from "./ui";

// Icônes Bootstrap Icons du site → Ionicons.
const ICONS: Record<string, IconName> = {
  controller: "game-controller",
  trophy: "trophy",
  bullseye: "locate",
  fire: "flame",
  "grid-3x3-gap": "grid",
  "calendar-check": "calendar",
};

function tierColor(theme: AppTheme, tier: BadgeTier | null): string {
  switch (tier) {
    case "bronze":
      return theme.colors.bronze;
    case "silver":
      return theme.colors.silver;
    case "gold":
      return theme.colors.gold;
    case "platinum":
      return theme.colors.info;
    default:
      return theme.colors.border;
  }
}

/** Badges du compte (quatre paliers chacun), calculés sur toutes ses parties. */
export function BadgesCard({ token }: { token: string }) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const [badges, setBadges] = useState<AccountBadge[] | null>(null);

  useEffect(() => {
    fetchBadges(token)
      .then(setBadges)
      .catch(() => setBadges(null));
  }, [token]);

  if (!badges || badges.length === 0) {
    return null;
  }

  const earned = badges.filter((badge) => badge.tier !== null).length;

  return (
    <Section title="Badges" hint={`${earned} / ${badges.length} obtenus`}>
      <Card>
        <View style={styles.grid}>
          {badges.map((badge) => {
            const color = tierColor(theme, badge.tier);
            const locked = badge.tier === null;
            return (
              <View
                key={badge.key}
                style={styles.badge}
                accessible
                accessibilityLabel={`${badge.label}, ${badge.tier_label ?? "non obtenu"} : ${badge.description}${badge.next ? `, prochain palier à ${badge.next}` : ""}`}
              >
                <View style={[styles.medal, { borderColor: color, backgroundColor: locked ? theme.colors.backgroundSoft : `${color}22` }]}>
                  <Icon name={ICONS[badge.icon] ?? "ribbon"} size={22} color={locked ? theme.colors.mutedText : color} />
                </View>
                <Text style={[styles.label, locked && styles.locked]} numberOfLines={1}>
                  {badge.label}
                </Text>
                <Text style={styles.tier} numberOfLines={1}>
                  {badge.tier_label ?? "À débloquer"}
                </Text>
                <Text style={styles.progress} numberOfLines={2}>
                  {badge.next ? `${badge.value} / ${badge.next}` : badge.description}
                </Text>
              </View>
            );
          })}
        </View>
      </Card>
    </Section>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    grid: {
      flexDirection: "row",
      flexWrap: "wrap",
      rowGap: theme.spacing.lg,
    },
    badge: {
      width: "33.33%",
      alignItems: "center",
      gap: 2,
      paddingHorizontal: theme.spacing.xs,
    },
    medal: {
      width: 48,
      height: 48,
      borderRadius: 24,
      borderWidth: 2,
      alignItems: "center",
      justifyContent: "center",
      marginBottom: theme.spacing.xs,
    },
    label: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.sm,
    },
    locked: {
      color: theme.colors.mutedText,
    },
    tier: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    progress: {
      color: theme.colors.mutedText,
      fontSize: 11,
      textAlign: "center",
    },
  });
