/**
 * "Which dates?" when a date of a recurring event is saved (D-71). The
 * dialog lives in the Recurrence panel; the event form's before-save step
 * asks it through here.
 */
let asker = null;

/** The panel's dialog registers itself (null on unmount). */
export function setScopeAsker(fn) {
  asker = fn;
}

/**
 * Core before-save step: a changed event that is part of a series asks which
 * dates the change is for. Returns { recurrence_scope }, false to cancel, or
 * nothing (no question).
 */
export async function askScope({ form, saved, isNew }) {
  const info = form?.details?.recurrence_info;
  if (isNew || !info || !info.in_series || !asker) return undefined;
  if (saved && JSON.stringify(saved) === JSON.stringify(form)) return undefined;
  const scope = await asker({ isOccurrence: Boolean(info.is_occurrence), count: info.count || 0 });
  return scope ? { recurrence_scope: scope } : false;
}
