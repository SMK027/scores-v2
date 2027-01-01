import { useEffect, useState } from "react";
import { AppState } from "react-native";
import type { Tone } from "../../components/ui";
import { ApiError } from "../../services/api";
import type { RefereeGame, RefereeRound } from "../../types/api";

export type WinCondition = RefereeGame["win_condition"];

export function winConditionLabel(wc: string): string {
  switch (wc) {
    case "highest_score":
      return "Score le plus élevé";
    case "lowest_score":
      return "Score le plus faible";
    case "ranking":
      return "Classement";
    case "win_loss":
      return "Victoire / défaite";
    default:
      return wc;
  }
}

export const ROUND_STATUS: Record<RefereeRound["status"], { label: string; tone: Tone }> = {
  in_progress: { label: "En cours", tone: "success" },
  paused: { label: "En pause", tone: "warning" },
  completed: { label: "Terminée", tone: "neutral" },
};

/** Date serveur (« 2026-05-23 17:00:00 ») → Date locale. */
export function parseServerDate(value?: string | null): Date | null {
  if (!value) return null;
  const date = new Date(value.includes("T") ? value : value.replace(" ", "T"));
  return Number.isNaN(date.getTime()) ? null : date;
}

export function formatTime(value?: string | null): string {
  const date = parseServerDate(value);
  return date ? date.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" }) : "–";
}

/** Durée compacte : « 42 s », « 12 min », « 1 h 05 ». */
export function formatDuration(totalSeconds: number): string {
  const s = Math.max(0, Math.floor(totalSeconds));
  const h = Math.floor(s / 3600);
  const m = Math.floor((s % 3600) / 60);
  if (h > 0) return `${h} h ${String(m).padStart(2, "0")}`;
  if (m > 0) return `${m} min`;
  return `${s} s`;
}

/** Chronomètre « mm:ss » (ou « h:mm:ss »). */
export function formatClock(totalSeconds: number): string {
  const s = Math.max(0, Math.floor(totalSeconds));
  const h = Math.floor(s / 3600);
  const mm = String(Math.floor((s % 3600) / 60)).padStart(2, "0");
  const ss = String(s % 60).padStart(2, "0");
  return h > 0 ? `${h}:${mm}:${ss}` : `${mm}:${ss}`;
}

export function formatScore(value: number | null | undefined): string {
  if (value === null || value === undefined) return "–";
  return Number.isInteger(value) ? String(value) : value.toFixed(2).replace(/\.?0+$/, "");
}

export function errorMessage(err: unknown, fallback: string): string {
  if (err instanceof ApiError) return err.message;
  if (err instanceof TypeError) return "Connexion impossible : vérifiez le réseau puis réessayez.";
  return fallback;
}

/** Heure courante rafraîchie toutes les `intervalMs` (chronomètres, comptes à rebours). */
export function useNow(intervalMs = 1000, enabled = true): number {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    if (!enabled) return;
    setNow(Date.now());
    const timer = setInterval(() => setNow(Date.now()), intervalMs);
    return () => clearInterval(timer);
  }, [enabled, intervalMs]);
  return now;
}

/** Appelle `callback` toutes les `intervalMs` tant que l'appli est au premier plan et `enabled`. */
export function usePolling(callback: () => void, intervalMs: number, enabled: boolean): void {
  useEffect(() => {
    if (!enabled) return;
    let timer: ReturnType<typeof setInterval> | null = setInterval(callback, intervalMs);
    const subscription = AppState.addEventListener("change", (state) => {
      if (state === "active") {
        callback();
        if (!timer) timer = setInterval(callback, intervalMs);
      } else if (timer) {
        clearInterval(timer);
        timer = null;
      }
    });
    return () => {
      if (timer) clearInterval(timer);
      subscription.remove();
    };
  }, [callback, enabled, intervalMs]);
}

/** Pause autorisée par le serveur pour une session : 5 à 30 minutes. */
export const PAUSE_DURATIONS = [5, 10, 15, 30] as const;
