import { useCallback, useEffect, useMemo, useState } from "react";
import { StyleSheet, View } from "react-native";
import { Badge, BottomSheet, Button, Card, Chip, InlineAlert, Screen, ScreenHeader, Section, Text, TextField } from "../components/ui";
import { useAppTheme } from "../context/ThemeContext";
import { useNavigation } from "../navigation/Navigator";
import { ApiError } from "../services/api";
import { fetchModerationTicket, replyModerationTicket, setModerationTicketStatus, triageModerationTicket } from "../services/features";
import type { TriageInput } from "../services/features";
import type { AppTheme } from "../styles";
import type { ModerationDetailResponse } from "../types/features";
import { PRIORITY_LABEL, PRIORITY_TONE, STATUS_META } from "./ModerationScreen";

function formatDateTime(value: string): string {
  const date = new Date(value.replace(" ", "T"));
  if (Number.isNaN(date.getTime())) return value;
  return date.toLocaleString("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" });
}

/** Ticket de contact côté staff : fil de messages, réponse, statut et tri. */
export function ModerationTicketScreen({ token, ticketId, userId }: { token: string; ticketId: number; userId: number }) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const [data, setData] = useState<ModerationDetailResponse | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [reply, setReply] = useState("");
  const [busy, setBusy] = useState<string | null>(null);
  const [triage, setTriage] = useState<TriageInput | null>(null);

  const load = useCallback(async () => {
    try {
      setError(null);
      setData(await fetchModerationTicket(token, ticketId));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de charger le ticket.");
    }
  }, [ticketId, token]);

  useEffect(() => {
    void load();
  }, [load]);

  const run = async (key: string, action: () => Promise<ModerationDetailResponse>) => {
    setBusy(key);
    setError(null);
    try {
      setData(await action());
      return true;
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Action impossible.");
      return false;
    } finally {
      setBusy(null);
    }
  };

  const ticket = data?.ticket;
  const options = data?.options;

  const openTriage = () =>
    ticket &&
    setTriage({ category: ticket.category, priority: ticket.priority, assigned_to: ticket.assigned_to, tags: ticket.tags.map((tag) => tag.id) });

  return (
    <Screen
      header={<ScreenHeader title={`Ticket #${ticketId}`} eyebrow={ticket?.space_name ?? "Modération"} onBack={nav.pop} />}
      loading={!data && !error}
      refreshing={false}
      onRefresh={() => void load()}
      keyboard
      footer={
        ticket && ticket.status !== "closed" ? (
          <View style={styles.replyBar}>
            <View style={styles.flex}>
              <TextField value={reply} onChangeText={setReply} placeholder="Répondre au ticket" multiline />
            </View>
            <Button
              label="Envoyer"
              icon="send"
              size="sm"
              loading={busy === "reply"}
              disabled={reply.trim() === ""}
              onPress={async () => {
                if (await run("reply", () => replyModerationTicket(token, ticketId, reply.trim()))) setReply("");
              }}
            />
          </View>
        ) : undefined
      }
    >
      {error ? <InlineAlert message={error} actionLabel={!data ? "Réessayer" : undefined} onAction={!data ? () => void load() : undefined} /> : null}

      {ticket && options ? (
        <>
          <Card>
            <Text style={styles.subject}>{ticket.subject}</Text>
            <Text style={styles.muted}>
              Par {ticket.author_username ?? "?"} · {formatDateTime(ticket.created_at)}
            </Text>
            <View style={styles.badges}>
              <Badge label={STATUS_META[ticket.status].label} tone={STATUS_META[ticket.status].tone} dot />
              <Badge label={PRIORITY_LABEL[ticket.priority]} tone={PRIORITY_TONE[ticket.priority]} />
              <Badge label={ticket.category_label} tone="primary" />
              {ticket.tags.map((tag) => (
                <Badge key={tag.id} label={`# ${tag.name}`} tone="neutral" />
              ))}
            </View>
            <Text style={styles.muted}>Responsable : {ticket.assignee_username ?? "personne"}</Text>
            <View style={styles.actions}>
              <Button label="Trier" icon="options-outline" size="sm" variant="secondary" onPress={openTriage} />
              {ticket.assigned_to !== userId ? (
                <Button
                  label="Me l'assigner"
                  icon="person-add-outline"
                  size="sm"
                  variant="ghost"
                  loading={busy === "assign"}
                  onPress={() =>
                    void run("assign", () =>
                      triageModerationTicket(token, ticketId, {
                        category: ticket.category,
                        priority: ticket.priority,
                        assigned_to: userId,
                        tags: ticket.tags.map((tag) => tag.id),
                      })
                    )
                  }
                />
              ) : null}
            </View>
          </Card>

          <Section title="Statut">
            <View style={styles.chips}>
              {options.statuses.map((status) => (
                <Chip
                  key={status.value}
                  label={busy === `status-${status.value}` ? "…" : status.label}
                  selected={ticket.status === status.value}
                  onPress={() => ticket.status !== status.value && void run(`status-${status.value}`, () => setModerationTicketStatus(token, ticketId, status.value))}
                />
              ))}
            </View>
          </Section>

          <Section title={`Messages · ${data.messages.length}`}>
            {data.messages.map((message) => {
              const staff = message.global_role && message.global_role !== "user";
              return (
                <Card key={message.id} highlighted={Boolean(staff)}>
                  <View style={styles.messageHead}>
                    <Text style={styles.author}>{message.username ?? "?"}</Text>
                    {staff ? <Badge label="Staff" tone="primary" /> : null}
                    <Text style={[styles.muted, styles.date]}>{formatDateTime(message.created_at)}</Text>
                  </View>
                  <Text style={styles.body} selectable>
                    {message.body}
                  </Text>
                </Card>
              );
            })}
          </Section>
        </>
      ) : null}

      <BottomSheet
        visible={triage !== null}
        title="Trier le ticket"
        onClose={() => setTriage(null)}
        footer={
          <Button
            label="Enregistrer"
            block
            loading={busy === "triage"}
            onPress={async () => {
              if (triage && (await run("triage", () => triageModerationTicket(token, ticketId, triage)))) setTriage(null);
            }}
          />
        }
      >
        {triage && options ? (
          <>
            <Text style={styles.label}>Priorité</Text>
            <View style={styles.chips}>
              {options.priorities.map((p) => (
                <Chip key={p.value} label={p.label} selected={triage.priority === p.value} onPress={() => setTriage({ ...triage, priority: p.value })} />
              ))}
            </View>
            <Text style={styles.label}>Catégorie</Text>
            <View style={styles.chips}>
              {options.categories.map((c) => (
                <Chip key={c.value} label={c.label} selected={triage.category === c.value} onPress={() => setTriage({ ...triage, category: c.value })} />
              ))}
            </View>
            <Text style={styles.label}>Responsable</Text>
            <View style={styles.chips}>
              <Chip label="Personne" selected={triage.assigned_to === null} onPress={() => setTriage({ ...triage, assigned_to: null })} />
              {options.staff.map((member) => (
                <Chip
                  key={member.id}
                  label={member.id === userId ? `${member.username} (moi)` : member.username}
                  selected={triage.assigned_to === member.id}
                  onPress={() => setTriage({ ...triage, assigned_to: member.id })}
                />
              ))}
            </View>
            {options.tags.length > 0 ? (
              <>
                <Text style={styles.label}>Étiquettes</Text>
                <View style={styles.chips}>
                  {options.tags.map((tag) => {
                    const on = triage.tags.includes(tag.id);
                    return (
                      <Chip
                        key={tag.id}
                        label={tag.name}
                        selected={on}
                        onPress={() => setTriage({ ...triage, tags: on ? triage.tags.filter((id) => id !== tag.id) : [...triage.tags, tag.id] })}
                      />
                    );
                  })}
                </View>
              </>
            ) : null}
          </>
        ) : null}
      </BottomSheet>
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    subject: {
      color: theme.colors.text,
      fontFamily: theme.font.family.bold,
      fontSize: theme.font.size.lg,
    },
    muted: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.xs,
    },
    badges: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.xs,
    },
    actions: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    chips: {
      flexDirection: "row",
      flexWrap: "wrap",
      gap: theme.spacing.sm,
    },
    label: {
      color: theme.colors.mutedText,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.xs,
      textTransform: "uppercase",
      letterSpacing: 0.5,
    },
    messageHead: {
      flexDirection: "row",
      alignItems: "center",
      gap: theme.spacing.sm,
    },
    author: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.sm,
    },
    date: {
      marginLeft: "auto",
    },
    body: {
      color: theme.colors.text,
      fontSize: theme.font.size.sm,
      lineHeight: 20,
    },
    replyBar: {
      flexDirection: "row",
      alignItems: "flex-end",
      gap: theme.spacing.sm,
    },
    flex: {
      flex: 1,
    },
  });
