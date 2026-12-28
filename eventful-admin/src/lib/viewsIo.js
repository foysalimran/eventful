import { apiUrl } from "@/lib/api";
import { safeJson } from "@/lib/utils";
import { __ } from "@/lib/i18n";

const ep = () => window.eventfulAdmin || {};

/**
 * Import and export of Eventful layouts and settings.
 *
 * Extracted so the Tools screen and the layouts-list toolbar drive the same
 * endpoints through the same code, rather than each keeping a copy that can
 * quietly drift onto an older contract.
 *
 * The endpoints delegate to the same Import_Export class the legacy admin-ajax
 * endpoints use, so a file produced by an older release still imports and a
 * file produced here still opens on a site that has not upgraded.
 *
 * Exports are streamed by the server as real files rather than returned as
 * JSON for the page to reassemble: the download then carries a proper filename
 * and the whole catalogue never has to sit in a JavaScript string on its way
 * to disk. Imports send the file itself, as a normal multipart upload.
 */

/** Save a streamed response to disk under the filename the server gave it. */
async function download(response, fallbackName) {
  const disposition = response.headers.get("content-disposition") || "";
  const match = disposition.match(/filename="?([^"]+)"?/i);
  const filename = match ? match[1] : fallbackName;

  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  URL.revokeObjectURL(url);
}

/**
 * A streamed export request.
 *
 * A failure still comes back as JSON, so the body is only read as an error when
 * the response is not ok — reading it otherwise would consume the file.
 */
async function requestFile(path, { method = "GET", body } = {}) {
  const res = await fetch(apiUrl(ep().restUrl, path), {
    method,
    headers: { "X-WP-Nonce": ep().nonce },
    body,
  });

  if (!res.ok) {
    const json = await safeJson(res);
    throw new Error(json?.message || __("Export failed.", "eventful"));
  }

  return res;
}

/** JSON request helper for everything that is not a file transfer. */
async function call(path, { method = "GET", body } = {}) {
  const res = await fetch(apiUrl(ep().restUrl, path), {
    method,
    headers: { "X-WP-Nonce": ep().nonce },
    body,
  });
  const json = await safeJson(res);
  if (!res.ok) throw new Error(json?.message || "");
  return json;
}

/** The layouts available to export, as `{ id, title }`. */
export function listViews() {
  return call("/tools/views").then((d) => d?.items || []);
}

/**
 * Export layouts to a downloaded file.
 *
 * @param {Array<number|string>} selection Layout ids, or `["all"]` / `[]` for
 *                                         every layout.
 */
export async function exportViews(selection = []) {
  const form = new FormData();
  form.append("views", JSON.stringify(selection));

  const res = await requestFile("/tools/export-views", {
    method: "POST",
    body: form,
  });

  await download(res, "eventful-layouts.json");
}

/** Export the settings option to a downloaded file. */
export async function exportSettings() {
  const res = await requestFile("/tools/export-settings");
  await download(res, "eventful-settings.json");
}

/**
 * Import layouts from a user-chosen file.
 *
 * @param {File} file The chosen file.
 * @returns {Promise<object>} `{ imported, failed, total, message }`.
 */
export function importViews(file) {
  const form = new FormData();
  form.append("file", file);
  return call("/tools/import-views", { method: "POST", body: form });
}

/**
 * Import settings from a user-chosen file.
 *
 * @param {File} file The chosen file.
 * @returns {Promise<object>} The endpoint's response.
 */
export function importSettings(file) {
  const form = new FormData();
  form.append("file", file);
  return call("/tools/import-settings", { method: "POST", body: form });
}

/* ── One file for everything (Tools → Export / Import) ─────────────────── */

/** What this site has to export: `{ counts: { layouts, events, … }, records }`. */
export function getTransfer() {
  return call("/tools/transfer");
}

/**
 * Download one export file with the chosen parts.
 *
 * @param {string[]} types layouts, settings, events, venues, organizers,
 *                         categories, tags.
 */
export async function exportAll(types) {
  const form = new FormData();
  form.append("types", JSON.stringify(types));
  const res = await requestFile("/tools/export", { method: "POST", body: form });
  await download(res, "eventful-export.json");
}

/**
 * What an export file holds, read in the browser before anything is sent.
 * Mirrors ToolsRest::file_sections(): this export, and the older layouts and
 * settings exports.
 *
 * @param {File} file The chosen file.
 * @returns {Promise<object>} `{ layouts, settings, events, venues, organizers,
 *                            categories, tags }` (counts; settings: 1 or 0).
 */
export async function readExportFile(file) {
  let data;
  try {
    data = JSON.parse(await file.text());
  } catch {
    throw new Error(__("That file is not a valid Eventful export.", "eventful"));
  }
  if (!data || typeof data !== "object") {
    throw new Error(__("That file is not a valid Eventful export.", "eventful"));
  }
  const list = (v) => (Array.isArray(v) ? v.length : 0);
  const out = {};
  out.layouts = list(data.shortcode) || (Array.isArray(data) ? data.length : 0);
  const records = data.records && typeof data.records === "object" ? data.records : {};
  if (data.options && typeof data.options === "object") {
    out.settings = 1;
  } else if (!out.layouts && !data.records && !data.metadata && !Array.isArray(data)) {
    // A settings backup from before the wrapper: the option itself.
    out.settings = 1;
  }
  ["events", "venues", "organizers", "categories", "tags"].forEach((k) => {
    out[k] = list(records[k]);
  });
  Object.keys(out).forEach((k) => !out[k] && delete out[k]);
  if (!Object.keys(out).length) {
    throw new Error(__("There is nothing Eventful can import in that file.", "eventful"));
  }
  return out;
}

/**
 * Import the chosen parts of a file.
 *
 * @param {File}   file The chosen file.
 * @param {object} opts `{ types, existing: "skip"|"update", images: boolean }`.
 * @returns {Promise<object>} `{ report, problems, message }`.
 */
export function importAll(file, { types, existing, images }) {
  const form = new FormData();
  form.append("file", file);
  form.append("types", JSON.stringify(types));
  form.append("existing", existing);
  form.append("images", images ? "1" : "0");
  return call("/tools/import", { method: "POST", body: form });
}
