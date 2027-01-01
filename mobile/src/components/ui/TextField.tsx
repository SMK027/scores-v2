import { forwardRef, useMemo, useState } from "react";
import type { ReactNode } from "react";
import { StyleSheet, View } from "react-native";
import type { TextInputProps } from "react-native";
import { useAppTheme } from "../../context/ThemeContext";
import type { AppTheme } from "../../styles";
import { Icon } from "./Icon";
import type { IconName } from "./Icon";
import { Text, TextInput } from "./Typography";

type Props = TextInputProps & {
  label?: string;
  hint?: string;
  error?: string | null;
  icon?: IconName;
  /** Compteur « n / max » sous le champ (maxLength requis). */
  showCount?: boolean;
  /** Accessoire à droite dans le champ (bouton afficher le mot de passe…). */
  trailing?: ReactNode;
};

// Champ de saisie avec libellé, aide, erreur et bordure d'accent au focus.
export const TextField = forwardRef<TextInput, Props>(function TextField(
  { label, hint, error, icon, showCount = false, trailing, style, multiline, onFocus, onBlur, value, maxLength, ...props },
  ref
) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const [focused, setFocused] = useState(false);

  return (
    <View style={styles.wrap}>
      {label ? <Text style={styles.label}>{label}</Text> : null}
      <View style={[styles.field, multiline && styles.fieldMultiline, focused && styles.fieldFocused, !!error && styles.fieldError]}>
        {icon ? <Icon name={icon} size={18} color={theme.colors.mutedText} /> : null}
        <TextInput
          ref={ref}
          value={value}
          maxLength={maxLength}
          multiline={multiline}
          textAlignVertical={multiline ? "top" : "center"}
          placeholderTextColor={theme.colors.mutedText}
          selectionColor={theme.colors.primary}
          cursorColor={theme.colors.primary}
          underlineColorAndroid="transparent"
          accessibilityLabel={label ?? props.placeholder}
          onFocus={(event) => {
            setFocused(true);
            onFocus?.(event);
          }}
          onBlur={(event) => {
            setFocused(false);
            onBlur?.(event);
          }}
          style={[styles.input, multiline && styles.inputMultiline, style]}
          {...props}
        />
        {trailing}
      </View>
      {error ? (
        <Text style={styles.error} accessibilityRole="alert">
          {error}
        </Text>
      ) : hint || (showCount && maxLength) ? (
        <View style={styles.metaRow}>
          <Text style={styles.hint}>{hint ?? ""}</Text>
          {showCount && maxLength ? (
            <Text style={styles.hint}>
              {(value ?? "").length} / {maxLength}
            </Text>
          ) : null}
        </View>
      ) : null}
    </View>
  );
});

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    wrap: {
      gap: 6,
    },
    label: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.sm,
    },
    field: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
      minHeight: theme.touch.comfortable,
      paddingHorizontal: theme.spacing.md,
      borderRadius: theme.radius.md,
      borderWidth: 1,
      borderColor: theme.colors.border,
      backgroundColor: theme.colors.card,
    },
    fieldMultiline: {
      alignItems: "flex-start",
      paddingVertical: theme.spacing.sm,
    },
    fieldFocused: {
      borderColor: theme.colors.primary,
    },
    fieldError: {
      borderColor: theme.colors.danger,
    },
    input: {
      flex: 1,
      color: theme.colors.text,
      fontSize: theme.font.size.md,
      paddingVertical: theme.spacing.sm,
    },
    inputMultiline: {
      minHeight: 88,
    },
    metaRow: {
      flexDirection: "row",
      justifyContent: "space-between",
      gap: theme.spacing.sm,
    },
    hint: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    error: {
      color: theme.colors.danger,
      fontSize: theme.font.size.xs,
      fontFamily: theme.font.family.medium,
    },
  });
