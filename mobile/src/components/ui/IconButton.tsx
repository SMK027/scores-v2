import { useMemo } from "react";
import { StyleSheet, View } from "react-native";
import type { StyleProp, ViewStyle } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Icon } from "./Icon";
import type { IconName } from "./Icon";
import { Pressable } from "./Pressable";
import { Text } from "./Typography";

type Props = {
  icon: IconName;
  /** Nom accessible obligatoire : le bouton n'a pas de texte visible. */
  label: string;
  onPress: () => void;
  badge?: number;
  size?: number;
  variant?: "outline" | "ghost" | "primary";
  style?: StyleProp<ViewStyle>;
};

// Bouton icône : 40 pt visibles, zone tactile portée à 48 pt par hitSlop.
export function IconButton({ icon, label, onPress, badge = 0, size = 40, variant = "outline", style }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const slop = Math.max(0, (theme.touch.comfortable - size) / 2);
  const color = variant === "primary" ? theme.colors.onPrimary : theme.colors.text;
  const badgeText = badge > 99 ? "99+" : String(badge);

  return (
    <Pressable
      onPress={onPress}
      hitSlop={slop}
      accessibilityRole="button"
      accessibilityLabel={badge > 0 ? `${label}, ${badgeText} non lue${badge > 1 ? "s" : ""}` : label}
      style={[
        styles.base,
        { width: size, height: size, borderRadius: size / 2 },
        variant === "outline" && styles.outline,
        variant === "primary" && styles.primary,
        style,
      ]}
    >
      <Icon name={icon} size={Math.round(size * 0.5)} color={color} />
      {badge > 0 ? (
        <View style={styles.badge}>
          <Text style={styles.badgeText} numberOfLines={1}>{badgeText}</Text>
        </View>
      ) : null}
    </Pressable>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    base: {
      alignItems: "center",
      justifyContent: "center",
    },
    outline: {
      backgroundColor: theme.colors.card,
      borderWidth: 1,
      borderColor: theme.colors.border,
    },
    primary: {
      backgroundColor: theme.colors.primary,
    },
    badge: {
      position: "absolute",
      top: -2,
      right: -2,
      minWidth: 18,
      height: 18,
      paddingHorizontal: 4,
      borderRadius: 9,
      backgroundColor: theme.colors.danger,
      borderWidth: 2,
      borderColor: theme.colors.background,
      alignItems: "center",
      justifyContent: "center",
    },
    badgeText: {
      color: theme.colors.onDanger,
      fontSize: 10,
      lineHeight: 12,
      fontFamily: theme.font.family.bold,
    },
  });
