/**
 * Shared helpers for the calendar screens (D-53/D-54).
 *
 * This folder is Eventful Core's React source. Free's and Pro's admin apps
 * import it through the Vite alias `@core`; `@/…` inside these files resolves
 * to the importing app's own `src/` (its UI kit, i18n and toast), so the
 * screens look exactly like the rest of that app. Strings use the `eventful`
 * text domain, like the rest of Core.
 */
import { useCallback, useEffect, useRef, useState } from "react";
import { apiUrl } from "@/lib/api";
import { __, _n, sprintf } from "@/lib/i18n";
import { safeJson } from "@/lib/utils";

/** The app's own config (REST base, nonce). */
export const ep = (typeof window !== "undefined" && window.eventfulAdmin) || {};

/** What Core printed for the calendar screens (Spa::config()). */
export const cal = (typeof window !== "undefined" && window.eventfulCalendar) || {
  standalone: false,
  canMode: false,
};

/** Core's REST base (`eventful/v1`; Pro's own app uses another namespace). */
function base() {
  return cal.restUrl || ep.restUrl || "";
}

/**
 * Call an admin route. Rejects with an Error carrying the server's message.
 *
 * @param {string} path   e.g. "/admin/events?page=2".
 * @param {object} [opts] { method, body }.
 */
export async function api(path, { method = "GET", body } = {}) {
  const res = await fetch(apiUrl(base(), path), {
    method,
    credentials: "same-origin",
    headers: {
      "X-WP-Nonce": cal.nonce || ep.nonce,
      ...(body !== undefined ? { "Content-Type": "application/json" } : {}),
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });
  const json = await safeJson(res);
  if (!res.ok) {
    const err = new Error((json && json.message) || res.statusText || "Error");
    err.code = json && json.code;
    err.status = res.status;
    throw err;
  }
  return json;
}

/**
 * What the dialog says before events are deleted for good.
 *
 * @param {number}  n         Events.
 * @param {boolean} firstDate One of them is the first date of a recurring event.
 */
export function deleteEventsText(n, firstDate) {
  const text = sprintf(
    /* translators: %d: number of events. */
    _n(
      "%d event will be deleted for good, with its details. This cannot be undone.",
      "%d events will be deleted for good, with their details. This cannot be undone.",
      n,
      "eventful",
    ),
    n,
  );
  return firstDate
    ? `${text} ${__("Deleting the first date of a recurring event deletes its other dates too.", "eventful")}`
    : text;
}

/** A query string from an object (empty values left out). */
export function qs(params) {
  const q = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "" && v !== false) q.set(k, String(v));
  });
  const s = q.toString();
  return s ? `?${s}` : "";
}

/**
 * Load something once (and again on reload()). The newest request wins.
 *
 * @param {Function} fn   () => Promise.
 * @param {Array}    deps Reload when these change.
 */
export function useLoad(fn, deps) {
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [loading, setLoading] = useState(true);
  const token = useRef(0);
  const reload = useCallback(() => {
    const t = ++token.current;
    setLoading(true);
    return fn()
      .then((d) => {
        if (t !== token.current) return;
        setData(d);
        setError(null);
      })
      .catch((e) => {
        if (t !== token.current) return;
        setError(e);
      })
      .finally(() => {
        if (t === token.current) setLoading(false);
      });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);
  useEffect(() => {
    reload();
  }, [reload]);
  return { data, setData, error, loading, reload };
}

/** Lookups for the event form (venues, organizers, terms, time zones). */
export function useLookups() {
  return useLoad(() => api("/admin/lookups"), []);
}

/** Today in the site's calendar as YYYY-MM-DD (browser clock, local date). */
export function today() {
  const d = new Date();
  const p = (n) => String(n).padStart(2, "0");
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}

/** Open the WordPress media modal; resolves with { id, url } or null. */
export function pickImage(title, button) {
  return new Promise((resolve) => {
    const media = typeof window !== "undefined" && window.wp && window.wp.media;
    if (!media) {
      resolve(null);
      return;
    }
    const frame = media({ title, button: { text: button }, library: { type: "image" }, multiple: false });
    let picked = false;
    frame.on("select", () => {
      picked = true;
      const a = frame.state().get("selection").first().toJSON();
      const url = (a.sizes && (a.sizes.medium || a.sizes.full) && (a.sizes.medium || a.sizes.full).url) || a.url;
      resolve({ id: a.id, url });
    });
    // WordPress closes the modal before it triggers "select" (the toolbar's
    // select button calls close() first), so a close is a cancel only if no
    // "select" follows in the same tick.
    frame.on("close", () => {
      setTimeout(() => {
        if (!picked) resolve(null);
      }, 0);
    });
    frame.open();
  });
}

/**
 * The event statuses the form offers: [{ value, label, pro }] from the server
 * (Eventful Pro adds "Moved online"; Free lists it with `pro`, locked).
 */
export function eventStatuses() {
  const list = Array.isArray(cal.eventStatuses) && cal.eventStatuses.length ? cal.eventStatuses : null;
  return (
    list || [
      { value: "scheduled", label: __("Scheduled", "eventful") },
      { value: "postponed", label: __("Postponed", "eventful") },
      { value: "canceled", label: __("Canceled", "eventful") },
    ]
  );
}

/**
 * The one-line summary under a venue's or organizer's name (as the server's
 * Records_Rest::linked_detail()).
 *
 * @param {string} kind   venue|organizer.
 * @param {object} fields Its field values.
 * @returns {string}
 */
export function linkedDetail(kind, fields = {}) {
  const v = (k) => String(fields[k] || "").trim();
  if (kind === "venue") {
    const place = [v("city"), v("state_province"), v("country")].filter(Boolean).join(", ");
    return place || v("address");
  }
  return v("email") || v("phone");
}

/**
 * Default values for a new venue or organizer (`fields`): Eventful Pro's
 * Default Content settings via `window.eventfulCalendar.linkedDefaults`.
 *
 * @param {"venue"|"organizer"} kind
 * @returns {object}
 */
export function linkedDefaults(kind) {
  const base = kind === "venue" ? { show_map: true, show_map_link: true } : {};
  return { ...base, ...((cal.linkedDefaults && cal.linkedDefaults[kind]) || {}) };
}
