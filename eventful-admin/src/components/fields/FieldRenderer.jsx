import {
  createContext,
  useContext,
  useId,
  useState,
  useRef,
  useEffect,
  useMemo,
} from "react";
import {
  ExternalLink,
  Info,
  ImagePlus,
  X,
  Check,
  Plus,
  GripVertical,
  Copy,
  Trash2,
  ChevronDown,
  Link as LinkIcon,
  Pencil,
  ArrowUp,
  ArrowRight,
  ArrowDown,
  ArrowLeft,
  Move,
  Monitor,
  Laptop,
  Tablet,
  TabletSmartphone,
  Smartphone,
  Eye,
  EyeOff,
  KeyRound,
  CalendarIcon,
  ChevronRight,
} from "lucide-react";

import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { Slider } from "@/components/ui/slider";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
import { Separator } from "@/components/ui/separator";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { Calendar } from "@/components/ui/calendar";
import { SummaryHint, SummaryValue } from "@/components/ui/summary-list";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import PortalTooltip from "@/components/PortalTooltip";
// Its own module rather than a local helper: the Settings bulk action needs the
// same combobox, and importing it back out of this file would put a cycle
// between the two.
import SearchSelect from "@/components/fields/SearchSelect";
// Its own module: it carries the 2,100-name icon list and a portalled
// dialog, neither of which belongs in the middle of the field switch.
import IconField from "@/components/fields/IconField";
// The Free plugin's Pro boundary. Pro has no equivalent — see ProLock.jsx.
import { ProTag, ProTagCorner } from "@/components/ProGate";
import { isFieldLocked, isOptionLocked } from "@/lib/proLock";
import CodeEditor from "@/components/CodeEditor";
import ColorPicker from "@/components/ColorPicker";
import RichTextEditor from "@/components/RichTextEditor";
import { isVisible, isTruthy } from "@/lib/dependency";
import OptionLabel from "@/lib/optionIcons";
import { isTabVisible } from "@/lib/layoutSections";
import { ButtonGroup, ButtonGroupItem } from "@/components/ui/button-group";
import { usePersistentTab } from "@/hooks/usePersistentTab";
import { sectionTabIcon } from "@/lib/sectionTabIcon";
import {
  GOOGLE_FONTS,
  SAFE_WEB_FONTS,
  GOOGLE_FONTS_VARIANTS,
} from "@/lib/googleFonts";
import { cn, safeJson } from "@/lib/utils";
import { FieldLabelContext, useFieldLabelledBy } from "@/lib/fieldLabel";
import { apiUrl } from "@/lib/api";
import { __, sprintf } from "@/lib/i18n";

const ep = window.eventfulAdmin || {};

/**
 * The full merged value map for the screen, reachable from any depth.
 *
 * Fields inside a container — a fieldset, an accordion panel, a Content Fields
 * row — are rendered against their container's own slice of the values, which
 * is where their siblings live and where their ids are unique. Their
 * `dependency` rules, though, routinely name a control outside that slice:
 * `eventful_layout_preset`, which is not even in the same meta blob. The
 * framework covered that with a `data-depend-global` flag that widened the
 * jQuery selector to the whole document; this is the same widening, and
 * `isVisible` consults it whenever the local scope has no such key.
 */
const RootValues = createContext(null);

/**
 * The root map, falling back to the scope in hand at the top level (and in any
 * caller that renders fields outside a provider).
 *
 * @param {object} values The local scope.
 * @returns {object}
 */
function useRootValues(values) {
  return useContext(RootValues) ?? values;
}

/** Render trusted plugin HTML (titles/help/desc come from PHP config). */
function Html({ html, className }) {
  if (!html) return null;
  return (
    <div className={className} dangerouslySetInnerHTML={{ __html: html }} />
  );
}

/**
 * Plain-text reading of a field's old tooltip HTML (`title_help`), for fields
 * with no `subtitle` of their own. The settings UI no longer has a tooltip
 * surface to put that HTML in — see FieldLabel — so this is what lets its
 * information reach the field at all, as the same description-under-the-title
 * line every other field uses. Tags are dropped rather than preserved: a
 * subtitle is one plain line, and the source HTML's "Open Docs" button has
 * nowhere to go there.
 */
function stripHelpHtml(html) {
  if (!html) return "";
  if (typeof document === "undefined") {
    return html.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim();
  }
  const el = document.createElement("div");
  el.innerHTML = html;

  // The two buttons every tooltip ends with ("Open Docs", "Demo"). They have
  // nowhere to go on a description line, and reading them out of the element's
  // text content is what glued "Open DocsDemo" onto the end of the sentence.
  el.querySelectorAll("a").forEach((a) => a.remove());

  // The wrappers the configs actually use. The earlier selectors carried a
  // `-pro-` infix that appears in none of them, so every description fell
  // through to the whole element's text.
  const parts = el.querySelectorAll(
    ".eventful-info-label, .eventful-info-desc, .eventful-info-content, .eventful-info-contnet",
  );
  const text = parts.length
    ? Array.from(parts)
        .map((n) => n.textContent || "")
        .join(" ")
    : el.textContent || "";

  return text.replace(/\s+/g, " ").trim();
}

/**
 * Resolve an option's display label.
 *
 * The configs let an option be an object rather than a string: `{ text, image }`
 * for a layout card, and — after the schema layer normalises the "(Pro)" label
 * convention — `{ text, pro_only }` for any gated choice. A text-rendering
 * field must print the string, never the object: an object as a React child
 * throws (React error #31), which is exactly what a locked `select` or `radio`
 * option would have done here.
 *
 * Fields that want the object itself (the layout tiles, image pickers) read it
 * directly and do not call this.
 *
 * @param {unknown} v The option value.
 * @returns {unknown} Its display text.
 */
function optionLabel(v) {
  if (v && typeof v === "object" && !Array.isArray(v)) {
    return v.text ?? v.label ?? v.title ?? "";
  }
  return v;
}

function optionEntries(options) {
  if (!options) return [];
  if (Array.isArray(options)) return options.map((o) => [o, o]);
  return Object.entries(options);
}

/** Open the WordPress media modal and resolve to the chosen attachment. */
function pickMedia(onPick) {
  const wp = window.wp;
  if (!wp || !wp.media) {
    alert(
      __(
        "WordPress media library is unavailable on this screen.",
        "eventful",
      ),
    );
    return;
  }
  const frame = wp.media({
    title: __("Select image", "eventful"),
    multiple: false,
  });
  frame.on("select", () => {
    const a = frame.state().get("selection").first().toJSON();
    onPick({ id: a.id, url: a.url, alt: a.alt, title: a.title });
  });
  frame.open();
}

// ─── Composite field components ────────────────────────────────────────────────


/**
 * Container field that groups several sub-sections behind a horizontal tab
 * strip (Page Options → Content / Style / Typography).
 *
 * Purely a layout wrapper: every tab's fields keep their own top-level ids and
 * write straight back to the shared `values` map through the same
 * `onChange(id, val)` contract, so dependencies, validation and saving behave
 * exactly as if the fields were rendered flat — and edits made on one tab are
 * still there after switching away and back, because the values never lived in
 * this component to begin with.
 *
 * The strip deliberately reuses the segmented control from the editor's own tab
 * bar rather than inventing a second tab style for the same screen.
 */
function SectionTabField({ field, values, onChange }) {
  // Only the tabs that still have something in them. A tab whose every field is
  // conditioned away is dropped rather than shown empty — which is what the
  // previous admin did for the Pagination tab under Display Options once a
  // carousel was chosen, and for Navigation/Pagination/Miscellaneous under
  // Carousel Controls once the Ticker style was.
  const tabs = useMemo(
    () =>
      (Array.isArray(field.tabs) ? field.tabs : []).filter((tab) =>
        isTabVisible(tab, values),
      ),
    [field.tabs, values],
  );
  // Which tab was open last time survives a reload. Keyed on the field's own
  // id so two strips on one screen do not remember over each other; the tab
  // ids fall back to their titles, which the server already derives.
  //
  // The `section_tab` configs carry an id for this and nothing else — without
  // one the key below is null and the hook stores nothing, which is what this
  // strip was quietly doing.
  const tabIds = useMemo(
    () => tabs.map((tab, i) => String(tab.id ?? i)),
    [tabs],
  );
  const [index, setActive] = usePersistentTab(
    field.id ? `eventful_tab_${field.id}` : null,
    tabIds,
  );

  if (!tabs.length) return null;

  const current = tabs[index];

  return (
    // No border of its own: this renders inside the editor's card, which
    // already provides one. A second border here drew a box within a box and
    // cost horizontal room on every screen size.
    <div className="flex flex-col">
      {tabs.length > 1 && (
      <div className="p-3 border-b border-border bg-muted/30">
        {/* Scrolls rather than wraps on narrow screens, so the content below
            never gets pushed down by a two-line tab strip on a tablet. */}
        <div className="px-1 -mx-1 overflow-x-auto">
          <div className="inline-flex gap-1 p-1 rounded-md bg-muted">
            {tabs.map((tab, i) => {
              const Icon = sectionTabIcon(tab.title);
              const isActive = i === index;
              return (
                <button
                  key={tab.id || i}
                  type="button"
                  role="tab"
                  aria-selected={isActive}
                  onClick={() => setActive(i)}
                  className={cn(
                    "inline-flex items-center gap-2 whitespace-nowrap rounded-md px-3.5 py-1.5 text-sm font-medium transition-colors cursor-pointer",
                    isActive
                      ? "bg-background text-foreground shadow-sm"
                      : "text-muted-foreground hover:text-foreground",
                  )}
                >
                  <Icon className="size-4 shrink-0" />
                  {tab.title}
                </button>
              );
            })}
          </div>
        </div>
      </div>
      )}

      <div className="min-w-0">
        <FieldRenderer
          fields={current.fields || []}
          values={values}
          onChange={onChange}
          variant="row"
        />
      </div>
    </div>
  );
}

/**
 * Masked secret/API-key input (type: "api_key"). Renders a leading key glyph
 * and a trailing show/hide toggle so the value stays hidden by default but can
 * be revealed for verification — the shadcn-style API key pattern.
 */
