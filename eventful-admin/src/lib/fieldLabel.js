import { createContext, useContext } from "react";

/**
 * The id of the label of the field row a control sits in (set by
 * FieldRenderer's Field). The row prints its label in its own column, not in
 * a <label> around the control, so without this the inputs, selects and
 * sliders in the layout editor and Settings had no accessible name.
 */
export const FieldLabelContext = createContext(null);

/**
 * `aria-labelledby` for a control: its own when given; else the row's label
 * when the control has no name of its own (no aria-label, no id a <label for>
 * could point at); else nothing. `self` (an id of the control) is appended so
 * a control whose text is its value (a select) keeps that value in its name.
 */
export function useFieldLabelledBy(props, self) {
  const row = useContext(FieldLabelContext);
  if (props["aria-labelledby"]) return props["aria-labelledby"];
  if (!row || props["aria-label"] || props.id) return undefined;
  return self ? `${row} ${self}` : row;
}
