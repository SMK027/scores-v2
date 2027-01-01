import { useCallback, useEffect, useMemo, useState } from "react";
import { ActivityIndicator, StyleSheet, View } from "react-native";
import { Badge, Button, Card, ChipGroup, EmptyState, IconButton, InlineAlert, ListRow, Screen, ScreenHeader, Section, Text, TextField } from "../../components/ui";
import { useAppTheme } from "../../context/ThemeContext";
import { useSiteStatus } from "../../context/SiteStatusContext";
import { useBackHandler, useNavigation } from "../../navigation/Navigator";
import { ApiError, createTicket, fetchTicketCategories, fetchTicketDetail, fetchTickets, replyToTicket } from "../../services/api";
import type { AppTheme } from "../../styles";
import type { ContactMessage, ContactTicket, TicketCategory } from "../../types/api";
import type { SectionProps } from "./common";
import { TICKET_CATEGORY_LABELS, TICKET_STATUS } from "./meta";

type StatusFilter = "all" | ContactTicket["status"];

const STATUS_FILTERS = [
  { value: "all", label: "Tous" },
  { value: "open", label: "Ouverts" },
  { value: "in_progress", label: "En cours" },
  { value: "closed", label: "Fermés" },
] as const;

const STAFF_ROLES = new Set(["admin", "superadmin", "moderator"]);

