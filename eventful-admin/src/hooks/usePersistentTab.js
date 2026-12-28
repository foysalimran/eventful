/**
 * Remembers which tab of a strip was last open, across reloads.
 *
 * Stores the tab's **id**, not its index. An index survives a reload but not a
 * schema change: insert a section and every remembered position silently points
 * at its neighbour. An id either still exists — in which case it is the tab the
 * seller left open — or it does not, and the strip falls back to the first tab.
 *
 * The ids are allowed to arrive late. An editor mounts before its schema has
 * loaded, so the strip is empty on the first render; the remembered id is held
 * as state and resolved to a position on every render, which means the right
 * tab opens as soon as the schema lands rather than the strip settling on the
 * first one and staying there.
 *
 * @param {string}   storageKey Where to keep it. Must be unique per strip.
 * @param {string[]} ids        Stable tab ids, in display order.
 * @param {object}   options
 * @param {boolean}  options.restore Read the stored value at mount. Off for a
 *   strip that should always open at the start, e.g. a brand new record.
 * @returns {[number, function(number): void]} Active index, and a setter that
 *   takes an index.
 */

import { useCallback, useState } from "react";

function read(key) {
  if (!key) return null;
  try {
    return localStorage.getItem(key);
  } catch {
    // Private mode, or storage disabled by policy. Not remembering is a
    // smaller problem than failing to render the editor.
    return null;
  }
}

function write(key, value) {
  if (!key) return;
  try {
    if (value === null || value === undefined) localStorage.removeItem(key);
    else localStorage.setItem(key, String(value));
  } catch {
    /* ignore storage failures */
  }
}

export function usePersistentTab(storageKey, ids = [], { restore = true } = {}) {
  const [activeId, setActiveId] = useState(() => (restore ? read(storageKey) : null));

  // -1 covers all three "no answer" cases at once: nothing was ever stored, the
  // stored tab no longer exists, or the schema has not arrived yet.
  const found = ids.indexOf(activeId);
  const index = found >= 0 ? found : 0;

  const select = useCallback(
    (i) => {
      const id = ids[i];
      if (id === undefined) return;
      setActiveId(id);
      write(storageKey, id);
    },
    [ids, storageKey],
  );

  return [index, select];
}
