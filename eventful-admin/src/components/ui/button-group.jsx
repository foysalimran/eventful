/**
 * The segmented button group: a row of mutually related choices drawn as one
 * control rather than as loose buttons.
 *
 * This is the plugin's one implementation of that shape. It started life inline
 * in the `button_set` field, which is where most of them are — the listing and
 * template editors — and every other place that offered a row of selectable
 * buttons had drawn its own approximation: a bordered track here, a muted fill
 * for "on" there, a different hover somewhere else. Same control, three
 * appearances. Keeping the markup here means the borders, spacing, and the
 * active/inactive/hover states cannot drift apart again.
 *
 * It is deliberately not used for controls that only look similar: tab strips
 * (which move between panels rather than set a value), radio lists, and the
 * swatch and thumbnail pickers, which are chosen by their picture rather than
 * by a label.
 *
 * Accessibility is left to the caller, because it is the caller that knows what
 * the group means: a single-choice group is a `radiogroup` of `radio`s, a
 * multi-select is a `group` of `checkbox`es, and a standalone toggle row uses
 * `aria-pressed`. Only the appearance is fixed here.
 */

import { cn } from "@/lib/utils";

/** The track the segments sit on. */
export function ButtonGroup({ className, children, ...props }) {
  return (
    <div
      className={cn(
        "inline-flex flex-wrap items-center gap-1 rounded-lg bg-muted p-1",
        className,
      )}
      {...props}
    >
      {children}
    </div>
  );
}

const SIZES = {
  // A text label, comfortable to hit. Every labelled group uses this.
  default: "px-3.5 py-1.5 text-sm",
  // Icon only, square, for a toolbar strip where a label would not fit.
  icon: "size-7 justify-center p-0",
};

/**
 * One segment.
 *
 * @param {boolean} selected Whether this segment is the chosen one.
 * @param {"default"|"icon"} size Segment metrics; the appearance is fixed.
 * @param {boolean} outlined Draw the unchosen segments as raised chips rather
 *   than bare labels. A group with one segment filled in reads as a control
 *   because the filled one anchors it; a group with nothing chosen — bulk edit
 *   opens that way, since an untouched control means "leave this alone" — was
 *   three words on a grey strip, and nothing said they could be clicked.
 */
export function ButtonGroupItem({
  selected = false,
  size = "default",
  outlined = false,
  className,
  children,
  ...props
}) {
  return (
    <button
      type="button"
      className={cn(
        "inline-flex cursor-pointer items-center gap-2 whitespace-nowrap rounded-md font-medium transition",
        "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1 focus-visible:ring-offset-background",
        SIZES[size] || SIZES.default,
        selected
          ? "bg-foreground text-background shadow-sm"
          : outlined
            ? "border border-input bg-background text-foreground shadow-xs hover:bg-accent hover:text-accent-foreground"
            : "text-muted-foreground hover:text-foreground",
        className,
      )}
      {...props}
    >
      {children}
    </button>
  );
}
