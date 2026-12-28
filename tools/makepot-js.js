/**
 * Add the JavaScript strings to a .pot file (gulp `makepot-js`).
 *
 * gulp-wp-pot reads PHP only, and the admin bundle is minified (`__` becomes a
 * one-letter name), so `wp i18n make-pot` can't read the shipped file either.
 * This reads the sources (JS/JSX) with espree and writes each string with a
 * reference to the file WordPress loads (`#: src/Admin/assets/app/...js`).
 * `wp i18n make-json` (and Loco Translate) name a JSON file after the md5 of
 * that reference, which is what `wp_set_script_translations()` looks for, so a
 * source path in the reference would give a JSON file WordPress never loads.
 *
 * A string that the .pot already holds (from PHP, or from another script) gets
 * the extra reference, so `make-json` puts it in this script's JSON too. A new
 * string is appended with its translator comment (a `translators:` comment
 * ending on the call's line or the line before). References have no line
 * numbers: the .pot doesn't change when the bundle is rebuilt.
 *
 * Developed in Eventful (Free) and copied to Eventful Pro by tools/sync-core.sh.
 *
 *   require("./tools/makepot-js.js")({
 *     pot: "languages/eventful.pot",
 *     domains: ["eventful"],
 *     scripts: [{ ref: "src/Admin/assets/app/eventful-admin-app.js", src: ["eventful-admin/src", "core/admin-src"] }],
 *   });
 *
 * Returns { added, referenced, skipped } (skipped: calls with a non-literal argument).
 */
"use strict";

const fs = require("fs");
const path = require("path");
const espree = require("espree");

// Function name → positions of single, plural, context and domain arguments.
const FUNCS = {
  __: { single: 0, domain: 1 },
  _x: { single: 0, context: 1, domain: 2 },
  _n: { single: 0, plural: 1, domain: 3 },
  _nx: { single: 0, plural: 1, context: 3, domain: 4 },
};

function files(entry) {
  const st = fs.statSync(entry);
  if (st.isFile()) {
    return [entry];
  }
  return fs
    .readdirSync(entry, { withFileTypes: true })
    .sort((a, b) => (a.name < b.name ? -1 : a.name > b.name ? 1 : 0))
    .flatMap((d) => {
      const p = path.join(entry, d.name);
      if (d.isDirectory()) {
        return d.name === "node_modules" ? [] : files(p);
      }
      return /\.(js|jsx|mjs)$/.test(d.name) && !/\.min\.js$/.test(d.name) ? [p] : [];
    });
}

function literal(node) {
  if (!node) {
    return null;
  }
  if (node.type === "Literal" && typeof node.value === "string") {
    return node.value;
  }
  if (node.type === "TemplateLiteral" && node.expressions.length === 0) {
    return node.quasis[0].value.cooked;
  }
  if (node.type === "BinaryExpression" && node.operator === "+") {
    const l = literal(node.left);
    const r = literal(node.right);
    return l === null || r === null ? null : l + r;
  }
  return null;
}

function calleeName(callee) {
  if (callee.type === "Identifier") {
    return callee.name;
  }
  if (callee.type === "MemberExpression" && !callee.computed && callee.property.type === "Identifier") {
    return callee.property.name;
  }
  // (0, x.__)("…") as bundlers write it.
  if (callee.type === "SequenceExpression") {
    return calleeName(callee.expressions[callee.expressions.length - 1]);
  }
  return null;
}

function walk(node, visit) {
  if (!node || typeof node.type !== "string") {
    return;
  }
  visit(node);
  for (const key of Object.keys(node)) {
    if (key === "parent" || key === "loc" || key === "range") {
      continue;
    }
    const v = node[key];
    if (Array.isArray(v)) {
      v.forEach((c) => c && typeof c.type === "string" && walk(c, visit));
    } else if (v && typeof v.type === "string") {
      walk(v, visit);
    }
  }
}

