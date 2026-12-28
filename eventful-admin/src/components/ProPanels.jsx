/**
 * The Pro cards of the event, venue and organizer forms, shown locked in the
 * Free admin (owner, 2026-12-18): the same lock as the layout and settings
 * fields (title with the PRO pill, the control dimmed and out of reach), so a
 * Free user sees what Eventful Pro adds without being able to use it.
 *
 * Registered in the core form's extension points (D-64) with the ids, areas and
 * order Eventful Pro uses for the real cards (eventful-pro/eventful-admin/src/
 * calendar/index.js). Only the Free bundle imports this file; Pro's bundle has
 * its own copy of the extension points and registers the real cards there.
 * Nothing here saves: the controls are `inert` (no focus, no clicks, hidden
 * from screen readers), and the cards' title says what the feature is.
 */
import { Input } from "@/components/ui/input";
import { ProTag } from "@/components/ProGate";
import { __ } from "@/lib/i18n";

import { registerEventPanel, registerLinkedPanel } from "@core/extensions";
import { Field, NativeSelect, Section, Toggle } from "@core/parts";

const noop = () => {};

/** A form card that belongs to Eventful Pro: title + PRO pill, body dimmed and inert. */
export function LockedSection({ title, children }) {
  return (
    <Section
      className="evf-pro-locked"
      title={
        <>
          {title}
          <ProTag />
        </>
      }
    >
      <div className="pointer-events-none flex select-none flex-col gap-4 opacity-50" aria-hidden="true" inert>
        {children}
      </div>
    </Section>
  );
}

function Recurrence() {
  return (
    <LockedSection title={__("Recurrence", "eventful")}>
      <Toggle
        id="evf-pro-rr-on"
        checked={false}
        onChange={noop}
        label={__("This event repeats", "eventful")}
        help={__("Repeat it daily, weekly, monthly or yearly, or add more dates.", "eventful")}
      />
    </LockedSection>
  );
}

function Virtual() {
  return (
    <LockedSection title={__("Virtual event", "eventful")}>
      <Toggle
        id="evf-pro-virtual-on"
        checked={false}
        onChange={noop}
        label={__("This event takes place online", "eventful")}
        help={__("Online only, or online and at the venue. Search engines see it as an online event.", "eventful")}
      />
    </LockedSection>
  );
}

function SeriesCard() {
  return (
    <LockedSection title={__("Series", "eventful")}>
      <Field
        label={__("Event series", "eventful")}
        htmlFor="evf-pro-series"
        help={__("Group this event with related events on one series page. Every date of a recurring event is in the same series.", "eventful")}
      >
        <NativeSelect id="evf-pro-series" value="0" onChange={noop}>
          <option value="0">{__("None", "eventful")}</option>
        </NativeSelect>
      </Field>
    </LockedSection>
  );
}

function Location() {
  return (
    <LockedSection title={__("Location", "eventful")}>
      <p className="m-0 text-sm text-muted-foreground">{__("For “Near” searches in the calendar: the venue's latitude and longitude.", "eventful")}</p>
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label={__("Latitude", "eventful")} htmlFor="evf-pro-venue-lat">
          <Input id="evf-pro-venue-lat" placeholder="52.5200" value="" readOnly />
        </Field>
        <Field label={__("Longitude", "eventful")} htmlFor="evf-pro-venue-lng">
          <Input id="evf-pro-venue-lng" placeholder="13.4050" value="" readOnly />
        </Field>
      </div>
    </LockedSection>
  );
}

const CATEGORY_CARD = {
  venue: {
    title: () => __("Venue Categories", "eventful"),
    hint: () => __("Group your venues, for example “Theatres” or “Outdoor”. They show on the venue's page.", "eventful"),
  },
  organizer: {
    title: () => __("Organizer Categories", "eventful"),
    hint: () => __("Group your organizers, for example “Partners” or “Speakers”. They show on the organizer's page.", "eventful"),
  },
};

function categoriesCard(kind) {
  return function Categories() {
    return (
      <LockedSection title={CATEGORY_CARD[kind].title()}>
        <p className="m-0 text-sm text-muted-foreground">{CATEGORY_CARD[kind].hint()}</p>
      </LockedSection>
    );
  };
}

// Same ids, areas and order as Eventful Pro's cards.
registerEventPanel({ id: "recurrence", area: "main", order: 5, Component: Recurrence });
registerEventPanel({ id: "virtual", area: "main", order: 7, Component: Virtual });
registerEventPanel({ id: "series", area: "side", order: 10, Component: SeriesCard });
registerLinkedPanel({ id: "location", kind: "venue", order: 5, Component: Location });
["venue", "organizer"].forEach((kind) => registerLinkedPanel({ id: "categories", kind, Component: categoriesCard(kind) }));
