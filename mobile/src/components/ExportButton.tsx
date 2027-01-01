import { useState } from "react";
import { Alert } from "react-native";
import { ApiError } from "../services/api";
import { openExport } from "../services/features";
import type { ExportRequest } from "../types/features";
import { BottomSheet, Button, IconButton, ListRow } from "./ui";

type TableExport = Extract<ExportRequest, { format: "csv" | "pdf" }>;
type DistributiveOmit<T, K extends PropertyKey> = T extends unknown ? Omit<T, K> : never;

type Props = {
  token: string;
  /** Titre de la feuille de choix (« Exporter la partie »…). */
  title: string;
  /** Export à proposer en CSV ou PDF. */
  request: DistributiveOmit<TableExport, "format">;
  /** Bouton texte plutôt qu'icône. */
  asButton?: boolean;
};

async function run(token: string, request: ExportRequest): Promise<void> {
  try {
    await openExport(token, request);
  } catch (err) {
    Alert.alert("Export impossible", err instanceof ApiError ? err.message : "Vérifiez votre connexion puis réessayez.");
  }
}

/** Bouton d'export : feuille CSV / PDF, puis téléchargement dans le navigateur (lien signé). */
export function ExportButton({ token, title, request, asButton = false }: Props) {
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState<"csv" | "pdf" | null>(null);

  const choose = async (format: "csv" | "pdf") => {
    setBusy(format);
    await run(token, { ...request, format } as TableExport);
    setBusy(null);
    setOpen(false);
  };

  return (
    <>
      {asButton ? (
        <Button label="Exporter" icon="download-outline" variant="secondary" size="sm" onPress={() => setOpen(true)} />
      ) : (
        <IconButton icon="download-outline" label={title} onPress={() => setOpen(true)} />
      )}
      <BottomSheet visible={open} title={title} onClose={() => setOpen(false)}>
        <ListRow
          icon="document-text-outline"
          title={busy === "pdf" ? "Préparation…" : "PDF"}
          subtitle="À imprimer ou partager"
          onPress={() => void choose("pdf")}
        />
        <ListRow
          icon="grid-outline"
          iconTone="success"
          title={busy === "csv" ? "Préparation…" : "CSV"}
          subtitle="Pour un tableur (Excel, LibreOffice…)"
          onPress={() => void choose("csv")}
          last
        />
      </BottomSheet>
    </>
  );
}

/** Bouton « Ajouter à mon agenda » : fichier .ics ouvert par l'appli de calendrier. */
export function CalendarButton({ token, request, label = "Ajouter à mon agenda" }: { token: string; request: Extract<ExportRequest, { kind: "competitions_ics" | "competition_ics" }>; label?: string }) {
  const [busy, setBusy] = useState(false);
  return (
    <Button
      label={label}
      icon="calendar-outline"
      variant="secondary"
      size="sm"
      loading={busy}
      onPress={async () => {
        setBusy(true);
        await run(token, request);
        setBusy(false);
      }}
    />
  );
}
