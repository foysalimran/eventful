import { useId, useState } from "react";
import { ChevronDown, X } from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/ui/popover";
import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";
import { useFieldLabelledBy } from "@/lib/fieldLabel";

/**
 * "All, or these specific ones" picker for the export panel.
 *
 * Modelled on Domain For Sale Pro's export selector: a combobox that shows the
 * chosen items as removable chips, with "All" as an explicit choice rather than
 * an empty state — so the panel always says what is about to be exported
 * instead of leaving it to be inferred from a blank control.
 *
 * @param {object}   props
 * @param {Array}    props.options  `{ value, label }` entries.
 * @param {Array}    props.value    Selected values, or `["all"]`.
 * @param {Function} props.onChange Receives the new selection.
 */
export default function LayoutMultiSelect({ options, value, onChange }) {
  const comboId = useId();
  const comboLabelledBy = useFieldLabelledBy({}, comboId);
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");

  const isAll = value.includes("all");
  const ids = value.filter((v) => v && v !== "all").map(String);
  const selected = options.filter((o) => ids.includes(String(o.value)));

  const toggleAll = () => onChange(isAll ? [] : ["all"]);
  const toggleItem = (id) => {
    const sid = String(id);
    if (isAll) return onChange([sid]);
    return onChange(
      ids.includes(sid) ? ids.filter((x) => x !== sid) : [...ids, sid],
    );
  };

  const q = query.trim().toLowerCase();
  const filtered = q
    ? options.filter((o) => o.label.toLowerCase().includes(q))
    : options;

  return (
    <Popover
      open={open}
      onOpenChange={(o) => {
        setOpen(o);
        if (!o) setQuery("");
      }}
    >
      <PopoverTrigger asChild>
        <button
          type="button"
          role="combobox"
          id={comboLabelledBy ? comboId : undefined}
          aria-labelledby={comboLabelledBy}
          aria-expanded={open}
          className={cn(
            "border-input flex min-h-9 w-full cursor-pointer items-center justify-between gap-2 !rounded-lg border bg-transparent px-3.5 py-1.5 text-sm shadow-xs transition-[color,box-shadow] outline-none",
            "focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]",
          )}
        >
          <span className="flex flex-1 flex-wrap items-center gap-1">
            {isAll ? (
              <Badge variant="secondary">
                {__("All layouts", "eventful")}
              </Badge>
            ) : selected.length === 0 ? (
              <span className="text-muted-foreground">
                {__("Select layouts…", "eventful")}
              </span>
            ) : (
              selected.map((o) => (
                <Badge key={o.value} variant="secondary" className="gap-1 pr-1">
                  {o.label}
                  <span
                    role="button"
                    tabIndex={-1}
                    onClick={(e) => {
                      e.stopPropagation();
                      toggleItem(o.value);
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
      <PopoverContent
        className="w-[var(--radix-popover-trigger-width)] p-0"
        align="start"
      >
        {options.length > 8 && (
          <div className="border-b p-2 border-border">
            <Input
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder={__("Search layouts…", "eventful")}
              className="h-8"
            />
          </div>
        )}
        <div className="max-h-60 overflow-y-auto p-1">
          {!q && (
            <label className="flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-accent hover:text-accent-foreground">
              <Checkbox checked={isAll} onCheckedChange={toggleAll} />
              <span className="flex-1 font-medium">
                {__("All layouts", "eventful")}
              </span>
            </label>
          )}
          {filtered.map((o) => (
            <label
              key={o.value}
              className="flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-accent hover:text-accent-foreground"
            >
              <Checkbox
                checked={!isAll && ids.includes(String(o.value))}
                onCheckedChange={() => toggleItem(o.value)}
              />
              <span className="flex-1 truncate">{o.label}</span>
            </label>
          ))}
          {filtered.length === 0 && (
            <p className="m-0 px-2 py-3 text-sm text-muted-foreground">
              {__("No layouts found.", "eventful")}
            </p>
          )}
        </div>
      </PopoverContent>
    </Popover>
  );
}
