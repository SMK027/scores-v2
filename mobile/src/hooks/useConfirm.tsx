import { useCallback, useState } from "react";
import { ConfirmDialog } from "../components/ConfirmDialog";

type Options = { confirmText?: string; destructive?: boolean };

type State = {
  visible: boolean;
  title: string;
  message: string;
  confirmText: string;
  destructive: boolean;
  onConfirm: (() => void) | null;
};

const CLOSED: State = { visible: false, title: "", message: "", confirmText: "Confirmer", destructive: false, onConfirm: null };

/**
 * Boîte de confirmation partagée : `confirm(titre, message, action)` l'ouvre, `dialog` est à
 * placer une fois dans l'arbre de l'écran.
 */
export function useConfirm() {
  const [state, setState] = useState<State>(CLOSED);

  const confirm = useCallback((title: string, message: string, onConfirm: () => void, options?: Options) => {
    setState({
      visible: true,
      title,
      message,
      confirmText: options?.confirmText ?? "Confirmer",
      destructive: options?.destructive ?? false,
      onConfirm,
    });
  }, []);

  const close = useCallback(() => setState((current) => ({ ...current, visible: false, onConfirm: null })), []);

  const dialog = (
    <ConfirmDialog
      visible={state.visible}
      title={state.title}
      message={state.message}
      confirmText={state.confirmText}
      destructive={state.destructive}
      onCancel={close}
      onConfirm={() => {
        const callback = state.onConfirm;
        close();
        callback?.();
      }}
    />
  );

  return { confirm, dialog };
}
