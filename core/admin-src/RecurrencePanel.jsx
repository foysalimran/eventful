/**
 * The event form's "Recurrence" card (D-71; every edition since D-88). Free:
 * one daily, weekly or monthly rule, and single dates to leave out. Eventful
 * Pro (`cal.recurrenceFull`): rules (daily, weekly, monthly, yearly, extra dates), each with
 * an end and its own time if wanted, dates to leave out, and a preview of the
 * dates from the server (the same code that makes them). On a date of a
 * series it says so; saving asks which dates the change is for.
 */
import { useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { Plus, Repeat, Trash2 } from "lucide-react";

import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { __, sprintf } from "@/lib/i18n";
import { cn } from "@/lib/utils";

import { api, cal } from "./lib";
import { Field, NativeSelect, Section, Toggle, useDebounced } from "./parts";

import { setScopeAsker } from "./recurrenceScope";

/** Eventful Pro: every kind of rule can be made and changed. */
const full = Boolean(cal.recurrenceFull);

const DAYS = () => [
  [1, __("Mon", "eventful"), __("Monday", "eventful")],
  [2, __("Tue", "eventful"), __("Tuesday", "eventful")],
  [3, __("Wed", "eventful"), __("Wednesday", "eventful")],
  [4, __("Thu", "eventful"), __("Thursday", "eventful")],
  [5, __("Fri", "eventful"), __("Friday", "eventful")],
  [6, __("Sat", "eventful"), __("Saturday", "eventful")],
  [7, __("Sun", "eventful"), __("Sunday", "eventful")],
];
const MONTHS = () => [
  __("Jan", "eventful"),
  __("Feb", "eventful"),
  __("Mar", "eventful"),
  __("Apr", "eventful"),
  __("May", "eventful"),
  __("Jun", "eventful"),
  __("Jul", "eventful"),
  __("Aug", "eventful"),
  __("Sep", "eventful"),
  __("Oct", "eventful"),
  __("Nov", "eventful"),
  __("Dec", "eventful"),
];
const NTH = () => [
  [1, __("first", "eventful")],
  [2, __("second", "eventful")],
  [3, __("third", "eventful")],
  [4, __("fourth", "eventful")],
  [5, __("fifth", "eventful")],
  [-1, __("last", "eventful")],
];

const newRule = () => ({ type: "weekly", interval: 1, days: [], end: { type: "never" }, time: { same: true } });
const newExclusion = (date) => ({ type: "date", date: date || "" });

/** Toggle buttons for days or months (aria-pressed). */
function Picks({ items, value, onChange, label }) {
  const list = value || [];
  return (
    <div role="group" aria-label={label} className="flex flex-wrap gap-1.5">
      {items.map(([n, short, long]) => {
        const on = list.includes(n);
        return (
          <button
            key={n}
            type="button"
            aria-pressed={on}
            aria-label={long || short}
            onClick={() => onChange(on ? list.filter((x) => x !== n) : [...list, n].sort((a, b) => a - b))}
            className={cn(
              "h-8 min-w-11 cursor-pointer rounded-md border px-2 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50",
              on ? "border-primary bg-primary text-primary-foreground" : "border-input bg-background text-foreground hover:bg-muted",
            )}
          >
            {short}
          </button>
        );
      })}
    </div>
  );
}

/** One rule or exclusion. */
function RuleEditor({ rule, onChange, onRemove, idx, exclusion, startDate }) {
  const id = `evf-rr-${exclusion ? "x" : "r"}${idx}`;
  const set = (patch) => onChange({ ...rule, ...patch });
  const unit = {
    daily: __("day(s)", "eventful"),
    weekly: __("week(s)", "eventful"),
    monthly: __("month(s)", "eventful"),
    yearly: __("year(s)", "eventful"),
  }[rule.type];
  const on = rule.on || { mode: "same" };
  const end = rule.end || { type: "never" };
  const time = rule.time || { same: true };
  const changeType = (type) => {
    if (type === "date") return onChange({ type, date: rule.date || startDate || "", ...(exclusion ? {} : { time }) });
    onChange({
      type,
      interval: rule.interval || 1,
      ...(type === "weekly" ? { days: rule.days || [] } : {}),
      ...(type === "yearly" ? { months: rule.months || [] } : {}),
      ...(type === "monthly" || type === "yearly" ? { on: rule.on || { mode: "same" } } : {}),
      end,
      ...(exclusion ? {} : { time }),
    });
  };
  return (
    <div className="flex flex-col gap-3 rounded-md border border-border p-4">
      <div className="flex flex-wrap items-end gap-3">
        {(full || !exclusion) && (
          <Field label={exclusion ? __("Leave out", "eventful") : __("Repeats", "eventful")} htmlFor={`${id}-type`} className="w-44">
            <NativeSelect id={`${id}-type`} value={rule.type} onChange={changeType}>
              <option value="daily">{__("Daily", "eventful")}</option>
              <option value="weekly">{__("Weekly", "eventful")}</option>
              <option value="monthly">{__("Monthly", "eventful")}</option>
              {full && <option value="yearly">{__("Yearly", "eventful")}</option>}
              {full && <option value="date">{exclusion ? __("One date", "eventful") : __("One more date", "eventful")}</option>}
            </NativeSelect>
          </Field>
        )}
        {rule.type === "date" ? (
          <Field label={__("Date", "eventful")} htmlFor={`${id}-date`} className="w-44">
            <Input id={`${id}-date`} type="date" value={rule.date || ""} min={startDate} onChange={(e) => set({ date: e.target.value })} />
          </Field>
        ) : (
          <Field label={__("Every", "eventful")} htmlFor={`${id}-every`}>
            <span className="flex items-center gap-2">
              <Input
                id={`${id}-every`}
                type="number"
                min={1}
                max={99}
                className="w-20"
                aria-describedby={`${id}-unit`}
                value={rule.interval || 1}
                onChange={(e) => set({ interval: Math.max(1, Math.min(99, parseInt(e.target.value, 10) || 1)) })}
              />
              <span id={`${id}-unit`} className="text-sm text-muted-foreground">
                {unit}
              </span>
            </span>
          </Field>
        )}
        <Button type="button" variant="ghost" size="sm" className="ml-auto text-muted-foreground" onClick={onRemove}>
          <Trash2 className="size-4" aria-hidden="true" />
          {exclusion ? __("Remove", "eventful") : __("Remove rule", "eventful")}
        </Button>
      </div>

      {rule.type === "weekly" && (
        <Field label={__("On", "eventful")} help={__("None picked: the event's own weekday.", "eventful")}>
          <Picks items={DAYS()} value={rule.days} onChange={(days) => set({ days })} label={__("Weekdays", "eventful")} />
        </Field>
      )}
      {rule.type === "yearly" && (
        <Field label={__("In", "eventful")} help={__("None picked: the event's own month.", "eventful")}>
          <Picks items={MONTHS().map((m, i) => [i + 1, m])} value={rule.months} onChange={(months) => set({ months })} label={__("Months", "eventful")} />
        </Field>
      )}
      {(rule.type === "monthly" || rule.type === "yearly") && (
        <div className="flex flex-wrap items-end gap-3">
          <Field label={__("On which day", "eventful")} htmlFor={`${id}-on`} className="w-72">
            <NativeSelect
              id={`${id}-on`}
              value={on.mode}
              onChange={(mode) => set({ on: mode === "day" ? { mode, day: 1 } : mode === "weekday" ? { mode, nth: 1, weekday: 1 } : { mode } })}
            >
              <option value="same">{__("The event's day of the month", "eventful")}</option>
              <option value="day">{__("A day of the month", "eventful")}</option>
              <option value="weekday">{__("A weekday (e.g. the 2nd Tuesday)", "eventful")}</option>
            </NativeSelect>
          </Field>
          {on.mode === "day" && (
            <Field label={__("Day", "eventful")} htmlFor={`${id}-day`} className="w-36">
              <NativeSelect id={`${id}-day`} value={String(on.day)} onChange={(v) => set({ on: { ...on, day: parseInt(v, 10) } })}>
                {Array.from({ length: 31 }, (_, i) => (
                  <option key={i + 1} value={String(i + 1)}>
                    {i + 1}
                  </option>
                ))}
                <option value="-1">{__("Last day", "eventful")}</option>
              </NativeSelect>
            </Field>
          )}
          {on.mode === "weekday" && (
            <>
              <Field label={__("Which", "eventful")} htmlFor={`${id}-nth`} className="w-32">
                <NativeSelect id={`${id}-nth`} value={String(on.nth)} onChange={(v) => set({ on: { ...on, nth: parseInt(v, 10) } })}>
                  {NTH().map(([n, l]) => (
                    <option key={n} value={String(n)}>
                      {l}
                    </option>
                  ))}
                </NativeSelect>
              </Field>
              <Field label={__("Weekday", "eventful")} htmlFor={`${id}-wd`} className="w-40">
                <NativeSelect id={`${id}-wd`} value={String(on.weekday)} onChange={(v) => set({ on: { ...on, weekday: parseInt(v, 10) } })}>
                  {DAYS().map(([n, , l]) => (
                    <option key={n} value={String(n)}>
                      {l}
                    </option>
                  ))}
                </NativeSelect>
              </Field>
            </>
          )}
        </div>
      )}

      {rule.type !== "date" && (
        <div className="flex flex-wrap items-end gap-3">
          <Field label={__("Ends", "eventful")} htmlFor={`${id}-end`} className="w-60">
            <NativeSelect
              id={`${id}-end`}
              value={end.type}
              onChange={(t) => set({ end: t === "on" ? { type: t, date: end.date || "" } : t === "after" ? { type: t, count: end.count || 10 } : { type: t } })}
            >
              <option value="never">{__("Never", "eventful")}</option>
              <option value="on">{__("On a date", "eventful")}</option>
              <option value="after">{__("After a number of events", "eventful")}</option>
            </NativeSelect>
          </Field>
          {end.type === "on" && (
            <Field label={__("Last date", "eventful")} htmlFor={`${id}-until`} className="w-44">
              <Input id={`${id}-until`} type="date" min={startDate} value={end.date || ""} onChange={(e) => set({ end: { ...end, date: e.target.value } })} />
            </Field>
          )}
          {end.type === "after" && (
            <Field label={__("Events in all", "eventful")} htmlFor={`${id}-count`} className="w-32">
              <Input
                id={`${id}-count`}
                type="number"
                min={1}
                max={1000}
                value={end.count || 1}
                onChange={(e) => set({ end: { ...end, count: Math.max(1, Math.min(1000, parseInt(e.target.value, 10) || 1)) } })}
              />
            </Field>
          )}
        </div>
      )}

      {!exclusion && full && (
        <div className="flex flex-col gap-3">
          <Toggle
            id={`${id}-same`}
            checked={time.same !== false}
            onChange={(same) => set({ time: same ? { same: true } : { same: false, start: "08:00", end: "17:00", end_day: 0 } })}
            label={__("Same time as the event", "eventful")}
          />
          {time.same === false && (
            <div className="flex flex-wrap items-end gap-3">
              <Field label={__("Starts at", "eventful")} htmlFor={`${id}-ts`} className="w-32">
                <Input id={`${id}-ts`} type="time" value={time.start} onChange={(e) => set({ time: { ...time, start: e.target.value } })} />
              </Field>
              <Field label={__("Ends at", "eventful")} htmlFor={`${id}-te`} className="w-32">
                <Input id={`${id}-te`} type="time" value={time.end} onChange={(e) => set({ time: { ...time, end: e.target.value } })} />
              </Field>
              <Field label={__("Ends on", "eventful")} htmlFor={`${id}-ed`} className="w-44">
                <NativeSelect id={`${id}-ed`} value={String(time.end_day || 0)} onChange={(v) => set({ time: { ...time, end_day: parseInt(v, 10) } })}>
                  <option value="0">{__("The same day", "eventful")}</option>
                  <option value="1">{__("The next day", "eventful")}</option>
                  {[2, 3, 4, 5, 6, 7].map((n) => (
                    <option key={n} value={String(n)}>
                      {sprintf(/* translators: %d: number of days. */ __("%d days later", "eventful"), n)}
                    </option>
                  ))}
                </NativeSelect>
              </Field>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

/** "Which dates?" asked when a date of a series is saved. */
function ScopeDialog() {
  const [ask, setAsk] = useState(null);
  const [choice, setChoice] = useState("this");
  const resolveRef = useRef(null);
  useEffect(() => {
    setScopeAsker(
      (q) =>
        new Promise((resolve) => {
          resolveRef.current = resolve;
          setChoice("this");
          setAsk(q);
        }),
    );
    return () => setScopeAsker(null);
  }, []);
  const close = (value) => {
    setAsk(null);
    if (resolveRef.current) resolveRef.current(value);
    resolveRef.current = null;
  };
  const options = ask
    ? [
        ["this", __("This event", "eventful"), __("Only this date changes. It leaves the series and becomes a single event.", "eventful")],
        ...(ask.isOccurrence
          ? [["upcoming", __("This and following events", "eventful"), __("This date and the later ones change; the earlier ones stay as they are.", "eventful")]]
          : []),
        ["all", __("All events", "eventful"), __("Every date of the series changes.", "eventful")],
      ]
    : [];
  return (
    <Dialog open={Boolean(ask)} onOpenChange={(o) => !o && close(null)}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{__("Save a recurring event", "eventful")}</DialogTitle>
          <DialogDescription>
            {ask && sprintf(/* translators: %d: number of dates. */ __("This event has %d dates. Which of them should change?", "eventful"), ask.count)}
          </DialogDescription>
        </DialogHeader>
        <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
          <legend className="sr-only">{__("Dates to change", "eventful")}</legend>
          {options.map(([v, label, help]) => (
            <label
              key={v}
              htmlFor={`evf-scope-${v}`}
              className={cn("flex cursor-pointer gap-3 rounded-md border p-3", choice === v ? "border-primary bg-primary/5" : "border-border")}
            >
              <input id={`evf-scope-${v}`} type="radio" name="evf-scope" value={v} checked={choice === v} onChange={() => setChoice(v)} className="mt-0.5 size-4 accent-primary" />
              <span className="flex flex-col">
                <span className="text-sm font-medium text-foreground">{label}</span>
                <span className="text-xs text-muted-foreground">{help}</span>
              </span>
            </label>
          ))}
        </fieldset>
        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => close(null)}>
            {__("Cancel", "eventful")}
          </Button>
          <Button type="button" onClick={() => close(choice)}>
            {__("Save", "eventful")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/** The dates the rules make (from the server). */
function Preview({ details }) {
  const rec = details.recurrence || {};
  const key = JSON.stringify([rec, details.start_date, details.start_time, details.end_date, details.end_time, details.all_day]);
  const debounced = useDebounced(key, 400);
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  useEffect(() => {
    if (!(rec.rules || []).length) return undefined;
    let live = true;
    const t = details.all_day ? ["00:00", "23:59"] : [details.start_time || "08:00", details.end_time || "17:00"];
    api("/admin/recurrence/preview", {
      method: "POST",
      body: { recurrence: rec, start: `${details.start_date} ${t[0]}`, end: `${details.end_date || details.start_date} ${t[1]}`, all_day: details.all_day },
    })
      .then((r) => {
        if (live) {
          setData(r);
          setError("");
        }
      })
      .catch((e) => live && setError(e.message));
    return () => {
      live = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debounced]);
  if (!(rec.rules || []).length) return null;
  if (error) return <p className="m-0 text-sm text-destructive">{error}</p>;
  if (!data) return null;
  return (
    <div className="rounded-md bg-muted/60 p-4 text-sm" aria-live="polite">
      <p className="m-0 font-medium text-foreground">{data.rules.join("; ")}</p>
      {data.exclusions.length > 0 && (
        <p className="m-0 mt-1 text-muted-foreground">
          {sprintf(/* translators: %s: the dates left out, in words. */ __("Except: %s", "eventful"), data.exclusions.join("; "))}
        </p>
      )}
      <p className="m-0 mt-2 text-muted-foreground">
        {data.last
          ? sprintf(
              /* translators: 1: number of dates, 2: last date. */
              __("%1$d dates in all, the last on %2$s.", "eventful"),
              data.count,
              data.last,
            )
          : __("Only the first event: these rules make no other dates.", "eventful")}{" "}
        {data.capped && __("Long series are made up to the date set in Events → Recurring Events and extended as time passes.", "eventful")}
      </p>
      {data.first.length > 1 && (
        <ol className="m-0 mt-2 grid list-none gap-0.5 p-0 text-muted-foreground sm:grid-cols-2">
          {data.first.map((d, i) => (
            <li key={i}>{d}</li>
          ))}
        </ol>
      )}
    </div>
  );
}

export default function RecurrencePanel({ details, setD, isNew }) {
  const rec = details.recurrence || { rules: [], exclusions: [] };
  const rules = rec.rules || [];
  const exclusions = rec.exclusions || [];
  const info = details.recurrence_info || {};
  const setRec = (patch) => setD({ recurrence: { rules, exclusions, ...patch } });
  const on = rules.length > 0;
  // Rules only Eventful Pro can change (the server keeps them, whatever is sent).
  const locked = on && Boolean(info.locked);
  return (
    <Section title={__("Recurrence", "eventful")}>
      <ScopeDialog />
      {info.is_occurrence && (
        <p className="m-0 flex items-start gap-2 rounded-md border border-border bg-muted/40 p-3 text-sm text-foreground">
          <Repeat className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
          <span>
            {sprintf(/* translators: %d: number of dates. */ __("This is one date of a recurring event with %d dates.", "eventful"), info.count)}{" "}
            <Link to={`/events/${info.root}`} className="font-medium text-primary underline-offset-2 hover:underline">
              {sprintf(/* translators: %s: event title. */ __("Open the first event: %s", "eventful"), info.root_title)}
            </Link>
          </span>
        </p>
      )}
      {info.fixed && on && (
        <p className="m-0 flex items-start gap-2 rounded-md border border-border bg-muted/40 p-3 text-sm text-foreground">
          <Repeat className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
          <span>
            {__(
              "These dates were copied from The Events Calendar Pro and are kept exactly as they were. The rules below are the closest Eventful rules. If you change the rules, the dates are made again from them.",
              "eventful",
            )}
          </span>
        </p>
      )}
      <Toggle
        id="evf-rr-on"
        checked={on}
        onChange={(v) => setRec(v ? { rules: [newRule()], exclusions: [] } : { rules: [], exclusions: [] })}
        label={__("This event repeats", "eventful")}
        help={
          on
            ? __("Each date is its own event in the calendar, with this event's details.", "eventful")
            : isNew || !info.in_series
              ? full
                ? __("Repeat it daily, weekly, monthly or yearly, or add more dates.", "eventful")
                : __("Repeat it daily, weekly or monthly.", "eventful")
              : __("Turning this off keeps this date and deletes the other dates of the series.", "eventful")
        }
      />
      {locked && (
        <>
          <p className="m-0 text-sm text-muted-foreground">
            {__("Changing these repeat rules needs Eventful Pro. The dates are kept and stay up to date, and you can edit everything else.", "eventful")}
          </p>
          <Preview details={details} />
        </>
      )}
      {on && !locked && (
        <>
          {rules.map((r, i) => (
            <RuleEditor
              key={i}
              idx={i}
              rule={r}
              startDate={details.start_date}
              onChange={(nr) => setRec({ rules: rules.map((x, j) => (j === i ? nr : x)) })}
              onRemove={() => setRec(rules.length > 1 ? { rules: rules.filter((_, j) => j !== i) } : { rules: [], exclusions: [] })}
            />
          ))}
          <div className="flex flex-wrap gap-2">
            {full && (
              <Button type="button" variant="outline" size="sm" onClick={() => setRec({ rules: [...rules, newRule()] })}>
                <Plus className="size-4" aria-hidden="true" />
                {__("Add a rule", "eventful")}
              </Button>
            )}
            <Button type="button" variant="outline" size="sm" onClick={() => setRec({ exclusions: [...exclusions, newExclusion(details.start_date)] })}>
              <Plus className="size-4" aria-hidden="true" />
              {full ? __("Leave out dates", "eventful") : __("Leave out a date", "eventful")}
            </Button>
          </div>
          {exclusions.length > 0 && (
            <div className="flex flex-col gap-3">
              <h3 className="m-0 text-sm font-semibold text-foreground">{__("Dates left out", "eventful")}</h3>
              {exclusions.map((x, i) => (
                <RuleEditor
                  key={i}
                  idx={i}
                  exclusion
                  rule={x}
                  startDate={details.start_date}
                  onChange={(nx) => setRec({ exclusions: exclusions.map((y, j) => (j === i ? nx : y)) })}
                  onRemove={() => setRec({ exclusions: exclusions.filter((_, j) => j !== i) })}
                />
              ))}
            </div>
          )}
          <Preview details={details} />
          {!full && (
            <p className="m-0 text-xs text-muted-foreground">
              {__("Eventful Pro adds yearly rules, several rules for one event, extra dates and a different time per rule.", "eventful")}
            </p>
          )}
        </>
      )}
    </Section>
  );
}
