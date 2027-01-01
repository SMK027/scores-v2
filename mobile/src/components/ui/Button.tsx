import { useMemo } from "react";
import { ActivityIndicator, StyleSheet, View } from "react-native";
import type { StyleProp, ViewStyle } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Icon } from "./Icon";
import type { IconName } from "./Icon";
import { Pressable } from "./Pressable";
import { Text } from "./Typography";

export type ButtonVariant = "primary" | "secondary" | "ghost" | "danger" | "dangerGhost";

type Props = {
  label: string;
  onPress: () => void;
  variant?: ButtonVariant;
  size?: "md" | "sm";
  icon?: IconName;
  loading?: boolean;
  disabled?: boolean;
  /** Occupe toute la largeur disponible (par défaut pour md). */
  block?: boolean;
  style?: StyleProp<ViewStyle>;
  accessibilityHint?: string;
};

// Bouton unique de l'application : variantes de ton, état de chargement, icône optionnelle.
export function Button({
  label,
  onPress,
  variant = "primary",
  size = "md",
  icon,
  loading = false,
  disabled = false,
  block,
  style,
  accessibilityHint,
}: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const isBlock = block ?? size === "md";
  const inactive = disabled || loading;

  const palette = {
    primary: { bg: theme.colors.primary, border: theme.colors.primary, fg: theme.colors.onPrimary },
    secondary: { bg: theme.colors.card, border: theme.colors.borderStrong, fg: theme.colors.text },
    ghost: { bg: "transparent", border: "transparent", fg: theme.colors.primary },
    danger: { bg: theme.colors.danger, border: theme.colors.danger, fg: theme.colors.onDanger },
    dangerGhost: { bg: theme.colors.dangerSoft, border: "transparent", fg: theme.colors.danger },
  }[variant];

  return (
    <Pressable
      onPress={onPress}
      disabled={inactive}
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityHint={accessibilityHint}
      accessibilityState={{ disabled: inactive, busy: loading }}
      style={[
        styles.base,
        size === "sm" ? styles.sm : styles.md,
        { backgroundColor: palette.bg, borderColor: palette.border },
        isBlock ? styles.block : styles.inline,
        inactive && styles.inactive,
        style,
      ]}
    >
      {loading ? (
        <ActivityIndicator size="small" color={palette.fg} />
      ) : (
        <View style={styles.content}>
          {icon ? <Icon name={icon} size={size === "sm" ? 16 : 18} color={palette.fg} /> : null}
          <Text style={[styles.label, size === "sm" && styles.labelSm, { color: palette.fg }]} numberOfLines={1}>
            {label}
          </Text>
        </View>
      )}
    </Pressable>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    base: {
      borderWidth: 1,
      borderRadius: theme.radius.md,
      alignItems: "center",
      justifyContent: "center",
    },
    md: {
      minHeight: theme.touch.comfortable,
      paddingHorizontal: theme.spacing.lg,
    },
    sm: {
      minHeight: 36,
      paddingHorizontal: theme.spacing.md,
      borderRadius: theme.radius.sm,
    },
    block: {
      alignSelf: "stretch",
    },
    inline: {
      alignSelf: "flex-start",
    },
    inactive: {
      opacity: 0.5,
    },
    content: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
    },
    label: {
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    labelSm: {
      fontSize: theme.font.size.sm,
    },
  });
