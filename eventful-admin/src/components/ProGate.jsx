/**
 * Pro gating UI for the Free admin.
 *
 * `ProTag` is a small, non-interactive "PRO" pill — grey, uppercase — matching
 * the marker the framework admin drew in the corner of a locked layout tile,
 * and the same primitive Domain For Sale Free uses. `ProGate` wraps a control:
 * when locked it dims it, blocks interaction and shows the tag.
 *
 * There is deliberately no link or navigation. This is a pure visual lock: the
 * badge says which build a feature belongs to, it is not an advert, and at the
 * density these appear — 54 of them across the layout editor — anything
 * clickable would read as one.
 *
 * Nothing here decides *what* is locked. That stays in src/Admin/Views/**,
 * where it has always been, and reaches the client through the schema.
 */

import { Crown } from "lucide-react";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";

export function ProTag({ className = "" }) {
  return (
    <span
      className={cn(
        "ml-1.5 inline-flex items-center rounded-[3px] bg-slate-200 px-1 align-middle text-[10px] font-semibold uppercase leading-[16px] tracking-wide text-slate-600 dark:bg-slate-700 dark:text-slate-300",
        className,
      )}
    >
      {__("Pro", "eventful")}
    </span>
  );
}

/**
 * The corner variant, for a control too narrow to sit a pill beside.
 *
 * A `button_set` of icon-only choices — the carousel's arrow styles are six
 * segments about forty pixels wide — has no room for an inline tag: one would
 * treble the width of every locked segment and break the row. The framework
 * admin pinned it to the segment's top-right corner instead
 * (`.eventful-field-button_set .disabled.eventful--button:after`), small enough
 * to sit over the corner without hiding the glyph, and squared off on the two
 * edges it meets. This is that, in the current palette.
 */
export function ProTagCorner({ className = "" }) {
  return (
    <ProTag
      className={cn(
        "pointer-events-none absolute right-0 top-0 z-10 ml-0 rounded-none rounded-bl-[3px] rounded-tr-md px-1 text-[8px] leading-[12px]",
        className,
      )}
    />
  );
}

export function ProGate({ locked, children }) {
  if (!locked) return children;

  return (
    <div className="relative">
      <div className="pointer-events-none select-none opacity-50">{children}</div>
      <ProTag className="pointer-events-none absolute left-0 top-0 z-10 ml-0" />
    </div>
  );
}

/** Where "Upgrade to Pro" goes. Filterable server-side via eventful_pro_upgrade_url. */
function upgradeUrl() {
  const cfg = (typeof window !== "undefined" && window.eventfulAdmin) || {};
  return cfg.proUrl || "https://wpeventful.com/pricing/";
}

/**
 * A whole feature that belongs to Eventful Pro, shown but out of reach.
 *
 * The same treatment Domain For Sale gives its Pro-only screens: the real
 * settings stay in place, blurred and inert, so the reader can see what the
 * feature is, and an upgrade card sits over them. The fields are made `inert`
 * as well as unclickable — pointer-events alone still let the keyboard tab into
 * a switch nobody can see properly, and a screen reader would announce them.
 *
 * `compact` is for a locked block inside a longer page; the default is sized
 * for a screen that is locked as a whole.
 */
export function UpgradeOverlay({ title, description, compact = false, children }) {
  return (
    <div className="relative">
      <div
        className="pointer-events-none select-none opacity-60 blur-[3px]"
        aria-hidden="true"
        inert
      >
        {children}
      </div>

      <div
        className={cn(
          "absolute inset-0 flex justify-center px-4",
          compact ? "items-center" : "items-start pt-16 sm:pt-24",
        )}
      >
        <div
          className={cn(
            "w-full rounded-xl border border-border bg-card text-center shadow-lg",
            compact ? "max-w-sm px-6 py-6" : "max-w-md px-8 py-10",
          )}
        >
          <Crown
            className={cn(
              "mx-auto text-orange-500 dark:text-orange-400",
              compact ? "size-8" : "size-11",
            )}
            style={{ fill: "currentColor", stroke: "none" }}
            aria-hidden="true"
          />
          <h2
            className={cn(
              "m-0 font-bold text-foreground",
              compact ? "mt-3 mb-1.5 text-lg" : "mt-4 mb-2.5 text-xl",
            )}
          >
            {title || __("Upgrade to Pro", "eventful")}
          </h2>
          <p
            className={cn(
              "m-0 text-sm leading-relaxed text-muted-foreground",
              compact ? "mb-4" : "mb-6",
            )}
          >
            {description ||
              __(
                "Unlock advanced features and take your event showcase further with Eventful Pro.",
                "eventful",
              )}
          </p>
          <Button asChild size={compact ? "default" : "lg"} className="gap-2">
            <a href={upgradeUrl()} target="_blank" rel="noreferrer">
              <Crown className="size-4" aria-hidden="true" />
              {__("Upgrade to Pro", "eventful")}
            </a>
          </Button>
        </div>
      </div>
    </div>
  );
}
