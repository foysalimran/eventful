#!/usr/bin/env node
/**
 * Generate the admin preview script from the front-end script.
 *
 * `preview.js` is the admin twin of `scripts.js`: the same filtering, ordering,
 * pagination, popup, carousel and timeline behaviour, posting to the `admin_*`
 * AJAX actions so the preview renders from the editor's draft instead of from
 * saved meta. The two are enqueued exclusively — never together.
 *
 * It used to be a hand-maintained copy, and it drifted. By the time this script
 * was written the front end had gained request de-duplication, an error-response
 * guard, search debouncing, a carousel `loop` fix and the timeline progress
 * fills, none of which the preview had. That is what made filtering and
 * pagination behave differently in the admin.
 *
 * The only legitimate difference between the two files is the AJAX action name,
 * so that is the only thing this transforms. Run it whenever scripts.js changes:
 *
 *   npm run build:preview
 *
 * Nothing else about the preview lives here: the draft settings it renders from
 * are supplied server-side by Preview::ajax_settings(), so the script itself
 * needs no knowledge of the admin at all.
 */

const fs = require("fs");
const path = require("path");

/** Front-end action name → the admin action registered by Preview.php. */
const ACTIONS = {
  event_grid_ajax: "admin_event_grid_ajax",
  event_order: "admin_event_order",
  event_pagination_bar: "admin_event_pagination_bar",
  event_pagination_bar_mobile: "admin_event_pagination_bar_mobile",
  event_popup: "admin_event_popup",
  event_popup_next_prev: "admin_event_popup_next_prev",
  eventful_pro_live_filter_reset: "eventful_pro_admin_live_filter_reset",
  eventful_live_filter_reset: "eventful_admin_live_filter_reset",
};

const root = path.resolve(__dirname, "..");
const source = path.join(root, "src/Frontend/assets/js/scripts.js");
const target = path.join(root, "src/Admin/assets/js/preview.js");

const banner = `/**
 * GENERATED FILE — DO NOT EDIT.
 *
 * Built from src/Frontend/assets/js/scripts.js by tools/build-preview-js.js.
 * Edit the front-end script and re-run \`npm run build:preview\`; editing this
 * file directly is how the admin preview drifted out of step with the front end
 * in the first place.
 */

`;

const code = fs.readFileSync(source, "utf8");

// Only ever rewrite the value of an `action:` property. These names are also
// JS function names in this file (eventful_pro_live_filter_reset is both an
// action and the function that posts it), so a bare find-and-replace would
// rename the functions too and break the script.
let renamed = 0;
const out = code.replace(
  /(\baction:\s*)(["'])([A-Za-z0-9_]+)\2/g,
  (match, prefix, quote, name) => {
    if (!Object.prototype.hasOwnProperty.call(ACTIONS, name)) {
      throw new Error(
        `Unmapped AJAX action "${name}" in ${path.relative(root, source)}. ` +
          `Add it to ACTIONS in tools/build-preview-js.js together with its ` +
          `wp_ajax_ handler in src/Admin/Preview/Preview.php.`,
      );
    }
    renamed += 1;
    return `${prefix}${quote}${ACTIONS[name]}${quote}`;
  },
);

if (!renamed) {
  throw new Error(`No AJAX actions found in ${path.relative(root, source)}.`);
}

fs.writeFileSync(target, banner + out);
console.log(
  `preview.js written from scripts.js (${renamed} actions remapped).`,
);
