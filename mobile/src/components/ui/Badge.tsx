import { useMemo } from "react";
import { StyleSheet, View } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { toneColors } from "./ListRow";
import type { Tone } from "./ListRow";
import { Text } from "./Typography";

type Props = {
  label: string;
  tone?: Tone;
  /** Pastille colorée devant le libellé (statut « en direct »…). */
  dot?: boolean;
};

// Pastille de statut compacte.
export function Badge({ label, tone = "neutral", dot = false }: Props) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const colors = toneColors(theme, tone);

  return (
    <View style={[styles.badge, { backgroundColor: colors.bg }]}>
      {dot ? <View style={[styles.dot, { backgroundColor: colors.fg }]} /> : null}
      <Text style={[styles.text, { color: colors.fg }]} numberOfLines={1}>
        {label}
      </Text>
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    badge: {
      flexDirection: "row",
      alignItems: "center",
      gap: 6,
      alignSelf: "flex-start",
      borderRadius: theme.radius.pill,
      paddingHorizontal: 10,
      paddingVertical: 4,
    },
    dot: {
      width: 6,
      height: 6,
      borderRadius: 3,
    },
    text: {
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.xs,
    },
  });
