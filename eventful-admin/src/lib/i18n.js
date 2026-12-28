/**
 * WordPress JS i18n helpers for the admin SPA.
 *
 * Backed by the global `wp.i18n` runtime, which is loaded because the admin
 * bundle is enqueued with `wp-i18n` as a dependency and wired up via
 * `wp_set_script_translations()` on the PHP side. Falls back to sensible
 * defaults when the runtime is unavailable (e.g. during tests).
 *
 * Always call with the literal text domain so `wp i18n make-pot` can extract
 * the strings, e.g. `__("Save", "eventful")`.
 */
const wpI18n = (typeof window !== "undefined" && window.wp && window.wp.i18n) || null;

export const __ = wpI18n
  ? wpI18n.__
  : (text) => text;

export const _x = wpI18n
  ? wpI18n._x
  : (text) => text;

export const _n = wpI18n
  ? wpI18n._n
  : (single, plural, number) => (number === 1 ? single : plural);

export const sprintf = wpI18n
  ? wpI18n.sprintf
  : (format, ...args) => String(format).replace(/%[sd%]/g, (m) => (m === "%%" ? "%" : String(args.shift() ?? "")));
