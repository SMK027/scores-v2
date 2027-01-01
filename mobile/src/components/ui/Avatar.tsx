import { useMemo } from "react";
import { Image, StyleSheet, View } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Text } from "./Typography";

type Props = {
  uri?: string | null;
  /** Texte de repli (initiales) si pas d'image. */
  label: string;
  size?: number;
  /** Carré arrondi (espaces) au lieu d'un cercle (personnes). */
  square?: boolean;
};

export function Avatar({ uri, label, size = 40, square = false }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const radius = square ? Math.round(size * 0.28) : size / 2;

  return (
    <View style={[styles.wrap, { width: size, height: size, borderRadius: radius }]} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      {uri ? (
        <Image source={{ uri }} style={{ width: size, height: size, borderRadius: radius }} />
      ) : (
        <Text style={[styles.text, { fontSize: Math.max(12, Math.round(size * 0.36)) }]} numberOfLines={1}>
          {label.slice(0, 2).toUpperCase()}
        </Text>
      )}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    wrap: {
      alignItems: "center",
      justifyContent: "center",
      backgroundColor: theme.colors.primarySoft,
      overflow: "hidden",
    },
    text: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.bold,
    },
  });
