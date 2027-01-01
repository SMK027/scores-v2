import { useMemo } from "react";
import type { ReactNode } from "react";
import { StyleSheet, View } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Icon } from "./Icon";
import type { IconName } from "./Icon";
import { Pressable } from "./Pressable";
import { Text } from "./Typography";

type Tone = "primary" | "success" | "warning" | "danger" | "info" | "neutral";

type Props = {
  title: string;
  subtitle?: string | null;
  icon?: IconName;
  iconTone?: Tone;
  /** Élément à gauche à la place de l'icône (avatar…). */
  leading?: ReactNode;
  /** Élément à droite (badge, compteur…) ; un chevron s'ajoute si onPress est donné. */
  trailing?: ReactNode;
  onPress?: () => void;
  /** Masque le séparateur du bas (dernière ligne d'une carte). */
  last?: boolean;
  destructive?: boolean;
  numberOfLines?: number;
};

// Ligne de liste : icône dans une pastille, titre, sous-titre, accessoire à droite.
export function ListRow({
  title,
  subtitle,
  icon,
  iconTone = "primary",
  leading,
  trailing,
  onPress,
  last = false,
  destructive = false,
  numberOfLines = 1,
}: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const tone = toneColors(theme, destructive ? "danger" : iconTone);

  const body = (
    <>
      {leading ?? (icon ? (
        <View style={[styles.iconWrap, { backgroundColor: tone.bg }]}>
          <Icon name={icon} size={18} color={tone.fg} />
        </View>
      ) : null)}
      <View style={styles.texts}>
        <Text style={[styles.title, destructive && { color: theme.colors.danger }]} numberOfLines={numberOfLines}>
          {title}
        </Text>
        {subtitle ? (
          <Text style={styles.subtitle} numberOfLines={2}>
            {subtitle}
          </Text>
        ) : null}
      </View>
      {trailing}
      {onPress ? <Icon name="chevron-forward" size={18} color={theme.colors.mutedText} /> : null}
    </>
  );

  const rowStyle = [styles.row, !last && styles.separator];

  if (onPress) {
    return (
      <Pressable style={rowStyle} onPress={onPress} accessibilityRole="button" accessibilityLabel={subtitle ? `${title}, ${subtitle}` : title}>
        {body}
      </Pressable>
    );
  }

  return <View style={rowStyle}>{body}</View>;
}

export function toneColors(theme: AppTheme, tone: Tone): { fg: string; bg: string } {
  switch (tone) {
    case "success":
      return { fg: theme.colors.success, bg: theme.colors.successSoft };
    case "warning":
      return { fg: theme.colors.warning, bg: theme.colors.warningSoft };
    case "danger":
      return { fg: theme.colors.danger, bg: theme.colors.dangerSoft };
    case "info":
      return { fg: theme.colors.info, bg: theme.colors.infoSoft };
    case "neutral":
      return { fg: theme.colors.mutedText, bg: theme.colors.backgroundSoft };
    case "primary":
    default:
      return { fg: theme.colors.primary, bg: theme.colors.primarySoft };
  }
}

export type { Tone };

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    row: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.md,
      minHeight: 56,
      paddingHorizontal: theme.spacing.lg,
      paddingVertical: theme.spacing.md,
    },
    separator: {
      borderBottomWidth: StyleSheet.hairlineWidth,
      borderBottomColor: theme.colors.border,
    },
    iconWrap: {
      width: 36,
      height: 36,
      borderRadius: theme.radius.md,
      alignItems: "center",
      justifyContent: "center",
    },
    texts: {
      flex: 1,
      gap: 2,
    },
    title: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    subtitle: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      lineHeight: 18,
    },
  });
