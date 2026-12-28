import { useEffect, useState } from "react";
import { HexAlphaColorPicker } from "react-colorful";
import { Pipette, RotateCcw } from "lucide-react";

import { Input } from "@/components/ui/input";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/ui/popover";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";

/** The row of one-click starting points under the gradient. */
const PRESETS = [
  "#000000",
  "#ffffff",
  "#64748b",
  "#ef4444",
  "#f97316",
  "#eab308",
  "#22c55e",
  "#3b82f6",
  "#8b5cf6",
];

/**
 * Split a stored value into an 8-digit hex the picker can drive and the alpha
 * percentage shown beside it. Anything unparseable resolves to opaque black
 * rather than throwing, so a hand-typed value in progress never breaks the UI.
 */
function toHexAlpha(value) {
  const raw = String(value ?? "").trim();

  const rgba = raw.match(
    /rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+))?\s*\)/i,
  );
  if (rgba) {
    const hex =
      "#" +
      [rgba[1], rgba[2], rgba[3]]
        .map((n) => Number(n).toString(16).padStart(2, "0"))
        .join("");
    const a = rgba[4] === undefined ? 1 : Math.min(1, Math.max(0, Number(rgba[4])));
    return { hex8: hex + alphaToHex(a), alpha: a };
  }

  // Length alone is not enough: an 8-character word like "nonsense" would
  // otherwise pass as an 8-digit hex and yield "#nonsense" with a NaN alpha.
  let hex = raw.replace(/^#/, "").toLowerCase();
  if (!/^[0-9a-f]*$/.test(hex)) return { hex8: "#000000ff", alpha: 1 };

  if (hex.length === 3) hex = hex.replace(/./g, (c) => c + c);
  if (hex.length === 6) return { hex8: `#${hex}ff`, alpha: 1 };
  if (hex.length === 8) {
    return { hex8: `#${hex}`, alpha: parseInt(hex.slice(6), 16) / 255 };
  }
  return { hex8: "#000000ff", alpha: 1 };
}

function alphaToHex(a) {
  return Math.round(Math.min(1, Math.max(0, a)) * 255)
    .toString(16)
    .padStart(2, "0");
}

/**
 * Store the shortest value that still carries the colour: a plain 6-digit hex
 * while fully opaque, 8 digits once transparency is involved. A stylesheet
 * reading this gets `#293951`, not `#293951ff`.
 */
function fromHex8(hex8) {
  return hex8.slice(7).toLowerCase() === "ff" ? hex8.slice(0, 7) : hex8;
}

/**
 * Colour control: a swatch and its value on one line, with the full picker
 * behind a popover.
 *
 * The text input stays editable while the popover is closed — pasting a brand
 * hex is the common case and should not require opening a gradient to do it.
 *
 * `defaultValue` is the field's own schema default. When the current value
 * differs from it, a reset button appears at the end of the pill that puts the
 * default back. Fields with no default of their own get a Clear instead: the
 * empty value they started at IS their default.
 */
