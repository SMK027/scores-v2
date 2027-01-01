import { useCallback, useEffect, useMemo, useState } from "react";
import { Linking, StyleSheet, View } from "react-native";
import { Badge, BottomSheet, Button, Card, InlineAlert, ListRow, Screen, ScreenHeader, Section, Text, TextField } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { useNavigation } from "../navigation/Navigator";
import { ApiError } from "../services/api";
import { confirmTotp, deleteSecurityKey, disableTotp, fetchSecurity, regenerateRecoveryCodes, setupTotp } from "../services/features";
import type { AppTheme } from "../styles";
import type { SecurityKey, SecurityState } from "../types/features";
import { formatShortDate } from "./space/meta";

type PasswordAction = { title: string; confirmLabel: string; destructive?: boolean; run: (password: string) => Promise<SecurityState> };

const errorMessage = (err: unknown, fallback: string) => (err instanceof ApiError ? err.message : fallback);

/** Sécurité du compte : application d'authentification (TOTP), codes de secours, clés de sécurité. */
export function SecurityScreen({ token }: { token: string }) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();

  const [state, setState] = useState<SecurityState | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [recoveryCodes, setRecoveryCodes] = useState<string[] | null>(null);

  const [setup, setSetup] = useState<{ secret: string; uri: string } | null>(null);
  const [code, setCode] = useState("");
  const [busy, setBusy] = useState(false);

  const [pending, setPending] = useState<PasswordAction | null>(null);
  const [password, setPassword] = useState("");
  const [passwordError, setPasswordError] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      setError(null);
      setState(await fetchSecurity(token));
    } catch (err) {
      setError(errorMessage(err, "Impossible de charger la sécurité du compte."));
    }
  }, [token]);

  useEffect(() => {
    void load();
  }, [load]);

  const apply = (next: SecurityState, message: string) => {
    setState(next);
    setNotice(message);
    if (next.recovery_codes && next.recovery_codes.length > 0) {
      setRecoveryCodes(next.recovery_codes);
    }
  };

  const startSetup = async () => {
    setBusy(true);
    setError(null);
    try {
      setSetup(await setupTotp(token));
      setCode("");
    } catch (err) {
      setError(errorMessage(err, "Activation impossible."));
    } finally {
      setBusy(false);
    }
  };

  const submitCode = async () => {
    setBusy(true);
    setError(null);
    try {
      apply(await confirmTotp(token, code.replace(/\s/g, "")), "Application d'authentification activée.");
      setSetup(null);
    } catch (err) {
      setError(errorMessage(err, "Code refusé."));
    } finally {
      setBusy(false);
    }
  };

  const askPassword = (action: PasswordAction) => {
    setPassword("");
    setPasswordError(null);
    setPending(action);
  };

  const submitPassword = async () => {
    if (!pending) return;
    setBusy(true);
    setPasswordError(null);
    try {
      const next = await pending.run(password);
      apply(next, `${pending.title} : c'est fait.`);
      setPending(null);
    } catch (err) {
      setPasswordError(errorMessage(err, "Action impossible."));
    } finally {
      setBusy(false);
    }
  };

  const removeKey = (key: SecurityKey) =>
    askPassword({
      title: `Retirer la clé « ${key.name} »`,
      confirmLabel: "Retirer",
      destructive: true,
      run: (pwd) => deleteSecurityKey(token, key.id, pwd),
    });

  const status = state?.status;

  return (
    <Screen header={<ScreenHeader title="Sécurité du compte" onBack={nav.pop} />} loading={!state && !error} keyboard>
      {error ? <InlineAlert message={error} actionLabel={!state ? "Réessayer" : undefined} onAction={!state ? () => void load() : undefined} /> : null}
      {notice ? <InlineAlert tone="success" message={notice} /> : null}
      {state?.required && status && !status.totp && status.keys === 0 ? (
        <InlineAlert tone="warning" message="La double authentification est obligatoire pour votre rôle : activez au moins un facteur." />
      ) : null}

      {recoveryCodes ? (
        <Section title="Vos codes de secours">
          <Card highlighted>
            <Text style={styles.muted}>
              Notez-les maintenant : ils ne seront plus affichés. Chaque code permet une connexion si vous perdez votre téléphone.
            </Text>
            <View style={styles.codes}>
              {recoveryCodes.map((item) => (
                <Text key={item} style={styles.code} selectable>
                  {item}
                </Text>
              ))}
            </View>
            <Button label="C'est noté" variant="secondary" size="sm" onPress={() => setRecoveryCodes(null)} />
          </Card>
        </Section>
      ) : null}

      {status ? (
        <>
          <Section title="Application d'authentification" hint="Google Authenticator, Aegis, 1Password…">
            <Card>
              <View style={styles.statusRow}>
                <Text style={styles.body}>Codes à 6 chiffres demandés à la connexion.</Text>
                <Badge label={status.totp ? "Activée" : "Désactivée"} tone={status.totp ? "success" : "neutral"} dot />
              </View>
              {status.totp ? (
                <Button
                  label="Désactiver"
                  variant="dangerGhost"
                  size="sm"
                  icon="close-circle-outline"
                  onPress={() =>
                    askPassword({ title: "Désactiver l'application", confirmLabel: "Désactiver", destructive: true, run: (pwd) => disableTotp(token, pwd) })
                  }
                />
              ) : setup ? (
                <View style={styles.setup}>
                  <Text style={styles.body}>1. Ajoutez le compte dans votre application d'authentification :</Text>
                  <Button label="Ouvrir l'application" icon="open-outline" size="sm" variant="secondary" onPress={() => void Linking.openURL(setup.uri).catch(() => setError("Aucune application d'authentification n'a répondu : saisissez la clé à la main."))} />
                  <Text style={styles.muted}>Ou saisissez cette clé à la main :</Text>
                  <Text style={styles.secret} selectable>
                    {setup.secret}
                  </Text>
                  <Text style={styles.body}>2. Saisissez le code affiché :</Text>
                  <TextField value={code} onChangeText={setCode} placeholder="123 456" keyboardType="number-pad" maxLength={7} icon="keypad-outline" />
                  <View style={styles.row}>
                    <Button label="Annuler" variant="secondary" onPress={() => setSetup(null)} style={styles.flex} />
                    <Button label="Activer" onPress={() => void submitCode()} loading={busy} disabled={code.replace(/\s/g, "").length < 6} style={styles.flex} />
                  </View>
                </View>
              ) : (
                <Button label="Configurer" icon="shield-checkmark-outline" size="sm" onPress={() => void startSetup()} loading={busy} />
              )}
            </Card>
          </Section>

          <Section title="Codes de secours">
            <Card>
              <Text style={styles.body}>
                {status.recovery_left > 0
                  ? `${status.recovery_left} code${status.recovery_left > 1 ? "s" : ""} encore utilisable${status.recovery_left > 1 ? "s" : ""}.`
                  : "Aucun code disponible."}
              </Text>
              <Button
                label="Générer de nouveaux codes"
                variant="secondary"
                size="sm"
                icon="refresh-outline"
                disabled={!status.totp && status.keys === 0}
                onPress={() =>
                  askPassword({ title: "Nouveaux codes de secours", confirmLabel: "Générer", run: (pwd) => regenerateRecoveryCodes(token, pwd) })
                }
              />
              <Text style={styles.muted}>Les anciens codes cessent de fonctionner.</Text>
            </Card>
          </Section>

          <Section title="Clés de sécurité" hint="Ajout d'une clé : sur le site, page Sécurité du compte.">
            <Card flush>
              {state.keys.length === 0 ? (
                <ListRow icon="key-outline" iconTone="neutral" title="Aucune clé enregistrée" last />
              ) : (
                state.keys.map((key, index) => (
                  <ListRow
                    key={key.id}
                    icon="key-outline"
                    title={key.name}
                    subtitle={`Ajoutée le ${formatShortDate(key.created_at)}${key.last_used_at ? ` · utilisée le ${formatShortDate(key.last_used_at)}` : ""}`}
                    trailing={<Button label="Retirer" variant="dangerGhost" size="sm" onPress={() => removeKey(key)} />}
                    last={index === state.keys.length - 1}
                  />
                ))
              )}
            </Card>
          </Section>
        </>
      ) : null}

      <BottomSheet
        visible={pending !== null}
        title={pending?.title ?? ""}
        onClose={() => setPending(null)}
        footer={
          <Button
            label={pending?.confirmLabel ?? "Confirmer"}
            variant={pending?.destructive ? "danger" : "primary"}
            onPress={() => void submitPassword()}
            loading={busy}
            disabled={password === ""}
            block
          />
        }
      >
        <Text style={styles.body}>Confirmez avec votre mot de passe.</Text>
        {passwordError ? <InlineAlert message={passwordError} /> : null}
        <TextField value={password} onChangeText={setPassword} secureTextEntry placeholder="Mot de passe" icon="lock-closed-outline" autoFocus />
      </BottomSheet>
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    body: {
      color: theme.colors.text,
      fontSize: theme.font.size.sm,
      flexShrink: 1,
    },
    muted: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    statusRow: {
      flexDirection: "row",
      alignItems: "center",
      justifyContent: "space-between",
      gap: theme.spacing.md,
    },
    setup: {
      gap: theme.spacing.sm,
    },
    secret: {
      color: theme.colors.text,
      fontFamily: theme.font.family.mono,
      fontSize: theme.font.size.md,
      letterSpacing: 1,
    },
    codes: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
      marginVertical: theme.spacing.sm,
    },
    code: {
      width: "47%",
      color: theme.colors.text,
      fontFamily: theme.font.family.mono,
      fontSize: theme.font.size.md,
    },
    row: {
      flexDirection: "row",
      gap: theme.spacing.sm,
    },
    flex: {
      flex: 1,
    },
  });