export function ContactSection({ token, space }: SectionProps) {
  const { theme } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);
  const nav = useNavigation();
  const contactEnabled = useSiteStatus().isFeatureEnabled("contact");

  const [view, setView] = useState<"list" | "create" | "detail">("list");
  const [tickets, setTickets] = useState<ContactTicket[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [status, setStatus] = useState<StatusFilter>("all");
  const [loading, setLoading] = useState(true);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const [categories, setCategories] = useState<TicketCategory[] | null>(null);
  const [category, setCategory] = useState<string>("assistance");
  const [subject, setSubject] = useState("");
  const [body, setBody] = useState("");
  const [sending, setSending] = useState(false);

  const [ticket, setTicket] = useState<ContactTicket | null>(null);
  const [messages, setMessages] = useState<ContactMessage[]>([]);
  const [detailLoading, setDetailLoading] = useState(false);
  const [reply, setReply] = useState("");
  const [replying, setReplying] = useState(false);

  const load = useCallback(
    async (nextStatus: StatusFilter, nextPage = 1) => {
      const append = nextPage > 1;
      try {
        setError(null);
        if (append) setLoadingMore(true);
        else setLoading(true);
        const params: NonNullable<Parameters<typeof fetchTickets>[2]> = { page: nextPage };
        if (nextStatus !== "all") params.status = nextStatus;
        const response = await fetchTickets(token, space.id, params);
        setPage(nextPage);
        setLastPage(response.lastPage);
        setTickets((previous) => (append ? [...previous, ...response.data] : response.data));
      } catch (err) {
        setError(err instanceof ApiError ? err.message : "Impossible de charger les tickets.");
      } finally {
        setLoading(false);
        setLoadingMore(false);
      }
    },
    [space.id, token]
  );

  useEffect(() => {
    void load("all");
  }, [load]);

  // Catégories administrables : chargées une fois.
  useEffect(() => {
    let cancelled = false;
    void fetchTicketCategories(token)
      .then((list) => {
        if (cancelled || list.length === 0) return;
        setCategories(list);
        setCategory((current) => (list.some((c) => c.slug === current) ? current : list[0].slug));
      })
      .catch(() => undefined);
    return () => {
      cancelled = true;
    };
  }, [token]);

  const backToList = () => {
    setView("list");
    setError(null);
  };
  useBackHandler(backToList, view !== "list");

  const openTicket = async (item: ContactTicket) => {
    setTicket(item);
    setMessages([]);
    setReply("");
    setView("detail");
    try {
      setDetailLoading(true);
      const detail = await fetchTicketDetail(token, space.id, item.id);
      setTicket(detail.ticket);
      setMessages(detail.messages);
    } catch {
      // La version de la liste reste affichée.
    } finally {
      setDetailLoading(false);
    }
  };

  const create = async () => {
    if (!subject.trim() || !body.trim()) return;
    try {
      setSending(true);
      setError(null);
      const created = await createTicket(token, space.id, { category, subject: subject.trim(), body: body.trim() });
      setTickets((previous) => [created.ticket, ...previous]);
      setSubject("");
      setBody("");
      setTicket(created.ticket);
      setMessages(created.messages);
      setView("detail");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de créer le ticket.");
    } finally {
      setSending(false);
    }
  };

  const sendReply = async () => {
    if (!ticket || !reply.trim()) return;
    try {
      setReplying(true);
      setError(null);
      const updated = await replyToTicket(token, space.id, ticket.id, reply.trim());
      setTicket(updated.ticket);
      setMessages(updated.messages);
      setTickets((previous) => previous.map((t) => (t.id === updated.ticket.id ? updated.ticket : t)));
      setReply("");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible d'envoyer la réponse.");
    } finally {
      setReplying(false);
    }
  };

  const categoryLabel = (t: ContactTicket) => t.category_label ?? TICKET_CATEGORY_LABELS[t.category] ?? t.category;
  const categoryOptions = (categories ? categories.map((c) => ({ value: c.slug, label: c.label })) : Object.entries(TICKET_CATEGORY_LABELS).map(([value, label]) => ({ value, label })));

  if (view === "create") {
    return (
      <Screen
        keyboard
        header={<ScreenHeader eyebrow={space.name} title="Nouveau ticket" onBack={backToList} />}
        footer={<Button label="Envoyer" icon="send-outline" loading={sending} disabled={!subject.trim() || !body.trim()} onPress={() => void create()} />}
      >
        {error ? <InlineAlert message={error} /> : null}
        <Section title="Catégorie">
          <ChipGroup options={categoryOptions} value={category} onChange={setCategory} />
        </Section>
        <TextField label="Sujet" value={subject} onChangeText={setSubject} placeholder="En quelques mots" maxLength={255} showCount />
        <TextField label="Message" value={body} onChangeText={setBody} placeholder="Décrivez votre demande…" multiline />
      </Screen>
    );
  }

  if (view === "detail" && ticket) {
    const meta = TICKET_STATUS[ticket.status];
    return (
      <Screen
        keyboard
        header={<ScreenHeader eyebrow={categoryLabel(ticket)} title={ticket.subject} onBack={backToList} actions={<Badge label={meta.label} tone={meta.tone} />} />}
        footer={
          ticket.status !== "closed" ? (
            <View style={styles.replyBar}>
              <View style={styles.flex}>
                <TextField value={reply} onChangeText={setReply} placeholder="Votre réponse…" multiline style={styles.replyInput} />
              </View>
              <IconButton icon="send" label="Envoyer la réponse" variant="primary" onPress={() => !replying && void sendReply()} size={44} />
            </View>
          ) : (
            <Text style={styles.closed}>Ce ticket est fermé, il n'est plus possible d'y répondre.</Text>
          )
        }
      >
        {error ? <InlineAlert message={error} /> : null}
        {detailLoading ? <ActivityIndicator color={theme.colors.primary} /> : null}
        {messages.map((msg) => {
          const staff = !!msg.global_role && STAFF_ROLES.has(msg.global_role);
          return (
            <View key={msg.id} style={[styles.bubble, staff ? styles.bubbleStaff : styles.bubbleMine]}>
              <Text style={[styles.author, staff && { color: theme.colors.primary }]}>
                {msg.username}
                {staff ? " · modération" : ""}
              </Text>
              <Text style={styles.body}>{msg.body}</Text>
              <Text style={styles.date}>
                {new Date(msg.created_at).toLocaleString("fr-FR", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" })}
              </Text>
            </View>
          );
        })}
      </Screen>
    );
  }

  return (
    <Screen
      header={
        <ScreenHeader
          eyebrow={space.name}
          title="Contact modération"
          onBack={nav.pop}
          actions={
            contactEnabled ? (
              <IconButton
                icon="add"
                label="Nouveau ticket"
                variant="primary"
                onPress={() => {
                  setView("create");
                  setError(null);
                }}
              />
            ) : undefined
          }
        />
      }
      refreshing={loading && tickets.length > 0}
      onRefresh={() => void load(status)}
    >
      <ChipGroup
        options={STATUS_FILTERS}
        value={status}
        onChange={(next) => {
          setStatus(next);
          void load(next);
        }}
        scroll
      />
      {error ? <InlineAlert message={error} actionLabel="Réessayer" onAction={() => void load(status)} /> : null}
      {loading && tickets.length === 0 ? <ActivityIndicator color={theme.colors.primary} /> : null}

      {!loading && tickets.length === 0 ? (
        <Card>
          <EmptyState
            icon="mail-outline"
            title="Aucun ticket"
            message="Une question, un souci ? Écrivez à l'équipe de modération."
            actionLabel={contactEnabled ? "Nouveau ticket" : undefined}
            onAction={contactEnabled ? () => setView("create") : undefined}
          />
        </Card>
      ) : tickets.length > 0 ? (
        <Card flush>
          {tickets.map((item, index) => {
            const meta = TICKET_STATUS[item.status];
            const count = item.message_count ?? 0;
            return (
              <ListRow
                key={item.id}
                icon="chatbubbles-outline"
                iconTone={meta.tone}
                title={item.subject}
                subtitle={`${categoryLabel(item)} · ${count} message${count !== 1 ? "s" : ""} · ${new Date(item.updated_at).toLocaleDateString("fr-FR")}`}
                trailing={<Badge label={meta.label} tone={meta.tone} />}
                onPress={() => void openTicket(item)}
                last={index === tickets.length - 1}
              />
            );
          })}
        </Card>
      ) : null}

      {page < lastPage ? <Button label="Charger plus" variant="secondary" loading={loadingMore} onPress={() => void load(status, page + 1)} /> : null}
    </Screen>
  );
}

const createStyles = (theme: AppTheme) =>
  StyleSheet.create({
    flex: {
      flex: 1,
    },
    bubble: {
      maxWidth: "88%",
      borderRadius: theme.radius.lg,
      padding: theme.spacing.md,
      gap: 4,
    },
    bubbleMine: {
      alignSelf: "flex-end",
      backgroundColor: theme.colors.card,
      borderWidth: 1,
      borderColor: theme.colors.border,
      borderBottomRightRadius: 4,
    },
    bubbleStaff: {
      alignSelf: "flex-start",
      backgroundColor: theme.colors.primarySoft,
      borderBottomLeftRadius: 4,
    },
    author: {
      color: theme.colors.text,
      fontFamily: theme.font.family.semibold,
      fontSize: theme.font.size.xs,
    },
    body: {
      color: theme.colors.text,
      fontSize: theme.font.size.md,
      lineHeight: 22,
    },
    date: {
      color: theme.colors.mutedText,
      fontSize: 11,
      alignSelf: "flex-end",
    },
    replyBar: {
      flexDirection: "row",
      alignItems: "flex-end",
      gap: theme.spacing.sm,
    },
    replyInput: {
      minHeight: 44,
      maxHeight: 120,
    },
    closed: {
      color: theme.colors.mutedText,
      fontSize: theme.font.size.sm,
      fontStyle: "italic",
      textAlign: "center",
    },
  });
