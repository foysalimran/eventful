#!/usr/bin/env node
/**
 * Generate the icon picker's class list from the shipped icofont stylesheet.
 *
 * The picker must offer exactly the glyphs the bundled font can draw. When the
 * font was subset from ~2,100 icons down to its current set, the stylesheet and
 * the woff2 were replaced but this list was not, so the dialog went on
 * advertising every old class and drew an empty box for each one it no longer
 * had a glyph for.
 *
 * Deriving the list from the CSS removes that failure mode: the stylesheet is
 * the same file the admin page loads, so the two cannot disagree. Re-run after
 * changing the font:
 *
 *   npm run build:icons
 */

const fs = require("fs");
const path = require("path");

const root = path.resolve(__dirname, "..");
const cssPath = path.join(root, "src/Frontend/assets/css/icofont.css");
const outPath = path.join(root, "eventful-admin/src/data/icofontIcons.js");

const css = fs.readFileSync(cssPath, "utf8");

// Only classes that actually declare a glyph. A bare `.icofont-x` rule with no
// `content` draws nothing, so it has no place in a picker.
const names = [
  ...new Set(
    [...css.matchAll(/\.(icofont-[a-z0-9-]+):before\s*\{\s*content:\s*"\\[0-9a-fA-F]+"/g)].map(
      (m) => m[1],
    ),
  ),
].sort();

if (!names.length) {
  throw new Error(`No icofont classes found in ${path.relative(root, cssPath)}.`);
}

const file = `/**
 * IcoFont icon class list.
 *
 * GENERATED FILE — DO NOT EDIT.
 *
 * Built from src/Frontend/assets/css/icofont.css by tools/build-icon-list.js,
 * which is the stylesheet the admin page itself loads. Generating it from that
 * file is what keeps the picker from offering a glyph the shipped font has no
 * outline for — every entry below is backed by a \`content\` rule.
 *
 * Values are the full class string ("icofont-calendar"), the same format the
 * options framework's icon field saved and the front end renders, so icons
 * chosen before this list changed keep working with no migration.
 *
 * Re-run \`npm run build:icons\` after changing the font or its stylesheet.
 *
 * ${names.length} icons.
 */
const ICOFONT_ICONS = [
${names.map((n) => `  "${n}",`).join("\n")}
];

export default ICOFONT_ICONS;

// Membership test used by the field to decide whether to draw a preview for a
// hand-typed class the font has no glyph for — better than an empty box.
const ICOFONT_ICON_SET = new Set(ICOFONT_ICONS);

export function isValidIcofontIcon(name) {
  return typeof name === "string" && ICOFONT_ICON_SET.has(name);
}
`;

fs.writeFileSync(outPath, file);
console.log(`icofontIcons.js written with ${names.length} icons.`);
