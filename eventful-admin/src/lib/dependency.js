/**
 * Port of the options-framework field dependency engine.
 *
 * Field config shape: dependency = [keys, operators, values] where each part
 * may be "|"-separated to express multiple AND-ed conditions, e.g.
 *   ["a|b", "==|==", "true|v2"]
 *   ["sale_method", "any", "make_offer,accepting_bids"]
 *
 * A rule may also be written as a **list of rules** — an array of arrays:
 *   [["template_style", "==", "custom"], ["theme_style", "any", "a,b"]]
 * which the PHP renderer collapses into the piped form by joining each column
 * with "|" (Eventful::field(), `is_array($dependency[0])` branch). Roughly a
 * seventh of the shipped configs are written that way — Content Fields among
 * them — so the two forms have to mean the same thing here as they do there.
 *
 * The engine ANDs every condition in a rule, so a few rules that are genuinely
 * "not (A and B)" cannot be written declaratively. The framework escaped those
 * with a `()` operator naming a JS callback; those callbacks are ported below
 * (see CALLBACKS) so the same rules keep evaluating the same way.
 */

export function isTruthy(v) {
  return v === true || v === 1 || v === "1" || v === "true" || v === "on";
}

function toArray(v) {
  if (Array.isArray(v)) return v.map(String);
  if (v === undefined || v === null || v === "") return [];
  return [String(v)];
}

/**
 * True when the Carousel layout is showing one of the named styles.
 *
 * "Ticker" used to be one of the `eventful_layout_preset` values, so the fields
 * it does not apply to could simply depend on `eventful_layout_preset != ticker`.
 * The style now lives in its own `carousel_style` field, which the Slider layout
 * never uses — so a stale `carousel_style` of "ticker" would otherwise hide
 * every Slider control. Both halves have to be checked together, which is what
 * this exists for.
 *
 * @param {object}   values The merged value map.
 * @param {string[]} styles Carousel styles to match.
 * @returns {boolean}
 */
function carouselStyleIs(values, styles) {
  if (values.eventful_layout_preset !== "carousel_layout") return false;
  return styles.includes(String(values.carousel_style ?? ""));
}

/**
 * The named callbacks the `()` operator dispatches to.
 *
 * Ported from the old admin's eventful-pro-admin.js (removed in 2.4.0; see git
 * history), where they backed the
 * same rules under the previous admin. Keyed by the exact name the field
 * configs reference, so the PHP side needs no changes.
 */
const CALLBACKS = {
  /** True unless the Carousel layout is showing the Ticker style. */
  eventful_pro_not_ticker: (values) => !carouselStyleIs(values, ["ticker"]),

  /** True unless the Carousel layout is showing Ticker or Multi Row. */
  eventful_pro_not_ticker_multirow: (values) =>
    !carouselStyleIs(values, ["ticker", "multi_row"]),

  /**
   * Whether the Pagination tab under Display Options applies.
   *
   * "Not a carousel, and not a horizontal timeline" — an OR of two conditions,
   * which the AND-only rule form cannot express.
   */
  eventful_pro_pagination_tab: (values) => {
    const layout = String(values.eventful_layout_preset ?? "");
    if (["carousel_layout", "slider", "ticker", "center", "multi-rows"].includes(layout)) {
      return false;
    }
    if (layout === "timeline") {
      return String(values.timeline_style ?? "") !== "horizontal";
    }
    return true;
  },

  /**
   * Whether the "Column(s)" field applies: the layouts that lay events out in
   * columns, plus the horizontal timeline (the vertical one is a single file).
   */
  eventful_pro_column_dependency: (values) => {
    const layout = String(values.eventful_layout_preset ?? "");
    if (layout === "timeline") {
      return String(values.timeline_style ?? "") === "horizontal";
    }
    return ["carousel_layout", "grid_layout", "masonry_layout"].includes(layout);
  },

  /**
   * Whether the thumbnail settings apply. Minimal List Template Four shows no
   * image, so they are hidden there. `theme_style_minimal_list` stays saved when
   * the layout changes, so the layout has to be checked as well.
   */
  eventful_pro_has_thumbnail: (values) =>
    !(
      String(values.eventful_layout_preset ?? "") === "minimal_list" &&
      String(values.theme_style_minimal_list ?? "") === "theme-four"
    ),
};

function evalCondition(current, operator, expected, values) {
  switch (operator) {
    // A named callback, for a rule the declarative form cannot express. An
    // unrecognised name shows the field rather than hiding it: a field that is
    // visible when it need not be is untidy, one that is wrongly hidden cannot
    // be edited at all.
    case "()": {
      const fn = CALLBACKS[String(expected).trim()];
      return fn ? fn(values || {}) : true;
    }
    case "any": {
      const want = String(expected).split(",").map((s) => s.trim());
      const have = toArray(current);
      return want.some((w) => have.includes(w));
    }
    case "not-any": {
      const want = String(expected).split(",").map((s) => s.trim());
      const have = toArray(current);
      return !want.some((w) => have.includes(w));
    }
    // "Nothing meaningful entered" — covers unset, blank, and a numeric zero,
    // so a price field reads as empty whether it holds "" or "0".
    case "empty":
      return current === undefined || current === null || current === "" ||
        Number(current) === 0;
    case "not-empty":
      return !(current === undefined || current === null || current === "" ||
        Number(current) === 0);
    case "!=":
      if (expected === "true") return !isTruthy(current);
      if (expected === "false") return isTruthy(current);
      // A comma-separated expected value reads as "none of these". Written
      // that way in the configs ("carousel_layout,slider"), where a plain
      // string comparison would match nothing and the rule would never fire.
      if (String(expected).includes(",")) {
        const want = String(expected).split(",").map((x) => x.trim());
        return !want.includes(String(current ?? ""));
      }
      return String(current ?? "") !== String(expected);
    case ">=":
      return parseFloat(current) >= parseFloat(expected);
    case "<=":
      return parseFloat(current) <= parseFloat(expected);
    case ">":
      return parseFloat(current) > parseFloat(expected);
    case "<":
      return parseFloat(current) < parseFloat(expected);
    case "==":
    case "=":
    default:
      if (expected === "true") return isTruthy(current);
      if (expected === "false") return !isTruthy(current);
      return String(current ?? "") === String(expected);
  }
}