function ApiKeyField({ field, value, onChange }) {
  const [show, setShow] = useState(false);
  return (
    <div className="relative max-w-xl">
      <KeyRound className="absolute -translate-y-1/2 pointer-events-none left-3 top-1/2 size-4 text-muted-foreground" />
      <Input
        type={show ? "text" : "password"}
        value={value ?? ""}
        placeholder={field.placeholder || ""}
        onChange={(e) => onChange(e.target.value)}
        className="pr-10 font-mono pl-9"
        autoComplete="off"
        spellCheck={false}
        data-1p-ignore
      />
      <button
        type="button"
        onClick={() => setShow((s) => !s)}
        tabIndex={-1}
        aria-label={show ? __("Hide API key", "eventful") : __("Show API key", "eventful")}
        className="absolute top-0 right-0 flex items-center justify-center w-10 h-full transition-colors cursor-pointer text-muted-foreground hover:text-foreground"
      >
        {show ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
      </button>
    </div>
  );
}

function MediaField({ value, onChange }) {
  const url = value && typeof value === "object" ? value.url : value;
  return (
    <div className="flex items-center gap-3">
      {url ? (
        <div className="relative">
          <img
            src={url}
            alt=""
            className="object-contain w-24 h-16 border rounded"
          />
          <button
            type="button"
            onClick={() => onChange("")}
            className="absolute flex items-center justify-center rounded-full -right-2 -top-2 size-5 bg-destructive text-destructive-foreground"
          >
            <X className="size-3" />
          </button>
        </div>
      ) : (
        <div className="flex items-center justify-center w-16 h-16 border border-dashed rounded-md text-muted-foreground">
          <ImagePlus className="size-5" />
        </div>
      )}
      <Button
        type="button"
        variant="outline"
        size="sm"
        onClick={() =>
          pickMedia((m) =>
            onChange(
              typeof value === "object" && value ? { ...value, ...m } : m,
            ),
          )
        }
      >
        {url
          ? __("Change image", "eventful")
          : __("Select image", "eventful")}
      </Button>
    </div>
  );
}

function ColorField({ value, onChange, defaultValue = "" }) {
  return (
    <ColorPicker
      value={value}
      onChange={onChange}
      defaultValue={defaultValue}
    />
  );
}

function ColorGroupField({ field, value, onChange }) {
  const obj = value && typeof value === "object" ? value : {};
  // A group's `default` is a map keyed the same way its options are, so each
  // colour in the group resets to its own default rather than the group's first.
  const defaults =
    field.default && typeof field.default === "object" ? field.default : {};
  // Each colour is a labelled column, laid out side by side. The label sits
  // above its swatch rather than in a fixed-width gutter beside it: the pair
  // then reads as one control with two halves, which is what a group is, and a
  // longer label no longer either wraps inside the gutter or pushes its field
  // out of line with the one below.
  return (
    <div className="flex flex-wrap gap-6">
      {optionEntries(field.options).map(([key, label]) => (
        <div key={key} className="flex flex-col gap-1.5">
          <span className="text-xs font-medium text-muted-foreground">
            {label}
          </span>
          <ColorField
            value={obj[key]}
            onChange={(c) => onChange({ ...obj, [key]: c })}
            defaultValue={defaults[key]}
          />
        </div>
      ))}
    </div>
  );
}

function SliderField({ field, value, onChange }) {
  const min = field.min ?? 0;
  const max = field.max ?? 100;
  const step = field.step ?? 1;
  const num = value === "" || value === undefined ? min : Number(value);

  return (
    // The track flexes, the number box does not. Every child used to be
    // `shrink-0` at a fixed width, so the row's intrinsic size — 192px of
    // slider plus a 96px input plus gaps — was simply wider than the control
    // column on a laptop, and the part that overflowed was the input the user
    // types into. `max-w-lg` capped how wide the row could grow but did
    // nothing about that, because a cap is not a floor. Now the input keeps
    // its 96px, the track takes whatever is left down to a 120px floor, and
    // `flex-wrap` catches the case where even that will not fit.
    <div className="flex flex-wrap items-center w-full max-w-lg gap-x-4 gap-y-2">
      <Slider
        min={min}
        max={max}
        step={step}
        value={[num]}
        onValueChange={([next]) => onChange(next)}
        className="min-w-[120px] flex-1"
        aria-label={field.title || undefined}
      />
      <Input
        type="number"
        min={min}
        max={max}
        step={step}
        value={num}
        onChange={(e) => onChange(Number(e.target.value))}
        className="h-9! w-24 shrink-0"
      />
      {field.unit && (
        <span className="text-sm text-muted-foreground shrink-0">
          {field.unit}
        </span>
      )}
    </div>
  );
}

function Switch({ on, onChange, label, className }) {
  return (
    <button
      type="button"
      role="switch"
      aria-checked={on}
      aria-label={label}
      onClick={() => onChange(!on)}
      className={cn(
        "relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full transition-colors",
        on ? "bg-primary" : "bg-muted-foreground/30",
        className,
      )}
    >
      <span
        className={cn(
          "inline-block size-5 rounded-full bg-white shadow transition-transform",
          on ? "translate-x-5" : "translate-x-0.5",
        )}
      />
    </button>
  );
}

/**
 * A standalone boolean field. The description sits beside the switch rather
 * than under it — a switch is short enough that a stacked caption reads as a
 * separate thought. Falls back to the schema's on/off wording when a field
 * supplies one instead of a description.
 */
function SwitcherField({ field, value, onChange }) {
  const on = isTruthy(value);
  const stateLabel = on ? field.text_on : field.text_off;

  return (
    <div className="flex items-center gap-3">
      <Switch on={on} onChange={(next) => onChange(next ? "1" : "0")} label={field.title} />
      {field.desc ? (
        <Html
          html={field.desc}
          className="text-sm text-muted-foreground [&_a]:text-primary [&_a]:underline [&_p]:m-0"
        />
      ) : (
        stateLabel && (
          <span className="text-sm text-muted-foreground">{stateLabel}</span>
        )
      )}
    </div>
  );
}

function SelectedCheck() {
  return (
    <span className="absolute right-1.5 top-1.5 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow">
      <Check className="size-3" />
    </span>
  );
}

/**
 * Pre-defined color scheme picker. Renders each scheme as a pure-CSS two-tone
 * swatch (left = primary, right = secondary) instead of a bundled PNG, matching
 * the old previews. Selection/hover/active/selected states and the saved value
 * (the option key) are identical to the image-based control it replaces.
 */
function ColorSchemeSelectField({ field, value, onChange }) {
  return (
    <div className="flex flex-wrap gap-3">
      {optionEntries(field.options).map(([key, colors]) => {
        const selected = String(value) === String(key);
        const primary = colors?.primary || "#ccc";
        const secondary = colors?.secondary || "#999";
        // Optional, and only the schemes that need naming carry one — the four
        // numbered presets are told apart by their colours alone, but "Global
        // Brand Colors" is a different *kind* of choice (a live reference to
        // Settings rather than a fixed pair) and an unlabelled swatch would not
        // say so. Schemes without a name render as they always did.
        const label = colors?.label || "";
        return (
          <button
            key={key}
            type="button"
            onClick={() => onChange(key)}
            aria-pressed={selected}
            aria-label={
              label || `${__("Color scheme", "eventful")} ${key}`
            }
            className={cn(
              "relative flex flex-col items-center gap-1.5 overflow-hidden rounded-md border-2 p-0.5 transition cursor-pointer",
              selected
                ? "border-primary ring-2 ring-primary/30"
                : "border-input hover:border-primary/50",
            )}
          >
            <span
              className="flex w-24 h-16 overflow-hidden rounded-md"
              style={{ background: `linear-gradient(to right, ${primary} 0 50%, ${secondary} 50% 100%)` }}
            />
            {/* No scheme carries a `label` today, so nothing renders here — the
                capability is kept because it costs nothing and a named scheme
                is one schema key away. Overlaid rather than placed under the
                swatch, so a named tile stays exactly as tall as the bare ones
                beside it; centred by the button's own `items-center`, since an
                absolutely positioned flex child keeps the static position that
                alignment gives it. */}
            {label && (
              <span className="absolute bottom-0.75 max-w-24 px-1 pb-0.5 text-center text-[11px] leading-tight font-medium text-white">
                {label}
              </span>
            )}
            {selected && <SelectedCheck />}
          </button>
        );
      })}
    </div>
  );
}

function ImageSelectField({ field, value, onChange }) {
  return (
    <div className="flex flex-wrap gap-3">
      {optionEntries(field.options).map(([key, img]) => {
        const selected = String(value) === String(key);
        return (
          <button
            key={key}
            type="button"
            onClick={() => onChange(key)}
            className={cn(
              "relative overflow-hidden rounded-md border-2 p-0.5 transition cursor-pointer",
              selected
                ? "border-primary ring-2 ring-primary/30"
                : "border-input hover:border-primary/50",
            )}
          >
            <img
              src={img}
              alt={key}
              className="object-cover w-24 h-16 rounded-md bg-muted"
              onError={(e) => {
                e.currentTarget.style.visibility = "hidden";
              }}
            />
            {selected && <SelectedCheck />}
          </button>
        );
      })}
    </div>
  );
}

function LayoutPresetOption({ optKey, opt, selected, locked, onChange }) {
  // Keep the demo icon visible while its tooltip is open, even though the
  // tooltip panel is portaled outside this option's hover group.
  const [tooltipOpen, setTooltipOpen] = useState(false);

  return (
    <div
      className={cn(
        "group relative flex flex-col items-center",
        locked && "select-none",
      )}
    >
      {/* The PRO marker sits in the tile's top-right corner, where the
          framework admin drew it. Opaque with a border rather than the tag's
          flat grey: it lies over artwork that is dark on one thumbnail and
          near-white on the next, and has to read on both. */}
      {locked && (
        <ProTag className="pointer-events-none absolute right-px top-px z-10 ml-0 bg-[#cbd6df] px-2 text-foreground dark:bg-background/95" />
      )}

      {/* Thumbnail selects the layout. */}
      <button
        type="button"
        onClick={() => !locked && onChange(optKey)}
        disabled={locked}
        aria-disabled={locked || undefined}
        className={cn(
          "block overflow-hidden text-left transition",
          locked ? "cursor-default opacity-50" : "cursor-pointer",
        )}
        aria-pressed={selected}
      >
        {opt.image && (
          <img
            src={opt.image}
            alt={opt.text}
            className={cn(
              // Natural size, capped — never stretched. `w-full` sized the
              // image to the tile, and the tile (a flex item with no width of
              // its own) sized to its widest child, which is the label. So the
              // artwork was scaled by the length of its caption: on Icon Shape,
              // whose options are 34px icons, "Circle" drew a small tile and
              // "Icon only" a much larger one, all four blurry from upscaling.
              // The layout thumbnails are unaffected — they declare 120x90 and
              // still land at the same 70px-tall box the cap gives them.
              "h-auto max-h-[70px] w-auto max-w-full rounded-[4px] border object-contain xl:max-h-[90px]",
              selected ? "border-primary" : "border-transparent",
            )}
            onError={(e) => {
              e.currentTarget.style.visibility = "hidden";
            }}
          />
        )}
      </button>

      {/* Label + live-demo link (shown on hover, when active, or while its tooltip is open). */}
      <div className="flex items-center justify-center gap-1 px-2 py-1.5">
        <button
          type="button"
          onClick={() => onChange(optKey)}
          className="text-xs font-medium transition-colors cursor-pointer hover:text-primary"
        >
          {opt.text || optKey}
        </button>
        {opt.option_demo_url && (
          <PortalTooltip
            content={
              <span className="text-[13px] leading-4.5 text-white">
                {__("Demo", "eventful")}
              </span>
            }
            placement="bottom"
            variant="legacy"
            maxWidth={160}
            padding="4px 10px"
            delay={140}
            grace={200}
            onVisibleChange={setTooltipOpen}
          >
            <a
              href={opt.option_demo_url}
              target="_blank"
              rel="noreferrer"
              onClick={(e) => e.stopPropagation()}
              aria-label={__("Demo", "eventful")}
              className={cn(
                "inline-flex text-muted-foreground transition-opacity hover:text-primary",
                selected || tooltipOpen
                  ? "opacity-100"
                  : "opacity-0 group-hover:opacity-100 focus-visible:opacity-100",
              )}
            >
              <ExternalLink className="size-3.5" />
            </a>
          </PortalTooltip>
        )}
      </div>

      {selected && <SelectedCheck />}
    </div>
  );
}

function LayoutPresetField({ field, value, onChange }) {
  return (
    <div className="flex flex-wrap gap-2">
      {optionEntries(field.options).map(([key, opt]) => (
        // Most of the Free plugin's locked surface is here: the layouts a Free
        // install cannot use (Masonry, List, Table, Accordion, and the carousel
        // and timeline variants). The tile is still drawn — you can see what
        // the layout looks like — it simply cannot be chosen, which is what the
        // framework's layout_preset.php did with `disabled`.
        <LayoutPresetOption
          key={key}
          optKey={key}
          opt={opt}
          locked={isOptionLocked(opt)}
          selected={String(value) === String(key)}
          onChange={onChange}
        />
      ))}
    </div>
  );
}

/**
 * WordPress-style link control: an "Add Link" button that expands an inline
 * editor (URL + link text + open-in-new-tab), then collapses to an editable
 * summary. Stored value keeps the framework's { url, text, target } shape.
 */
function LinkField({ value, onChange }) {
  const v =
    value && typeof value === "object"
      ? value
      : { url: "", text: "", target: "_self" };
  const hasLink = !!v.url;
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState(v);

  const openEditor = () => {
    setDraft(
      value && typeof value === "object"
        ? value
        : { url: "", text: "", target: "_self" },
    );
    setEditing(true);
  };
  const apply = () => {
    // Spread the draft first so any legacy keys saved by the old framework are preserved.
    const base = draft && typeof draft === "object" ? draft : {};
    onChange({
      ...base,
      url: draft.url || "",
      text: draft.text || "",
      target: draft.target || "_self",
    });
    setEditing(false);
  };
  const remove = () => {
    onChange({ url: "", text: "", target: "_self" });
    setEditing(false);
  };

  if (editing) {
    return (
      <div className="grid max-w-xl gap-3 p-3 border rounded-md bg-muted/20">
        <div className="grid gap-1.5">
          <span className="text-xs text-muted-foreground">URL</span>
          <Input
            autoFocus
            placeholder="https://example.com"
            value={draft.url || ""}
            onChange={(e) => setDraft({ ...draft, url: e.target.value })}
          />
        </div>
        <div className="grid gap-1.5">
          <span className="text-xs text-muted-foreground">Link text</span>
          <Input
            placeholder="Link text"
            value={draft.text || ""}
            onChange={(e) => setDraft({ ...draft, text: e.target.value })}
          />
        </div>
        <label className="flex items-center gap-2 text-sm cursor-pointer text-foreground">
          <Checkbox
            checked={draft.target === "_blank"}
            onCheckedChange={(c) =>
              setDraft({ ...draft, target: c ? "_blank" : "_self" })
            }
          />
          Open in new tab
        </label>
        <div className="flex gap-2">
          <Button type="button" size="sm" onClick={apply}>
            Apply
          </Button>
          <Button
            type="button"
            size="sm"
            variant="outline"
            onClick={() => setEditing(false)}
          >
            Cancel
          </Button>
        </div>
      </div>
    );
  }

  if (hasLink) {
    return (
      <div className="flex items-center max-w-xl gap-2 px-3 py-2 border rounded-md bg-muted/20">
        <LinkIcon className="size-4 shrink-0 text-muted-foreground" />
        <a
          href={v.url}
          target="_blank"
          rel="noreferrer"
          className="flex-1 min-w-0 text-sm underline truncate text-primary"
        >
          {v.text || v.url}
        </a>
        <button
          type="button"
          onClick={openEditor}
          title="Edit link"
          className="flex items-center justify-center transition rounded-md cursor-pointer size-7 text-muted-foreground hover:bg-muted hover:text-foreground"
        >
          <Pencil className="size-3.5" />
        </button>
        <button
          type="button"
          onClick={remove}
          title="Remove link"
          className="flex items-center justify-center transition rounded-md cursor-pointer size-7 text-muted-foreground hover:bg-destructive hover:text-destructive-foreground"
        >
          <X className="size-3.5" />
        </button>
      </div>
    );
  }

  return (
    <Button type="button" size="sm" onClick={openEditor}>
      <LinkIcon /> Add Link
    </Button>
  );
}

/** Name of a spacing input (each is one side of the field). */
function spacingSideLabel(side) {
  return {
    all: __("All sides", "eventful"),
    top: __("Top", "eventful"),
    right: __("Right", "eventful"),
    bottom: __("Bottom", "eventful"),
    left: __("Left", "eventful"),
  }[side];
}

function SpacingField({ field, value, onChange }) {
  const v = value && typeof value === "object" ? value : {};
  const units =
    Array.isArray(field.units) && field.units.length ? field.units : null;
  const unit = v.unit || field.unit || (units ? units[0] : "px");

  // Unit shown on the right of each input group: a select when several units are
  // available, otherwise a static suffix (matches the classic spacing field).
  const renderUnit = () =>
    units && units.length > 1 ? (
      // A native <select> paints its own arrow inside its box, and this one sits
      // in a group that clips its overflow — so the arrow landed on top of the
      // label and "px" read as a smudge. The select keeps the behaviour and
      // drops the native arrow; the chevron is drawn alongside, with room
      // reserved for it, so the unit stays legible.
      <span className="relative flex items-center border-l h-9 bg-muted/50">
        <select
          value={unit}
          onChange={(e) => onChange({ ...v, unit: e.target.value })}
          aria-label={__("Unit", "eventful")}
          className="h-9 cursor-pointer appearance-none border-0 bg-transparent py-0 pl-2 pr-5 text-xs text-muted-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
        >
          {units.map((u) => (
            <option key={u} value={u}>
              {u}
            </option>
          ))}
        </select>
        <ChevronDown
          className="absolute right-1 opacity-50 pointer-events-none size-3"
          aria-hidden="true"
        />
      </span>
    ) : (
      <span className="flex items-center px-2 text-xs border-l h-9 bg-muted/50 text-muted-foreground">
        {unit}
      </span>
    );

  // One connected [icon | number | unit] group for a given side key.
  const group = (icon, side) => (
    <div
      key={side}
      className="flex items-center overflow-hidden border rounded"
    >
      <span className="flex items-center justify-center w-8 border-r h-9 bg-muted/50 text-muted-foreground">
        {icon}
      </span>
      <input
        type="number"
        value={v[side] ?? ""}
        onChange={(e) => onChange({ ...v, [side]: e.target.value, unit })}
        aria-label={[field.title, spacingSideLabel(side)].filter(Boolean).join(", ")}
        className="px-2 text-sm bg-transparent border-0 outline-none h-9 w-14"
      />
      {renderUnit()}
    </div>
  );

  // Single "all sides" input (field.all === true with an {all: …} value shape).
  if (field.all) {
    return (
      <div className="flex flex-wrap items-center gap-2">
        {group(<Move className="size-3.5" />, "all")}
      </div>
    );
  }

  return (
    <div className="flex flex-wrap items-center gap-2">
      {group(<ArrowUp className="size-3.5" />, "top")}
      {group(<ArrowRight className="size-3.5" />, "right")}
      {group(<ArrowDown className="size-3.5" />, "bottom")}
      {group(<ArrowLeft className="size-3.5" />, "left")}
    </div>
  );
}

/** Responsive column count per breakpoint (type: "column"). */
function ColumnField({ value, onChange }) {
  const v = value && typeof value === "object" ? value : {};
  // Device icon per breakpoint (replaces the old IcoFont glyphs): sized largest
  // → smallest so the responsive order reads at a glance. The label stays as a
  // hover tooltip for accessibility.
  const breakpoints = [
    ["lg_desktop", __("Large Desktop", "eventful"), Monitor],
    ["desktop", __("Desktop", "eventful"), Laptop],
    ["tablet", __("Tablet", "eventful"), Tablet],
    [
      "mobile_landscape",
      __("Mobile Landscape", "eventful"),
      TabletSmartphone,
    ],
    ["mobile", __("Mobile", "eventful"), Smartphone],
  ];
  return (
    <div className="flex flex-wrap items-center gap-2">
      {breakpoints.map((bp) => {
        const [key, label, Icon] = bp;
        return (
          <div
            key={key}
            className="flex items-center overflow-hidden border rounded-md h-9 bg-background focus-within:ring-1 focus-within:ring-ring"
          >
            <PortalTooltip content={label}>
              <span className="flex items-center h-full px-2 border-r bg-muted/40 text-muted-foreground">
                <Icon className="size-4" aria-label={label} />
              </span>
            </PortalTooltip>
            <Input
              type="number"
              min={1}
              value={v[key] ?? ""}
              onChange={(e) => onChange({ ...v, [key]: e.target.value })}
              className="w-16 h-full text-center bg-transparent border-0 shadow-none focus-visible:ring-0"
            />
          </div>
        );
      })}
    </div>
  );
}

/** Border width + style + color (type: "border"). */
function BorderField({ value, onChange }) {
  const v = value && typeof value === "object" ? value : {};
  const upd = (patch) => onChange({ ...v, ...patch });
  const styles = ["solid", "dashed", "dotted", "double", "none"];
  return (
    <div className="flex flex-wrap items-center gap-3">
      <div className="flex flex-col items-center gap-1">
        <Input
          type="number"
          min={0}
          value={v.all ?? ""}
          onChange={(e) => upd({ all: e.target.value })}
          className="w-20"
        />
        <span className="text-[11px] text-muted-foreground">width (px)</span>
      </div>
      <div className="flex flex-col gap-1">
        <Select
          value={String(v.style || "solid")}
          onValueChange={(s) => upd({ style: s })}
        >
          <SelectTrigger size="sm" className="w-28">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {styles.map((s) => (
              <SelectItem key={s} value={s} className="capitalize">
                {s}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <span className="text-[11px] text-muted-foreground">style</span>
      </div>
      <div className="flex flex-col gap-1">
        <ColorField value={v.color} onChange={(c) => upd({ color: c })} />
        <span className="text-[11px] text-muted-foreground">color</span>
      </div>
    </div>
  );
}

/** Box-shadow editor (type: "box_shadow"). */
function BoxShadowField({ value, onChange }) {
  const v = value && typeof value === "object" ? value : {};
  const upd = (patch) => onChange({ ...v, ...patch });
  const nums = [
    ["horizontal", "X"],
    ["vertical", "Y"],
    ["blur", "Blur"],
    ["spread", "Spread"],
  ];
  return (
    <div className="flex flex-wrap items-center gap-3">
      {nums.map(([key, label]) => (
        <div key={key} className="flex flex-col items-center gap-1">
          <Input
            type="number"
            value={v[key] ?? ""}
            onChange={(e) => upd({ [key]: e.target.value })}
            className="w-20"
          />
          <span className="text-[11px] text-muted-foreground">{label}</span>
        </div>
      ))}
      <div className="flex flex-col gap-1">
        <ColorField value={v.color} onChange={(c) => upd({ color: c })} />
        <span className="text-[11px] text-muted-foreground">color</span>
      </div>
    </div>
  );
}

// Font-family choices for the typography control. The stored value is the
// family-name string (matches the front-end `font-family` key). Grouped into
// Safe Web Fonts + the full Google Fonts set (mirrors better-chat-support-pro).
const SAFE_FONT_OPTIONS = SAFE_WEB_FONTS.map((f) => ({ value: f, label: f }));
const GOOGLE_FONT_OPTIONS = GOOGLE_FONTS.map((f) => ({ value: f, label: f }));
const FONT_FAMILY_GROUPS = [
  { label: "Safe Web Fonts", options: SAFE_FONT_OPTIONS },
  { label: "Google Fonts", options: GOOGLE_FONT_OPTIONS },
];

// Google-font variant tokens (e.g. "normal", "italic", "700", "700italic") →
// { weight, style } and back, plus a human label (matches the Codestar field).
const WEIGHT_LABELS = {
  100: "Thin",
  200: "Extra-Light",
  300: "Light",
  400: "Normal",
  500: "Medium",
  600: "Semi-Bold",
  700: "Bold",
  800: "Extra-Bold",
  900: "Ultra-Bold",
};

function variantToWeightStyle(variant) {
  const italic = /italic$/.test(variant);
  let weight = variant.replace(/italic$/, "");
  if (weight === "" || weight === "normal" || weight === "regular")
    weight = "normal";
  return { weight, style: italic ? "italic" : "normal" };
}

function weightStyleToVariant(weight, style) {
  let w = String(weight ?? "").toLowerCase();
  if (w === "" || w === "normal" || w === "regular" || w === "400")
    w = "normal";
  if (w === "bold") w = "700";
  const italic = style === "italic";
  if (w === "normal") return italic ? "italic" : "normal";
  return italic ? `${w}italic` : w;
}

function variantLabel(variant) {
  const { weight, style } = variantToWeightStyle(variant);
  const num = weight === "normal" ? 400 : parseInt(weight, 10);
  const name = WEIGHT_LABELS[num] || weight;
  return `${name} ${num}${style === "italic" ? " Italic" : ""}`;
}

const TEXT_TRANSFORM_OPTIONS = [
  { value: "", label: "Default" },
  { value: "none", label: "None" },
  { value: "capitalize", label: "Capitalize" },
  { value: "uppercase", label: "Uppercase" },
  { value: "lowercase", label: "Lowercase" },
  { value: "initial", label: "Initial" },
  { value: "inherit", label: "Inherit" },
];

const TEXT_ALIGN_OPTIONS = [
  { value: "inherit", label: "Inherit" },
  { value: "left", label: "Left" },
  { value: "center", label: "Center" },
  { value: "right", label: "Right" },
  { value: "justify", label: "Justify" },
];


/** Numeric px field used for the responsive font-size / line-height controls. */
function TypoPxField({ label, value, onChange }) {
  return (
    // Column with the input pushed to the bottom, not a two-row grid: these sit
    // six abreast and their labels are different lengths, so below about
    // 1400px "Line Height (Tablet)" wraps to two lines while "Font Size" does
    // not — and every input in the row lands at a different height. `h-full`
    // plus `mt-auto` keeps the controls on one line however the labels fall.
    <div className="flex h-full min-w-[120px] max-w-[120px] flex-col gap-1.5">
      <span className="text-xs text-muted-foreground">{label}</span>
      {/* The unit sits *beside* the input, not floating over it. As an
          absolutely-positioned badge it needed the input to reserve room with
          right padding, and that reservation is a guess: once the column
          narrowed past it the digits were clipped behind the badge — "40"
          reading as "4". In the flow the two share the width by construction,
          and the input can shrink to nothing before it overlaps anything. */}
      <div className="border-input focus-within:border-ring focus-within:ring-ring/50 mt-auto flex h-9 items-center gap-1 rounded-md border bg-transparent pr-1.5 pl-2.5 shadow-xs transition-[color,box-shadow] focus-within:ring-[3px]">
        <input
          inputMode="numeric"
          value={value ?? ""}
          onChange={(e) => onChange(e.target.value)}
          // `flex-1 w-0`, not `w-full`: an <input> carries an intrinsic width
          // from its `size` attribute, and `width:100%` leaves that as the
          // flex basis — so the field kept asking for more room than the cell
          // had and the digits ran under the unit. A zero basis makes the
          // remaining space the whole of its width.
          className="flex-1 w-0 min-w-0 text-sm bg-transparent outline-none"
        />
        <span className="pointer-events-none shrink-0 rounded bg-muted px-1 py-0.5 text-[10px] text-muted-foreground">
          px
        </span>
      </div>
    </div>
  );
}

const _dfsLoadedFonts = new Set();
/** Inject a Google Font stylesheet so the preview renders in the chosen face. */
function loadGoogleFont(family) {
  if (!family || typeof document === "undefined") return;
  if (!GOOGLE_FONTS_VARIANTS[family] || _dfsLoadedFonts.has(family)) return;
  _dfsLoadedFonts.add(family);
  const link = document.createElement("link");
  link.rel = "stylesheet";
  link.href = `https://fonts.googleapis.com/css?family=${encodeURIComponent(family).replace(/%20/g, "+")}&display=swap`;
  document.head.appendChild(link);
}

/**
 * Typography control matching the legacy framework field. Every key round-trips
 * to the front-end unchanged: font-family, text-transform, text-align, font-size,
 * line-height, {tablet,mobile}-{font-size,line-height}, color, hover_color.
 * Sizes are stored as raw numbers (the front-end appends `px`). Other saved
 * keys (font-weight, font-style, type, …) are preserved on every update.
 */
function TypographyField({ field, value, onChange }) {
  const v = value && typeof value === "object" ? value : {};
  const upd = (patch) => onChange({ ...v, ...patch });

  // Current font family. SearchSelect keeps a previously-saved value that isn't
  // in the list visible on its own, so no synthesised option is needed here.
  const fam = v["font-family"];

  // Font Style (variant) options come from the selected font's variants — like
  // the Codestar typography field. Selecting one drives font-weight/font-style.
  const familyVariants = (fam && GOOGLE_FONTS_VARIANTS[fam]) || [];
  const hasStyle = familyVariants.length > 0;
  const styleOptions = familyVariants.map((vt) => ({
    value: vt,
    label: variantLabel(vt),
  }));
  const currentVariant = weightStyleToVariant(
    v["font-weight"],
    v["font-style"],
  );
  const styleValue =
    styleOptions.find((o) => o.value === currentVariant) || null;

  // Load the chosen Google font so the preview renders in that typeface.
  useEffect(() => {
    loadGoogleFont(fam);
  }, [fam]);

  const sizeFields = [
    { key: "font-size", label: __("Font Size", "eventful") },
    { key: "line-height", label: __("Line Height", "eventful") },
    {
      key: "tablet-font-size",
      label: __("Font Size (Tablet)", "eventful"),
    },
    {
      key: "tablet-line-height",
      label: __("Line Height (Tablet)", "eventful"),
    },
    {
      key: "mobile-font-size",
      label: __("Font Size (Mobile)", "eventful"),
    },
    {
      key: "mobile-line-height",
      label: __("Line Height (Mobile)", "eventful"),
    },
  ];

  return (
    <div className="flex flex-col max-w-full gap-4">
      {/* One wrapping flex line for all ten controls — the four selects and
          the six size boxes together, not a row each. Kept apart, the size
          boxes had to start a fresh line instead of filling the space left
          beside Text Transform, so a wide column read 3 + 4 + 2 with a ragged
          hole in it. In one container they flow continuously and the wrap
          falls wherever the column actually ends.

          Fixed widths rather than fractional tracks, because the width that
          decides how many fit belongs to this column, not the window: the
          editor sidebar and the label track take most of it, so a viewport
          `xl:` six-up was still handing each box ~60px and clipping "40". */}
      <div className="flex flex-wrap gap-3">
        <div className="grid min-w-[250px] max-w-[250px] gap-1.5">
          <span className="text-xs text-muted-foreground">
            {__("Font Family", "eventful")}
          </span>
          <SearchSelect
            searchable
            clearable
            options={FONT_FAMILY_GROUPS}
            value={fam || ""}
            onChange={(familyName) => {
              const vars = familyName
                ? GOOGLE_FONTS_VARIANTS[familyName] || []
                : [];
              const def = vars.includes("normal") ? "normal" : vars[0];
              const ws = def
                ? variantToWeightStyle(def)
                : { weight: "", style: "" };
              upd({
                "font-family": familyName,
                "font-weight": ws.weight,
                "font-style": ws.style,
              });
            }}
            placeholder={__("Select a font", "eventful")}
          />
        </div>
        {hasStyle && (
          <div className="grid min-w-[200px] max-w-[200px] gap-1.5">
            <span className="text-xs text-muted-foreground">
              {__("Font Style", "eventful")}
            </span>
            <SearchSelect
              clearable
              options={styleOptions}
              value={styleValue ? styleValue.value : ""}
              onChange={(variant) => {
                const ws = variant
                  ? variantToWeightStyle(variant)
                  : { weight: "", style: "" };
                upd({ "font-weight": ws.weight, "font-style": ws.style });
              }}
              placeholder={__("Select style", "eventful")}
            />
          </div>
        )}
        <div className="grid min-w-[120px] max-w-[120px] gap-1.5">
          <span className="text-xs text-muted-foreground">
            {__("Text Transform", "eventful")}
          </span>
          <SearchSelect
            options={TEXT_TRANSFORM_OPTIONS}
            value={v["text-transform"] || ""}
            onChange={(val) => upd({ "text-transform": val })}
            placeholder={__("Default", "eventful")}
          />
        </div>
        <div className="grid min-w-[120px] max-w-[120px] gap-1.5">
          <span className="text-xs text-muted-foreground">
            {__("Text Align", "eventful")}
          </span>
          <SearchSelect
            options={TEXT_ALIGN_OPTIONS}
            value={v["text-align"] || ""}
            onChange={(val) => upd({ "text-align": val })}
            placeholder={__("Default", "eventful")}
          />
        </div>
        {sizeFields.map((f) => (
          <TypoPxField
            key={f.key}
            label={f.label}
            value={v[f.key]}
            onChange={(val) => upd({ [f.key]: val })}
          />
        ))}
      </div>

      {(field.color !== false || field.hover_color) && (
        <div className="flex flex-wrap gap-6">
          {field.color !== false && (
            <div className="grid gap-1.5">
              <span className="text-xs text-muted-foreground">
                {__("Font Color", "eventful")}
              </span>
              <ColorField
                value={v.color}
                onChange={(c) => upd({ color: c })}
                defaultValue={field.default?.color}
              />
            </div>
          )}
          {field.hover_color && (
            <div className="grid gap-1.5">
              <span className="text-xs text-muted-foreground">
                {__("Hover Color", "eventful")}
              </span>
              <ColorField
                value={v.hover_color}
                onChange={(c) => upd({ hover_color: c })}
                defaultValue={field.default?.hover_color}
              />
            </div>
          )}
        </div>
      )}

      {fam && (
        <div
          className="px-4 py-3 border rounded-md bg-card text-foreground"
          style={{
            fontFamily: `'${fam}'`,
            fontWeight: v["font-weight"] || undefined,
            fontStyle: v["font-style"] || undefined,
            textTransform: v["text-transform"] || undefined,
            textAlign: v["text-align"] || undefined,
            fontSize: v["font-size"] ? `${v["font-size"]}px` : undefined,
            lineHeight: v["line-height"] ? `${v["line-height"]}px` : undefined,
            color: v.color || undefined,
          }}
        >
          {__(
            "The quick brown fox jumps over the lazy dog",
            "eventful",
          )}
        </div>
      )}
    </div>
  );
}

function BackgroundField({ value, onChange }) {
  const v = value && typeof value === "object" ? value : {};
  const upd = (patch) => onChange({ ...v, ...patch });
  const selects = [
    ["background-repeat", ["repeat", "no-repeat", "repeat-x", "repeat-y"]],
    [
      "background-position",
      ["left top", "center top", "right top", "center center", "center bottom"],
    ],
    ["background-size", ["auto", "cover", "contain"]],
    ["background-attachment", ["scroll", "fixed"]],
  ];
  return (
    <div className="grid max-w-full gap-3 p-3 border rounded-md">
      <MediaField
        value={v["background-image"]}
        onChange={(m) => upd({ "background-image": m && m.url ? m.url : "" })}
      />
      {/* `minmax(0,1fr)`, not the `sm:grid-cols-2` shorthand: a bare `1fr`
          track is `minmax(auto,1fr)`, so a child refuses to shrink below its
          content and spills into the column beside it — which is how "center
          center" ended up under the neighbouring select's chevron on a narrow
          screen. `min-w-0` on each cell is the same fix one level down. */}
      <div className="grid gap-3 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
        {selects.map(([key, opts]) => (
          <div key={key} className="grid min-w-0 gap-1.5">
            <span className="text-xs capitalize text-muted-foreground">
              {key.replace("background-", "")}
            </span>
            <Select
              value={String(v[key] ?? "")}
              onValueChange={(val) => upd({ [key]: val })}
            >
              <SelectTrigger className="w-full min-w-0">
                <SelectValue placeholder="—" />
              </SelectTrigger>
              <SelectContent>
                {opts.map((o) => (
                  <SelectItem key={o} value={o}>
                    {o}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        ))}
      </div>
    </div>
  );
}

function JsonField({ value, onChange }) {
  const [text, setText] = useState(() => JSON.stringify(value ?? {}, null, 2));
  return (
    <Textarea
      value={text}
      onChange={(e) => {
        setText(e.target.value);
        try {
          onChange(JSON.parse(e.target.value));
        } catch {
          /* keep typing until valid */
        }
      }}
      rows={5}
      spellCheck={false}
      className="max-w-full font-mono text-xs"
    />
  );
}

/**
 * Field title + optional ⓘ help tooltip. Shared by top-level fields and the
 * sub-fields rendered inside repeater/group rows so the label/tooltip is identical.
 *
 * `compact` is the sidebar summary row: 13px, and the explanation stays behind
 * the ⓘ rather than printing under the label, because that row has one line to
 * spend and the control is sitting on the other end of it.
 */
function FieldLabel({ field, compact = false, id }) {
  if (!field.title) return null;
  // A field with no subtitle of its own falls back to its old tooltip's text
  // (see stripHelpHtml) — the row still carries that information, just as the
  // description line every other field already uses instead of a ⓘ icon.
  const subtitle = field.subtitle || stripHelpHtml(field.title_help);
  // `hint_only` asks for the Status treatment: the explanation behind the ⓘ
  // rather than printed under the label. A summary row gets it unconditionally,
  // having only one line to spend.
  const hintOnly = compact || Boolean(field.hint_only);
  return (
    <span
      className={cn(
        "flex flex-col gap-0.5 font-medium text-foreground",
        compact ? "text-[13px]" : "text-sm",
      )}
    >
      <span className="flex items-center gap-1.5">
        <span id={id}>{field.title}</span>
        {field.required && (
          <span className="text-destructive" aria-hidden="true">
            *
          </span>
        )}
        {/* A summary row has one line and spends it on the control, so the
            explanation lives behind the ⓘ — the same affordance, in the same
            place, as the hand-written Status row above it. */}
        {hintOnly && subtitle && <SummaryHint content={subtitle} />}
      </span>
      {!hintOnly && subtitle && (
        <span className="text-xs font-normal text-muted-foreground">
          {subtitle}
        </span>
      )}
    </span>
  );
}

/**
 * Multi-select for `select` fields with `multiple: true` (e.g. Multi Page(s),
 * Include Only / Exclude domains). Built from shadcn primitives (Popover +
 * checkbox list + Badge chips) so it matches the rest of the admin UI. The
 * value is stored as an array of string ids — the exact shape the framework
 * persisted, so existing saved values keep working with no migration.
 */
function MultiSelectField({ field, value, onChange }) {
  const comboId = useId();
  const comboLabelledBy = useFieldLabelledBy({}, comboId);
  // `String(l)` printed "[object Object]" for a locked option, whose label is
  // `{ text, pro_only }`; and without `locked` a Pro-only choice — Pinterest,
  // Instagram and VK under Select Sharing Media — was fully tickable.
  const opts = optionEntries(field.options).map(([v, l]) => ({
    value: String(v),
    label: String(optionLabel(l)),
    locked: isOptionLocked(l),
  }));
  const current = Array.isArray(value)
    ? value.map(String)
    : value
      ? [String(value)]
      : [];

  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");

  const placeholder = field.placeholder || __("Select some options", "eventful");
  const emptyMessage = field.empty_message || __("No options found", "eventful");

  const toggle = (val) =>
    onChange(current.includes(val) ? current.filter((v) => v !== val) : [...current, val]);
  const remove = (val) => onChange(current.filter((v) => v !== val));

  const filtered = query
    ? opts.filter((o) => o.label.toLowerCase().includes(query.toLowerCase()))
    : opts;

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <button
          type="button"
          role="combobox"
          id={comboLabelledBy ? comboId : undefined}
          aria-labelledby={comboLabelledBy}
          aria-expanded={open}
          className={cn(
            "border-input flex min-h-9 w-full max-w-xl items-center justify-between gap-2 !rounded-lg border bg-transparent px-3.5 py-1.5 text-sm shadow-xs transition-[color,box-shadow] outline-none cursor-pointer",
            "focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
          )}
        >
          <span className="flex flex-wrap items-center flex-1 gap-1">
            {current.length === 0 ? (
              <span className="text-muted-foreground">{placeholder}</span>
            ) : (
              opts
                .filter((o) => current.includes(o.value))
                .map((o) => (
                  <Badge key={o.value} variant="secondary" className="gap-1 pr-1">
                    {o.label}
                    <span
                      role="button"
                      tabIndex={-1}
                      aria-label={__("Remove", "eventful")}
                      onClick={(e) => {
                        e.stopPropagation();
                        remove(o.value);
                      }}
                      className="flex size-3.5 items-center justify-center rounded-sm hover:bg-background/60"
                    >
                      <X className="size-3" />
                    </span>
                  </Badge>
                ))
            )}
          </span>
          <ChevronDown className="opacity-50 size-4 shrink-0" />
        </button>
      </PopoverTrigger>
      <PopoverContent
        // Not portalled: these fields also render inside the bulk-edit dialog,
        // whose scroll lock swallows the wheel over a portalled list.
        portal={false}
        className="w-[var(--radix-popover-trigger-width)] p-0"
        align="start"
      >
        {/* Auto-shown for long lists, and forced by `search` for pickers where
            typing is the expected way in (e.g. choosing domains). */}
        {(field.search === true || opts.length > 8) && (
          <div className="p-2 border-b border-border">
            <Input
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder={__("Search…", "eventful")}
              className="h-8"
            />
          </div>
        )}
        <div className="p-1 overflow-y-auto max-h-60">
          {filtered.length === 0 ? (
            <p className="px-2 py-4 text-sm text-center text-muted-foreground">{emptyMessage}</p>
          ) : (
            filtered.map((o) => (
              <label
                key={o.value}
                className={cn(
                  "flex items-center gap-2 rounded-sm px-2 py-1.5 text-sm",
                  o.locked
                    ? "cursor-default opacity-50"
                    : "cursor-pointer hover:bg-accent hover:text-accent-foreground",
                )}
              >
                <Checkbox
                  checked={!o.locked && current.includes(o.value)}
                  disabled={o.locked}
                  onCheckedChange={() => !o.locked && toggle(o.value)}
                />
                <span className="flex-1">{o.label}</span>
                {o.locked && <ProTag />}
              </label>
            ))
          )}
        </div>
      </PopoverContent>
    </Popover>
  );
}

/** Build an empty row from a repeater/group's subfield defaults. */
function emptyRow(subFields) {
  const row = {};
  (subFields || []).forEach((f) => {
    if (f.id) row[f.id] = f.default ?? "";
  });
  return row;
}

/**
 * Repeater / group field: an ordered list of rows, each a record of the
 * subfields. The stored value is an array of objects keyed by subfield id,
 * matching the PHP framework's serialized shape (round-trips unchanged).
 */
function RepeaterField({ field, value, onChange }) {
  // A repeater row is its own scope; anything a sub-field's rule names that the
  // row does not hold resolves against the screen's root map.
  const root = useRootValues({});
  const subFields = field.fields || [];
  const rows = Array.isArray(value) ? value : [];
  const max = field.max ? Number(field.max) : 0;
  const canAdd = !max || rows.length < max;

  // Which rows are expanded. Track by index; adjusted on add/remove/reorder.
  const [openRows, setOpenRows] = useState(() => new Set());
  const dragIndex = useRef(null);
  const [dragOver, setDragOver] = useState(null);

  const commit = (next) => onChange(field.id, next);

  const toggleOpen = (index) =>
    setOpenRows((prev) => {
      const next = new Set(prev);
      next.has(index) ? next.delete(index) : next.add(index);
      return next;
    });

  const updateRow = (index, subId, val) => {
    commit(
      rows.map((row, i) =>
        i === index ? { ...(row || {}), [subId]: val } : row,
      ),
    );
  };

  const addRow = () => {
    if (!canAdd) return;
    commit([...rows, emptyRow(subFields)]);
    setOpenRows((prev) => new Set(prev).add(rows.length)); // open the new row
  };

  const cloneRow = (index) => {
    if (!canAdd) return;
    const copy = JSON.parse(JSON.stringify(rows[index] || {}));
    commit([...rows.slice(0, index + 1), copy, ...rows.slice(index + 1)]);
  };

  const removeRow = (index) => {
    commit(rows.filter((_, i) => i !== index));
    setOpenRows((prev) => {
      // Drop the removed index and shift higher indices down by one.
      const next = new Set();
      prev.forEach((i) => {
        if (i === index) return;
        next.add(i > index ? i - 1 : i);
      });
      return next;
    });
  };

  const moveRow = (from, to) => {
    if (from === to || to < 0 || to >= rows.length) return;
    const next = [...rows];
    const [moved] = next.splice(from, 1);
    next.splice(to, 0, moved);
    commit(next);
  };

  // Header summary: first non-empty text-ish subfield value, else a numbered fallback.
  const rowSummary = (row, index) => {
    const first = subFields.find(
      (s) => s.id && typeof (row || {})[s.id] === "string" && (row || {})[s.id],
    );
    return (first && row[first.id]) || `${field.title || "Item"} #${index + 1}`;
  };

  return (
    <div className="flex flex-col max-w-full gap-2">
      {/* A repeater's empty state is the one place it can say what happens
          while it is empty — "No items yet" says only that it is. Schemas that
          have something useful to say declare `empty_message`; the rest keep
          the generic line. Untranslated before, too. */}
      {rows.length === 0 && (
        <p className="m-0 text-sm text-muted-foreground">
          {field.empty_message || __("No items yet.", "eventful")}
        </p>
      )}
      {rows.map((row, index) => {
        const open = openRows.has(index);
        return (
          <div
            key={index}
            className={cn(
              "rounded-md border bg-card transition-colors",
              dragOver === index && "border-primary",
            )}
            onDragOver={(e) => {
              if (dragIndex.current === null) return;
              e.preventDefault();
              if (dragOver !== index) setDragOver(index);
            }}
            onDrop={(e) => {
              e.preventDefault();
              if (dragIndex.current !== null) moveRow(dragIndex.current, index);
              dragIndex.current = null;
              setDragOver(null);
            }}
          >
            <div className="flex items-center gap-1.5 px-2 py-2">
              <span
                draggable
                onDragStart={() => {
                  dragIndex.current = index;
                }}
                onDragEnd={() => {
                  dragIndex.current = null;
                  setDragOver(null);
                }}
                title="Drag to reorder"
                className="flex items-center justify-center size-7 cursor-grab text-muted-foreground active:cursor-grabbing"
              >
                <GripVertical className="size-4" />
              </span>
              <button
                type="button"
                onClick={() => toggleOpen(index)}
                className="flex items-center flex-1 min-w-0 gap-2 text-left"
              >
                <ChevronDown
                  className={cn(
                    "size-4 shrink-0 text-muted-foreground transition-transform",
                    open ? "" : "-rotate-90",
                  )}
                />
                <span className="text-sm font-medium truncate text-foreground">
                  {rowSummary(row, index)}
                </span>
              </button>
              <button
                type="button"
                onClick={() => cloneRow(index)}
                disabled={!canAdd}
                title="Duplicate"
                className="flex items-center justify-center transition rounded-md cursor-pointer size-7 text-muted-foreground hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40"
              >
                <Copy className="size-3.5" />
              </button>
              <button
                type="button"
                onClick={() => removeRow(index)}
                title={__("Remove", "eventful")}
                className="flex items-center justify-center transition rounded-md cursor-pointer size-7 text-muted-foreground hover:bg-destructive hover:text-destructive-foreground"
              >
                <Trash2 className="size-3.5" />
              </button>
            </div>

            {open && (
              <div className="px-4 border-t divide-y divide-border/60">
                {subFields.map((sub, si) => {
                  if (!isVisible(sub.dependency, row || {}, root)) return null;
                  const subKey = sub.id || `${sub.type}-${si}`;
                  return (
                    <div
                      key={subKey}
                      className="grid gap-2 py-4 sm:grid-cols-[160px_1fr] sm:items-start sm:gap-6"
                    >
                      <div className="pt-0">
                        <FieldLabel field={sub} />
                      </div>
                      <div className="min-w-0">
                        <Control
                          field={sub}
                          value={sub.id ? (row || {})[sub.id] : undefined}
                          onChange={(subId, val) =>
                            updateRow(index, subId, val)
                          }
                        />
                        {sub.desc && (
                          <Html
                            html={sub.desc}
                            className="mt-3 text-xs text-muted-foreground [&_a]:text-primary [&_a]:underline"
                          />
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </div>
        );
      })}
      {canAdd && (
        <Button
          type="button"
          size="sm"
          className="self-start mt-1"
          onClick={addRow}
        >
          <Plus />{" "}
          {field.button_title ||
            field.add_button ||
            __("Add New", "eventful")}
        </Button>
      )}
    </div>
  );
}

function TextField({ field, value, onChange, type = "text" }) {
  const max = Number(field.max_length) || 0;
  const current = value ?? "";
  const len = String(current).length;

  const input = (
    <Input
      type={type}
      value={current}
      placeholder={field.placeholder || ""}
      min={field.min}
      max={field.max}
      step={field.step}
      maxLength={max || undefined}
      onChange={(e) => onChange(e.target.value)}
      className={cn(field.prepend || field.append ? "max-w-xs" : "max-w-xl")}
    />
  );

  return (
    <div className="grid max-w-xl gap-1.5">
      {field.prepend || field.append ? (
        <div className="flex items-center gap-2">
          {field.prepend && (
            <span className="text-sm select-none whitespace-nowrap text-muted-foreground">
              {field.prepend}
            </span>
          )}
          {input}
          {field.append && (
            <span className="text-sm select-none whitespace-nowrap text-muted-foreground">
              {field.append}
            </span>
          )}
        </div>
      ) : (
        input
      )}
      {max > 0 && (
        <span
          className={cn(
            "justify-self-end text-xs tabular-nums",
            len > max * 0.9 ? "text-amber-600" : "text-muted-foreground",
          )}
        >
          {len} / {max}
        </span>
      )}
    </div>
  );
}


/**
 * Single-choice cards. Used where the choice changes which other fields apply,
 * so each option carries a one-line explanation of what it does.
 */
function RadioCardsField({ field, value, onChange }) {
  const options = Object.entries(field.options || {});

  return (
    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      {options.map(([val, opt]) => (
        <RadioCard
          key={val}
          optKey={val}
          opt={opt}
          selected={String(value) === String(val)}
          onChange={onChange}
        />
      ))}
    </div>
  );
}

/**
 * One card on a `radio_cards` chooser.
 *
 * Its own component because the demo link needs hover state of its own, and
 * because the link cannot live inside the card: the card is a <button>, and an
 * <a> nested in a button is invalid markup that browsers reparent — so the link
 * is a sibling positioned over the card's corner instead.
 */
function RadioCard({ optKey, opt, selected, onChange }) {
  const [tooltipOpen, setTooltipOpen] = useState(false);

  const title = typeof opt === "string" ? opt : opt?.title || optKey;
  const desc = typeof opt === "string" ? "" : opt?.desc || "";
  const demoUrl = typeof opt === "string" ? "" : opt?.option_demo_url || "";

  return (
    <div className="relative group">
      <button
        type="button"
        role="radio"
        aria-checked={selected}
        onClick={() => onChange(optKey)}
        className={cn(
          "flex h-full w-full cursor-pointer items-start gap-3 rounded-lg border p-4 text-left transition",
          selected
            ? "border-primary bg-primary/5 ring-1 ring-primary"
            : "hover:border-muted-foreground/40 hover:bg-accent/40",
        )}
      >
        <span
          className={cn(
            "mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full border",
            selected ? "border-primary" : "border-muted-foreground/50",
          )}
        >
          {selected && <span className="rounded-full size-2 bg-primary" />}
        </span>
        <span className="min-w-0">
          <span className="block text-sm font-medium text-foreground">
            {title}
          </span>
          {desc && (
            <span className="mt-0.5 block text-xs text-muted-foreground">
              {desc}
            </span>
          )}
        </span>
      </button>

      {/* Live demo, in the card's top-right corner. Revealed on hover so the
          grid reads as a set of choices rather than a set of links, and pinned
          visible while its own tooltip is open — the tooltip is portaled out of
          this hover group, so without that the icon vanishes underneath it.
          Matches the layout chooser's demo affordance.

          The corner placement lives on this wrapper rather than on the <a>.
          PortalTooltip measures the span it wraps its child in, so an
          absolutely positioned anchor would leave that span behind in the
          normal flow at near-zero size — and the tooltip would be placed from
          the span's rect, nowhere near the icon. Positioning the whole tooltip
          instead keeps the trigger span on top of the icon, which is what it
          has to measure. */}
      {demoUrl && (
        <span className="absolute right-2.5 top-2.5 z-10 inline-flex">
          <PortalTooltip
            content={
              <span className="text-[13px] leading-[18px] text-white">
                {__("Demo", "eventful")}
              </span>
            }
            // Below the icon, same as the layout chooser's demo hint.
            placement="bottom"
            variant="legacy"
            maxWidth={160}
            padding="4px 10px"
            delay={140}
            grace={200}
            onVisibleChange={setTooltipOpen}
          >
            <a
              href={demoUrl}
              target="_blank"
              rel="noreferrer"
              aria-label={sprintf(
                /* translators: %s: the option's name, e.g. "Fixed price". */
                __("Demo: %s", "eventful"),
                title,
              )}
              className={cn(
                "inline-flex text-muted-foreground transition-opacity hover:text-primary",
                tooltipOpen
                  ? "opacity-100"
                  : "opacity-0 group-hover:opacity-100 focus-visible:opacity-100",
              )}
            >
              <ExternalLink className="size-3.5" />
            </a>
          </PortalTooltip>
        </span>
      )}
    </div>
  );
}

/**
 * A set of independent checkboxes presented under one label. Each child keeps
 * its own id so it saves flat and can be targeted by dependency rules.
 *
 * A child may also declare `disabled_when` — a dependency rule that leaves the
 * option visible but unselectable, with `disabled_desc` explaining why. That is
 * deliberately different from hiding it: the option still tells the seller it
 * exists and what it would take to use it.
 */
function CheckboxGroupField({ field, values, onChange }) {
  const root = useRootValues(values);
  const children = (field.fields || []).filter((child) =>
    isVisible(child.dependency, values, root),
  );

  return (
    <div
      className={cn(
        field.inline ? "flex flex-wrap gap-x-6 gap-y-2" : "flex flex-col gap-3",
      )}
    >
      {children.map((child) => {
        const disabled = child.disabled_when
          ? isVisible(child.disabled_when, values, root)
          : false;
        const desc = disabled && child.disabled_desc ? child.disabled_desc : child.desc;

        return (
          <label
            key={child.id}
            className={cn(
              "flex items-start gap-2.5 text-sm",
              disabled ? "cursor-not-allowed" : "cursor-pointer",
            )}
          >
            <Checkbox
              className="mt-0.5"
              disabled={disabled}
              checked={!disabled && isTruthy(values[child.id])}
              onCheckedChange={(c) => !disabled && onChange(child.id, !!c)}
            />
            <span className="min-w-0">
              <span
                className={cn(
                  "block font-medium",
                  disabled ? "text-muted-foreground" : "text-foreground",
                )}
              >
                {child.title}
              </span>
              {desc && (
                <Html
                  html={desc}
                  className="mt-0.5 block text-xs text-muted-foreground"
                />
              )}
            </span>
          </label>
        );
      })}
    </div>
  );
}

/**
 * Several related inputs on one row (e.g. an auction's minimum / increment /
 * reserve). Children save flat under their own ids; the group id is presentational.
 */
function FieldGroupField({ field, values, onChange }) {
  const root = useRootValues(values);
  return (
    <div
      className={cn(
        // `inline` sizes each control to its own content and keeps them on one
        // line (a select beside its sort direction); the default lays an even
        // grid for a block of same-shaped inputs.
        field.inline
          ? "flex flex-wrap items-center gap-3"
          : cn(
              "grid gap-3 sm:grid-cols-2",
              (field.columns || 3) >= 3 && "lg:grid-cols-3",
            ),
      )}
    >
      {(field.fields || [])
        .filter((child) => isVisible(child.dependency, values, root))
        .map((child) => (
          <div
            key={child.id}
            className={cn("grid min-w-0 gap-1.5", field.inline && "w-auto")}
          >
            {/* A child only gets a caption when it has one — an empty label
                would still reserve its line and knock the row out of line. */}
            {child.title && (
              <span className="flex flex-col gap-0.5">
                <span className="flex items-center gap-1.5 text-xs font-medium text-foreground">
                  {child.title}
                  {child.optional && (
                    <span className="font-normal text-muted-foreground">
                      {__("(optional)", "eventful")}
                    </span>
                  )}
                </span>
                {/* Falls back to the old tooltip's text when the child has no
                    subtitle of its own — see stripHelpHtml. */}
                {(child.subtitle || stripHelpHtml(child.title_help)) && (
                  <span className="text-[11px] font-normal text-muted-foreground">
                    {child.subtitle || stripHelpHtml(child.title_help)}
                  </span>
                )}
              </span>
            )}
            {/* Delegating to Control means a group can hold any field type —
                a select, a button set — not just the text inputs it was
                originally written for. */}
            <Control
              field={child}
              value={values[child.id]}
              values={values}
              onChange={onChange}
            />
          </div>
        ))}
    </div>
  );
}

/**
 * Follow-up fields that only exist because of the choice directly above them
 * (an escrow price, a sold date). The left rule and indent tie them to that
 * choice instead of letting them read as unrelated settings.
 *
 * Children render stacked — label over control — since the row grid's label
 * column belongs to the parent field.
 */
function NestedGroupField({ field, values, onChange }) {
  const root = useRootValues(values);
  const children = (field.fields || []).filter((child) =>
    isVisible(child.dependency, values, root),
  );

  if (!children.length) return null;

  return (
    <div className="pl-4 mt-4 border-l-2 border-primary/40">
      <div className="flex flex-col gap-4">
        {children.map((child, i) => (
          <Field
            key={child.id || `${child.type}-${i}`}
            field={{ ...child, nested: true }}
            value={child.id ? values[child.id] : undefined}
            values={values}
            onChange={onChange}
            variant="stacked"
          />
        ))}
      </div>
    </div>
  );
}

/**
 * The values a container's children see: what is stored, over their defaults.
 *
 * The framework fell back to `$field['default']` for any child the stored blob
 * had no entry for, which is what made a container added in a later release
 * open with sensible values on a view saved before it existed. Merging the
 * defaults in here does the same, and keeps a nested field's `dependency` —
 * `event_thumb_show == true`, say — evaluating against the value the control
 * is actually showing rather than against `undefined`.
 *
 * @param {Array}  fields The container's child field configs.
 * @param {object} stored The stored slice, if any.
 * @returns {object}
 */
function withChildDefaults(fields, stored) {
  const out = {};

  (fields || []).forEach((child) => {
    if (!child?.id) return;
    if (CONTAINER_TYPES.has(child.type)) {
      // A container states its children's defaults as a map on itself (Popup
      // Fields) as readily as on each child, so its own `default` is the
      // stored slice as far as its children are concerned.
      out[child.id] = withChildDefaults(containerChildren(child), child.default);
    } else if (child.default !== undefined) {
      out[child.id] = child.default;
    }
  });

  return { ...out, ...(stored && typeof stored === "object" ? stored : {}) };
}

/** Field types whose children's values nest under the container's own id. */
const CONTAINER_TYPES = new Set(["fieldset", "sortable", "accordion"]);

/**
 * The variant a container renders its children with.
 *
 * The same divided label-left / control-right rows the surrounding form uses,
 * so opening a Content Fields panel reads as more of the settings page rather
 * than as a differently-built control that happens to live inside it. The
 * containers render it full-bleed — no padding of their own — because the rows
 * already carry the form's padding and the rule between them belongs against
 * the panel's edges.
 */
const NESTED_ROWS = "row";

/**
 * A container's children as one list.
 *
 * An `accordion` splits its fields across `accordions[].fields`, but all of
 * them share a single value scope — the framework hands every panel the same
 * `unique[field_id]` name prefix — so they are siblings, not separate scopes.
 *
 * @param {object} field The container field config.
 * @returns {Array}
 */
function containerChildren(field) {
  if (Array.isArray(field?.accordions)) {
    return field.accordions.flatMap((panel) => panel.fields || []);
  }
  return field?.fields || [];
}

/**
 * A setter scoped to one container, writing back the whole nested object.
 *
 * @param {string}   fieldId The container's id.
 * @param {object}   scope   The container's current values (defaults merged).
 * @param {Function} onChange The parent scope's (id, value) setter.
 * @returns {Function} A (childId, value) setter.
 */
function scopedSetter(fieldId, scope, onChange) {
  return (childId, value) => onChange(fieldId, { ...scope, [childId]: value });
}

/**
 * A bordered group of related fields whose values nest under its own id.
 *
 * The framework's `fieldset`. The nesting is not cosmetic: the front end reads
 * `$options['eventful_pagination_color_set']['eventful_pagination_color']`, so
 * a fieldset rendered flat writes its settings somewhere nothing looks.
 */
function FieldsetField({ field, value, onChange }) {
  const children = field.fields || [];
  const scope = withChildDefaults(children, value);

  return (
    // Full-bleed: the rows bring their own padding and the rule between them
    // is meant to meet the card's edges, exactly as it does in the form this
    // sits inside. See NESTED_ROWS.
    <div className="overflow-hidden border rounded-lg border-border bg-card">
      <FieldRenderer
        fields={children}
        values={scope}
        onChange={scopedSetter(field.id, scope, onChange)}
        variant={NESTED_ROWS}
      />
    </div>
  );
}

/**
 * Fine-grained controls kept out of the way behind disclosure panels.
 *
 * Two shapes share this type. The framework's `accordion` field declares
 * `accordions: [{ title, fields }]` and nests every panel's values under the
 * field's own id; a plain `fields` list (no panels) is the lighter "show
 * advanced styling" disclosure the settings screens use, which stays flat.
 */
function AccordionField({ field, values, onChange }) {
  const root = useRootValues(values);

  if (Array.isArray(field.accordions) && field.accordions.length) {
    return (
      <AccordionPanelsField field={field} value={values[field.id]} onChange={onChange} />
    );
  }

  return (
    <AdvancedDisclosure field={field} values={values} root={root} onChange={onChange} />
  );
}

/** The framework's panelled `accordion`, with its own nested value scope. */
function AccordionPanelsField({ field, value, onChange }) {
  const panels = field.accordions || [];
  const scope = withChildDefaults(containerChildren(field), value);
  const setChild = scopedSetter(field.id, scope, onChange);

  // The configs mark the panels that opened on arrival with a class, and the
  // three filtering panels are all of them: each appears only once its filter
  // type has been switched on, so opening collapsed would mean a second click
  // to see the settings you just asked for.
  // Free writes `eventful-opened-accordion`, Pro `eventful-pro-opened-accordion`.
  // Matching the shared part covers both without either config changing.
  const openOnArrival = String(field.class || "").includes("opened-accordion");

  return (
    <div className="flex flex-col gap-2">
      {panels.map((panel, i) => (
        <AccordionPanel
          key={panel.title || i}
          panel={panel}
          scope={scope}
          onChange={setChild}
          defaultOpen={openOnArrival}
        />
      ))}
    </div>
  );
}

/** One collapsible panel of an `accordion`. */
function AccordionPanel({ panel, scope, onChange, defaultOpen = false }) {
  const [open, setOpen] = useState(defaultOpen);
  const root = useRootValues(scope);
  const fields = (panel.fields || []).filter((child) =>
    isVisible(child.dependency, scope, root),
  );

  if (!fields.length) return null;

  return (
    <div className="overflow-hidden border rounded-lg border-border bg-card">
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        aria-expanded={open}
        className="flex items-center w-full gap-2 px-4 py-3 text-sm font-medium text-left text-foreground hover:bg-muted/50"
      >
        <ChevronRight
          className={cn("size-4 shrink-0 transition-transform", open && "rotate-90")}
          aria-hidden="true"
        />
        <span className="flex-1 min-w-0 truncate">{panel.title}</span>
      </button>
      {open && (
        <div className="border-t border-border/60">
          <FieldRenderer
            fields={fields}
            values={scope}
            onChange={onChange}
            variant={NESTED_ROWS}
          />
        </div>
      )}
    </div>
  );
}

/**
 * The flat "show advanced styling" disclosure — a `fields` list with no panels
 * and no scope of its own, used where a preset already covers the common case.
 */
function AdvancedDisclosure({ field, values, root, onChange }) {
  const [open, setOpen] = useState(false);
  const children = (field.fields || []).filter((child) =>
    isVisible(child.dependency, values, root),
  );

  if (!children.length) return null;

  return (
    <div className="grid gap-4">
      <div>
        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() => setOpen((o) => !o)}
          aria-expanded={open}
        >
          {open
            ? field.button_hide || __("Hide advanced styling", "eventful")
            : field.button || __("Show advanced styling", "eventful")}
          <ChevronDown
            className={cn("transition-transform", open && "rotate-180")}
          />
        </Button>
      </div>
      {open && (
        <div className="grid gap-5 p-4 border rounded-md bg-muted/20">
          {children.map((child, i) => (
            <Field
              key={child.id || `${child.type}-${i}`}
              field={child}
              value={child.id ? values[child.id] : undefined}
              values={values}
              onChange={onChange}
              variant="stacked"
            />
          ))}
        </div>
      )}
    </div>
  );
}

/**
 * The Content Fields list: the parts of an event, reorderable, each one either
 * a panel of its own settings or a single on/off row.
 *
 * Two things are being edited at once, and both are stored in the same place.
 * The *order of the keys* in the value is the order the parts render in on the
 * front end — `templates/list.php` and its siblings walk `event_content_sorter`
 * in exactly the order it comes out of the database — and each key's value is
 * that part's settings. So a reorder is a rewrite of the object with its keys
 * in a new order, nothing more.
 *
 * Both shapes the framework allows are handled, because both ship: Content
 * Fields declares each part as an `accordion` and stores a settings object per
 * part, while Popup Fields declares each as a bare `switcher` and stores a
 * single value per part.
 */
function SortableField({ field, value, onChange }) {
  const [dragging, setDragging] = useState(null);
  const [over, setOver] = useState(null);

  const parts = field.fields || [];
  const byId = {};
  parts.forEach((part) => {
    if (part?.id) byId[part.id] = part;
  });

  const stored = value && typeof value === "object" ? value : {};
  const declared = field.default && typeof field.default === "object" ? field.default : {};

  // Stored order first — that is the setting — then anything the schema has
  // gained since this view was last saved, appended in declaration order. The
  // framework did the same (`array_diff_key` in EventfulField_sortable), which
  // is what keeps a new content part from jumping to the top of every layout.
  const saved = Object.keys(stored).filter((id) => byId[id]);
  const order = [
    ...saved,
    ...parts.map((part) => part.id).filter((id) => id && !saved.includes(id)),
  ];

  /** One part's value, defaults filled in. */
  const partValue = (id) => {
    const part = byId[id];
    if (CONTAINER_TYPES.has(part.type) || part.fields || part.accordions) {
      return withChildDefaults(containerChildren(part), stored[id]);
    }
    if (stored[id] !== undefined) return stored[id];
    return declared[id] !== undefined ? declared[id] : part.default;
  };

  const scope = {};
  order.forEach((id) => {
    scope[id] = partValue(id);
  });

  const setPart = (id, next) => onChange(field.id, { ...scope, [id]: next });

  /** Rewrite the value with `id` moved to `to`, keys in the new order. */
  const move = (id, to) => {
    const next = order.filter((key) => key !== id);
    next.splice(to, 0, id);
    const rebuilt = {};
    next.forEach((key) => {
      rebuilt[key] = scope[key];
    });
    onChange(field.id, rebuilt);
  };

  return (
    <div className="flex flex-col gap-2">
      {order.map((id, index) => (
        <SortableRow
          key={id}
          part={byId[id]}
          value={scope[id]}
          onChange={(next) => setPart(id, next)}
          dragging={dragging === id}
          dropTarget={over === id && dragging !== id}
          onDragStart={() => setDragging(id)}
          onDragEnd={() => {
            setDragging(null);
            setOver(null);
          }}
          onDragOver={() => setOver(id)}
          onDrop={() => {
            if (dragging && dragging !== id) move(dragging, index);
            setDragging(null);
            setOver(null);
          }}
          onMove={(delta) => {
            const to = index + delta;
            if (to >= 0 && to < order.length) move(id, to);
          }}
          canMoveUp={index > 0}
          canMoveDown={index < order.length - 1}
        />
      ))}
    </div>
  );
}

/**
 * One row of a sortable list.
 *
 * Drag to reorder, with Move up / Move down buttons alongside — dragging is
 * mouse-only, and reordering a list is exactly the kind of thing that has to
 * stay reachable from the keyboard.
 *
 * "Is this part shown at all" is the decision the list is really for, so the
 * part's own switch sits in the row header: for a bare `switcher` part that is
 * the part's whole value, and for a panelled one it is the leading switcher of
 * its first panel, still writing to the nested key it always did. Matched by
 * type and position rather than by a list of ids, so a part added later gets
 * the same treatment without a change here.
 */
function SortableRow({
  part,
  value,
  onChange,
  dragging,
  dropTarget,
  onDragStart,
  onDragEnd,
  onDragOver,
  onDrop,
  onMove,
  canMoveUp,
  canMoveDown,
}) {
  const [open, setOpen] = useState(false);
  const leaf = !part.accordions && !part.fields;
  const scope = leaf ? {} : value && typeof value === "object" ? value : {};
  const root = useRootValues(scope);

  const panels = part.accordions || [
    { title: part.title || part.id, fields: part.fields || [] },
  ];
  const title = panels[0]?.title || part.title || part.id;

  // The switch that belongs in the header, and where writing it goes.
  const nested = leaf ? null : panels[0]?.fields?.[0];
  const toggle = leaf ? (part.type === "switcher" ? part : null) : nested?.type === "switcher" ? nested : null;
  const toggleValue = leaf ? value : toggle ? scope[toggle.id] : undefined;
  const enabled = toggle ? isTruthy(toggleValue) : true;
  const setToggle = (next) =>
    leaf ? onChange(next) : onChange({ ...scope, [toggle.id]: next });

  const body = leaf
    ? []
    : panels
        .map((panel, i) => ({
          key: panel.title || i,
          title: panel.title,
          fields: (panel.fields || []).filter(
            (child) => child !== toggle && isVisible(child.dependency, scope, root),
          ),
        }))
        .filter((panel) => panel.fields.length);

  const hasBody = body.length > 0;

  return (
    <div
      draggable
      onDragStart={onDragStart}
      onDragEnd={onDragEnd}
      onDragOver={(e) => {
        e.preventDefault();
        onDragOver();
      }}
      onDrop={(e) => {
        e.preventDefault();
        onDrop();
      }}
      className={cn(
        "overflow-hidden rounded-lg border bg-card transition-colors",
        dragging ? "border-border opacity-50" : "border-border",
        dropTarget && "border-primary",
        !enabled && "bg-muted/40",
      )}
    >
      <div className="flex items-center gap-1 px-2 py-2">
        <span
          className="p-1 cursor-grab text-muted-foreground active:cursor-grabbing"
          aria-hidden="true"
        >
          <GripVertical className="size-4" />
        </span>

        <button
          type="button"
          onClick={() => setOpen((o) => !o)}
          aria-expanded={hasBody ? open : undefined}
          disabled={!hasBody}
          className={cn(
            "flex min-w-0 flex-1 items-center gap-2 rounded px-1 py-1 text-left text-sm font-medium",
            hasBody ? "hover:text-primary" : "cursor-default",
            enabled ? "text-foreground" : "text-muted-foreground",
          )}
        >
          {hasBody && (
            <ChevronRight
              className={cn(
                "size-4 shrink-0 transition-transform",
                open && "rotate-90",
              )}
              aria-hidden="true"
            />
          )}
          <span className="min-w-0 truncate">{title}</span>
        </button>

        <div className="flex shrink-0 items-center gap-0.5">
          <Button
            type="button"
            variant="ghost"
            size="icon"
            className="size-7"
            disabled={!canMoveUp}
            onClick={() => onMove(-1)}
            aria-label={sprintf(__("Move %s up", "eventful"), title)}
          >
            <ArrowUp className="size-3.5" />
          </Button>
          <Button
            type="button"
            variant="ghost"
            size="icon"
            className="size-7"
            disabled={!canMoveDown}
            onClick={() => onMove(1)}
            aria-label={sprintf(__("Move %s down", "eventful"), title)}
          >
            <ArrowDown className="size-3.5" />
          </Button>
          {toggle && (
            <span className="pl-1.5">
              <Switch
                on={enabled}
                onChange={(next) => setToggle(next ? "1" : "0")}
                label={sprintf(__("Show %s", "eventful"), title)}
              />
            </span>
          )}
        </div>
      </div>

      {open && hasBody && (
        <div className="border-t border-border/60">
          {body.map((panel, i) => (
            // A part declared with several panels keeps them as labelled
            // sections; the rule above each one continues the divider run the
            // rows themselves draw.
            <div key={panel.key} className={cn(i > 0 && "border-t border-border/60")}>
              {body.length > 1 && (
                <h5 className="m-0 border-b border-border/60 bg-muted/30 px-4 py-2.5 text-xs font-semibold uppercase tracking-wider text-muted-foreground lg:px-5">
                  {panel.title}
                </h5>
              )}
              <FieldRenderer
                fields={panel.fields}
                values={scope}
                onChange={(childId, childValue) =>
                  onChange({ ...scope, [childId]: childValue })
                }
                variant={NESTED_ROWS}
              />
            </div>
          ))}
        </div>
      )}
    </div>
  );
}

/**
 * The registered-image-size picker.
 *
 * Options come from the server (see AbstractRestController::image_size_choices),
 * because only WordPress knows which sizes a site has. Picking "custom" is what
 * reveals the Custom Size control below it — that rule is in the field configs
 * and needs nothing here beyond storing a plain string.
 */
function ImageSizesField({ field, value, onChange }) {
  const opts = optionEntries(field.options);

  if (!opts.length) {
    return (
      <p className="m-0 text-sm text-muted-foreground">
        {field.empty_message || __("No image sizes found.", "eventful")}
      </p>
    );
  }

  const current = value === undefined || value === null || value === "" ? "" : String(value);

  return (
    <Select value={current} onValueChange={onChange}>
      <SelectTrigger className="max-w-md">
        <SelectValue placeholder={field.placeholder || __("Choose a size", "eventful")} />
      </SelectTrigger>
      <SelectContent>
        {opts.map(([val, label]) => (
          <SelectItem
            key={val}
            value={String(val)}
            // Badged *and* disabled. The badge alone left the option pickable,
            // which is the one thing the lock exists to prevent.
            disabled={isOptionLocked(label)}
          >
            {optionLabel(label)}
            {isOptionLocked(label) && <ProTag />}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}

/**
 * The Custom Size control: a number per enabled side, plus an optional crop
 * style and colour.
 *
 * The framework's `dimensions_advanced`. Which boxes appear is declared by the
 * field, not fixed here — the thumbnail size fields switch `bottom`, `left` and
 * `color` off and relabel `top`/`right` as width/height, which is why the
 * placeholders and icons are read from the config rather than assumed.
 */
function DimensionsAdvancedField({ field, value, onChange }) {
  const stored = value && typeof value === "object" ? value : {};
  const defaults = field.default && typeof field.default === "object" ? field.default : {};
  const at = (key) => {
    const v = stored[key];
    return v === undefined || v === null ? (defaults[key] ?? "") : v;
  };

  const set = (key, next) => onChange({ ...defaults, ...stored, [key]: next });

  const units = Array.isArray(field.units) ? field.units : [];
  const unit = units.length === 1 ? units[0] : at("unit") || units[0] || "";

  // `all` collapses the four sides into one box; otherwise each side the field
  // has not switched off gets its own. The framework defaults every side to on.
  const sides = field.all
    ? ["all"]
    : ["top", "right", "bottom", "left"].filter((side) => field[side] !== false);

  const styles = Array.isArray(field.styles) ? field.styles : [];

  return (
    <div className="flex flex-wrap items-center gap-2">
      {sides.map((side) => (
        <div
          key={side}
          className="flex items-center gap-1.5 rounded-md border border-input px-2 py-1"
        >
          <span className="flex items-center shrink-0 text-muted-foreground">
            <OptionLabel label={field[`${side}_icon`] || ""} className="flex items-center" />
          </span>
          <Input
            type="number"
            min={field.attributes?.min ?? field.min}
            max={field.attributes?.max ?? field.max}
            value={at(side)}
            placeholder={field[`${side}_placeholder`] || side}
            onChange={(e) => set(side, e.target.value)}
            className="w-24 px-1 border-0 shadow-none h-7 focus-visible:ring-0"
          />
          {unit && (
            <span className="text-xs shrink-0 text-muted-foreground">{unit}</span>
          )}
        </div>
      ))}

      {units.length > 1 && (
        <Select value={String(at("unit") || units[0])} onValueChange={(v) => set("unit", v)}>
          <SelectTrigger className="w-24 h-9">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {units.map((u) => (
              <SelectItem key={u} value={u}>
                {u}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      )}

      {styles.length > 0 && (
        <Select value={String(at("style") || styles[0])} onValueChange={(v) => set("style", v)}>
          <SelectTrigger className="h-9 w-36">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {styles.map((style) => (
              <SelectItem key={style} value={style}>
                {style}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      )}

      {field.color !== false && (
        <ColorField
          value={at("color")}
          onChange={(v) => set("color", v)}
          defaultValue={defaults.color || ""}
        />
      )}
    </div>
  );
}

/**
 * Related switches stacked as discrete rows — label left, switch right — so a
 * set of visibility choices reads as one decision rather than several fields.
 */
function ToggleGroupField({ field, values, onChange }) {
  const root = useRootValues(values);
  return (
    <div className="flex flex-col max-w-lg gap-2">
      {(field.fields || [])
        .filter((child) => isVisible(child.dependency, values, root))
        .map((child) => (
          <div
            key={child.id}
            className="flex items-center justify-between gap-4 px-4 py-3 border rounded-md bg-muted/30"
          >
            <span className="min-w-0">
              <span className="block text-sm font-medium text-foreground">
                {child.title}
              </span>
              {child.desc && (
                <Html
                  html={child.desc}
                  className="mt-0.5 block text-xs text-muted-foreground"
                />
              )}
            </span>
            <Switch
              on={isTruthy(values[child.id])}
              onChange={(next) => onChange(child.id, next ? "1" : "0")}
              label={child.title}
            />
          </div>
        ))}
    </div>
  );
}

/**
 * Tag-style taxonomy picker. Existing terms are suggested as you type; anything
 * else is created on save, so a category never has to be set up in advance.
 */
/**
 * Category picker.
 *
 * Values are **term ids**, not names. Once the taxonomy became hierarchical a
 * name stopped being a unique handle — "Shoes" under Men and "Shoes" under
 * Women are different categories — so the id is the only thing that identifies
 * one unambiguously. Names are still what is displayed, resolved from the term
 * list this fetches. A stored *name* (a pre-3.7.0 value, or a CSV import) is
 * matched back to its term so older data keeps working.
 *
 * Two modes, chosen by `field.create`:
 *
 *  - assign (default): the domain editor's own Category field. Typing a name
 *    that does not exist yet creates it.
 *  - filter (`create: false`): the template's "Related Domains by Category"
 *    selector. It picks from categories that already exist and shows them all
 *    up front; inventing one here would filter on something no domain has.
 */
function TaxonomyField({ field, value, onChange }) {
  const comboId = useId();
  const comboLabelledBy = useFieldLabelledBy({}, comboId);
  // The name being typed into "Add Category" — not a search box; `query`
  // filters the picker.
  const [draft, setDraft] = useState("");
  const [query, setQuery] = useState("");
  const [open, setOpen] = useState(false);
  const [adding, setAdding] = useState(false);
  const [terms, setTerms] = useState([]);
  const [loaded, setLoaded] = useState(false);
  const [failed, setFailed] = useState(false);
  const [reloads, setReloads] = useState(0);
  const allowCreate = field.create !== false;

  useEffect(() => {
    if (!field.taxonomy) return undefined;

    // Aborted on unmount and whenever the taxonomy changes, so a slow response
    // cannot land on a field that has moved on — the term list it carries
    // would be for the wrong taxonomy.
    const controller = new AbortController();

    setLoaded(false);
    setFailed(false);

    fetch(apiUrl(ep.restUrl, `/taxonomy/${field.taxonomy}`), {
      headers: { "X-WP-Nonce": ep.nonce },
      signal: controller.signal,
    })
      .then(async (r) => {
        // safeJson, not r.json(): a notice printed ahead of the payload by any
        // other plugin makes the body invalid JSON, and treating that as "no
        // categories" is how an assigned category came to vanish until the
        // next reload.
        const data = await safeJson(r);
        if (!r.ok || !data || !Array.isArray(data.terms)) {
          throw new Error("terms request failed");
        }
        setTerms(data.terms);
        setLoaded(true);
      })
      .catch((e) => {
        if (e.name === "AbortError") return;
        setTerms([]);
        setFailed(true);
        setLoaded(true);
      });

    return () => controller.abort();
  }, [field.taxonomy, reloads]);

  // Stored values may be ids (current) or names (legacy). Both resolve to the
  // same term, so the chips render identically either way.
  const raw = Array.isArray(value) ? value : [];
  const resolve = (v) =>
    typeof v === "number" || /^\d+$/.test(String(v))
      ? terms.find((t) => t.id === Number(v))
      : terms.find((t) => t.name.toLowerCase() === String(v).trim().toLowerCase());

  // What is assigned is what the post stores — never what happens to be
  // resolvable right now. The term list arrives in its own request, so while it
  // is in flight (or if it failed) every stored value resolves to undefined;
  // deriving the field's value from the resolved set meant an edit made in that
  // window wrote the empty set back and dropped the real assignments.
  const chips = raw.map((v) => {
    const term = resolve(v);
    if (term) {
      return { key: String(term.id), id: term.id, name: term.name, known: true };
    }

    // Unresolved: still loading, or a term that no longer exists. Either way
    // the value is kept and shown, so it survives the next save.
    return {
      key: `raw:${v}`,
      id: v,
      name: loaded && !failed ? String(v) : "…",
      known: false,
    };
  });

  // The value to write back, with resolvable entries normalized to ids so a
  // legacy name is upgraded on the first edit — and anything unresolved passed
  // through untouched rather than discarded.
  const currentValue = raw.map((v) => resolve(v)?.id ?? v);

  // Which known terms are already picked. Only resolvable ones can be, so this
  // is the right set for de-duplicating and for hiding suggestions — unlike
  // the value, which must carry everything.
  const selectedIds = chips.filter((c) => c.known).map((c) => c.id);

  /**
   * The terms in reading order, each tagged with how deep it sits.
   *
   * The endpoint orders by name, which for a hierarchical taxonomy puts
   * children wherever the alphabet lands them: "AI" sorts two rows above
   * "Technology", the parent it belongs to. Indenting that list makes the
   * indents look arbitrary rather than structural — an indented row whose
   * parent is nowhere near it reads as a rendering bug.
   *
   * So the flat list is rebuilt as a tree and walked depth-first: every child
   * immediately follows its parent, siblings keep the server's alphabetical
   * order, and the depth each row is drawn at is the depth it actually has.
   *
   * Sorted here rather than server-side because a category created from the
   * field below is appended to this list locally — ordering it on the server
   * would leave the new one stranded at the bottom until the next reload.
   */
  const orderedTerms = (() => {
    const byParent = new Map();
    const known = new Set(terms.map((t) => t.id));

    terms.forEach((term) => {
      // A term whose parent is not in this list has nothing to nest under —
      // it is a root as far as this picker can tell.
      const parent = known.has(term.parent) ? term.parent : 0;
      if (!byParent.has(parent)) byParent.set(parent, []);
      byParent.get(parent).push(term);
    });

    const out = [];
    const walk = (parent, depth) => {
      // Depth is capped rather than trusted: a term cycle (a parent that is
      // its own descendant) would otherwise recurse until the stack gives out.
      if (depth > 10) return;
      (byParent.get(parent) || []).forEach((term) => {
        out.push({ ...term, depth });
        walk(term.id, depth + 1);
      });
    };
    walk(0, 0);

    // Anything the walk could not reach (a cycle) still has to be selectable.
    if (out.length < terms.length) {
      const seen = new Set(out.map((t) => t.id));
      terms.forEach((t) => {
        if (!seen.has(t.id)) out.push({ ...t, depth: 0 });
      });
    }

    return out;
  })();

  const add = (term) => {
    if (!term || selectedIds.includes(term.id)) {
      setDraft("");
      return;
    }
    onChange([...currentValue, term.id]);
    setDraft("");
  };

  /** @returns {Promise<boolean>} whether the name ended up assigned. */
  const create = async (name) => {
    const clean = String(name).trim();
    if (!clean) return false;

    const known = terms.find(
      (t) => t.name.toLowerCase() === clean.toLowerCase(),
    );
    if (known) {
      add(known);
      return true;
    }
    if (!allowCreate) {
      setDraft("");
      return false;
    }

    // A brand-new category has no id yet, so it is created before it can be
    // selected — the value must be an id, never a name.
    try {
      const res = await fetch(apiUrl(ep.restUrl, "/categories"), {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-WP-Nonce": ep.nonce },
        body: JSON.stringify({ name: clean }),
      });
      if (!res.ok) throw new Error();
      const term = await safeJson(res);
      if (!term?.id) throw new Error("create failed");
      setTerms((t) => [...t, term]);
      onChange([...currentValue, term.id]);
    } catch {
      /* leave the draft in place so the name is not silently lost */
      return false;
    }
    setDraft("");
    return true;
  };

  // Matched against the stored value, not the resolved one, so removing a chip
  // never takes an unresolved sibling with it.
  const remove = (id) =>
    onChange(currentValue.filter((v) => String(v) !== String(id)));

  // "This taxonomy has no terms" is a claim only a successful load can make.
  const noneExist = loaded && !failed && terms.length === 0;

  // Picking and creating are two separate jobs, so they get two controls: a
  // dropdown that checks off categories that already exist, and — only where
  // inventing one makes sense — an "Add Category" input beneath it. Typing a
  // new name into the picker used to do both, which meant a typo quietly
  // created a near-duplicate category instead of finding nothing.
  // Searching flattens the tree: a match whose parent does not match has no
  // parent row above it to be indented under, so the indent would point at
  // nothing. Depth is dropped to 0 for every result.
  const listed = query
    ? orderedTerms
        .filter((t) => t.name.toLowerCase().includes(query.toLowerCase()))
        .map((t) => ({ ...t, depth: 0 }))
    : orderedTerms;

  const toggle = (term) =>
    selectedIds.includes(term.id) ? remove(term.id) : add(term);

  // The panel only closes on success; a failed create keeps the name on screen
  // rather than discarding what was typed.
  const submitDraft = async () => {
    if (await create(draft)) setAdding(false);
  };

  return (
    <div className="grid gap-1.5">
      {/* Trigger: the assigned categories as removable chips, opening the
          checklist of everything that exists. */}
      <Popover open={open} onOpenChange={setOpen}>
        <PopoverTrigger asChild>
          <button
            type="button"
            role="combobox"
            id={comboLabelledBy ? comboId : undefined}
            aria-labelledby={comboLabelledBy}
            aria-expanded={open}
            disabled={noneExist && !allowCreate}
            className={cn(
              "border-input flex min-h-9 w-full items-center justify-between gap-2 rounded-md border bg-transparent px-2 py-1.5 text-sm shadow-xs transition-[color,box-shadow] outline-none cursor-pointer",
              "focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]",
              "disabled:cursor-not-allowed disabled:opacity-50",
            )}
          >
            <span className="flex flex-wrap items-center flex-1 gap-1 text-left">
              {chips.length === 0 ? (
                <span className="px-1 text-muted-foreground">
                  {noneExist
                    ? __("No categories yet", "eventful")
                    : field.placeholder || __("Select", "eventful")}
                </span>
              ) : (
                chips.map((chip) => (
                  <Badge
                    key={chip.key}
                    variant="secondary"
                    className="gap-1 pr-1 font-normal"
                    title={
                      chip.known
                        ? undefined
                        : // Assigned, but not yet matched to a term: the list is
                          // still in flight, or the term is gone. Held rather
                          // than hidden, so the assignment is visible and
                          // survives the next save.
                          __("Loading category…", "eventful")
                    }
                  >
                    {chip.name}
                    <span
                      role="button"
                      tabIndex={-1}
                      aria-label={sprintf(
                        /* translators: %s: category name. */
                        __("Remove %s", "eventful"),
                        chip.name,
                      )}
                      onClick={(e) => {
                        e.stopPropagation();
                        remove(chip.id);
                      }}
                      className="flex size-3.5 items-center justify-center rounded-sm hover:bg-background/60"
                    >
                      <X className="size-3" />
                    </span>
                  </Badge>
                ))
              )}
            </span>
            <ChevronDown className="opacity-50 size-4 shrink-0" />
          </button>
        </PopoverTrigger>
        <PopoverContent
          // Not portalled: see the note on the option picker above.
          portal={false}
          className="w-[var(--radix-popover-trigger-width)] p-0"
          align="start"
        >
          {terms.length > 8 && (
            <div className="p-2 border-b border-border">
              <Input
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder={__("Search…", "eventful")}
                className="h-8"
              />
            </div>
          )}
          <div className="p-1 overflow-y-auto max-h-60">
            {listed.length === 0 ? (
              <p className="px-2 py-4 text-sm text-center text-muted-foreground">
                {__("No categories found", "eventful")}
              </p>
            ) : (
              listed.map((term) => (
                <label
                  key={term.id}
                  className="flex cursor-pointer items-center gap-2 rounded-sm py-1.5 pr-2 text-sm hover:bg-accent hover:text-accent-foreground"
                  // Top level sits at 8px; each level below indents by 16 more,
                  // so a child of a root category is drawn at 24px.
                  style={{ paddingLeft: `${8 + term.depth * 16}px` }}
                >
                  <Checkbox
                    checked={selectedIds.includes(term.id)}
                    onCheckedChange={() => toggle(term)}
                  />
                  <span className="flex-1">{term.name}</span>
                  {!allowCreate && (
                    <span
                      className={cn(
                        "text-xs",
                        term.domains
                          ? "text-muted-foreground"
                          : "text-amber-600 dark:text-amber-500",
                      )}
                      title={
                        term.domains
                          ? undefined
                          : __("No domains use this category yet", "eventful")
                      }
                    >
                      {term.domains ?? 0}
                    </span>
                  )}
                </label>
              ))
            )}
          </div>
        </PopoverContent>
      </Popover>

      {failed && (
        <p className="flex items-center gap-2 m-0 text-xs text-destructive">
          {__("Could not load categories.", "eventful")}
          <button
            type="button"
            onClick={() => setReloads((n) => n + 1)}
            className="p-0 text-xs font-medium underline bg-transparent cursor-pointer"
          >
            {__("Retry", "eventful")}
          </button>
        </p>
      )}

      {noneExist && !allowCreate && (
        <p className="m-0 text-xs text-muted-foreground">
          {__(
            "Categories come from your domains — add one on a domain first, then select it here.",
            "eventful",
          )}
        </p>
      )}

      {/* Create. Only where inventing a category is the point: on the template's
          "Related Domains by Category" filter it would mean filtering on
          something no domain has. */}
      {allowCreate && (
        <>
          <div className="pt-1.5 text-right">
            <button
              type="button"
              onClick={() => setAdding((v) => !v)}
              className="inline-flex items-center gap-1 p-0 text-xs font-medium transition-colors bg-transparent cursor-pointer text-muted-foreground hover:text-foreground"
            >
              {adding ? <X className="size-3" /> : <Plus className="size-3" />}
              {__("Add Category", "eventful")}
            </button>
          </div>

          {adding && (
            <div className="relative">
              <Input
                autoFocus
                value={draft}
                onChange={(e) => setDraft(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === "Enter") {
                    e.preventDefault();
                    submitDraft();
                  } else if (e.key === "Escape") {
                    setAdding(false);
                    setDraft("");
                  }
                }}
                placeholder={__("Category name", "eventful")}
                className="pr-16"
              />
              <Button
                type="button"
                variant="secondary"
                size="sm"
                onClick={submitDraft}
                disabled={!draft.trim()}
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

// When a date is picked and no time has been set yet. A deadline field reading
// "20 Aug" almost always means "through the 20th", and midnight would close
// bidding at the *start* of that day — a full day earlier than intended.
const DEFAULT_TIME = "23:59";

/**
 * Split the stored value into a calendar date and a "HH:MM" string.
 *
 * Deliberately parsed with a regex rather than `new Date(value)`: what is
 * stored is site-local wall time, not an instant, and routing it through Date's
 * own parsing would re-interpret it in the browser's timezone — which is not
 * necessarily the site's — and shift the day across midnight.
 */
function splitLocalDatetime(value) {
  const raw = typeof value === "string" ? value.trim() : "";
  const parts = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);

  if (!parts) {
    return { date: null, time: "" };
  }

  return {
    // Constructed from the parts, so the Date lands on that calendar day in the
    // browser's own timezone and the calendar highlights the right square.
    date: new Date(Number(parts[1]), Number(parts[2]) - 1, Number(parts[3])),
    time: parts[4] ? `${parts[4]}:${parts[5]}` : "",
  };
}

const pad2 = (n) => String(n).padStart(2, "0");

/** Rebuild the stored string. The inverse of splitLocalDatetime(). */
function joinLocalDatetime(date, time, withTime) {
  if (!date) {
    return "";
  }

  const day = `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;

  // A datetime with no time is not a value the server can read, so an emptied
  // time input falls back to the default rather than saving "2026-08-20T".
  return withTime ? `${day}T${time || DEFAULT_TIME}` : day;
}

// The clickable columns. Hours run high-to-low so the late-evening times a
// deadline usually lands on sit at the top of the list rather than 22 rows
// down. Minutes step in fives to keep that column short — any other minute is
// still reachable by typing into the field, which is why the input stays
// editable rather than being a read-only popover trigger.
const PICKER_HOURS = Array.from({ length: 24 }, (_, i) => 23 - i);
const PICKER_MINUTES = Array.from({ length: 12 }, (_, i) => i * 5);

/** "08/20/2026 23:59" — what the field shows and what it accepts back. */
function formatTyped(date, time, withTime) {
  if (!date) return "";

  const shown = `${pad2(date.getMonth() + 1)}/${pad2(date.getDate())}/${date.getFullYear()}`;

  return withTime && time ? `${shown} ${time}` : shown;
}

/**
 * Read a typed value back. Accepts the displayed "MM/DD/YYYY HH:mm" and the
 * stored "YYYY-MM-DD HH:MM", so pasting either shape works.
 *
 * Returns null when the text is not a complete date, which the caller treats as
 * "still typing" and leaves the saved value alone.
 */
function parseTyped(text, withTime) {
  const raw = String(text ?? "").trim();
  if (raw === "") return "";

  const us = raw.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})(?:[\s,]+(\d{1,2}):(\d{2}))?$/);
  const iso = raw.match(/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T\s]+(\d{1,2}):(\d{2}))?$/);

  let year;
  let month;
  let day;
  let hour;
  let minute;

  if (us) {
    [, month, day, year, hour, minute] = us;
  } else if (iso) {
    [, year, month, day, hour, minute] = iso;
  } else {
    return null;
  }

  const y = Number(year);
  const m = Number(month);
  const d = Number(day);
  const h = hour === undefined ? 0 : Number(hour);
  const min = minute === undefined ? 0 : Number(minute);

  if (h > 23 || min > 59) return null;

  const date = new Date(y, m - 1, d);

  // Rejects the days that do not exist — 02/31 would otherwise roll forward
  // into March rather than being refused.
  if (
    date.getFullYear() !== y ||
    date.getMonth() !== m - 1 ||
    date.getDate() !== d
  ) {
    return null;
  }

  return joinLocalDatetime(
    date,
    hour === undefined ? "" : `${pad2(h)}:${pad2(min)}`,
    withTime,
  );
}

/** One scrolling column of the time picker. */
function TimeColumn({ values, selected, onSelect, label }) {
  return (
    <div
      // The scrollbar is hidden rather than absent — the column still scrolls
      // by wheel, drag and keyboard; it just does not paint a track down the
      // middle of the popover.
      className="flex max-h-72 flex-col gap-1 overflow-y-auto border-l p-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
      role="listbox"
      aria-label={label}
    >
      {values.map((n) => {
        const active = selected === n;

        return (
          <Button
            key={n}
            type="button"
            role="option"
            aria-selected={active}
            variant={active ? "default" : "ghost"}
            size="icon"
            className="font-normal rounded-md shrink-0 tabular-nums"
            onClick={() => onSelect(n)}
          >
            {pad2(n)}
          </Button>
        );
      })}
    </div>
  );
}

/**
 * Date, and optionally time, as an editable field with a calendar-and-clock
 * popover — shadcn's date-and-time picker, in 24-hour form.
 *
 * The stored format is unchanged — "YYYY-MM-DDTHH:MM" for a datetime and
 * "YYYY-MM-DD" for a date — because it is read back server-side through
 * `DomainModel::bid_deadline()`, which parses that shape in the site's
 * timezone. This component only changes how it is entered.
 */
function DatetimeField({ value, onChange, type = "datetime-local" }) {
  const withTime = type !== "date";
  const [open, setOpen] = useState(false);
  const { date, time } = splitLocalDatetime(value);

  // What the input shows while it has focus. Held separately so a half-typed
  // date is not parsed, rejected and yanked back under the cursor on every
  // keystroke; the saved value only moves once the text parses.
  const [draft, setDraft] = useState(null);
  const text = draft ?? formatTyped(date, time, withTime);

  const [hour, minute] = time
    ? time.split(":").map((n) => Number(n))
    : [null, null];

  const commit = (nextDate, nextTime) =>
    onChange(joinLocalDatetime(nextDate, nextTime, withTime));

  // Picking a time before a date is set implies today — otherwise the click
  // would have nowhere to land and appear to do nothing.
  const withDate = (nextTime) => commit(date ?? new Date(), nextTime);

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <div className="relative w-60">
        <Input
          value={text}
          placeholder={withTime ? "MM/DD/YYYY HH:mm" : "MM/DD/YYYY"}
          aria-label={
            withTime
              ? __("Date and time", "eventful")
              : __("Date", "eventful")
          }
          className="pr-9 tabular-nums"
          onChange={(e) => {
            setDraft(e.target.value);

            const parsed = parseTyped(e.target.value, withTime);
            if (parsed !== null) onChange(parsed);
          }}
          // Text that never parsed is discarded rather than left sitting in the
          // field looking saved.
          onBlur={() => setDraft(null)}
        />

        <PopoverTrigger asChild>
          <Button
            type="button"
            variant="ghost"
            size="icon"
            aria-label={__("Open calendar", "eventful")}
            className="absolute -translate-y-1/2 top-1/2 right-1 size-7 text-muted-foreground"
          >
            <CalendarIcon className="size-4" />
          </Button>
        </PopoverTrigger>
      </div>

      <PopoverContent
        // Not portalled: see the note on the option picker above.
        portal={false}
        className="w-auto p-0 overflow-hidden"
        align="start"
      >
        <div className="flex items-stretch">
          <Calendar
            mode="single"
            selected={date ?? undefined}
            defaultMonth={date ?? undefined}
            onSelect={(next) => {
              if (!next) return;
              setDraft(null);
              commit(next, time);
              if (!withTime) setOpen(false);
            }}
          />

          {withTime && (
            <>
              <TimeColumn
                values={PICKER_HOURS}
                selected={hour}
                label={__("Hour", "eventful")}
                onSelect={(h) => {
                  setDraft(null);
                  withDate(`${pad2(h)}:${pad2(minute ?? 0)}`);
                }}
              />
              <TimeColumn
                values={PICKER_MINUTES}
                selected={minute}
                label={__("Minute", "eventful")}
                onSelect={(m) => {
                  setDraft(null);
                  withDate(`${pad2(hour ?? 0)}:${pad2(m)}`);
                }}
              />
            </>
          )}
        </div>
      </PopoverContent>
    </Popover>
  );
}

function Control({ field, value, values, onChange, variant }) {
  const { id, type } = field;
  const set = (v) => onChange(id, v);

  switch (type) {
    case "api_key":
      return <ApiKeyField field={field} value={value} onChange={set} />;

    case "text":
    case "password":
    case "number":
    case "spinner":
      return (
        <TextField
          field={field}
          value={value}
          onChange={set}
          type={
            type === "password"
              ? "password"
              : type === "number" || type === "spinner"
                ? "number"
                : "text"
          }
        />
      );

    case "radio_cards":
      return <RadioCardsField field={field} value={value} onChange={set} />;

    case "checkbox_group":
      return (
        <CheckboxGroupField field={field} values={values} onChange={onChange} />
      );

    case "field_group":
      return (
        <FieldGroupField field={field} values={values} onChange={onChange} />
      );

    case "toggle_group":
      return (
        <ToggleGroupField field={field} values={values} onChange={onChange} />
      );

    case "accordion":
      return (
        <AccordionField field={field} values={values} onChange={onChange} />
      );

    case "taxonomy":
      return <TaxonomyField field={field} value={value} onChange={set} />;

    case "datetime":
      return <DatetimeField value={value} onChange={set} />;

    case "date":
      return <DatetimeField value={value} onChange={set} type="date" />;

    case "wp_editor":
      return (
        <RichTextEditor
          value={value ?? ""}
          onChange={set}
          placeholders={field.placeholders || []}
        />
      );

    case "textarea":
      return (
        <Textarea
          value={value ?? ""}
          placeholder={field.placeholder || ""}
          onChange={(e) => set(e.target.value)}
          rows={5}
          className="max-w-full"
        />
      );

    // A pasted payment-provider button. A plain textarea rather than the code
    // editor: this is markup copied wholesale from a dashboard, not something
    // anyone writes here, and Monaco's autocomplete fights a paste. Monospace,
    // because a mistyped key is the thing you will be squinting for.
    case "payment_embed":
      return (
        <Textarea
          value={value ?? ""}
          placeholder={field.placeholder || ""}
          onChange={(e) => set(e.target.value)}
          rows={7}
          spellCheck={false}
          className="max-w-full font-mono text-xs"
        />
      );

    case "code_editor": {
      const mode =
        field.settings?.mode === "js"
          ? "javascript"
          : field.settings?.mode || "css";
      return (
        <CodeEditor
          language={mode}
          label={mode === "javascript" ? "JS" : "CSS"}
          value={value ?? ""}
          onChange={set}
          className="max-w-full"
        />
      );
    }

    case "select": {
      if (field.multiple) {
        return <MultiSelectField field={field} value={value} onChange={set} />;
      }

      const selectEntries = optionEntries(field.options);

      // The template-style pickers show what the chosen style looks like. The
      // image is what the choice is actually made on — three option labels
      // reading "Template One/Two/Three" say nothing on their own — so it is
      // part of the control, not decoration beside it.
      const stylePreview = field.preview_images?.[String(value ?? "")];

      // Long lists get a search box. A plain Select is a scroll-and-hunt
      // control once the options are drawn from live data: the Template picker
      // lists every design on the site, which on a portfolio is hundreds of
      // near-identical domain names. `searchable` in the schema forces it on;
      // otherwise the list itself decides, so no field has to predict how much
      // data a seller will have.
      //
      // Not on a summary row: that variant is a borderless value flush to the
      // right of its label, and the combobox trigger draws its own box.
      const searchableSelect =
        variant !== "summary" &&
        (field.searchable === true || selectEntries.length > 12);

      if (searchableSelect) {
        return (
          <SearchSelect
            searchable
            clearable={field.clearable !== false}
            // `String(label)` printed "[object Object]" for any locked option,
            // whose label is `{ text, pro_only }` rather than a string.
            options={selectEntries.map(([val, label]) => ({
              value: String(val),
              label: String(optionLabel(label)),
              disabled: isOptionLocked(label),
            }))}
            value={String(value ?? "")}
            onChange={set}
            placeholder={field.placeholder || __("Select…", "eventful")}
          />
        );
      }

      const selectEl = (
        <Select value={String(value ?? "")} onValueChange={set}>
          <SelectTrigger
            className={cn(
              variant === "summary"
                ? "h-auto min-h-7 w-full justify-end gap-1 border-0 bg-transparent px-2 py-1 text-[13px] font-medium shadow-none focus-visible:ring-0 dark:bg-transparent"
                : "max-w-xs",
            )}
          >
            {/* A select with nothing chosen is otherwise an empty box: the
                schema's own placeholder is what says whether that means
                "pick one" or "nothing applies". */}
            <SelectValue placeholder={field.placeholder || __("Select…", "eventful")} />
          </SelectTrigger>
          {/* Cap long option lists (e.g. the page picker) at 250px; the
              viewport scrolls when the content overflows. */}
          <SelectContent className="max-h-[250px]">
            {selectEntries.map(([val, label]) => (
              <SelectItem
                key={val}
                value={String(val)}
                disabled={isOptionLocked(label)}
              >
                {optionLabel(label)}
                {isOptionLocked(label) && <ProTag />}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      );

      if (stylePreview) {
        return (
          <div className="grid gap-3">
            {selectEl}
            {/* Keyed on the URL so switching styles remounts the <img> and the
                new artwork paints from its own load rather than over the old
                one. Framed and inset the way the layout tiles above it are, so
                the two read as the same kind of thing. */}
            <img
              key={stylePreview}
              src={stylePreview}
              alt={
                sprintf(
                  /* translators: %s: the chosen template style's name. */
                  __("Preview of %s", "eventful"),
                  String(
                    selectEntries.find(
                      ([val]) => String(val) === String(value ?? ""),
                    )?.[1] ?? value,
                  ),
                )
              }
              loading="lazy"
              className="block w-full h-auto max-w-3xl border rounded-lg border-border bg-muted/20"
            />
          </div>
        );
      }

      return selectEl;
    }

    case "radio":
      return (
        <RadioGroup
          value={String(value ?? "")}
          onValueChange={set}
          className={field.inline ? "flex flex-wrap gap-5" : "gap-2"}
        >
          {optionEntries(field.options).map(([val, label]) => (
            <label
              key={val}
              className="flex items-center gap-2 text-sm cursor-pointer"
            >
              <RadioGroupItem value={String(val)} disabled={isOptionLocked(label)} />{" "}
              {optionLabel(label)}
              {isOptionLocked(label) && <ProTag />}
            </label>
          ))}
        </RadioGroup>
      );

    case "switcher":
      return <SwitcherField field={field} value={value} onChange={set} />;

    case "button_set": {
      const opts = optionEntries(field.options);

      // A chip set whose options are drawn from live data can legitimately be
      // empty. Say so, rather than rendering a blank row that reads as broken.
      if (opts.length === 0) {
        return (
          <p className="m-0 text-sm text-muted-foreground">
            {field.empty_message || __("Nothing to choose from yet.", "eventful")}
          </p>
        );
      }
      // One segmented control for both modes. Multi-select lights more than
      // one segment at a time, which is the only difference a visitor sees —
      // the previous build drew the two modes as different controls (a bordered
      // bar vs loose outlined pills), so a row of chips gave no clue whether
      // picking a second one would replace the first or add to it.
      // `undefined` is "no value yet", which is not the same as the empty
      // string — and on fields where one option *is* the empty string (a
      // domain's Landing page: "Automatic" means "let the rules decide") the
      // two used to collapse together, so that segment lit up before anything
      // was picked. Bulk edit reads an untouched control as "leave this
      // alone", so the lit segment promised a change it would not make.
      const unset = value === undefined || value === null;
      const current = field.multiple
        ? (Array.isArray(value) ? value : value ? [value] : []).map(String)
        : unset
          ? []
          : [String(value)];

      const choose = (val) => {
        if (!field.multiple) {
          set(val);
          return;
        }
        const has = current.includes(String(val));
        set(
          has
            ? current.filter((v) => v !== String(val))
            : [...current, String(val)],
        );
      };

      return (
        <ButtonGroup role={field.multiple ? "group" : "radiogroup"}>
          {opts.map(([val, option]) => {
            const on = current.includes(String(val));
            // An option may be a plain label or, where it carries a lock
            // marker, an object — see the schema's option normaliser.
            const label = option && typeof option === "object" ? option.text : option;
            const locked = isOptionLocked(option);

            // An option the configs mark `pro_only` is drawn but cannot be
            // picked — the same contract the framework's button_set.php had,
            // which emitted `disabled` plus an `eventful-pro-only` class.
            return (
              <ButtonGroupItem
                // An option may legitimately be the empty string — "unstated".
                // React keys have to be non-empty to stay stable.
                key={val === "" ? "__unset" : val}
                role={field.multiple ? "checkbox" : "radio"}
                aria-checked={on}
                selected={on}
                // Nothing chosen yet: raise every segment so the row still
                // reads as buttons instead of three flat words.
                outlined={unset}
                // A single locked choice among free ones — "Past" beside
                // "Upcoming", or four locked arrow styles beside one free.
                // Inert, and badged in the corner rather than beside the
                // label: these segments are often a single glyph wide, and an
                // inline tag would treble their width. Matches the marker the
                // framework admin drew here.
                disabled={locked}
                className={cn("relative", locked && "cursor-default opacity-90")}
                onClick={() => !locked && choose(val)}
              >
                <OptionLabel
                  label={label}
                  fallback={String(val)}
                  className="flex items-center"
                />
                {locked && <ProTagCorner />}
              </ButtonGroupItem>
            );
          })}
        </ButtonGroup>
      );
    }

    case "checkbox": {
      const opts = optionEntries(field.options);
      if (opts.length === 0) {
        return (
          <label className="flex items-center gap-2 text-sm cursor-pointer">
            <Checkbox
              checked={isTruthy(value)}
              onCheckedChange={(c) => set(c ? "1" : "0")}
              aria-label={field.label ? undefined : field.title || undefined}
            />
            {field.label || ""}
          </label>
        );
      }
      // `exclusive` keeps the checkbox look for a choice that is really an
      // either/or — two options where picking one means not picking the other.
      // The stored value stays a scalar rather than becoming a one-item array,
      // so dependencies compare it with `==` like any other single value. The
      // ticked box does not untick: there is no third state to fall back to.
      if (field.exclusive) {
        const stored = Array.isArray(value) ? value[0] : value;
        // Falling back to the declared default matters for records saved before
        // the field existed: they hold nothing, and without this neither box
        // would be ticked even though the back end reads them as the default.
        const picked =
          stored === undefined || stored === null || stored === ""
            ? field.default
            : stored;
        return (
          <div
            className={
              field.inline ? "flex flex-wrap gap-4" : "flex flex-col gap-2"
            }
          >
            {opts.map(([val, label]) => (
              <label
                key={val}
                className="flex items-center gap-2 text-sm cursor-pointer"
              >
                <Checkbox
                  checked={String(picked ?? "") === String(val)}
                  disabled={isOptionLocked(label)}
                  onCheckedChange={() => !isOptionLocked(label) && set(val)}
                />
                {optionLabel(label)}
                {isOptionLocked(label) && <ProTag />}
              </label>
            ))}
          </div>
        );
      }

      const current = Array.isArray(value) ? value : value ? [value] : [];
      const toggle = (val) =>
        set(
          current.includes(val)
            ? current.filter((v) => v !== val)
            : [...current, val],
        );

      // An option that describes itself gets a row of its own — name and
      // explanation on the left, a switch on the right — instead of a tick
      // box whose label is the only clue to what it does. Chosen by the
      // option's shape, the way `layout_preset` options already carry
      // `{ image, text }`: a plain string stays an ordinary checkbox, so no
      // other field on the site changes.
      //
      // The Filter Type control is what this is for: three independent
      // features, each with its own panel of settings appearing underneath,
      // which is a set of switches rather than a multiple-choice question.
      // "Describes itself" means it carries an explanation, not merely that it
      // is an object: a locked option is `{ text, pro_only }`, which must stay
      // an ordinary tickbox rather than turning the list into switch-cards.
      const described = opts.some(
        ([, label]) => label && typeof label === "object" && label.desc,
      );

      if (described) {
        return (
          <div className="flex flex-col gap-2">
            {opts.map(([val, option]) => {
              const locked = isOptionLocked(option);
              const on = !locked && current.includes(val);
              const label = typeof option === "object" ? option.text : option;
              const desc = typeof option === "object" ? option.desc : "";
              return (
                <div
                  key={val}
                  className={cn(
                    "flex items-start justify-between gap-4 rounded-lg border px-4 py-3 transition-colors",
                    on ? "border-primary/40 bg-accent/40" : "border-border bg-card",
                    // A row this build cannot turn on still says what the
                    // feature is — that is the point of describing it — it just
                    // cannot be switched.
                    locked && "opacity-60",
                  )}
                >
                  <span className="min-w-0">
                    <span className="block text-sm font-medium text-foreground">
                      {label}
                      {locked && <ProTag />}
                    </span>
                    {desc && (
                      <Html
                        html={desc}
                        className="mt-0.5 block text-xs text-muted-foreground [&_p]:m-0"
                      />
                    )}
                  </span>
                  <span
                    className={cn(
                      "shrink-0 pt-0.5",
                      locked && "pointer-events-none select-none",
                    )}
                  >
                    <Switch
                      on={on}
                      onChange={() => !locked && toggle(val)}
                      label={label}
                    />
                  </span>
                </div>
              );
            })}
          </div>
        );
      }

      return (
        <div
          className={
            field.inline ? "flex flex-wrap gap-4" : "flex flex-col gap-2"
          }
        >
          {opts.map(([val, label]) => {
            const locked = isOptionLocked(label);
            return (
              <label
                key={val}
                className={cn(
                  "flex items-center gap-2 text-sm",
                  locked ? "cursor-default opacity-50" : "cursor-pointer",
                )}
              >
                <Checkbox
                  checked={!locked && current.includes(val)}
                  disabled={locked}
                  onCheckedChange={() => !locked && toggle(val)}
                />
                {optionLabel(label)}
                {locked && <ProTag />}
              </label>
            );
          })}
        </div>
      );
    }

    case "section_tab":
      return (
        <SectionTabField field={field} values={values} onChange={onChange} />
      );
    case "media":
      return <MediaField value={value} onChange={set} />;
    case "color":
    case "link_color":
      return (
        <ColorField value={value} onChange={set} defaultValue={field.default} />
      );
    case "color_group":
      return <ColorGroupField field={field} value={value} onChange={set} />;
    case "slider":
      return <SliderField field={field} value={value} onChange={set} />;
    case "image_select":
      return <ImageSelectField field={field} value={value} onChange={set} />;
    case "color_scheme_select":
      return <ColorSchemeSelectField field={field} value={value} onChange={set} />;
    case "layout_preset":
      return <LayoutPresetField field={field} value={value} onChange={set} />;
    case "link":
      return <LinkField value={value} onChange={set} />;
    case "spacing":
    case "dimensions":
      return <SpacingField field={field} value={value} onChange={set} />;
    case "column":
      return <ColumnField field={field} value={value} onChange={set} />;
    case "dimensions_advanced":
      return (
        <DimensionsAdvancedField field={field} value={value} onChange={set} />
      );
    case "image_sizes":
      return <ImageSizesField field={field} value={value} onChange={set} />;
    case "icon":
      return <IconField field={field} value={value} onChange={set} />;
    // Containers: their children's values nest under this field's own id, so
    // they take the parent scope's setter rather than `set`.
    case "fieldset":
      return <FieldsetField field={field} value={value} onChange={onChange} />;
    case "sortable":
      return <SortableField field={field} value={value} onChange={onChange} />;
    case "border":
      return <BorderField field={field} value={value} onChange={set} />;
    case "box_shadow":
      return <BoxShadowField field={field} value={value} onChange={set} />;
    case "typography":
      return <TypographyField field={field} value={value} onChange={set} />;
    case "background":
      return <BackgroundField value={value} onChange={set} />;
    case "repeater":
    case "group":
      return <RepeaterField field={field} value={value} onChange={onChange} />;

    default:
      // A field with no `id` has nowhere to store a value, so it is presentational
      // — the framework's `metabox_branding` band was one. Falling through to the
      // text input below drew an empty, unlabelled box that looked like a stray
      // duplicate of the field above it, and typing in it did nothing. Render
      // nothing instead, so an unhandled presentational type stays invisible
      // rather than becoming a dead input.
      if (!field?.id) {
        return null;
      }

      // Structure-preserving fallback (border, box_shadow, repeater, group, …).
      if (value && typeof value === "object") {
        return <JsonField value={value} onChange={set} />;
      }
      return (
        <Input
          value={value ?? ""}
          onChange={(e) => set(e.target.value)}
          className="max-w-xl"
        />
      );
  }
}

function Field({ field, value, values, onChange, variant, error }) {
  // The row label names the control (see lib/fieldLabel.js). Before any
  // early return: a hook.
  const labelId = useId();
  const { type } = field;

  if (type === "section_tab") {
    return (
        <Control
          field={field}
          value={value}
          values={values}
          onChange={onChange}
        />
    );
  }
  if (type === "page_hint") {
    return (
      // The page's intro line: one sentence saying what this section is for,
      // with an inline docs link. Flush-left on the page background above the
      // first section card (no card, no box) — lifted out of the card stack by
      // the chunk splitter below, the same way a section heading is.
      <p className="m-0 text-sm text-muted-foreground [&_a]:cursor-pointer [&_a]:font-medium [&_a]:text-primary [&_a]:underline [&_a]:underline-offset-4">
        {field.title ? (
          field.title
        ) : (
          <span dangerouslySetInnerHTML={{ __html: field.content || "" }} />
        )}
      </p>
    );
  }
  if (type === "heading") {
    return (
      // Flush-left (no horizontal padding), lifted above the bordered card its
      // fields render in rather than a divider row inside it — see the
      // chunking in the default export below, which splits on this type.
      <div className="pt-6 first:pt-0">
        <h3 className="m-0 pb-2.5 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
          {/* `content` is trusted HTML (kept entity-encoded by the schema); render
              it so entities like &amp; resolve. `title` is decoded plain text. */}
          {field.title ? (
            field.title
          ) : (
            <span dangerouslySetInnerHTML={{ __html: field.content || "" }} />
          )}
        </h3>
      </div>
    );
  }
  if (type === "subheading") {
    return (
      // A band rather than a bare line of text. It sits in a run of divided
      // rows and has to read as the start of a new group — "Filtering", after
      // a dozen query settings — which a heading at the same weight and on the
      // same ground as the rows above it does not.
      //
      // A subheading can itself be gated ("Pagination Colors", "Popup Content
      // Text Colors"), and it returns before the row layout below, so it has
      // to carry the badge itself rather than inherit it.
      <h4 className="px-4 py-3 m-0 text-xs font-semibold tracking-wider uppercase bg-muted/40 text-muted-foreground lg:px-5">
        {field.title ? (
          field.title
        ) : (
          <span dangerouslySetInnerHTML={{ __html: field.content || "" }} />
        )}
        {isFieldLocked(field) && <ProTag />}
      </h4>
    );
  }
  if (type === "submessage" || type === "notice") {
    const muted = field.style === "muted";
    const danger = field.style === "danger" || field.style === "error";
    const tone =
      field.style === "warning"
        ? "border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-300"
        : danger
          ? "border-destructive/30 bg-destructive/5 text-destructive"
          : muted
            ? "border-border bg-muted/40 text-muted-foreground"
            : "border-primary/20 bg-accent text-accent-foreground";

    const box = (
      <div
        className={cn(
          "flex items-start gap-2.5 rounded-md border px-3 py-2.5 text-sm",
          tone,
        )}
      >
        {field.badge ? (
          <span className="mt-px shrink-0 rounded bg-foreground px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-background">
            {field.badge}
          </span>
        ) : danger ? (
          <span className="mt-px font-bold shrink-0" aria-hidden="true">
            !
          </span>
        ) : (
          // A muted panel is explanatory rather than advisory, so it carries no
          // icon; the other tones keep one to signal they need attention.
          !muted && <Info className="mt-0.5 size-4 shrink-0" />
        )}
        <Html
          html={field.content}
          className="[&_a]:font-medium [&_a]:underline [&_p]:m-0"
        />
      </div>
    );

    // Inside a nested block the notice is already indented and aligned, so it
    // renders bare rather than re-entering the label/control grid.
    if (field.nested) {
      return box;
    }

    // A titled notice stands in for a field row, so it uses the same
    // label/control grid. `inset` aligns an untitled notice with the controls
    // of the row above it (e.g. a caveat about the inputs it follows).
    if (field.title || field.inset) {
      return (
        <div className="grid gap-2 px-4 py-4 sm:grid-cols-[250px_1fr] sm:gap-6 lg:px-5 lg:py-5">
          <div>{field.title && <FieldLabel field={field} />}</div>
          <div className="min-w-0">{box}</div>
        </div>
      );
    }

    return <div className="px-4 py-3 lg:px-5">{box}</div>;
  }
  // Decorative framework chrome handled elsewhere in the SPA.
  if (type === "preview" || type === "shortcode") {
    return null;
  }

  // A field the configs mark `only_pro` / `pro_only` as a whole — as opposed to
  // one locked option inside it — is handled once, here, rather than in each
  // field type. That is the point of doing it at this level: a control added
  // later is locked correctly without anyone remembering to handle it.
  const locked = isFieldLocked(field);

  const labelEl = field.title && (
    <span className="inline-flex items-baseline">
      <FieldLabel field={field} id={labelId} />
      {locked && <ProTag />}
    </span>
  );

  // The sale-method chooser drives which fields below it apply, so it reads as a
  // question with its own answer cards rather than a labelled row.
  if (type === "radio_cards") {
    return (
      <div className="px-4 py-5 bg-muted/30 lg:px-5">
        {field.title && (
          <h4 className="m-0 text-base font-semibold text-foreground">
            {field.title}
          </h4>
        )}
        {field.subtitle && (
          <p className="mt-1 mb-0 text-sm text-muted-foreground">
            {field.subtitle}
          </p>
        )}
        <div className="mt-4">
          <Control
            field={field}
            value={value}
            values={values}
            onChange={onChange}
          />
        </div>
      </div>
    );
  }

  // Fields that draw their own card ignore the two-column row grid.
  // No padding wrapper either: these draw their own card, so the sectioned
  // renderer hands them the panel directly — see SELF_CONTAINED_TYPES.
  if (SELF_CONTAINED_TYPES.has(field.type)) {
    return (
      <Control
        field={field}
        value={value}
        values={values}
        onChange={onChange}
        variant={variant}
      />
    );
  }

  // A switcher prints its own description beside the switch, so the wrapper
  // must not print it a second time underneath.
  const descBelow = field.desc && type !== "switcher" && !field.hint_only;

  // Follow-up fields conditional on this one. They live inside this row rather
  // than as sibling rows so the divider between rows doesn't cut them off from
  // the choice they belong to.
  const nested = field.nested_fields && (
    <NestedGroupField
      field={{ fields: field.nested_fields }}
      values={values}
      onChange={onChange}
    />
  );

  // Rejection message for this field, shown under its control. The ring marks
  // the control itself so the message is not the only cue on a long form.
  const errorEl = error ? (
    <p className="m-0 mt-2 text-sm font-medium text-destructive">{error}</p>
  ) : null;

  const controlEl = (
    <div
      className={cn(
        error &&
          "rounded-lg ring-2 ring-destructive/60 ring-offset-2 ring-offset-background",
        // Dimmed and inert when Pro-only. The PRO pill rides on the label
        // rather than over the control, so the lock is legible without
        // covering the wording it applies to.
        locked && "pointer-events-none select-none opacity-50",
      )}
      aria-disabled={locked || undefined}
    >
      <FieldLabelContext.Provider value={field.title ? labelId : null}>
        <Control field={field} value={value} values={values} onChange={onChange} />
      </FieldLabelContext.Provider>
    </div>
  );

  // Two-column row layout.
  // Same divided rows as "row", but the label sits above its control instead of
  // in a fixed 250px column beside it. For a drawer: at that width the two
  // columns leave the inputs too narrow to read, and every label wraps.
  if (variant === "row-stacked") {
    return (
      <div className="grid gap-2 px-4 py-4 transition-colors lg:px-5 lg:py-5">
        {labelEl}
        <div className="min-w-0">
          {controlEl}
          {errorEl}
          {descBelow && (
            <Html
              html={field.desc}
              className="mt-3 text-xs text-muted-foreground [&_a]:text-primary [&_a]:underline"
            />
          )}
          {nested}
        </div>
      </div>
    );
  }

  if (variant === "row") {
    // A field with no title of its own — an accordion, a repeater group, a
    // sub-tab strip — has nothing to put in the label column, and leaving it
    // empty would indent the control by 250px for no reason. Those span the
    // row instead.
    if (!labelEl) {
      return (
        <div className="grid gap-2 px-4 py-4 transition-colors lg:px-5 lg:py-5">
          <div className="min-w-0">
            {controlEl}
            {errorEl}
            {descBelow && (
              <Html
                html={field.desc}
                className="mt-3 text-xs text-muted-foreground [&_a]:text-primary [&_a]:underline"
              />
            )}
            {nested}
          </div>
        </div>
      );
    }

    return (
      <div className="grid gap-2 px-4 py-4 transition-colors xl:grid-cols-[250px_1fr] sm:gap-6 lg:px-5 lg:py-5">
        <div className="pt-0">{labelEl}</div>
        <div className="min-w-0">
          {controlEl}
          {errorEl}
          {descBelow && (
            <Html
              html={field.desc}
              className="mt-3 text-xs text-muted-foreground [&_a]:text-primary [&_a]:underline"
            />
          )}
          {nested}
        </div>
      </div>
    );
  }

  // Full-width row (Settings page only). A toggle (switcher, or a plain
  // option-less checkbox) keeps a compact single line — label left, the
  // switch pinned to the far right of the row — the same shape Darkify uses
  // for its on/off rows. Every other field stacks label above a control that
  // spans the full content width, so a code editor or textarea gets the
  // whole row instead of being squeezed into a fixed side column.
  if (variant === "row-full") {
    const isToggle =
      type === "switcher" ||
      (type === "checkbox" && optionEntries(field.options).length === 0);

    if (isToggle) {
      return (
        <div className="px-4 py-4 transition-colors lg:px-5 lg:py-5">
          <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="flex-1 min-w-0">{labelEl}</div>
            <div className="shrink-0">{controlEl}</div>
          </div>
          {errorEl}
          {nested}
        </div>
      );
    }

    // A field small enough that a full-width row would just be empty space
    // beside it (e.g. a short select) opts into this two-column shape
    // instead — label/description on the left, the control on the right,
    // side by side.
    if (field.row_layout === "split") {
      return (
        <div className="grid gap-2 px-4 py-4 transition-colors xl:grid-cols-[250px_1fr] sm:gap-6 lg:px-5 lg:py-5">
          <div className="pt-0">{labelEl}</div>
          <div className="min-w-0">
            {controlEl}
            {errorEl}
            {descBelow && (
              <Html
                html={field.desc}
                className="mt-3 text-xs text-muted-foreground [&_a]:text-primary [&_a]:underline"
              />
            )}
            {nested}
          </div>
        </div>
      );
    }

    return (
      <div className="grid gap-2 px-4 py-4 transition-colors lg:px-5 lg:py-5">
        {labelEl}
        <div className="min-w-0">
          {controlEl}
          {errorEl}
          {descBelow && (
            <Html
              html={field.desc}
              className="mt-3 text-xs text-muted-foreground [&_a]:text-primary [&_a]:underline"
            />
          )}
          {nested}
        </div>
      </div>
    );
  }

  // Sidebar summary row: 13px label left, control capped and right-aligned.
  // Same shape for every entry in the card — a select, a switch and a link all
  // land on the same right edge — so Publishing reads as a list of settings
  // rather than as a second form.
  //
  // Follow-ups (Sold date under Sale status) and errors drop below the pair at
  // full width; there is no room for them on the row itself.
  if (variant === "summary") {
    return (
      <div className="grid gap-2">
        <div className="flex items-center justify-between gap-2.5">
          {field.title && <FieldLabel field={field} compact />}
          <SummaryValue>{controlEl}</SummaryValue>
        </div>
        {errorEl}
        {descBelow && (
          <Html
            html={field.desc}
            className="text-xs text-muted-foreground [&_a]:text-primary [&_a]:underline"
          />
        )}
        {nested}
      </div>
    );
  }

  // Control parked on the label's own line, right-aligned. Used for a switch in
  // a narrow column, where a full row spent on one toggle reads as wasted space
  // and the switch drifts far from the thing it labels.
  if (field.inline_control) {
    return (
      <div className="grid gap-1.5">
        <div className="flex items-start justify-between gap-3">
          {labelEl && (
            <Label className="text-sm font-medium text-foreground">{labelEl}</Label>
          )}
          <div className="shrink-0">{controlEl}</div>
        </div>
        {errorEl}
        {descBelow && (
          <Html
            html={field.desc}
            className="text-xs text-muted-foreground [&_a]:text-primary [&_a]:underline"
          />
        )}
        {nested}
      </div>
    );
  }

  // Stacked layout (default — settings, choose-template).
  return (
    <div className="grid gap-1.5">
      {labelEl && (
        <Label className="text-sm font-medium text-foreground">{labelEl}</Label>
      )}
      <div className="pt-0.5">{controlEl}</div>
      {errorEl}
      {descBelow && (
        <Html
          html={field.desc}
          className="text-xs text-muted-foreground [&_a]:text-primary [&_a]:underline"
        />
      )}
      {nested}
    </div>
  );
}

// Field types that already render their own bordered, padded card. The
// sectioned renderer leaves these unwrapped — a chunk card around one draws a
// second border just outside the first, which reads as an empty box framing
// the field.
// Field types that draw their own bordered, padded card, so the sectioned
// renderer leaves them unwrapped. Empty in the Free plugin: the only such type
// was the licence card, which belongs to Pro.
const SELF_CONTAINED_TYPES = new Set([]);

/**
 * Renders a list of framework fields against a values map.
 * `values` is the full object for the active blob (needed for dependency rules).
 * `variant`:
 *   - "stacked"     (default) label above a full-width control
 *   - "row"         two-column settings row, divided
 *   - "row-stacked" the same divided rows with the label above its control —
 *                   for narrow columns such as the domain drawer
 *   - "row-full"    the Settings page's own row: a toggle stays a compact
 *                   label-left/switch-right line, everything else stacks
 *                   label-above-control at the row's full width — see `sectioned`
 *   - "summary"     sidebar label/value pairs with the control width-capped
 *                   (see SummaryValue)
 */
export default function FieldRenderer(props) {
  const outer = useContext(RootValues);

  // The first FieldRenderer on a screen publishes its values as the root map
  // every nested one falls back to; the nested ones inherit it untouched, so a
  // container's slice never becomes "the root" for what is inside it.
  if (outer) {
    return <FieldList {...props} />;
  }

  return (
    <RootValues.Provider value={props.values || {}}>
      <FieldList {...props} />
    </RootValues.Provider>
  );
}

function FieldList({
  fields = [],
  values = {},
  onChange,
  variant = "stacked",
  // { [fieldId]: "message" } — a server-side rejection shown against the field
  // it names, so the user does not have to guess which control the toast meant.
  errors = {},
  // Groups the fields into one bordered card per `heading` field, each
  // heading lifted above its card rather than rendered as a row inside it —
  // the Settings page's top-level panels opt in; every other caller (the
  // domain/template editor's tabs, drawers, nested repeaters) keeps the
  // single flowing list it already had, unchanged.
  sectioned = false,
}) {
  const renderField = (field, i) => {
    const key = field.id || `${field.type}-${i}`;
    return (
      <Field
        key={key}
        field={field}
        value={field.id ? values[field.id] : undefined}
        values={values}
        onChange={onChange}
        variant={variant}
        error={field.id ? errors[field.id] : undefined}
      />
    );
  };

  // Two consecutive fields marked `row_layout: "half"` share one row rather
  // than taking a full-width row each — the From/Reply-to pairs on the
  // notification screens, where a short text input leaves most of the row
  // empty and the four fields read as two related pairs.
  //
  // Pairing is done here, on the rendered list, rather than by a wrapper field
  // type in PHP: the fields stay flat, so `dependency` still hides them
  // individually and a hidden first half simply lets its partner fall back to
  // a full-width row instead of stranding an empty cell.
  //
  // An odd one out — last in the list, or left alone because its partner is
  // hidden — keeps the full width it had.
  const renderRows = (list) => {
    const rows = [];

    for (let i = 0; i < list.length; i++) {
      const field = list[i];
      const next = list[i + 1];

      if (field.row_layout === "half" && next?.row_layout === "half") {
        rows.push(
          <div
            key={field.id || `pair-${i}`}
            className="grid divide-y divide-border/60 lg:grid-cols-2 lg:divide-x lg:divide-y-0"
          >
            <div className="min-w-0">{renderField(field, i)}</div>
            <div className="min-w-0">{renderField(next, i + 1)}</div>
          </div>,
        );
        i++;
        continue;
      }

      rows.push(renderField(field, i));
    }

    return rows;
  };

  const root = useRootValues(values);
  const shown = fields.filter((field) =>
    isVisible(field.dependency, values, root),
  );

  // A subheading labels the run of fields that follows it, so it only means
  // anything while at least one of them is on screen. Those fields carry their
  // own conditions — the popup settings appear only for a popup link type, the
  // pagination labels only once pagination is on — and the label does not, so
  // switching the condition off left a bare band introducing nothing. Drop a
  // heading whose whole run has gone, rather than making every config repeat
  // its fields' conditions on the heading too and keep them in step by hand.
  const visible = shown.filter((field, i) => {
    if (field.type !== "subheading") return true;

    for (let j = i + 1; j < shown.length; j++) {
      // The next heading starts a new run, so this one's is empty.
      if (shown[j].type === "subheading") return false;
      return true;
    }

    return false; // nothing follows it at all
  });

  if ((variant === "row" || variant === "row-full") && sectioned) {
    // Split on every `heading` field, or a `radio_cards` field starting a new
    // group (e.g. "How are you selling this domain?") — each opens a new
    // chunk. A `heading` is lifted out of the chunk to sit above the bordered
    // card the rest of that chunk renders in; `radio_cards` already carries
    // its own prominent title/subtitle, so it stays as the card's first row
    // instead.
    const chunks = [];
    let current = [];
    visible.forEach((field) => {
      const startsChunk =
        field.type === "heading" ||
        field.type === "page_hint" ||
        field.type === "radio_cards";
      if (startsChunk && current.length) {
        chunks.push(current);
        current = [];
      }
      current.push(field);
    });
    if (current.length) chunks.push(current);

    return (
      <div className="flex flex-col gap-7">
        {chunks.map((chunkFields, ci) => {
          const lead = chunkFields[0];
          // A leading `heading` is a section title, a leading `page_hint` the
          // page's intro line. Either is lifted OUT of the box to sit on the
          // page background above it.
          const lifted =
            lead && (lead.type === "heading" || lead.type === "page_hint")
              ? lead
              : null;
          const body = lifted ? chunkFields.slice(1) : chunkFields;
          // Fields that bring their own card are rendered as-is; wrapping them
          // would nest one card inside another.
          const bare =
            body.length > 0 &&
            body.every((field) => SELF_CONTAINED_TYPES.has(field.type));
          return (
            <div key={ci}>
              {lifted &&
                (lifted.type === "page_hint" && body.length > 0 ? (
                  // A `heading` carries its own `pb-2.5` before the card it
                  // introduces; a hint sitting directly on top of one (a page
                  // whose first section opens with no heading of its own) needs
                  // the same gap, or it reads as the card's own cramped caption.
                  <div className="pb-2.5">{renderField(lifted)}</div>
                ) : (
                  renderField(lifted)
                ))}
              {body.length > 0 &&
                (bare ? (
                  <div className="flex flex-col gap-7">
                    {body.map(renderField)}
                  </div>
                ) : (
                  <div className="flex flex-col overflow-hidden border divide-y divide-border/60 rounded-xl border-border bg-card">
                    {renderRows(body)}
                  </div>
                ))}
            </div>
          );
        })}
      </div>
    );
  }

  return (
    <div
      className={cn(
        variant === "row" || variant === "row-stacked" || variant === "row-full"
          ? "flex flex-col divide-y divide-border"
          : // Summary rows are one line each, so they sit closer together than
            // the stacked form fields the default spacing is tuned for.
            variant === "summary"
            ? "flex flex-col gap-4"
            : "flex flex-col gap-6",
      )}
    >
      {renderRows(visible)}
    </div>
  );
}
