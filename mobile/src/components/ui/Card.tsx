import { useMemo } from "react";
import type { ReactNode } from "react";
import { StyleSheet, View } from "react-native";
import type { StyleProp, ViewStyle } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Pressable } from "./Pressable";

type Props = {
  children: ReactNode;
  onPress?: () => void;
  /** Sans marge intérieure : pour une carte qui empile des ListRow. */
  flush?: boolean;
  /** Mise en avant (résultat de recherche ciblé, élément sélectionné). */
  highlighted?: boolean;
  style?: StyleProp<ViewStyle>;
  accessibilityLabel?: string;
};

// Surface de base : fond carte, bordure fine, rayon lg.
export function Card({ children, onPress, flush = false, highlighted = false, style, accessibilityLabel }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const composed = [styles.card, flush ? styles.flush : styles.padded, highlighted && styles.highlighted, style];

  if (onPress) {
    return (
      <Pressable style={composed} onPress={onPress} accessibilityRole="button" accessibilityLabel={accessibilityLabel}>
        {children}
      </Pressable>
    );
  }

  return <View style={composed}>{children}</View>;
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    card: {
      backgroundColor: theme.colors.card,
      borderWidth: 1,
      borderColor: theme.colors.border,
      borderRadius: theme.radius.lg,
      overflow: "hidden",
      ...theme.shadow.card,
    },
    padded: {
      padding: theme.spacing.lg,
      gap: theme.spacing.sm,
    },
    flush: {
      padding: 0,
    },
    highlighted: {
      borderColor: theme.colors.primary,
      borderWidth: 2,
    },
  });
