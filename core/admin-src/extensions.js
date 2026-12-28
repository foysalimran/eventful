/**
 * Extension points for the calendar screens (D-64). Core's screens read these;
 * an app registers its own screens and panels before its route table is built
 * (Eventful Pro imports its registrations first in routes.js). Free registers
 * nothing, so its screens are unchanged.
 *
 * Each app bundles its own copy of this module, so one app's registrations
 * never reach the other.
 */

const screens = [];
const eventPanels = [];
const linkedPanels = [];
const beforeSave = [];
const listActions = [];

/**
 * Add a calendar screen (Standalone only).
 *
 * @param {object}   s
 * @param {string}   s.path      Route path, e.g. "/fields" (also "/fields/:id" in extraPaths).
 * @param {Function} s.Component Screen.
 * @param {string}   [s.label]   Nav label; no nav entry without one.
 * @param {Function} [s.visible] () => bool: whether the nav entry shows.
 * @param {string[]} [s.extraPaths] More paths that render the same screen.
 * @param {string|string[]} [s.after] Nav: right after this entry (e.g. "/venues"), or the first of a list that is in the nav; default at the end.
 */
export function registerCalendarScreen(s) {
  screens.push(s);
}

/**
 * Add a panel to the event form.
 *
 * @param {object}   p
 * @param {string}   p.id
 * @param {"main"|"side"} p.area Main column (after "Cost and website") or sidebar (end).
 * @param {Function} p.Component Gets { details, setD, form, set, lookups, isNew }.
 * @param {number}   [p.order=10]
 */
export function registerEventPanel(p) {
  eventPanels.push({ order: 10, ...p });
}

export function calendarScreens() {
  return screens;
}

export function eventPanelsFor(area) {
  return eventPanels.filter((p) => p.area === area).sort((a, b) => a.order - b.order);
}

/**
 * A step before the event form saves: it can ask something (the Recurrence
 * card asks which dates of a recurring event a change applies to) and add to the
 * details sent, or cancel the save.
 *
 * @param {Function} fn async ({ form, saved, isNew }) => false (cancel) | object
 *   (merged into details) | undefined. `saved` is the form as last saved.
 */
export function registerBeforeSave(fn) {
  beforeSave.push(fn);
}

export function beforeSaveSteps() {
  return beforeSave;
}

/**
 * Add a panel to the venue or organizer form (below its fields).
 *
 * @param {object}   p
 * @param {string}   p.id
 * @param {"venue"|"organizer"} p.kind
 * @param {Function} p.Component Gets { kind, form, setForm } (values in form.fields).
 * @param {number}   [p.order=10]
 */
export function registerLinkedPanel(p) {
  linkedPanels.push({ order: 10, ...p });
}

export function linkedPanelsFor(kind) {
  return linkedPanels.filter((p) => p.kind === kind).sort((a, b) => a.order - b.order);
}

/**
 * Add a button to the Events list's header, before "Add Event" (Eventful
 * Pro: the calendar view).
 *
 * @param {object}   a
 * @param {string}   a.id
 * @param {Function} a.Component Rendered as is.
 * @param {Function} [a.visible] () => bool.
 */
export function registerEventsListAction(a) {
  listActions.push(a);
}

export function eventsListActions() {
  return listActions.filter((a) => !a.visible || a.visible());
}
