import { Info } from "lucide-react";

import PortalTooltip from "@/components/PortalTooltip";
import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";

/**
 * The sidebar "summary" row — a label on the left, its control hard against the
 * right edge.
 *
 * A sidebar column is ~360px wide. Stacking a label over a full-width control
 * spends two lines and the whole column on settings that are usually read, not
 * changed; laying them out as label/value pairs lets Publishing, Media and
 * Categories all stay above the fold and makes the card scan like the summary
 * it is.
 *
 * The width cap on the value side is the load-bearing part: the control is
 * allowed to grow to SUMMARY_VALUE_WIDTH and no further, so a long status name,
 * a long slug or a long category never pushes its label out of the column or
 * drags the row into a second line of its own. Anything longer wraps or
 * ellipsises inside that box instead.
 */

/** The cap every summary control shares. Matches the label column it leaves behind. */
export const SUMMARY_VALUE_WIDTH = "max-w-[160px]";

/**
 * The rows' container.
 *
 * Plain divs rather than `<ul>`/`<li>`: the rows are mixed with schema-driven
 * fields rendered by FieldRenderer, which emits its own wrappers, and an `<li>`
 * around those would either nest invalid markup or need `display: contents` to
 * get out of the way of the gap.
 */
export function SummaryList({ className, ...props }) {
  return (
    <div
      data-slot="summary-list"
      className={cn("flex flex-col gap-4", className)}
      {...props}
    />
  );
}

/**
 * One row. `stack` drops the value under the label instead of beside it, for
 * the rare entry whose value is a paragraph rather than a control (e.g. the
 * "no template renders this domain yet" note).
 */
export function SummaryItem({ className, stack = false, children, ...props }) {
  return (
    <div
      data-slot="summary-item"
      className={cn(
        stack ? "flex flex-col gap-1.5" : "flex items-center justify-between gap-2.5",
        className,
      )}
      {...props}
    >
      {children}
    </div>
  );
}

/** Left-hand label. Deliberately 13px — a summary row, not a form label. */
export function SummaryLabel({ className, children, ...props }) {
  return (
    <span
      data-slot="summary-label"
      className={cn(
        "flex min-w-0 items-center gap-1 text-[13px] font-medium text-foreground",
        className,
      )}
      {...props}
    >
      {children}
    </span>
  );
}

/**
 * Right-hand control slot.
 *
 * Caps the control's width and right-aligns it. Selects get their `min-w`
 * neutralised here rather than at each call site, because the shared
 * `SelectTrigger` carries a 250px minimum that would burst the column.
 */
export function SummaryValue({ className, children, ...props }) {
  return (
    <div
      data-slot="summary-value"
      className={cn(
        "flex min-w-0 shrink-0 justify-end text-right",
        SUMMARY_VALUE_WIDTH,
        "**:data-[slot=select-trigger]:min-w-0 **:data-[slot=select-trigger]:w-full",
        className,
      )}
      {...props}
    >
      {children}
    </div>
  );
}

/**
 * The ⓘ beside a summary label.
 *
 * Lives here so the hand-written rows in PostEditor and the schema-driven ones
 * FieldLabel renders show the same affordance in the same place — a summary row
 * has one line and spends it on the control, so the explanation has nowhere
 * else to go.
 */
export function SummaryHint({ content }) {
  if (!content) return null;

  return (
    <PortalTooltip content={content} placement="top" maxWidth={260} delay={140}>
      <button
        type="button"
        aria-label={__("More info", "eventful")}
        className="inline-flex items-center justify-center"
      >
        <Info className="size-3.5 shrink-0 cursor-help text-muted-foreground transition-colors hover:text-foreground" />
      </button>
    </PortalTooltip>
  );
}
