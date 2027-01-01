import { useMemo } from "react";
import type { ReactNode } from "react";
import { StyleSheet, View } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Pressable } from "./Pressable";
import { Text } from "./Typography";

type Props = {
  title?: string;
  /** Lien à droite du titre (« Tout voir »…). */
  actionLabel?: string;
  onAction?: () => void;
  hint?: string;
  children: ReactNode;
};

// Bloc titré d'un écran : petit titre, lien optionnel, contenu.
export function Section({ title, actionLabel, onAction, hint, children }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  return (
    <View style={styles.section}>
      {title ? (
        <View style={styles.headerRow}>
          <Text style={styles.title} accessibilityRole="header">
            {title}
          </Text>
          {actionLabel && onAction ? (
            <Pressable onPress={onAction} hitSlop={10} accessibilityRole="button">
              <Text style={styles.action}>{actionLabel}</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}
      {hint ? <Text style={styles.hint}>{hint}</Text> : null}
      {children}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    section: {
      gap: theme.spacing.sm,
    },
    headerRow: {
      flexDirection: "row",
      alignItems: "center",
      justifyContent: "space-between",
      paddingHorizontal: 2,
    },
    title: {
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.xs,
      textTransform: "uppercase",
      letterSpacing: 0.8,
    },
    action: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.sm,
    },
    hint: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      lineHeight: 18,
      paddingHorizontal: 2,
    },
  });
