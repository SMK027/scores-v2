import { useMemo } from "react";
import { StyleSheet, View } from "react-native";
import { Icon, Text } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import type { AppTheme } from "../styles";

/** Encadré de conseils sous un formulaire de création. */
export function FormTips({ tips }: { tips: string[] }) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  return (
    <View style={styles.box}>
      <View style={styles.titleRow}>
        <Icon name="bulb-outline" size={16} color={theme.colors.info} />
        <Text style={styles.title}>Conseils</Text>
      </View>
      {tips.map((tip) => (
        <View key={tip} style={styles.row}>
          <View style={styles.dot} />
          <Text style={styles.text}>{tip}</Text>
        </View>
      ))}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    box: {
      backgroundColor: theme.colors.infoSoft,
      borderRadius: theme.radius.lg,
      padding: theme.spacing.lg,
      gap: theme.spacing.sm,
    },
    titleRow: {
      flexDirection: "row",
      alignItems: "center",
      gap: 6,
    },
    title: {
      color: theme.colors.info,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.sm,
    },
    row: {
      flexDirection: "row",
      gap: theme.spacing.sm,
    },
    dot: {
      width: 5,
      height: 5,
      borderRadius: 3,
      backgroundColor: theme.colors.info,
      marginTop: 8,
    },
    text: {
      flex: 1,
      color: theme.colors.text,
      fontSize: theme.font.size.sm,
      lineHeight: 20,
    },
  });
