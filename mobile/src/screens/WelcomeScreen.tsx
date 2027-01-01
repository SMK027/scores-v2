import { useMemo } from "react";
import { Linking, StyleSheet, View } from "react-native";
import { Pressable } from "../components/ui/Pressable";
import { Button, Icon } from "../components/ui";
import { Text } from "../components/ui/Typography";
import { REGISTER_URL, TERMS_URL } from "../config/constants";
import { useAppTheme } from "../context/ThemeContext";
import { useSiteStatus } from "../context/SiteStatusContext";
import type { AppTheme } from "../styles";

type Props = {
  onLoginPress: () => void;
  onRefereePress: () => void;
};

export function WelcomeScreen({ onLoginPress, onRefereePress }: Props) {
  const { theme } = useAppTheme();
  const { isFeatureEnabled } = useSiteStatus();
  const refereeEnabled = isFeatureEnabled("competitions");
  const registrationEnabled = isFeatureEnabled("registration");
  const styles = useMemo(() => createStyles(theme), [theme]);

  const openRegister = async () => {
    await Linking.openURL(REGISTER_URL);
  };

  const openTerms = async () => {
    await Linking.openURL(TERMS_URL);
  };

  return (
    <View style={styles.container}>
      {/* Hero */}
      <View style={styles.hero}>
        <View style={styles.logoWrap}>
          <View style={styles.logoCircle}>
            <Text style={styles.logoGlyph}>#</Text>
          </View>
          <View style={styles.logoPulse} />
        </View>
        <Text style={styles.appName}>Scores</Text>
        <Text style={styles.tagline}>Gérez vos parties de jeux en toute simplicité.</Text>

        <View style={styles.featureRow}>
          <View style={styles.featurePill}>
            <Icon name="trophy-outline" size={15} color={theme.colors.primary} />
            <Text style={styles.featurePillText}>Classements</Text>
          </View>
          <View style={styles.featurePill}>
            <Icon name="game-controller-outline" size={15} color={theme.colors.primary} />
            <Text style={styles.featurePillText}>Parties</Text>
          </View>
          <View style={styles.featurePill}>
            <Icon name="people-outline" size={15} color={theme.colors.primary} />
            <Text style={styles.featurePillText}>Espaces</Text>
          </View>
        </View>
      </View>

      {/* Actions */}
      <View style={styles.actions}>
        <Button label="Se connecter" onPress={onLoginPress} />

        {registrationEnabled ? <Button label="Créer un compte" variant="secondary" icon="open-outline" onPress={() => void openRegister()} /> : null}

        {refereeEnabled ? (
          <>
            <View style={styles.dividerRow}>
              <View style={styles.dividerLine} />
              <Text style={styles.dividerText}>Accès spécial</Text>
              <View style={styles.dividerLine} />
            </View>

            <Button label="Accéder à l'arbitrage" variant="secondary" icon="flag-outline" onPress={onRefereePress} />
          </>
        ) : null}

        <Pressable style={styles.termsButton} onPress={openTerms}>
          <Text style={styles.termsText}>Conditions d'utilisation</Text>
        </Pressable>
      </View>
    </View>
  );
}

const createStyles = (theme: AppTheme) => StyleSheet.create({
  container: {
    flex: 1,
    paddingHorizontal: 24,
    paddingTop: 16,
    paddingBottom: 20,
    justifyContent: "space-between",
    backgroundColor: theme.colors.background,
  },

  /* Hero */
  hero: {
    flex: 1,
    alignItems: "center",
    justifyContent: "center",
    paddingVertical: 24,
  },
  logoWrap: {
    position: "relative",
    alignItems: "center",
    justifyContent: "center",
    marginBottom: 20,
  },
  logoCircle: {
    width: 88,
    height: 88,
    borderRadius: 44,
    backgroundColor: theme.colors.brand,
    alignItems: "center",
    justifyContent: "center",
    shadowColor: theme.colors.brand,
    shadowOpacity: 0.35,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 6 },
    elevation: 8,
  },
  logoPulse: {
    position: "absolute",
    width: 108,
    height: 108,
    borderRadius: 54,
    backgroundColor: theme.colors.brandSoft,
    zIndex: -1,
  },
  logoGlyph: {
    color: theme.colors.onPrimary,
    fontSize: 40,
    fontFamily: theme.font.family.heavy,
  },
  appName: {
    fontSize: theme.font.size.xxxl,
    fontFamily: theme.font.family.heavy,
    color: theme.colors.text,
    letterSpacing: -0.5,
  },
  tagline: {
    marginTop: 10,
    fontSize: theme.font.size.md,
    lineHeight: theme.font.lineHeight.relaxed,
    color: theme.colors.mutedText,
    textAlign: "center",
    maxWidth: 260,
  },
  featureRow: {
    flexDirection: "row",
    gap: 8,
    marginTop: 20,
    flexWrap: "wrap",
    justifyContent: "center",
  },
  featurePill: {
    flexDirection: "row",
    alignItems: "center",
    gap: 6,
    backgroundColor: theme.colors.card,
    borderRadius: theme.radius.pill,
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderWidth: 1,
    borderColor: theme.colors.border,
    ...theme.shadow.sm,
  },
  featurePillText: {
    color: theme.colors.text,
    fontSize: theme.font.size.sm,
    fontFamily: theme.font.family.semibold,
  },

  /* Actions */
  actions: {
    gap: 10,
    paddingBottom: 4,
  },
  dividerRow: {
    flexDirection: "row",
    alignItems: "center",
    gap: 10,
    marginVertical: 2,
  },
  dividerLine: {
    flex: 1,
    height: 1,
    backgroundColor: theme.colors.border,
  },
  dividerText: {
    color: theme.colors.mutedText,
    fontSize: theme.font.size.xs,
    fontFamily: theme.font.family.semibold,
    textTransform: "uppercase",
    letterSpacing: 0.8,
  },
  termsButton: {
    alignItems: "center",
    paddingVertical: 6,
  },
  termsText: {
    color: theme.colors.mutedText,
    fontSize: theme.font.size.sm,
    fontFamily: theme.font.family.medium,
    textDecorationLine: "underline",
  },
});
