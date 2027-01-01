import { useMemo } from "react";
import { ScrollView, StyleSheet, View } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Icon } from "./Icon";
import type { IconName } from "./Icon";
import { Pressable } from "./Pressable";
import { Text } from "./Typography";

type ChipProps = {
  label: string;
  selected?: boolean;
  onPress?: () => void;
  icon?: IconName;
  /** Ajoute une croix : pour une puce retirable (joueur choisi, filtre actif). */
  removable?: boolean;
};

export function Chip({ label, selected = false, onPress, icon, removable = false }: ChipProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const fg = selected ? theme.colors.primary : theme.colors.text;

  return (
    <Pressable
      onPress={onPress}
      disabled={!onPress}
      accessibilityRole={removable ? "button" : "radio"}
      accessibilityState={{ selected }}
      accessibilityLabel={removable ? `Retirer ${label}` : label}
      style={[styles.chip, selected && styles.chipSelected]}
    >
      {icon ? <Icon name={icon} size={14} color={fg} /> : null}
      <Text style={[styles.text, { color: fg }, selected && styles.textSelected]} numberOfLines={1}>
        {label}
      </Text>
      {removable ? <Icon name="close" size={14} color={fg} /> : null}
    </Pressable>
  );
}

type Option<T extends string | number | null> = { value: T; label: string };

type ChipGroupProps<T extends string | number | null> = {
  options: ReadonlyArray<Option<T>>;
  value: T;
  onChange: (value: T) => void;
  /** Défilement horizontal sur une ligne au lieu d'un retour à la ligne. */
  scroll?: boolean;
};

// Choix unique parmi des puces (filtres, rôles, conditions de victoire…).
export function ChipGroup<T extends string | number | null>({ options, value, onChange, scroll = false }: ChipGroupProps<T>) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const chips = options.map((option) => (
    <Chip key={String(option.value)} label={option.label} selected={option.value === value} onPress={() => onChange(option.value)} />
  ));

  if (scroll) {
    return (
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.scrollRow} accessibilityRole="radiogroup">
        {chips}
      </ScrollView>
    );
  }

  return (
    <View style={styles.wrapRow} accessibilityRole="radiogroup">
      {chips}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    chip: {
      flexDirection: "row",
      alignItems: "center",
      gap: 6,
      minHeight: 36,
      paddingHorizontal: 14,
      borderRadius: theme.radius.pill,
      borderWidth: 1,
      borderColor: theme.colors.border,
      backgroundColor: theme.colors.card,
    },
    chipSelected: {
      borderColor: theme.colors.primary,
      backgroundColor: theme.colors.primarySoft,
    },
    text: {
      fontFamily: theme.font.family.medium,
      fontSize: theme.font.size.sm,
    },
    textSelected: {
      fontFamily: theme.font.family.semibold,
    },
    wrapRow: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    scrollRow: {
      gap: theme.spacing.sm,
      paddingRight: theme.spacing.lg,
    },
  });
