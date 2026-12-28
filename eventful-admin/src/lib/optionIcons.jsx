/**
 * Icon-only option labels.
 *
 * A handful of shipped `button_set` and `image_select` fields — Alignment,
 * the carousel arrow-style picker, the width/height markers on a Custom Size
 * control — write their labels as IcoFont markup:
 *
 *   'left' => '<i class="icofont-align-left" title="Left"></i>'
 *
 * The framework admin loaded the IcoFont webfont, so that rendered as a glyph.
 * The React admin does not, and never should: it would be a 70KB font for the
 * twenty glyphs below, in an app that already ships Lucide. So the markup is
 * translated instead — each IcoFont class maps to the Lucide icon that means
 * the same thing, and the `title` attribute becomes the accessible name.
 *
 * Anything unrecognised falls back to the markup's text content, so a label
 * this map has never seen degrades to readable words rather than to a literal
 * `<i class=…>` printed on the button, which is what happened before.
 */

import {
  AlignCenter,
  AlignLeft,
  AlignRight,
  ArrowBigRight,
  ArrowDown,
  ArrowLeft,
  ArrowRight,
  ArrowUp,
  ChevronRight,
  ChevronsRight,
  CircleChevronRight,
  MessageSquare,
  MoveHorizontal,
  MoveVertical,
  RotateCcw,
  Triangle,
} from "lucide-react";

import { isValidIcofontIcon } from "@/data/icofontIcons";

/** IcoFont class (without the `icofont-` prefix) → Lucide component. */
const ICONS = {
  "align-left": AlignLeft,
  "align-center": AlignCenter,
  "align-right": AlignRight,
  refresh: RotateCcw,
  "long-arrow-left": ArrowLeft,
  "long-arrow-right": ArrowRight,
  "long-arrow-up": ArrowUp,
  "long-arrow-down": ArrowDown,
  "arrow-right": ArrowBigRight,
  "rounded-right": CircleChevronRight,
  "double-right": ChevronsRight,
  "thin-right": ChevronRight,
  "caret-right": Triangle,
  "bubble-right": MessageSquare,
  "drag-h": MoveHorizontal,
  "drag-v": MoveVertical,
};

/**
 * Whether a label is markup rather than plain text.
 *
 * @param {unknown} label The option's label.
 * @returns {boolean}
 */
function isMarkupLabel(label) {
  return typeof label === "string" && /<[a-z][\s\S]*>/i.test(label);
}

/**
 * Parse `<i class="icofont-…" title="…"></i>` markup into icon descriptors.
 *
 * A label can carry more than one — the Custom Size field marks its width box
 * with a left *and* a right arrow — so this returns a list.
 *
 * @param {string} html The label markup.
 * @returns {{name: string, title: string}[]}
 */
function parseIcons(html) {
  const out = [];
  const tag = /<i\b[^>]*>/gi;
  let match;

  while ((match = tag.exec(html)) !== null) {
    const name = /class\s*=\s*["'][^"']*icofont-([a-z0-9-]+)/i.exec(match[0]);
    if (!name) continue;
    const title = /title\s*=\s*["']([^"']*)["']/i.exec(match[0]);
    out.push({ name: name[1], title: title ? title[1] : "" });
  }

  return out;
}

/** The markup's text content, with tags and whitespace collapsed away. */
function textOf(html) {
  return String(html)
    .replace(/<[^>]*>/g, " ")
    .replace(/\s+/g, " ")
    .trim();
}

/**
 * An option label, rendered as icons where it was written as icon markup.
 *
 * Falls back to the label's own text, so a mixed label ("<i…></i> Support")
 * and an unmapped one both stay readable.
 *
 * @param {{label: unknown, className?: string, fallback?: string}} props
 */
export default function OptionLabel({ label, className, fallback }) {
  if (!isMarkupLabel(label)) {
    return <>{label}</>;
  }

  const icons = parseIcons(label);
  const text = textOf(label);

  // Prefer the real glyph. The admin loads the plugin's icofont stylesheet on
  // this screen, so an option written as `<i class="icofont-bubble-right">` can
  // draw the very character the front end will draw. The Lucide map below was
  // written when this screen had no webfont, and matching by name turned out to
  // be guesswork: IcoFont's `bubble-right` is an arrow, not a speech bubble, so
  // the Choose an Icon row offered seven pictures that were not the seven
  // things it was choosing between.
  //
  // Lucide still covers the classes the shipped font has no glyph for — the
  // alignment and drag markers among them — which would otherwise be blank.
  const known = icons.filter(
    (icon) => isValidIcofontIcon(`icofont-${icon.name}`) || ICONS[icon.name],
  );

  // Markup with no icon we recognise, or with words of its own alongside the
  // icons: the words carry the meaning, so show those.
  if (!known.length || text) {
    return <>{text || label}</>;
  }

  // The accessible name: whatever `title` the config gave, else nothing —
  // these sit inside a radio/checkbox that already carries its own label.
  const name =
    known.map((icon) => icon.title).filter(Boolean).join(" ") || fallback || "";

  return (
    <span
      className={className}
      role="img"
      aria-label={name || undefined}
      aria-hidden={name ? undefined : true}
    >
      {known.map((icon, i) => {
        const cls = `icofont-${icon.name}`;
        if (isValidIcofontIcon(cls)) {
          return (
            <i
              key={`${icon.name}-${i}`}
              className={cls}
              aria-hidden="true"
              style={{ fontSize: "16px", lineHeight: 1 }}
            />
          );
        }
        const Icon = ICONS[icon.name];
        return <Icon key={`${icon.name}-${i}`} className="size-4" />;
      })}
    </span>
  );
}
