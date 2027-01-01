import { useMemo } from "react";
import type { ReactNode } from "react";
import { ActivityIndicator, KeyboardAvoidingView, Platform, RefreshControl, ScrollView, StyleSheet, View } from "react-native";
import type { StyleProp, ViewStyle } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";

type Props = {
  header?: ReactNode;
  children?: ReactNode;
  /** false : le contenu gère son propre défilement (FlatList…). */
  scroll?: boolean;
  refreshing?: boolean;
  onRefresh?: () => void;
  /** Affiche un indicateur à la place du contenu. */
  loading?: boolean;
  /** Barre fixe en bas (bouton d'envoi d'un formulaire). */
  footer?: ReactNode;
  contentStyle?: StyleProp<ViewStyle>;
  /** Formulaires : évite que le clavier masque les champs (iOS). */
  keyboard?: boolean;
};

// Gabarit d'écran : en-tête fixe, contenu défilant avec marges et rythme vertical communs.
export function Screen({ header, children, scroll = true, refreshing = false, onRefresh, loading = false, footer, contentStyle, keyboard = false }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  let body: ReactNode;
  if (loading) {
    body = (
      <View style={styles.loading}>
        <ActivityIndicator color={theme.colors.primary} />
      </View>
    );
  } else if (scroll) {
    body = (
      <ScrollView
        style={styles.flex}
        contentContainerStyle={[styles.content, contentStyle]}
        keyboardShouldPersistTaps="handled"
        refreshControl={onRefresh ? <RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={theme.colors.primary} colors={[theme.colors.primary]} /> : undefined}
      >
        {children}
      </ScrollView>
    );
  } else {
    body = <View style={[styles.flex, contentStyle]}>{children}</View>;
  }

  const inner = (
    <>
      {header}
      {body}
      {footer ? <View style={styles.footer}>{footer}</View> : null}
    </>
  );

  if (keyboard) {
    return (
      <KeyboardAvoidingView style={styles.container} behavior={Platform.OS === "ios" ? "padding" : undefined}>
        {inner}
      </KeyboardAvoidingView>
    );
  }

  return <View style={styles.container}>{inner}</View>;
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    container: {
      flex: 1,
      backgroundColor: theme.colors.background,
    },
    flex: {
      flex: 1,
    },
    content: {
      paddingHorizontal: theme.spacing.lg,
      paddingTop: theme.spacing.sm,
      paddingBottom: theme.spacing.xxl,
      gap: theme.spacing.lg,
    },
    loading: {
      flex: 1,
      alignItems: "center",
      justifyContent: "center",
    },
    footer: {
      paddingHorizontal: theme.spacing.lg,
      paddingVertical: theme.spacing.md,
      borderTopWidth: StyleSheet.hairlineWidth,
      borderTopColor: theme.colors.border,
      backgroundColor: theme.colors.card,
      gap: theme.spacing.sm,
    },
  });
