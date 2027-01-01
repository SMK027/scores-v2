import { useMemo } from "react";
import { StyleSheet, View } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Icon } from "./Icon";
import type { IconName } from "./Icon";
import { Pressable } from "./Pressable";
import { Text } from "./Typography";

export type StatItem = {
  label: string;
  value: string | number;
  icon?: IconName;
  accent?: boolean;
  onPress?: () => void;
};

// Rangée de chiffres clés dans une seule carte, séparés par des filets.
export function StatGrid({ items }: { items: StatItem[] }) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  return (
    <View style={styles.card}>
      {items.map((item, index) => {
        const content = (
          <>
            {item.icon ? <Icon name={item.icon} size={16} color={item.accent ? theme.colors.primary : theme.colors.mutedText} /> : null}
            <Text style={[styles.value, item.accent && styles.valueAccent]} numberOfLines={1} adjustsFontSizeToFit>
              {item.value}
            </Text>
            <Text style={styles.label} numberOfLines={2}>
              {item.label}
            </Text>
          </>
        );
        const cellStyle = [styles.cell, index > 0 && styles.cellDivider];
        return item.onPress ? (
          <Pressable key={item.label} style={cellStyle} onPress={item.onPress} accessibilityRole="button" accessibilityLabel={`${item.value} ${item.label}`}>
            {content}
          </Pressable>
        ) : (
          <View key={item.label} style={cellStyle} accessible accessibilityLabel={`${item.value} ${item.label}`}>
            {content}
          </View>
        );
      })}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    card: {
      flexDirection: "row",
      backgroundColor: theme.colors.card,
      borderWidth: 1,
      borderColor: theme.colors.border,
      borderRadius: theme.radius.lg,
      ...theme.shadow.card,
    },
    cell: {
      flex: 1,
      alignItems: "center",
      gap: 2,
      paddingVertical: theme.spacing.md,
      paddingHorizontal: theme.spacing.xs,
    },
    cellDivider: {
      borderLeftWidth: StyleSheet.hairlineWidth,
      borderLeftColor: theme.colors.border,
    },
    value: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.xl,
    },
    valueAccent: {
      color: theme.colors.primary,
    },
    label: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
      textAlign: "center",
    },
  });
