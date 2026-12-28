/**
 * Venue and organizer field for the event form, built like the Category
 * field (TermPicker): a dropdown to pick what already exists, and an
 * "Add …" link under it for a new one.
 *
 * What is chosen shows as a card (name, city or email, Edit, Remove) rather
 * than as text on a button, so it is plain what the event is linked to and
 * how to change it. A chosen venue's card is itself the dropdown (an up-down
 * chevron, the list opening under it at its full width), the way a select
 * shows its value. Add and Edit open the same drawer (LinkedDrawer) with the
 * whole form, since a venue is more than a name.
 *
 * One venue (picking another replaces it), several organizers; several
 * venues too when `multiple` is set (Eventful Pro, D-75).
 */
import { useState } from "react";
import { Building2, Check, ChevronDown, ChevronsUpDown, Pencil, Plus, Users, X } from "lucide-react";

import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Popover, PopoverAnchor, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";

const WORDS = {
  venue: {
    icon: Building2,
    select: () => __("Select a venue", "eventful"),
    change: () => __("Change venue", "eventful"),
    none: () => __("No venues yet", "eventful"),
    noneHelp: () => __("Add the place where this event happens.", "eventful"),
    notFound: () => __("No venues found", "eventful"),
    add: () => __("Add Venue", "eventful"),
    /* translators: %s: venue name. */
    edit: () => __("Edit %s", "eventful"),
    /* translators: %s: venue name. */
    remove: () => __("Remove %s", "eventful"),
  },
  venues: {
    select: () => __("Select venues", "eventful"),
    change: () => __("Select more venues", "eventful"),
  },
  organizer: {
    icon: Users,
    select: () => __("Select organizers", "eventful"),
    change: () => __("Select more organizers", "eventful"),
    none: () => __("No organizers yet", "eventful"),
    noneHelp: () => __("Add the people or group behind this event.", "eventful"),
    notFound: () => __("No organizers found", "eventful"),
    add: () => __("Add Organizer", "eventful"),
    /* translators: %s: organizer name. */
    edit: () => __("Edit %s", "eventful"),
    /* translators: %s: organizer name. */
    remove: () => __("Remove %s", "eventful"),
  },
};

/**
 * @param {object}   props
 * @param {string}   props.id        Trigger id (for the field's label).
 * @param {string}   props.kind      venue|organizer.
 * @param {Array}    props.options   [{ id, title, detail, can_edit }].
 * @param {Array}    props.value     Chosen ids.
 * @param {Function} props.onChange  (ids) => void.
 * @param {boolean}  props.canCreate Whether "Add …" is offered.
 * @param {Function} props.onAdd     (title) => void: open the drawer to add.
 * @param {Function} props.onEdit    (id) => void: open the drawer to edit.
 * @param {boolean}  [props.multiple] Several can be chosen (default: organizers only).
 */
