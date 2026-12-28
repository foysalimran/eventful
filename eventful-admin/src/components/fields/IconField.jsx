import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { X } from "lucide-react";

import { Button } from "@/components/ui/button";
import ICOFONT_ICONS, { isValidIcofontIcon } from "@/data/icofontIcons";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";

/**
 * The IcoFont icon picker.
 *
 * The same shape the framework's `icon` field had —
 *
 *   [ preview ]  [ Add Icon ]  [ Remove Icon ]
 *
 * — with "Add Icon" opening a searchable grid of every glyph the shipped font
 * can draw. It replaces the plain text box the field had become, which asked
 * people to know and type a class name ("icofont-google-map") for an icon they
 * could not see.
 *
 * The glyphs render because the admin page loads the plugin's own icofont
 * stylesheet: `Frontend::admin_scripts()` enqueues `eventful-pro-icofont` on
 * this screen. That is also why the list is generated from that stylesheet —
 * see data/icofontIcons.js — so the picker cannot offer an icon the font has
 * no glyph for.
 *
 * The stored value is the full class string, unchanged from what the framework
 * saved and what the front end renders, so existing icons keep working and
 * nothing needs migrating.
 */

/** Icons render in batches, so a 2,100-cell grid stays smooth while scrolling. */
const PAGE_SIZE = 200;

/** How close to the bottom (px) a scroll gets before the next batch is added. */
const LOAD_MORE_THRESHOLD = 240;

export default function IconField({ field, value = "", onChange }) {
  const addLabel = field?.button_title || __("Add Icon", "eventful");
  const removeLabel = field?.remove_title || __("Remove Icon", "eventful");

  // A class the font cannot draw — hand-typed, or left over from a version
  // that shipped a different subset — reads as "nothing chosen" rather than as
  // an empty glyph box the reader cannot tell from a rendering fault.
  const current = isValidIcofontIcon(value) ? value : "";

  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const [visible, setVisible] = useState(PAGE_SIZE);
  const searchRef = useRef(null);
  const scrollRef = useRef(null);

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    if (!q) return ICOFONT_ICONS;
    return ICOFONT_ICONS.filter((name) => name.includes(q));
  }, [query]);

  // A new search starts at the top of a fresh first batch; without the reset
  // the grid keeps however many batches the previous term had scrolled through.
  useEffect(() => {
    setVisible(PAGE_SIZE);
    if (scrollRef.current) scrollRef.current.scrollTop = 0;
  }, [query]);

  // Focus the search box, hold the page still behind the dialog, and let Escape
  // close it — the three things a modal owes whoever opened it.
  useEffect(() => {
    if (!open) return undefined;

    const focus = setTimeout(() => searchRef.current?.focus(), 50);
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    const onKey = (e) => e.key === "Escape" && setOpen(false);
    document.addEventListener("keydown", onKey);

    return () => {
      clearTimeout(focus);
      document.body.style.overflow = previousOverflow;
      document.removeEventListener("keydown", onKey);
    };
  }, [open]);

  const openPicker = useCallback(() => {
    setQuery("");
    setVisible(PAGE_SIZE);
    setOpen(true);
  }, []);

  const select = useCallback(
    (name) => {
      onChange(name);
      setOpen(false);
    },
    [onChange],
  );

  const onScroll = useCallback(
    (e) => {
      const el = e.currentTarget;
      if (el.scrollTop + el.clientHeight >= el.scrollHeight - LOAD_MORE_THRESHOLD) {
        setVisible((v) => (v < filtered.length ? v + PAGE_SIZE : v));
      }
    },
    [filtered.length],
  );

  const shown = filtered.slice(0, visible);

  return (
    <div className="flex flex-wrap items-center gap-3">
      {current ? (
        <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md border border-border bg-muted text-xl text-foreground">
          <i className={current} aria-hidden="true" />
        </span>
      ) : (
        <span className="text-xs text-muted-foreground">
          {__("No icon selected", "eventful")}
        </span>
      )}

      <Button type="button" size="sm" onClick={openPicker}>
        {addLabel}
      </Button>

      {current && (
        <Button
          type="button"
          size="sm"
          variant="outline"
          onClick={() => onChange("")}
          className="border-destructive/40 text-destructive hover:bg-destructive hover:text-destructive-foreground"
        >
          {removeLabel}
        </Button>
      )}

      {/* Portalled to the body: the field sits inside cards that clip and
          stack, and a dialog rendered in place would be trapped by them. */}
      {open &&
        createPortal(
          <div
            className="fixed inset-0 z-[100000] flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-label={addLabel}
          >
            <div
              className="absolute inset-0 bg-black/50"
              onClick={() => setOpen(false)}
            />

            <div className="relative flex max-h-[80vh] w-full max-w-4xl flex-col overflow-hidden rounded-lg border border-border bg-popover text-popover-foreground shadow-2xl">
              <div className="flex items-center justify-between border-b border-border px-5 py-3.5">
                <h3 className="m-0 text-sm font-semibold text-foreground">
                  {addLabel}
                </h3>
                <button
                  type="button"
                  onClick={() => setOpen(false)}
                  aria-label={__("Close", "eventful")}
                  className="inline-flex size-7 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                >
                  <X className="size-4" />
                </button>
              </div>

              <div className="border-b border-border px-5 py-3">
                <input
                  ref={searchRef}
                  type="text"
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                  placeholder={__("Search icons…", "eventful")}
                  className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm text-foreground shadow-xs outline-none transition-[color,box-shadow] placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
              </div>

              <div
                ref={scrollRef}
                onScroll={onScroll}
                className="ep-scroll-hidden flex-1 overflow-y-auto p-3"
              >
                {filtered.length === 0 ? (
                  <p className="py-12 text-center text-sm text-muted-foreground">
                    {__("No icons match your search.", "eventful")}
                  </p>
                ) : (
                  <div className="grid grid-cols-[repeat(auto-fill,minmax(47px,1fr))] gap-1.5">
                    {shown.map((name) => {
                      const active = name === current;
                      return (
                        <button
                          key={name}
                          type="button"
                          title={name}
                          aria-label={name}
                          aria-pressed={active}
                          onClick={() => select(name)}
                          className={cn(
                            "flex aspect-square cursor-pointer items-center justify-center rounded border text-xl transition-colors",
                            active
                              ? "border-primary bg-primary text-primary-foreground"
                              : "border-border bg-card text-muted-foreground hover:border-primary hover:bg-accent hover:text-primary",
                          )}
                        >
                          <i className={name} aria-hidden="true" />
                        </button>
                      );
                    })}
                  </div>
                )}
              </div>

              <div className="border-t border-border px-5 py-2.5 text-xs text-muted-foreground">
                {sprintf(
                  /* translators: 1: icons currently rendered, 2: icons matching the search. */
                  __("Showing %1$d of %2$d icons", "eventful"),
                  Math.min(visible, filtered.length),
                  filtered.length,
                )}
              </div>
            </div>
          </div>,
          document.body,
        )}
    </div>
  );
}
