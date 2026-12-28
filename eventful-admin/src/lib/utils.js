import { clsx } from "clsx";
import { twMerge } from "tailwind-merge";
import { format } from "date-fns";

export function cn(...inputs) {
  return twMerge(clsx(inputs));
}

// "YYYY-MM-DD" <-> Date helpers that avoid UTC/local timezone drift. Shared by
// the date-range filters (Domains list, Offers) so they stay consistent.
export function parseDateStr(str) {
  if (!str) return undefined;
  const [y, m, d] = str.split("-").map(Number);
  return new Date(y, m - 1, d);
}

export function formatDateStr(date) {
  return format(date, "yyyy-MM-dd");
}

/** Map a currency code (case-insensitive; accepts "euro" alias) to its symbol. */
export function currencySymbol(code) {
  const c = (code || "").toLowerCase();
  if (c === "eur" || c === "euro") return "€";
  if (c === "gbp") return "£";
  if (c === "aud") return "A$";
  return "$";
}

/**
 * Parse JSON from a fetch Response, tolerating PHP notices/warnings that other
 * plugins may prepend to the body. Returns the parsed object, or null if the
 * body cannot be salvaged.
 */
export async function safeJson(response) {
  const text = await response.text();
  try {
    return JSON.parse(text);
  } catch {
    const idx = text.search(/[[{]/);
    if (idx > 0) {
      try {
        return JSON.parse(text.slice(idx));
      } catch { /* still invalid */ }
    }
    return null;
  }
}
