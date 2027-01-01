import { useMemo } from "react";
import { StyleSheet, View } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Button } from "./Button";
import { Icon } from "./Icon";
import type { IconName } from "./Icon";
import { Text } from "./Typography";

type Props = {
  icon?: IconName;
  title: string;
  message?: string;
  actionLabel?: string;
  onAction?: () => void;
};

// État vide d'une liste : icône, titre, explication, action pour en sortir.
export function EmptyState({ icon = "file-tray-outline", title, message, actionLabel, onAction }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  return (
    <View style={styles.wrap}>
      <View style={styles.iconWrap}>
        <Icon name={icon} size={26} color={theme.colors.mutedText} />
      </View>
      <Text style={styles.title}>{title}</Text>
      {message ? <Text style={styles.message}>{message}</Text> : null}
      {actionLabel && onAction ? <Button label={actionLabel} onPress={onAction} block={false} style={styles.action} /> : null}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    wrap: {
      alignItems: "center",
      paddingVertical: theme.spacing.xl,
      paddingHorizontal: theme.spacing.lg,
      gap: theme.spacing.sm,
    },
    iconWrap: {
      width: 56,
      height: 56,
      borderRadius: 28,
      backgroundColor: theme.colors.backgroundSoft,
      alignItems: "center",
      justifyContent: "center",
      marginBottom: theme.spacing.xs,
    },
    title: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
      textAlign: "center",
    },
    message: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      lineHeight: 20,
      textAlign: "center",
      maxWidth: 320,
    },
    action: {
      alignSelf: "center",
      marginTop: theme.spacing.sm,
    },
  });