export default function ColorPicker({ value, onChange, defaultValue = "" }) {
  const { hex8, alpha } = toHexAlpha(value);
  // An unset colour must not look like black: show an empty swatch instead.
  const isEmpty = String(value ?? "").trim() === "";
  // Kept local so typing "#1e2" doesn't get normalised out from under the caret.
  const [draft, setDraft] = useState(value ?? "");
  const [open, setOpen] = useState(false);

  useEffect(() => setDraft(value ?? ""), [value]);

  // Compared case-insensitively, and against the stored (shortest) form of each
  // — "#FFFFFF", "#ffffff" and "#ffffffff" are the same colour, and a reset
  // offered on a field already showing its default would do nothing.
  const normalize = (c) => {
    const raw = String(c ?? "").trim();
    return raw === "" ? "" : fromHex8(toHexAlpha(raw).hex8).toLowerCase();
  };
  const canReset = normalize(value) !== normalize(defaultValue);

  const commitDraft = () => {
    const next = draft.trim();
    if (next === "") {
      onChange("");
      return;
    }
    onChange(fromHex8(toHexAlpha(next).hex8));
  };

  const setAlpha = (pct) => {
    const clamped = Math.min(100, Math.max(0, Number(pct) || 0));
    onChange(fromHex8(hex8.slice(0, 7) + alphaToHex(clamped / 100)));
  };

  // Chrome/Edge only; the button is simply not offered elsewhere rather than
  // rendering something that does nothing when clicked.
  const canPick =
    typeof window !== "undefined" && typeof window.EyeDropper === "function";

  const pickFromScreen = async () => {
    try {
      const result = await new window.EyeDropper().open();
      if (result?.sRGBHex) onChange(result.sRGBHex);
    } catch {
      /* the user dismissed the picker */
    }
  };

  return (
    <div className="flex max-w-40 items-center gap-2">
      <Popover open={open} onOpenChange={setOpen}>
        <div className="border-input focus-within:border-ring focus-within:ring-ring/50 flex h-9 w-full items-center gap-2 rounded-lg border px-2 transition-[color,box-shadow] focus-within:ring-[3px]">
          <PopoverTrigger asChild>
            <button
              type="button"
              aria-label={__("Choose colour", "eventful")}
              className="relative size-7 shrink-0 cursor-pointer overflow-hidden rounded-md border"
              style={{
                // Checkerboard shows through a translucent colour, so alpha is
                // visible on the swatch itself rather than only in the field.
                backgroundImage:
                  "linear-gradient(45deg,#ccc 25%,transparent 25%,transparent 75%,#ccc 75%),linear-gradient(45deg,#ccc 25%,transparent 25%,transparent 75%,#ccc 75%)",
                backgroundSize: "8px 8px",
                backgroundPosition: "0 0, 4px 4px",
              }}
            >
              <span
                className="absolute inset-0"
                style={{
                  background: isEmpty
                    ? "linear-gradient(to top right, #fff calc(50% - 1px), #ef4444 calc(50% - 1px), #ef4444 calc(50% + 1px), #fff calc(50% + 1px))"
                    : hex8,
                }}
              />
            </button>
          </PopoverTrigger>

          <input
            value={draft}
            onChange={(e) => setDraft(e.target.value)}
            onBlur={commitDraft}
            onKeyDown={(e) => e.key === "Enter" && commitDraft()}
            placeholder={__("Default", "eventful")}
            spellCheck={false}
            className="w-full min-w-0 border-0 bg-transparent p-0 font-mono text-sm outline-none"
          />

          {canReset && (
            <button
              type="button"
              onClick={() => {
                // Drive the draft too: the value prop may not change identity
                // when the reset lands on what the text box already reads as
                // invalid/half-typed, and the effect above would not re-sync it.
                setDraft(defaultValue ?? "");
                onChange(defaultValue ?? "");
              }}
              aria-label={__("Reset to default", "eventful")}
              title={__("Reset to default", "eventful")}
              className="text-muted-foreground hover:text-foreground shrink-0 cursor-pointer transition-colors"
            >
              <RotateCcw className="size-3.5" />
            </button>
          )}
        </div>

        <PopoverContent align="start" className="w-72 p-3">
          <HexAlphaColorPicker
            color={hex8}
            onChange={(next) => onChange(fromHex8(next))}
            className="ep-colorpicker"
          />

          <div className="mt-3 flex flex-wrap gap-1.5">
            {PRESETS.map((preset) => (
              <button
                key={preset}
                type="button"
                aria-label={preset}
                onClick={() => onChange(preset)}
                className={cn(
                  "size-6 cursor-pointer rounded-md border transition-transform hover:scale-110",
                  hex8.slice(0, 7).toLowerCase() === preset &&
                    "ring-ring ring-2 ring-offset-1",
                )}
                style={{ background: preset }}
              />
            ))}
          </div>

          <div className="mt-3 flex items-center gap-1.5">
            {canPick && (
              <button
                type="button"
                onClick={pickFromScreen}
                title={__("Pick from screen", "eventful")}
                className="hover:bg-accent flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-md border"
              >
                <Pipette className="size-4" />
              </button>
            )}

            <Select value="hex" onValueChange={() => {}}>
              <SelectTrigger size="sm" className="!h-9 w-20 min-w-0 shrink-0">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="hex">HEX</SelectItem>
              </SelectContent>
            </Select>

            <Input
              value={draft}
              onChange={(e) => setDraft(e.target.value)}
              onBlur={commitDraft}
              onKeyDown={(e) => e.key === "Enter" && commitDraft()}
              spellCheck={false}
              className="!h-9 min-w-0 flex-1 font-mono text-xs"
            />

            <div className="flex h-9 w-20 shrink-0 items-center rounded-lg border px-2">
              <input
                type="number"
                min={0}
                max={100}
                value={Math.round(alpha * 100)}
                onChange={(e) => setAlpha(e.target.value)}
                className="w-full min-w-0 border-0 bg-transparent p-0 text-sm tabular-nums outline-none"
              />
              <span className="text-muted-foreground text-xs">%</span>
            </div>
          </div>
        </PopoverContent>
      </Popover>
    </div>
  );
}
