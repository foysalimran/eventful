/**
 * Category and tag picker for the event editor, the same control Domain For
 * Sale uses for a domain's categories.
 *
 * Picking and creating are two jobs, so they get two controls: a dropdown
 * that checks off terms that already exist (the assigned ones shown as
 * removable chips on its trigger), and an "Add …" link that opens a name
 * field beneath it. Typing into one search box used to do both, so a typo
 * quietly created a near-duplicate instead of finding nothing.
 *
 * Categories are hierarchical: the list is drawn as a tree (children under
 * their parent, indented); a search flattens it. Tags are flat.
 */
import { useState } from "react";
import { ChevronDown, Plus, X } from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";

/**
 * Terms in reading order, each with its depth: every child right after its
 * parent, siblings in the order given. Depth is capped so a parent cycle
 * cannot recurse forever, and anything the walk misses is appended.
 *
 * @param {Array} terms [{ id, name, parent }].
 * @returns {Array} [{ id, name, parent, depth }].
 */
function asTree(terms) {
  const known = new Set(terms.map((t) => t.id));
  const byParent = new Map();
  terms.forEach((t) => {
    const parent = t.parent && known.has(t.parent) ? t.parent : 0;
    if (!byParent.has(parent)) byParent.set(parent, []);
    byParent.get(parent).push(t);
  });
  const out = [];
  const walk = (parent, depth) => {
    if (depth > 10) return;
    (byParent.get(parent) || []).forEach((t) => {
      out.push({ ...t, depth });
      walk(t.id, depth + 1);
    });
  };
  walk(0, 0);
  if (out.length < terms.length) {
    const seen = new Set(out.map((t) => t.id));
    terms.forEach((t) => !seen.has(t.id) && out.push({ ...t, depth: 0 }));
  }
  return out;
}

/**
 * @param {object}   props
 * @param {string}   props.id          Trigger id (for a label's htmlFor).
 * @param {Array}    props.terms       [{ id, name, parent }] that exist.
 * @param {Array}    props.value       Assigned ids (categories) or names (tags).
 * @param {Function} props.onChange    (value) => void.
 * @param {Function} [props.onCreate]  async (name) => term|null. Omit to hide "Add".
 * @param {object}   props.labels      { placeholder, empty, notFound, add, name, remove }.
 */
export default function TermPicker({ id, terms, value, onChange, onCreate, labels }) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const [adding, setAdding] = useState(false);
  const [draft, setDraft] = useState("");
  const [busy, setBusy] = useState(false);

  const byId = new Map(terms.map((t) => [String(t.id), t]));
  // A value the list does not know yet (a tag typed a moment ago) still shows.
  const chips = value.map((v) => ({ id: v, name: byId.get(String(v))?.name ?? String(v) }));
  const picked = new Set(value.map(String));
  const ordered = asTree(terms);
  const listed = query
    ? ordered.filter((t) => t.name.toLowerCase().includes(query.toLowerCase())).map((t) => ({ ...t, depth: 0 }))
    : ordered;

  const remove = (v) => onChange(value.filter((x) => String(x) !== String(v)));
  const toggle = (t) => (picked.has(String(t.id)) ? remove(t.id) : onChange([...value, t.id]));

  /** Assign an existing term of that name, or create one. Closes on success only. */
  const submit = async () => {
    const name = draft.trim();
    if (!name || busy) return;
    const known = terms.find((t) => t.name.toLowerCase() === name.toLowerCase());
    if (known) {
      if (!picked.has(String(known.id))) onChange([...value, known.id]);
    } else {
      setBusy(true);
      const term = await onCreate(name);
      setBusy(false);
      // A failed create keeps the name on screen rather than losing it.
      if (!term) return;
    }
    setDraft("");
    setAdding(false);
  };

  return (
    <div className="grid gap-1.5">
      <Popover open={open} onOpenChange={setOpen}>
        <PopoverTrigger asChild>
          <button
            id={id}
            type="button"
            role="combobox"
            aria-expanded={open}
            className={cn(
              "border-input flex min-h-9 w-full cursor-pointer items-center justify-between gap-2 rounded-md border bg-transparent px-2 py-1.5 text-sm shadow-xs transition-[color,box-shadow] outline-none",
              "focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50",
            )}
          >
            <span className="flex flex-1 flex-wrap items-center gap-1 text-left">
              {chips.length === 0 ? (
                <span className="px-1 text-muted-foreground">{terms.length ? labels.placeholder : labels.empty}</span>
              ) : (
                chips.map((c) => (
                  <Badge key={String(c.id)} variant="secondary" className="gap-1 pr-1 font-normal">
                    {c.name}
                    <span
                      role="button"
                      tabIndex={-1}
                      aria-label={sprintf(labels.remove, c.name)}
                      onClick={(e) => {
                        e.stopPropagation();
                        remove(c.id);
                      }}
                      className="flex size-3.5 items-center justify-center rounded-sm hover:bg-background/60"
                    >
                      <X className="size-3" />
                    </span>
                  </Badge>
                ))
              )}
            </span>
            <ChevronDown className="size-4 shrink-0 opacity-50" />
          </button>
        </PopoverTrigger>
        <PopoverContent className="w-[var(--radix-popover-trigger-width)] p-0" align="start">
          {terms.length > 8 && (
            <div className="border-b p-2">
              <Input
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder={__("Search…", "eventful")}
                aria-label={__("Search", "eventful")}
                className="h-8"
              />
            </div>
          )}
          <div className="max-h-60 overflow-y-auto p-1">
            {listed.length === 0 ? (
              <p className="m-0 px-2 py-4 text-center text-sm text-muted-foreground">
                {terms.length ? labels.notFound : labels.empty}
              </p>
            ) : (
              listed.map((t) => (
                <label
                  key={String(t.id)}
                  className="flex cursor-pointer items-center gap-2 rounded-sm py-1.5 pr-2 text-sm hover:bg-accent hover:text-accent-foreground"
                  // Top level at 8px, each level below 16px further in.
                  style={{ paddingLeft: `${8 + t.depth * 16}px` }}
                >
                  <Checkbox checked={picked.has(String(t.id))} onCheckedChange={() => toggle(t)} />
                  <span className="flex-1">{t.name}</span>
                </label>
              ))
            )}
          </div>
        </PopoverContent>
      </Popover>

      {onCreate && (
        <>
          <div className="pt-1.5 text-right">
            <button
              type="button"
              onClick={() => {
                setAdding((v) => !v);
                setDraft("");
              }}
              aria-expanded={adding}
              className="inline-flex cursor-pointer items-center gap-1 bg-transparent p-0 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground"
            >
              {adding ? <X className="size-3" /> : <Plus className="size-3" />}
              {labels.add}
            </button>
          </div>
          {adding && (
            <div className="relative">
              <Input
                autoFocus
                value={draft}
                aria-label={labels.name}
                onChange={(e) => setDraft(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === "Enter") {
                    e.preventDefault();
                    submit();
                  } else if (e.key === "Escape") {
                    setAdding(false);
                    setDraft("");
                  }
                }}
                placeholder={labels.name}
                className="pr-16"
              />
              <Button
                type="button"
                variant="secondary"
                size="sm"
                onClick={submit}
                disabled={!draft.trim() || busy}
                className="absolute top-1 right-1 h-7"
              >
                {__("Add", "eventful")}
              </Button>
            </div>
          )}
        </>
      )}
    </div>
  );
}