export default function LinkedPicker({ id, kind, options, value, onChange, canCreate, onAdd, onEdit, multiple: many }) {
  const multiple = many === undefined ? kind === "organizer" : !!many;
  const W = multiple && kind === "venue" ? { ...WORDS.venue, ...WORDS.venues } : WORDS[kind];
  const Icon = W.icon;
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");

  const byId = new Map(options.map((o) => [o.id, o]));
  const chosen = value.map((v) => byId.get(v) || { id: v, title: "…", detail: "", can_edit: false });
  const listed = query ? options.filter((o) => o.title.toLowerCase().includes(query.toLowerCase())) : options;
  const none = options.length === 0;
  // A single venue, once chosen, is changed from its card; the dropdown
  // button is for an empty field, or for adding more organizers.
  const showTrigger = multiple || chosen.length === 0;

  const pick = (o) => {
    if (multiple) {
      onChange(value.includes(o.id) ? value.filter((v) => v !== o.id) : [...value, o.id]);
      return;
    }
    onChange([o.id]);
    setOpen(false);
  };
  const add = () => {
    setOpen(false);
    onAdd(query.trim());
    setQuery("");
  };

  const list = (
    <PopoverContent className="w-[var(--radix-popover-trigger-width)] min-w-64 p-0" align="start">
      {options.length > 6 && (
        <div className="border-b p-2">
          <Input value={query} onChange={(e) => setQuery(e.target.value)} placeholder={__("Search…", "eventful")} aria-label={__("Search", "eventful")} className="h-8" autoFocus />
        </div>
      )}
      <div className="max-h-64 overflow-y-auto p-1">
        {none ? (
          <div className="flex flex-col items-center gap-1 px-3 py-5 text-center">
            <Icon className="size-5 text-muted-foreground" />
            <p className="m-0 text-sm font-medium text-foreground">{W.none()}</p>
            <p className="m-0 text-xs text-muted-foreground">{W.noneHelp()}</p>
          </div>
        ) : listed.length === 0 ? (
          <p className="m-0 px-2 py-4 text-center text-sm text-muted-foreground">{W.notFound()}</p>
        ) : (
          listed.map((o) => {
            const on = value.includes(o.id);
            return multiple ? (
              <label key={o.id} className="flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-accent hover:text-accent-foreground">
                <Checkbox checked={on} onCheckedChange={() => pick(o)} />
                <span className="flex min-w-0 flex-1 flex-col">
                  <span className="truncate">{o.title}</span>
                  {o.detail && <span className="truncate text-xs text-muted-foreground">{o.detail}</span>}
                </span>
              </label>
            ) : (
              <button
                key={o.id}
                type="button"
                onClick={() => pick(o)}
                className={cn("flex w-full cursor-pointer items-center gap-2 rounded-sm border-0 bg-transparent px-2 py-1.5 text-left text-sm text-foreground hover:bg-accent hover:text-accent-foreground", on && "bg-accent/60 font-medium")}
              >
                <Check className={cn("size-4 shrink-0", on ? "opacity-100" : "opacity-0")} />
                <span className="flex min-w-0 flex-1 flex-col">
                  <span className="truncate">{o.title}</span>
                  {o.detail && <span className="truncate text-xs text-muted-foreground">{o.detail}</span>}
                </span>
              </button>
            );
          })
        )}
      </div>
      {canCreate && (
        <div className="border-t p-1">
          <button
            type="button"
            onClick={add}
            className="flex w-full cursor-pointer items-center gap-2 rounded-sm border-0 bg-transparent px-2 py-1.5 text-left text-sm font-medium text-foreground hover:bg-accent"
          >
            <Plus className="size-4" />
            {query.trim() ? sprintf(/* translators: %s: typed name. */ __("Add “%s”", "eventful"), query.trim()) : W.add()}
          </button>
        </div>
      )}
    </PopoverContent>
  );

  return (
    <div className="grid gap-2">
      {chosen.length > 0 && (
        <ul className="m-0 flex list-none flex-col gap-2 p-0">
          {chosen.map((o) => {
            const body = (
              <>
                <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                  <Icon className="size-4" />
                </span>
                <span className="flex min-w-0 flex-1 flex-col">
                  <span className="truncate text-sm font-medium text-foreground">{o.title}</span>
                  {o.detail && <span className="truncate text-xs text-muted-foreground">{o.detail}</span>}
                </span>
              </>
            );
            const actions = (
              <span className="flex shrink-0 items-center">
                {o.can_edit && (
                  <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-8 text-muted-foreground hover:text-foreground"
                    onClick={() => onEdit(o.id)}
                    title={sprintf(W.edit(), o.title)}
                    aria-label={sprintf(W.edit(), o.title)}
                  >
                    <Pencil className="size-3.5" />
                  </Button>
                )}
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  className="size-8 text-muted-foreground hover:text-destructive"
                  onClick={() => onChange(value.filter((v) => v !== o.id))}
                  title={sprintf(W.remove(), o.title)}
                  aria-label={sprintf(W.remove(), o.title)}
                >
                  <X className="size-4" />
                </Button>
              </span>
            );
            const card = "m-0 flex items-center gap-1 rounded-lg border border-border bg-card p-1 pr-1.5";
            if (multiple) {
              return (
                <li key={o.id} className={card}>
                  <span className="flex min-w-0 flex-1 items-center gap-3 px-2 py-1.5">{body}</span>
                  {actions}
                </li>
              );
            }
            // The venue: the card is the dropdown. The list is anchored to the
            // whole card, so it opens under it at the same width.
            return (
              <Popover key={o.id} open={open} onOpenChange={setOpen}>
                <PopoverAnchor asChild>
                  <li className={cn(card, "transition-colors", open && "border-ring ring-[3px] ring-ring/20")}>
                    <PopoverTrigger asChild>
                      <button
                        id={id}
                        type="button"
                        role="combobox"
                        aria-expanded={open}
                        title={W.change()}
                        className="flex min-w-0 flex-1 cursor-pointer items-center gap-3 rounded-md border-0 bg-transparent px-2 py-1.5 text-left outline-none transition-colors hover:bg-accent/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                      >
                        {body}
                        <span className="sr-only">{W.change()}</span>
                        <ChevronsUpDown className="size-4 shrink-0 text-muted-foreground" />
                      </button>
                    </PopoverTrigger>
                    <span className="mx-0.5 h-5 w-px shrink-0 bg-border" aria-hidden="true" />
                    {actions}
                  </li>
                </PopoverAnchor>
                {list}
              </Popover>
            );
          })}
        </ul>
      )}

      {showTrigger && (
        <Popover open={open} onOpenChange={setOpen}>
          <PopoverTrigger asChild>
            <button
              id={id}
              type="button"
              role="combobox"
              aria-expanded={open}
              className={cn(
                "border-input flex h-9 w-full cursor-pointer items-center justify-between gap-2 rounded-md border bg-transparent px-3 text-sm shadow-xs transition-[color,box-shadow] outline-none",
                "focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50",
              )}
            >
              <span className="truncate text-muted-foreground">
                {none ? W.none() : chosen.length && multiple ? W.change() : W.select()}
              </span>
              <ChevronDown className="size-4 shrink-0 opacity-50" />
            </button>
          </PopoverTrigger>
          {list}
        </Popover>
      )}

      {canCreate && (
        <div className="text-right">
          <button
            type="button"
            onClick={() => onAdd("")}
            className="inline-flex cursor-pointer items-center gap-1 bg-transparent p-0 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground"
          >
            <Plus className="size-3" />
            {W.add()}
          </button>
        </div>
      )}
    </div>
  );
}
