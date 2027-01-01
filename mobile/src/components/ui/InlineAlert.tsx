import { useMemo } from "react";
import { StyleSheet, View } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Icon } from "./Icon";
import type { IconName } from "./Icon";
import { toneColors } from "./ListRow";
import { Pressable } from "./Pressable";
import { Text } from "./Typography";

type Props = {
  message: string;
  tone?: "danger" | "warning" | "info" | "success";
  actionLabel?: string;
  onAction?: () => void;
};

const ICONS: Record<NonNullable<Props["tone"]>, IconName> = {
  danger: "alert-circle-outline",
  warning: "warning-outline",
  info: "information-circle-outline",
  success: "checkmark-circle-outline",
};

// Message d'erreur ou d'information dans le flux d'un écran, avec action optionnelle.
export function InlineAlert({ message, tone = "danger", actionLabel, onAction }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const colors = toneColors(theme, tone);

  return (
    <View style={[styles.box, { backgroundColor: colors.bg }]} accessibilityRole="alert">
      <Icon name={ICONS[tone]} size={18} color={colors.fg} />
      <Text style={[styles.text, { color: colors.fg }]}>{message}</Text>
      {actionLabel && onAction ? (
        <Pressable onPress={onAction} hitSlop={8} accessibilityRole="button">
          <Text style={[styles.action, { color: colors.fg }]}>{actionLabel}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    box: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
      borderRadius: theme.radius.md,
      paddingHorizontal: theme.spacing.md,
      paddingVertical: 10,
    },
    text: {
      flex: 1,
      fontSize: theme.font.size.sm,
      lineHeight: 18,
    },
    action: {
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.sm,
      textDecorationLine: "underline",
    },
  });
