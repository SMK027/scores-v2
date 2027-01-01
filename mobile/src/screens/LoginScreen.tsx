import { useMemo, useRef, useState } from "react";
import { Linking, StyleSheet, View } from "react-native";
import { Button, Card, IconButton, InlineAlert, Pressable, Screen, ScreenHeader, Text, TextField } from "../components/ui";
import type { TextInput } from "../components/ui";
import { ApiError, login, loginTwoFactor } from "../services/api";
import { FORGOT_PASSWORD_URL, REGISTER_URL, TERMS_URL } from "../config/constants";
import type { User } from "../types/api";
import { useAppTheme } from "../context/ThemeContext";
import { useSiteStatus } from "../context/SiteStatusContext";
import type { AppTheme } from "../styles";

type Props = {
  onBack: () => void;
  onLoginSuccess: (payload: { token: string; user: User }) => void;
};

export function LoginScreen({ onBack, onLoginSuccess }: Props) {
  const { theme } = useAppTheme();
  const registrationEnabled = useSiteStatus().isFeatureEnabled("registration");
  const styles = useMemo(() => createStyles(theme), [theme]);
  const passwordRef = useRef<TextInput>(null);

  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [showPassword, setShowPassword] = useState(false);
  // Double authentification : jeton de défi reçu après le mot de passe (valable 5 minutes).
  const [challengeToken, setChallengeToken] = useState<string | null>(null);
  const [code, setCode] = useState("");

  const submit = async () => {
    try {
      setLoading(true);
      setError(null);
      if (challengeToken) {
        onLoginSuccess(await loginTwoFactor(challengeToken, code.trim()));
        return;
      }
      const payload = await login(email.trim(), password);
      if (payload.two_factor_required) {
        setChallengeToken(payload.challenge_token);
        setCode("");
        return;
      }
      onLoginSuccess(payload);
    } catch (err) {
      if (challengeToken && err instanceof ApiError && err.status === 401 && /expir/i.test(err.message)) {
        setChallengeToken(null);
      }
      setError(err instanceof ApiError ? err.message : "Impossible de se connecter pour le moment.");
    } finally {
      setLoading(false);
    }
  };

  return (
    <Screen keyboard header={<ScreenHeader title="" onBack={onBack} />}>
      <View style={styles.hero}>
        <View style={styles.logo}>
          <Text style={styles.logoGlyph}>#</Text>
        </View>
        <Text style={styles.title}>{challengeToken ? "Vérification" : "Connexion"}</Text>
        <Text style={styles.subtitle}>
          {challengeToken
            ? "Saisissez le code à 6 chiffres de votre application d'authentification, ou l'un de vos codes de secours."
            : "Accédez à vos espaces et parties."}
        </Text>
      </View>

      {error ? <InlineAlert message={error} /> : null}

      <Card>
        {challengeToken ? (
          <>
            <TextField
              label="Code de double authentification"
              value={code}
              onChangeText={setCode}
              autoCapitalize="characters"
              autoComplete="one-time-code"
              textContentType="oneTimeCode"
              maxLength={11}
              autoFocus
              placeholder="123456"
              onSubmitEditing={() => void submit()}
              style={styles.code}
            />
            <Button label="Vérifier" loading={loading} disabled={code.trim() === ""} onPress={() => void submit()} />
            <Button
              label="Revenir au mot de passe"
              variant="ghost"
              onPress={() => {
                setChallengeToken(null);
                setError(null);
              }}
            />
          </>
        ) : (
          <>
            <TextField
              label="Adresse e-mail"
              icon="mail-outline"
              value={email}
              onChangeText={setEmail}
              keyboardType="email-address"
              autoCapitalize="none"
              autoComplete="email"
              placeholder="vous@exemple.com"
              returnKeyType="next"
              onSubmitEditing={() => passwordRef.current?.focus()}
            />
            <TextField
              ref={passwordRef}
              label="Mot de passe"
              icon="lock-closed-outline"
              value={password}
              onChangeText={setPassword}
              secureTextEntry={!showPassword}
              autoComplete="password"
              placeholder="••••••••"
              returnKeyType="go"
              onSubmitEditing={() => void submit()}
              trailing={
                <IconButton
                  icon={showPassword ? "eye-off-outline" : "eye-outline"}
                  label={showPassword ? "Masquer le mot de passe" : "Afficher le mot de passe"}
                  variant="ghost"
                  size={36}
                  onPress={() => setShowPassword((current) => !current)}
                />
              }
            />
            <Pressable style={styles.forgot} onPress={() => void Linking.openURL(FORGOT_PASSWORD_URL)} accessibilityRole="link" hitSlop={8}>
              <Text style={styles.link}>Mot de passe oublié ?</Text>
            </Pressable>
            <Button label="Se connecter" loading={loading} disabled={!email.trim() || !password} onPress={() => void submit()} />
          </>
        )}
      </Card>

      {registrationEnabled && !challengeToken ? (
        <View style={styles.register}>
          <Text style={styles.muted}>Pas encore de compte ?</Text>
          <Button label="Créer un compte" variant="secondary" icon="open-outline" onPress={() => void Linking.openURL(REGISTER_URL)} />
        </View>
      ) : null}

      <Pressable style={styles.terms} onPress={() => void Linking.openURL(TERMS_URL)} accessibilityRole="link">
        <Text style={styles.termsText}>Conditions d'utilisation</Text>
      </Pressable>
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    hero: {
      alignItems: "center",
      gap: theme.spacing.sm,
      paddingVertical: theme.spacing.md,
    },
    logo: {
      width: 56,
      height: 56,
      borderRadius: theme.radius.lg,
      backgroundColor: theme.colors.primary,
      alignItems: "center",
      justifyContent: "center",
      marginBottom: theme.spacing.xs,
    },
    logoGlyph: {
      color: theme.colors.onPrimary,
      fontFamily: theme.font.family.bold,
      fontSize: 28,
    },
    title: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.xxl,
    },
    subtitle: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.md,
      textAlign: "center",
      lineHeight: 22,
      maxWidth: 320,
    },
    code: {
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.xl,
      letterSpacing: 4,
      textAlign: "center",
    },
    forgot: {
      alignSelf: "flex-end",
      paddingVertical: theme.spacing.xs,
    },
    link: {
      color: theme.colors.primary,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.sm,
    },
    register: {
      gap: theme.spacing.sm,
      alignItems: "stretch",
    },
    muted: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      textAlign: "center",
    },
    terms: {
      alignSelf: "center",
      padding: theme.spacing.sm,
    },
    termsText: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
      textDecorationLine: "underline",
    },
  });
