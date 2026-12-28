import { useState } from "react";
import { Check, Copy } from "lucide-react";

import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";

/**
 * A post status as a coloured pill.
 *
 * @param {object} props
 * @param {string} props.status A WordPress post status.
 */
export function StatusPill({ status }) {
  const map = {
    publish: "bg-green-100 text-green-700 dark:bg-green-500/15 dark:text-green-400",
    draft: "bg-muted text-muted-foreground",
    pending: "bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-400",
    private: "bg-blue-100 text-blue-700 dark:bg-blue-500/15 dark:text-blue-400",
    trash: "bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-400",
  };

  const labels = {
    publish: __("Published", "eventful"),
    draft: __("Draft", "eventful"),
    pending: __("Pending", "eventful"),
    private: __("Private", "eventful"),
    trash: __("Trash", "eventful"),
  };

  return (
    <span
      className={cn(
        "inline-flex items-center rounded-full px-3 py-1 text-xs font-medium",
        map[status] || "bg-muted text-muted-foreground",
      )}
    >
      {labels[status] || status}
    </span>
  );
}

/**
 * A shortcode that copies itself, confirming in place for a moment.
 *
 * Shared by the layouts list and the layout editor so the one control people
 * reach for most behaves identically in both.
 *
 * @param {object}   props
 * @param {string}   props.code    The shortcode text.
 * @param {Function} [props.toast] Optional toast function for confirmation.
 * @param {string}   [props.className]
 */
export function ShortcodeChip({ code, toast, className }) {
  const [copied, setCopied] = useState(false);

  const copy = async (e) => {
    e.preventDefault();
    e.stopPropagation();

    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(code);
      } else {
        // Fallback for a non-HTTPS admin, where the clipboard API is refused.
        const textarea = document.createElement("textarea");
        textarea.value = code;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand("copy");
        document.body.removeChild(textarea);
      }
      setCopied(true);
      setTimeout(() => setCopied(false), 1200);
      toast?.({ title: __("Shortcode copied to clipboard.", "eventful") });
    } catch {
      toast?.({
        title: __("Could not copy the shortcode", "eventful"),
        description: __("Select it and copy manually.", "eventful"),
        variant: "destructive",
      });
    }
  };

  return (
    <button
      type="button"
      onClick={copy}
      title={__("Copy shortcode", "eventful")}
      className={cn(
        "inline-flex cursor-pointer items-center gap-1.5 rounded-md border bg-muted/40 px-3 py-2 font-mono text-xs text-muted-foreground transition hover:bg-muted",
        className,
      )}
    >
      {copied ? (
        <Check className="size-3 text-green-600" />
      ) : (
        <Copy className="size-3" />
      )}
      <span className="max-w-[200px] truncate">{code}</span>
    </button>
  );
}