function extract(file, domains, out, stats) {
  const code = fs.readFileSync(file, "utf8");
  const ast = espree.parse(code, {
    ecmaVersion: "latest",
    sourceType: "module",
    ecmaFeatures: { jsx: true },
    comment: true,
    loc: true,
    range: true,
  });
  const notes = ast.comments.filter((c) => /translators:/i.test(c.value));
  walk(ast, (node) => {
    if (node.type !== "CallExpression") {
      return;
    }
    const name = calleeName(node.callee);
    const spec = FUNCS[name];
    if (!spec) {
      return;
    }
    const domain = literal(node.arguments[spec.domain]);
    if (!domains.includes(domain)) {
      return;
    }
    const single = literal(node.arguments[spec.single]);
    const plural = spec.plural === undefined ? undefined : literal(node.arguments[spec.plural]);
    const context = spec.context === undefined ? undefined : literal(node.arguments[spec.context]);
    if (single === null || plural === null || context === null) {
      stats.skipped.push(`${file}:${node.loc.start.line}`);
      return;
    }
    const line = node.loc.start.line;
    const note = notes
      .filter((c) => c.range[1] <= node.range[0] && c.loc.end.line >= line - 1)
      .pop();
    const comment = note ? note.value.replace(/^\s*\*?\s*/, "").replace(/\s*\*?\s*$/, "").replace(/\s*\n\s*\*?\s*/g, " ") : "";
    const k = key(context, single);
    if (!out.has(k)) {
      out.set(k, { single, plural, context, comments: [] });
    }
    const e = out.get(k);
    if (comment && !e.comments.includes(comment)) {
      e.comments.push(comment);
    }
    if (plural !== undefined && e.plural === undefined) {
      e.plural = plural;
    }
  });
}

function key(context, single) {
  return (context === undefined ? "" : context + "\u0004") + single;
}

// PO string, split at "\n" the way wp-pot and gettext do.
function po(field, s) {
  const esc = (t) => t.replace(/\\/g, "\\\\").replace(/"/g, '\\"').replace(/\t/g, "\\t").replace(/\n/g, "\\n");
  if (!s.includes("\n") || s.indexOf("\n") === s.length - 1) {
    return `${field} "${esc(s)}"`;
  }
  const parts = s.split(/(?<=\n)/);
  return `${field} ""\n` + parts.map((p) => `"${esc(p)}"`).join("\n");
}

function unpo(lines) {
  return lines
    .map((l) => l.replace(/^(msgctxt|msgid|msgid_plural)\s+/, "").replace(/^"|"$/g, ""))
    .join("")
    .replace(/\\(.)/g, (m, c) => ({ n: "\n", t: "\t", '"': '"', "\\": "\\" })[c] ?? m);
}

function field(entry, name) {
  const lines = entry.split("\n");
  const i = lines.findIndex((l) => l.startsWith(name + " "));
  if (i < 0) {
    return undefined;
  }
  const out = [lines[i]];
  for (let j = i + 1; j < lines.length && lines[j].startsWith('"'); j++) {
    out.push(lines[j]);
  }
  return unpo(out);
}

module.exports = function makepotJs({ pot, domains, scripts }) {
  const text = fs.readFileSync(pot, "utf8").replace(/\s+$/, "");
  const blocks = text.split(/\n\n+/);
  const index = new Map();
  blocks.forEach((b, i) => {
    if (/^msgid /m.test(b)) {
      const id = field(b, "msgid");
      if (id !== "") {
        index.set(key(field(b, "msgctxt"), id), i);
      }
    }
  });
  const stats = { added: 0, referenced: 0, skipped: [] };
  for (const script of scripts) {
    const found = new Map();
    for (const src of script.src) {
      files(src).forEach((f) => extract(f, domains, found, stats));
    }
    for (const [k, e] of found) {
      const ref = `#: ${script.ref}`;
      if (index.has(k)) {
        const i = index.get(k);
        const lines = blocks[i].split("\n");
        if (lines.includes(ref)) {
          continue;
        }
        let at = -1;
        lines.forEach((l, j) => {
          if (l.startsWith("#:")) {
            at = j;
          }
        });
        if (at < 0) {
          at = lines.findIndex((l) => !l.startsWith("#"));
          lines.splice(at, 0, ref);
        } else {
          lines.splice(at + 1, 0, ref);
        }
        blocks[i] = lines.join("\n");
        stats.referenced++;
        continue;
      }
      const lines = e.comments.map((c) => `#. ${c}`);
      lines.push(ref);
      if (e.context !== undefined) {
        lines.push(po("msgctxt", e.context));
      }
      lines.push(po("msgid", e.single));
      if (e.plural !== undefined) {
        lines.push(po("msgid_plural", e.plural), 'msgstr[0] ""', 'msgstr[1] ""');
      } else {
        lines.push('msgstr ""');
      }
      index.set(k, blocks.length);
      blocks.push(lines.join("\n"));
      stats.added++;
    }
  }
  fs.writeFileSync(pot, blocks.join("\n\n") + "\n");
  return stats;
};
