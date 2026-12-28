/**
 * Reading the Free/Pro boundary out of the schema.
 *
 * Pure predicates, kept out of ProGate.jsx so that file exports components and
 * nothing else. Which options are locked is decided in src/Admin/Views/**,
 * where it has always been — these only read what the schema carries.
 */

/** Whether one option of a multi-option field is Pro-only. */
export function isOptionLocked(option) {
  return Boolean(option && typeof option === "object" && option.pro_only);
}

/** Whether a whole field is Pro-only. */
export function isFieldLocked(field) {
  return Boolean(field?.only_pro || field?.pro_only);
}
