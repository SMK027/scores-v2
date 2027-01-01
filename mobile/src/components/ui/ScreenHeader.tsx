import { useMemo } from "react";
import type { ReactNode } from "react";
import { StyleSheet, View } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { IconButton } from "./IconButton";
import { Text } from "./Typography";

type Props = {
  title: string;
  subtitle?: string | null;
  /** Bouton retour : présent sur les écrans empilés, absent à la racine d'un onglet. */
  onBack?: () => void;
  backLabel?: string;
  /** Actions à droite (IconButton…). */
  actions?: ReactNode;
  /** Petit libellé au-dessus du titre (nom de l'espace dans une section…). */
  eyebrow?: string | null;
};

// En-tête unique : grand titre à la racine d'un onglet, titre compact avec retour ailleurs.
export function ScreenHeader({ title, subtitle, onBack, backLabel = "Retour", actions, eyebrow }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const large = !onBack;

  return (
    <View style={[styles.header, large ? styles.headerLarge : styles.headerCompact]}>
      {onBack ? <IconButton icon="chevron-back" label={backLabel} onPress={onBack} variant="ghost" /> : null}
      <View style={styles.texts}>
        {eyebrow ? (
          <Text style={styles.eyebrow} numberOfLines={1}>
            {eyebrow}
          </Text>
        ) : null}
        <Text style={large ? styles.titleLarge : styles.titleCompact} numberOfLines={large ? 2 : 1} accessibilityRole="header">
          {title}
        </Text>
        {subtitle ? (
          <Text style={styles.subtitle} numberOfLines={2}>
            {subtitle}
          </Text>
        ) : null}
      </View>
      {actions ? <View style={styles.actions}>{actions}</View> : null}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    header: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
      paddingHorizontal: theme.spacing.lg,
      backgroundColor: theme.colors.background,
    },
    headerLarge: {
      paddingTop: theme.spacing.lg,
      paddingBottom: theme.spacing.md,
    },
    headerCompact: {
      paddingLeft: theme.spacing.sm,
      paddingVertical: theme.spacing.sm,
      minHeight: 56,
    },
    texts: {
      flex: 1,
      gap: 2,
    },
    eyebrow: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.xs,
      textTransform: "uppercase",
      letterSpacing: 0.6,
    },
    titleLarge: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.xxxl,
      lineHeight: 34,
    },
    titleCompact: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.lg,
    },
    subtitle: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
    },
    actions: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
    },
  });
