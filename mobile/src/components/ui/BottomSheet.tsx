import { Fragment, isValidElement, useMemo } from "react";
import type { ReactNode } from "react";
import { Modal, ScrollView, StyleSheet, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Pressable } from "./Pressable";
import { Text } from "./Typography";

type Props = {
  visible: boolean;
  title: string;
  onClose: () => void;
  children: ReactNode;
  /** Boutons fixés en bas de la feuille. */
  footer?: ReactNode;
};

// Feuille montante depuis le bas : filtres, choix secondaires.
export function BottomSheet({ visible, title, onClose, children, footer }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const insets = useSafeAreaInsets();

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose} statusBarTranslucent>
      <View style={styles.overlay}>
        <Pressable style={StyleSheet.absoluteFill} onPress={onClose} accessibilityRole="button" accessibilityLabel="Fermer" />
        <View style={[styles.sheet, { paddingBottom: Math.max(insets.bottom, theme.spacing.lg) }]}>
          <View style={styles.handle} />
          <Text style={styles.title} accessibilityRole="header">
            {title}
          </Text>
          <ScrollView style={styles.body} contentContainerStyle={styles.bodyContent} keyboardShouldPersistTaps="handled">
            {children}
          </ScrollView>
          {footer ? (
            <View style={styles.footer}>
              {/* Un seul élément (bouton « block », rangée de boutons) occupe toute la largeur ; un fragment garde ses enfants en ligne. */}
              {isValidElement(footer) && footer.type !== Fragment ? <View style={styles.footerItem}>{footer}</View> : footer}
            </View>
          ) : null}
        </View>
      </View>
    </Modal>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    overlay: {
      flex: 1,
      justifyContent: "flex-end",
      backgroundColor: theme.colors.overlay,
    },
    sheet: {
      maxHeight: "85%",
      backgroundColor: theme.colors.card,
      borderTopLeftRadius: theme.radius.xl,
      borderTopRightRadius: theme.radius.xl,
      paddingHorizontal: theme.spacing.lg,
      paddingTop: theme.spacing.sm,
      ...theme.shadow.strong,
    },
    handle: {
      alignSelf: "center",
      width: 40,
      height: 4,
      borderRadius: 2,
      backgroundColor: theme.colors.borderStrong,
      marginBottom: theme.spacing.md,
    },
    title: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.lg,
      marginBottom: theme.spacing.md,
    },
    body: {
      flexGrow: 0,
    },
    bodyContent: {
      gap: theme.spacing.lg,
      paddingBottom: theme.spacing.md,
    },
    footer: {
      flexDirection: "row",
      gap: theme.spacing.sm,
      paddingTop: theme.spacing.md,
    },
    footerItem: {
      flex: 1,
    },
  });
