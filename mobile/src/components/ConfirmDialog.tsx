import { Modal, StyleSheet, View } from "react-native";
import { useMemo } from "react";
import { Button } from "./ui/Button";
import { Text } from "./ui/Typography";
import { useAppTheme } from "../context/ThemeContext";
import type { AppTheme } from "../styles";

type Props = {
  visible: boolean;
  title: string;
  message: string;
  confirmText?: string;
  cancelText?: string;
  destructive?: boolean;
  onCancel: () => void;
  onConfirm: () => void;
};

export function ConfirmDialog({
  visible,
  title,
  message,
  confirmText = "Confirmer",
  cancelText = "Annuler",
  destructive = false,
  onCancel,
  onConfirm,
}: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onCancel} statusBarTranslucent>
      <View style={styles.overlay}>
        <View style={styles.card} accessibilityViewIsModal>
          <Text style={styles.title} accessibilityRole="header">{title}</Text>
          <Text style={styles.message}>{message}</Text>

          <View style={styles.actionsRow}>
            <Button label={cancelText} variant="secondary" onPress={onCancel} block={false} style={styles.action} />
            <Button
              label={confirmText}
              variant={destructive ? "danger" : "primary"}
              onPress={onConfirm}
              block={false}
              style={styles.action}
            />
          </View>
        </View>
      </View>
    </Modal>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    overlay: {
      flex: 1,
      backgroundColor: theme.colors.overlay,
      alignItems: "center",
      justifyContent: "center",
      paddingHorizontal: theme.spacing.xl,
    },
    card: {
      width: "100%",
      maxWidth: 400,
      backgroundColor: theme.colors.card,
      borderRadius: theme.radius.xl,
      padding: theme.spacing.xl,
      ...theme.shadow.strong,
    },
    title: {
      color: theme.colors.text,
      fontSize: theme.font.size.lg,
      fontFamily: theme.font.family.bold,
      marginBottom: theme.spacing.sm,
    },
    message: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.md,
      lineHeight: 22,
    },
    actionsRow: {
      flexDirection: "row",
      justifyContent: "flex-end",
      gap: theme.spacing.sm,
      marginTop: theme.spacing.xl,
    },
    action: {
      flexGrow: 1,
      flexBasis: 0,
    },
  });