/**
 * Collapse a rule into the ["keys", "ops", "values"] piped triple.
 *
 * A list-of-rules is joined column by column, which is exactly what the PHP
 * renderer does with `implode( "|", array_column( $dependency, N ) )` before
 * writing the data-controller/condition/value attributes the jQuery engine
 * reads. Doing it any other way here would make the same config mean two
 * different things in the two admins.
 *
 * @param {Array} dependency The rule, in either form.
 * @returns {[string,string,string]}
 */
function flatten(dependency) {
  if (Array.isArray(dependency[0])) {
    const column = (n) => dependency.map((rule) => rule?.[n] ?? "").join("|");
    return [column(0), column(1), column(2)];
  }
  return [dependency[0], dependency[1], dependency[2]];
}

/**
 * Returns true when a field should be visible given the current values.
 *
 * `scope` is the map the field's own siblings live in. For a top-level field
 * that is the whole blob; for one inside a container that nests its children's
 * values under its own key — a fieldset, an accordion, the Content Fields
 * sorter — it is just that container's slice, which is what makes an id reused
 * in two containers (`table_header`, `ajax_filter_options`) resolve to the
 * right one.
 *
 * `root` is the full merged map — the layout meta and the view-option meta
 * together, because most option fields are conditioned on
 * `eventful_layout_preset`, which is stored in the other blob. A key the local
 * scope does not hold falls back to it, which is how a nested field reaches a
 * controller outside its container (the framework's `data-depend-global`).
 *
 * @param {Array}  dependency The rule.
 * @param {object} scope      Values of the field's own siblings.
 * @param {object} [root]     The full merged map. Defaults to `scope`.
 * @returns {boolean}
 */
/**
 * A field's value by id, wherever the id happens to live.
 *
 * Dependencies name a field by its bare id — `show_event_title` — but a field
 * inside a container is stored under that container's id, so the value for that
 * rule actually sits at
 * `event_content_sorter.eventful_event_title.show_event_title`. A flat lookup
 * finds it only when something else has also written a copy at the top level,
 * which saved views from the framework era happen to carry and a brand-new
 * view does not. That is why Typography looked fine on an existing layout and
 * came up empty on Add New Layout: its five fields are each conditioned on one
 * of those nested switches.
 *
 * So: flat first — a sibling or a genuine top-level field must win — then a
 * bounded walk of the nested slices. Depth is capped because these blobs are
 * values, not a tree to be searched exhaustively, and every real case is one or
 * two levels down.
 *
 * @param {string} key    The field id the rule names.
 * @param {object} flat   The scope the rule is evaluated against.
 * @param {object} nested The root values to search when the flat lookup misses.
 * @returns {*} The value, or undefined when the id is nowhere.
 */
function valueOf(key, flat, nested) {
  if (flat && Object.prototype.hasOwnProperty.call(flat, key)) {
    return flat[key];
  }

  const seen = new Set();
  const walk = (node, depth) => {
    if (!node || typeof node !== "object" || depth > 3 || seen.has(node)) {
      return undefined;
    }
    seen.add(node);

    if (Object.prototype.hasOwnProperty.call(node, key)) {
      return node[key];
    }

    for (const value of Object.values(node)) {
      if (value && typeof value === "object") {
        const hit = walk(value, depth + 1);
        if (hit !== undefined) return hit;
      }
    }
    return undefined;
  };

  return walk(nested, 0);
}

export function isVisible(dependency, scope, root) {
  if (!dependency || !Array.isArray(dependency) || !dependency.length) {
    return true;
  }

  const local = scope || {};
  const global = root || local;
  const [rawKeys, rawOps, rawVals] = flatten(dependency);

  // A malformed rule shows the field. A single nested rule is a list of *one*,
  // so the arity has to be judged after flattening — judging it on the outer
  // array's length is what used to make every `[[…]]` rule a no-op, and with
  // it every field the Content Fields sorter is conditioned on.
  if (!rawKeys || rawOps === undefined || rawVals === undefined) {
    return true;
  }

  const keys = String(rawKeys).split("|");
  const ops = String(rawOps).split("|");
  const vals = String(rawVals).split("|");

  // What a condition's callbacks and lookups see: the outer map with the local
  // slice laid over it, so a sibling wins over a same-named field elsewhere and
  // anything the container does not hold still resolves.
  const addressable = local === global ? global : { ...global, ...local };

  for (let i = 0; i < keys.length; i++) {
    const key = keys[i].trim();
    const op = (ops[i] ?? ops[0] ?? "==").trim();
    const expected = (vals[i] ?? "").trim();
    if (!evalCondition(valueOf(key, addressable, global), op, expected, addressable)) {
      return false;
    }
  }
  return true;
}
