import { useCallback, useEffect, useMemo, useState } from "react";
import { ActivityIndicator, StyleSheet, Switch, View } from "react-native";
import { Pressable } from "./ui/Pressable";
import { Text } from "./ui/Typography";
import { useAppTheme } from "../context/ThemeContext";
import { ApiError, fetchNotificationPreferences, updateNotificationPreferences } from "../services/api";
import type { AppTheme } from "../styles";
import type { NotificationChannel, NotificationPreferenceCategory } from "../types/api";

const CHANNELS: { key: NotificationChannel; label: string }[] = [
  { key: "in_app", label: "Appli" },
  { key: "push", label: "Push" },
  { key: "email", label: "Email" },
];

/**
 * Préférences de notification (catégorie × canal), enregistrées à chaque bascule.
 */
export function NotificationPreferencesCard({ token }: { token: string }) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const [categories, setCategories] = useState<NotificationPreferenceCategory[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [savingKey, setSavingKey] = useState<string | null>(null);

  const load = useCallback(async () => {
    setError(null);
    try {
      setCategories(await fetchNotificationPreferences(token));
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Préférences indisponibles.");
    }
  }, [token]);

  useEffect(() => {
    void load();
  }, [load]);

  const toggle = async (category: NotificationPreferenceCategory, channel: NotificationChannel, value: boolean) => {
    const next = { in_app: category.in_app, push: category.push, email: category.email, [channel]: value };
    const previous = categories;
    setCategories((list) => list?.map((item) => (item.key === category.key ? { ...item, ...next } : item)) ?? list);
    setSavingKey(category.key);
    try {
      setCategories(await updateNotificationPreferences(token, { [category.key]: next }));
      setError(null);
    } catch (e) {
      setCategories(previous);
      setError(e instanceof ApiError ? e.message : "Enregistrement impossible, réessayez.");
    } finally {
      setSavingKey(null);
    }
  };

  return (
    <View style={styles.card}>
      <Text style={styles.title} accessibilityRole="header">Notifications</Text>
      <Text style={styles.hint}>Par défaut, tout arrive dans l’appli ; push et email ne servent qu’aux invitations.</Text>
      {error ? (
        <View style={styles.error} accessibilityRole="alert">
          <Text style={styles.errorText}>{error}</Text>
          {categories === null ? (
            <Pressable onPress={() => void load()} accessibilityRole="button">
              <Text style={styles.retry}>Réessayer</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}
      {categories === null && !error ? <ActivityIndicator color={theme.colors.primary} /> : null}
      {categories?.map((category) => (
        <View key={category.key} style={styles.row}>
          <Text style={styles.label}>{category.label}</Text>
          <Text style={styles.help}>{category.help}</Text>
          <View style={styles.channels}>
            {CHANNELS.map((channel) => (
              <View key={channel.key} style={styles.channel}>
                <Switch
                  value={category[channel.key]}
                  disabled={savingKey === category.key}
                  onValueChange={(value) => void toggle(category, channel.key, value)}
                  trackColor={{ true: theme.colors.primary, false: theme.colors.border }}
                  accessibilityLabel={`${category.label} : ${channel.label}`}
                />
                <Text style={styles.channelLabel}>{channel.label}</Text>
              </View>
            ))}
          </View>
        </View>
      ))}
    </View>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    card: {
      backgroundColor: theme.colors.card,
      borderColor: theme.colors.border,
      borderWidth: 1,
      borderRadius: theme.radius.xl,
      padding: 20,
      ...theme.shadow.card,
    },
    title: {
      color: theme.colors.text,
      fontSize: theme.font.size.lg,
      fontFamily: theme.font.family.bold,
      marginBottom: 6,
    },
    hint: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      marginBottom: 10,
    },
    row: {
      paddingVertical: 12,
      borderTopWidth: 1,
      borderTopColor: theme.colors.border,
    },
    label: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.md,
    },
    help: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      marginTop: 2,
    },
    channels: {
      flexDirection: "row",
      justifyContent: "space-between",
      marginTop: 8,
    },
    channel: {
      flexDirection: "row",
      alignItems: "center",
      gap: 4,
      minHeight: 44,
    },
    channelLabel: {
      color: theme.colors.text,
      fontSize: theme.font.size.sm,
    },
    error: {
      backgroundColor: theme.colors.dangerSoft,
      borderRadius: theme.radius.md,
      padding: 10,
      marginBottom: 8,
      gap: 6,
    },
    errorText: {
      color: theme.colors.danger,
      fontSize: theme.font.size.sm,
    },
    retry: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.semibold,
    },
  });
