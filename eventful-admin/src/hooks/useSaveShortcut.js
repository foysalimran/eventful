import { useEffect } from "react";

/**
 * Bind Ctrl/Cmd+S to a save handler while the admin page is open.
 * Mirrors the save-shortcut UX used across the plugin admin.
 *
 * @param {() => void} onSave  Save handler to invoke.
 * @param {boolean}    busy    When true, the shortcut is ignored (e.g. mid-save).
 */
export function useSaveShortcut(onSave, busy = false) {
  useEffect(() => {
    const handler = (e) => {
      if ((e.metaKey || e.ctrlKey) && (e.key === "s" || e.key === "S")) {
        e.preventDefault();
        if (!busy) onSave();
      }
    };
    window.addEventListener("keydown", handler);
    return () => window.removeEventListener("keydown", handler);
  }, [onSave, busy]);
}
