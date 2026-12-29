/**
 * Add / edit an event: every field Eventful stores for an event. The
 * description is written in WordPress's block editor ("Edit description"),
 * where the same details are in the sidebar panel.
 */
import { useEffect, useMemo, useState } from "react";
import { Link, useNavigate, useParams, useSearchParams } from "react-router-dom";
import { Check, ChevronsUpDown, Copy, ExternalLink, Eye, FileText, ImagePlus, X } from "lucide-react";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import SectionCard from "@/components/ui/section-card";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Separator } from "@/components/ui/separator";
import { SummaryHint, SummaryItem, SummaryLabel, SummaryList, SummaryValue } from "@/components/ui/summary-list";
import { Textarea } from "@/components/ui/textarea";
import { Skeleton } from "@/components/ui/skeleton";
import ConfirmDialog from "@/components/ConfirmDialog";
import RichTextEditor from "@/components/RichTextEditor";
import { useToast } from "@/hooks/use-toast";
import { __, sprintf } from "@/lib/i18n";

import { api, cal, deleteEventsText, eventStatuses, linkedDetail, pickImage, today, useLookups } from "./lib";
import { Field, NativeSelect, Page, PageHeader, Section, Toggle } from "./parts";
import TermPicker from "./TermPicker";
import LinkedPicker from "./LinkedPicker";
import LinkedDrawer from "./LinkedDrawer";
import { beforeSaveSteps, eventPanelsFor } from "./extensions";

/** A summary row's trigger: right-aligned, no border (as Domain For Sale's editor). */
const summaryTriggerClass = "h-auto min-h-7 w-full justify-end gap-1 px-2 py-1 text-[13px] font-medium whitespace-normal";

/** Copy text, with a fallback for an admin served over plain HTTP. */
async function copyText(text) {
  if (navigator.clipboard && window.isSecureContext) {
    await navigator.clipboard.writeText(text);
    return;
  }
  const area = document.createElement("textarea");
  area.value = text;
  document.body.appendChild(area);
  area.select();
  document.execCommand("copy");
  document.body.removeChild(area);
}

const EMPTY = {
  title: "",
  excerpt: "",
  status: "draft",
  slug: "",
  thumbnail_id: 0,
  thumbnail_url: "",
  categories: [],
  tags: [],
  details: {
    start_date: today(),
    start_time: "09:00",
    end_date: today(),
    end_time: "17:00",
    all_day: false,
    timezone: "",
    cost: "",
    currency_symbol: "",
    currency_code: "",
    currency_position: "",
    url: "",
    venue_id: 0,
    organizer_ids: [],
    featured: false,
    hide_from_listings: false,
    sticky: false,
    show_map: true,
    show_map_link: true,
    status: "",
    status_reason: "",
  },
};

/** Several venues per event (Eventful Pro, D-75): details.venue_ids, the first also in venue_id. */
const multiVenue = !!cal.multipleVenues;
const venueIds = (d) => (Array.isArray(d.venue_ids) && d.venue_ids.length ? d.venue_ids : d.venue_id ? [d.venue_id] : []);
const venuePatch = (ids) => ({ venue_id: ids[0] || 0, venue_ids: ids });

/**
 * A new event: EMPTY plus the defaults an app provides (Eventful Pro's
 * Default Content: venue, organizer) in `window.eventfulCalendar.eventDefaults`.
 */
function newEvent(date = "") {
  const ev = { ...EMPTY, details: { ...EMPTY.details, ...(cal.eventDefaults || {}) } };
  // ?date=YYYY-MM-DD (a day in Eventful Pro's admin calendar).
  if (/^\d{4}-\d{2}-\d{2}$/.test(date)) ev.details = { ...ev.details, start_date: date, end_date: date };
  return ev;
}

/** Time zones grouped for a native select. */
function TimezoneSelect({ id, value, onChange, zones, site }) {
  const groups = useMemo(() => {
    const g = {};
    zones.forEach((z) => {
      (g[z.group] = g[z.group] || []).push(z);
    });
    return g;
  }, [zones]);
  return (
    <NativeSelect id={id} value={value} onChange={onChange}>
      <option value="">{sprintf(/* translators: %s: site time zone. */ __("Site time zone (%s)", "eventful"), site || "UTC")}</option>
      {Object.entries(groups).map(([g, list]) => (
        <optgroup key={g} label={g}>
          {list.map((z) => (
            <option key={z.value} value={z.value}>
              {z.label}
            </option>
          ))}
        </optgroup>
      ))}
    </NativeSelect>
  );
}

export default function EventForm() {
  const { id } = useParams();
  const isNew = !id || id === "new";
  const navigate = useNavigate();
  const { toast } = useToast();
  const lookups = useLookups();
  const [searchParams] = useSearchParams();
  const startOn = isNew ? searchParams.get("date") || "" : "";
  const [form, setForm] = useState(isNew ? newEvent(startOn) : null);
  const [saved, setSaved] = useState(isNew ? JSON.stringify(newEvent(startOn)) : "");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [venues, setVenues] = useState([]);
  const [orgs, setOrgs] = useState([]);
  const [cats, setCats] = useState([]);
  const [tagList, setTagList] = useState([]);
  const [statusOpen, setStatusOpen] = useState(false);
  const [copied, setCopied] = useState(false);
  // The venue/organizer drawer: { kind, target } or null (see LinkedDrawer).
  const [drawer, setDrawer] = useState(null);
  const [trashOpen, setTrashOpen] = useState(false);
  const [meta, setMeta] = useState({});

  useEffect(() => {
    if (!lookups.data) return;
    setVenues(lookups.data.venues);
    setOrgs(lookups.data.organizers);
    setCats(lookups.data.categories.map((c) => ({ id: c.id, name: c.name, parent: c.parent })));
    setTagList(lookups.data.tags || []);
  }, [lookups.data]);

  const fromItem = (e) => ({
    title: e.title,
    excerpt: e.excerpt,
    status: e.status,
    slug: e.slug || "",
    thumbnail_id: e.thumbnail_id,
    thumbnail_url: e.thumbnail_url,
    categories: e.categories,
    tags: e.tags,
    details: { ...EMPTY.details, ...e.details },
  });

  useEffect(() => {
    if (isNew) {
      const blank = newEvent(startOn);
      setForm(blank);
      setSaved(JSON.stringify(blank));
      setMeta({});
      return;
    }
    let live = true;
    setForm(null);
    api(`/admin/events/${id}`)
      .then((e) => {
        if (!live) return;
        const f = fromItem(e);
        setForm(f);
        setSaved(JSON.stringify(f));
        setMeta({ view_url: e.view_url, content_url: e.content_url, has_blocks: e.has_blocks, status: e.status });
      })
      .catch((e) => live && setError(e.message));
    return () => {
      live = false;
    };
  }, [id, isNew, startOn]);

  const dirty = form !== null && JSON.stringify(form) !== saved;
  // Like the layout editor: the browser asks before a reload or a page change.
  useEffect(() => {
    if (!dirty) return undefined;
    const warn = (e) => {
      e.preventDefault();
      e.returnValue = "";
    };
    window.addEventListener("beforeunload", warn);
    return () => window.removeEventListener("beforeunload", warn);
  }, [dirty]);

  if (error) {
    return (
      <Page>
        <PageHeader title={__("Event not found", "eventful")} back={{ to: "/events", label: __("Events", "eventful") }} subtitle={error} />
      </Page>
    );
  }
  if (!form) {
    return (
      <Page>
        <Skeleton className="mb-5 h-7 w-64" />
        <Skeleton className="h-96 w-full rounded-lg" />
      </Page>
    );
  }

  const d = form.details;
  const set = (patch) => setForm((f) => ({ ...f, ...patch }));
  const setD = (patch) => setForm((f) => ({ ...f, details: { ...f.details, ...patch } }));
  const L = lookups.data || {};

  // A venue or organizer saved in the drawer: refresh its card, and select a
  // new one (a venue replaces the current one; an organizer is added).
  const onLinkedSaved = (kind, r, isNew) => {
    const item = { id: r.id, title: r.title, detail: linkedDetail(kind, r.fields), can_edit: true };
    const upsert = (list) =>
      (list.some((x) => x.id === item.id) ? list.map((x) => (x.id === item.id ? item : x)) : [...list, item]).sort((a, b) =>
        a.title.localeCompare(b.title),
      );
    if (kind === "venue") {
      setVenues(upsert);
      if (isNew && multiVenue) setForm((f) => ({ ...f, details: { ...f.details, ...venuePatch([...venueIds(f.details), r.id]) } }));
      else if (isNew) setD({ venue_id: r.id });
    } else {
      setOrgs(upsert);
      if (isNew) setForm((f) => ({ ...f, details: { ...f.details, organizer_ids: [...f.details.organizer_ids, r.id] } }));
    }
    setDrawer(null);
    toast({
      title: isNew
        ? sprintf(/* translators: %s: venue or organizer name. */ __("“%s” added to this event.", "eventful"), r.title)
        : sprintf(/* translators: %s: venue or organizer name. */ __("“%s” saved.", "eventful"), r.title),
    });
  };

  // A new category is created at once (the value is its id); returns it, or
  // null so the picker keeps the typed name.
  const createCat = async (name) => {
    try {
      const c = await api("/admin/categories", { method: "POST", body: { name } });
      setCats((list) => [...list, { id: c.id, name: c.name, parent: c.parent || 0 }]);
      set({ categories: [...form.categories, c.id] });
      return c;
    } catch (e) {
      toast({ title: __("The category could not be added", "eventful"), description: e.message, variant: "destructive" });
      return null;
    }
  };
  // Tags are stored by name, and a new one is created when the event is saved
  // (as before), so adding one only puts it in the list and assigns it.
  const createTag = async (name) => {
    setTagList((list) => (list.includes(name) ? list : [...list, name]));
    set({ tags: [...form.tags, name] });
    return { id: name, name };
  };
  // As WordPress writes it, so the field shows what will be saved.
  const onSlugChange = (v) =>
    set({
      slug: v
        .toLowerCase()
        .replace(/\s+/g, "-")
        .replace(/[^\p{L}\p{N}_-]/gu, ""),
    });
  const copyUrl = async (url) => {
    try {
      await copyText(url);
      setCopied(true);
      setTimeout(() => setCopied(false), 1500);
      toast({ title: __("Event address copied.", "eventful") });
    } catch {
      toast({ title: __("The address could not be copied.", "eventful"), variant: "destructive" });
    }
  };

  const save = async (statusOverride) => {
    if (!form.title.trim()) {
      toast({ title: __("Enter a title.", "eventful"), variant: "destructive" });
      document.getElementById("evf-event-title")?.focus();
      return null;
    }
    setSaving(true);
    // Extension steps (Eventful Pro: which dates of a recurring event).
    let extra = {};
    for (const step of beforeSaveSteps()) {
      const r = await step({ form, saved: saved ? JSON.parse(saved) : null, isNew });
      if (r === false) {
        setSaving(false);
        return null;
      }
      if (r && typeof r === "object") extra = { ...extra, ...r };
    }
    const body = {
      title: form.title,
      excerpt: form.excerpt,
      status: statusOverride || form.status,
      // WordPress de-duplicates it (event → event-2); the saved one comes back.
      ...(isNew ? {} : { slug: form.slug }),
      categories: form.categories,
      tags: form.tags,
      thumbnail_id: form.thumbnail_id || 0,
      details: { ...d, ...extra },
    };
    try {
      const e = await api(isNew ? "/admin/events" : `/admin/events/${id}`, { method: "POST", body });
      const f = fromItem(e);
      setForm(f);
      setSaved(JSON.stringify(f));
      setMeta({ view_url: e.view_url, content_url: e.content_url, has_blocks: e.has_blocks, status: e.status });
      setStatusOpen(false);
      toast({ title: isNew ? __("Event created.", "eventful") : __("Event saved.", "eventful") });
      if (isNew) navigate(`/events/${e.id}`, { replace: true });
      return e;
    } catch (err) {
      toast({ title: __("The event was not saved", "eventful"), description: err.message, variant: "destructive" });
      return null;
    } finally {
      setSaving(false);
    }
  };

  const editDescription = async () => {
    if (isNew || dirty) {
      const e = await save();
      if (!e) return;
      window.location.href = e.content_url;
      return;
    }
    window.location.href = meta.content_url;
  };

  const trash = async () => {
    try {
      await api(`/admin/events/${id}${cal.trashOff ? "?force=1" : ""}`, { method: "DELETE" });
      setSaved(JSON.stringify(form));
      toast({ title: cal.trashOff ? __("Event deleted.", "eventful") : __("Event moved to the trash.", "eventful") });
      navigate("/events");
    } catch (e) {
      toast({ title: __("Something went wrong", "eventful"), description: e.message, variant: "destructive" });
    }
  };

  const duplicate = async () => {
    try {
      const r = await api(`/admin/events/${id}/duplicate`, { method: "POST" });
      toast({ title: __("Event duplicated as a draft.", "eventful") });
      navigate(`/events/${r.id}`);
    } catch (e) {
      toast({ title: __("Something went wrong", "eventful"), description: e.message, variant: "destructive" });
    }
  };

  const canPublish = L.can_publish !== false;
  const statusOptions = [
    ["draft", __("Draft", "eventful")],
    ["pending", __("Pending review", "eventful")],
    ...(canPublish
      ? [
          ["publish", __("Published", "eventful")],
          ["private", __("Private", "eventful")],
        ]
      : []),
  ];
  if (form.status === "future") statusOptions.push(["future", __("Scheduled", "eventful")]);
  const statusLabel = (statusOptions.find(([v]) => v === form.status) || [null, form.status])[1];
  const published = meta.status === "publish" && meta.view_url;
  const reset = () => setForm(JSON.parse(saved));

  return (
    <Page>
      <PageHeader
        title={isNew ? __("Add Event", "eventful") : form.title || __("(no title)", "eventful")}
        back={{ to: "/events", label: __("Events", "eventful") }}
      >
        {!isNew && meta.view_url && (
          <Button asChild variant="outline">
            <a href={meta.view_url} target="_blank" rel="noreferrer">
              <Eye /> {meta.status === "publish" ? __("View", "eventful") : __("Preview", "eventful")}
            </a>
          </Button>
        )}
        <Button variant="outline" onClick={editDescription} disabled={saving}>
          <FileText /> {__("Edit description", "eventful")}
        </Button>
        {!isNew && (
          <Button variant="outline" onClick={duplicate} disabled={saving}>
            <Copy /> {__("Duplicate", "eventful")}
          </Button>
        )}
      </PageHeader>

      <form
        className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_320px]"
        onSubmit={(e) => {
          e.preventDefault();
          // A new event's main button publishes it (or submits it for review).
          save(isNew && canPublish ? "publish" : undefined);
        }}
      >
        <div className="flex min-w-0 flex-col gap-5">
          <Section>
            <Field label={__("Title", "eventful")} htmlFor="evf-event-title">
              <Input id="evf-event-title" value={form.title} onChange={(e) => set({ title: e.target.value })} required autoFocus={isNew} />
            </Field>
            <Field
              label={__("Summary", "eventful")}
              htmlFor="evf-event-excerpt"
              help={__("A short text for lists and cards. Optional: without it, the start of the description is used.", "eventful")}
            >
              <RichTextEditor id="evf-event-excerpt" label={__("Summary", "eventful")} value={form.excerpt} onChange={(excerpt) => set({ excerpt })} />
            </Field>
            {!isNew && (
              <p className="m-0 text-sm text-muted-foreground">
                {meta.has_blocks || meta.content_url
                  ? __("The full description is written in the block editor.", "eventful")
                  : ""}{" "}
                <button type="button" onClick={editDescription} className="cursor-pointer text-primary underline">
                  {__("Edit description", "eventful")}
                </button>
              </p>
            )}
          </Section>

          <Section title={__("Date and time", "eventful")}>
            <Toggle id="evf-all-day" checked={d.all_day} onChange={(v) => setD({ all_day: v })} label={__("All-day event", "eventful")} />
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label={__("Starts", "eventful")} htmlFor="evf-start-date">
                <div className="flex gap-2">
                  <Input
                    id="evf-start-date"
                    type="date"
                    className="min-w-0"
                    value={d.start_date}
                    onChange={(e) => {
                      const v = e.target.value;
                      setD({ start_date: v, end_date: d.end_date < v ? v : d.end_date });
                    }}
                    required
                  />
                  {!d.all_day && (
                    <Input
                      type="time"
                      aria-label={__("Start time", "eventful")}
                      value={d.start_time}
                      onChange={(e) => setD({ start_time: e.target.value })}
                      className="w-36 shrink-0"
                    />
                  )}
                </div>
              </Field>
              <Field label={__("Ends", "eventful")} htmlFor="evf-end-date">
                <div className="flex gap-2">
                  <Input id="evf-end-date" type="date" className="min-w-0" min={d.start_date} value={d.end_date} onChange={(e) => setD({ end_date: e.target.value })} />
                  {!d.all_day && (
                    <Input type="time" aria-label={__("End time", "eventful")} value={d.end_time} onChange={(e) => setD({ end_time: e.target.value })} className="w-36 shrink-0" />
                  )}
                </div>
              </Field>
            </div>
            <Field label={__("Time zone", "eventful")} htmlFor="evf-tz">
              <TimezoneSelect
                id="evf-tz"
                value={d.timezone === L.site_timezone ? "" : d.timezone}
                onChange={(v) => setD({ timezone: v || L.site_timezone || "" })}
                zones={L.timezones || []}
                site={L.site_timezone}
              />
            </Field>
          </Section>

          <Section title={__("Venue and organizers", "eventful")}>
            <Field label={multiVenue ? __("Venues", "eventful") : __("Venue", "eventful")} htmlFor="evf-venue">
              <LinkedPicker
                id="evf-venue"
                kind="venue"
                options={venues}
                value={multiVenue ? venueIds(d) : d.venue_id ? [d.venue_id] : []}
                onChange={(ids) => setD(multiVenue ? venuePatch(ids) : { venue_id: ids[0] || 0 })}
                multiple={multiVenue || undefined}
                canCreate={!!L.can_create_venue}
                onAdd={(title) => setDrawer({ kind: "venue", target: { id: 0, title } })}
                onEdit={(vid) => setDrawer({ kind: "venue", target: { id: vid } })}
              />
            </Field>
            {d.venue_id > 0 && (
              <div className="flex flex-col gap-3 sm:flex-row sm:gap-6">
                <Toggle id="evf-map" checked={d.show_map} onChange={(v) => setD({ show_map: v })} label={__("Show a map", "eventful")} />
                <Toggle id="evf-map-link" checked={d.show_map_link} onChange={(v) => setD({ show_map_link: v })} label={__("Show a map link", "eventful")} />
              </div>
            )}
            <Field label={__("Organizers", "eventful")} htmlFor="evf-orgs">
              <LinkedPicker
                id="evf-orgs"
                kind="organizer"
                options={orgs}
                value={d.organizer_ids}
                onChange={(ids) => setD({ organizer_ids: ids })}
                canCreate={!!L.can_create_org}
                onAdd={(title) => setDrawer({ kind: "organizer", target: { id: 0, title } })}
                onEdit={(oid) => setDrawer({ kind: "organizer", target: { id: oid } })}
              />
            </Field>
          </Section>

          <Section title={__("Cost and website", "eventful")}>
            <div className="grid gap-4 sm:grid-cols-[1fr_100px_110px_150px]">
              <Field label={__("Cost", "eventful")} htmlFor="evf-cost" help={__("Leave empty to show no price; 0 shows “Free”.", "eventful")}>
                <Input id="evf-cost" value={d.cost} onChange={(e) => setD({ cost: e.target.value })} inputMode="decimal" />
              </Field>
              <Field label={__("Symbol", "eventful")} htmlFor="evf-cur-symbol">
                <Input id="evf-cur-symbol" value={d.currency_symbol} placeholder={L.currency_symbol || ""} onChange={(e) => setD({ currency_symbol: e.target.value })} />
              </Field>
              <Field label={__("Code", "eventful")} htmlFor="evf-cur-code">
                <Input id="evf-cur-code" value={d.currency_code} placeholder={L.currency_code || ""} maxLength={3} onChange={(e) => setD({ currency_code: e.target.value.toUpperCase() })} />
              </Field>
              <Field label={__("Symbol position", "eventful")} htmlFor="evf-cur-pos">
                <NativeSelect id="evf-cur-pos" value={d.currency_position} onChange={(v) => setD({ currency_position: v })}>
                  <option value="">{__("Default", "eventful")}</option>
                  <option value="prefix">{__("Before the cost", "eventful")}</option>
                  <option value="postfix">{__("After the cost", "eventful")}</option>
                </NativeSelect>
              </Field>
            </div>
            <Field label={__("Event website", "eventful")} htmlFor="evf-url">
              <Input id="evf-url" type="url" placeholder="https://" value={d.url} onChange={(e) => setD({ url: e.target.value })} />
            </Field>
          </Section>

          {eventPanelsFor("main").map(({ id: pid, Component }) => (
            <Component key={pid} details={d} setD={setD} form={form} set={set} lookups={L} isNew={isNew} />
          ))}
        </div>

        <div className="flex min-w-0 flex-col gap-5">
          {/* Publishing, as in Domain For Sale's editor: what the event's state
              is (status, address, event status), how it is organized
              (categories, tags), and the actions that commit or discard it. */}
          <SectionCard bodyClassName="p-0">
            {/* The same title bar as the cards below it (parts.jsx Section). */}
            <div className="border-b border-border px-5 py-3">
              <h2 className="m-0 text-sm font-semibold text-foreground">{__("Publishing", "eventful")}</h2>
            </div>
            <div className="flex flex-col gap-4 p-5">
              <SummaryList>
                <SummaryItem>
                  <SummaryLabel>
                    {__("Status", "eventful")}
                    <SummaryHint
                      content={__(
                        "Only a published event is on the calendar. Draft and Pending review are private edits; Private is visible to administrators and editors only.",
                        "eventful",
                      )}
                    />
                  </SummaryLabel>
                  <SummaryValue>
                    <Popover open={statusOpen} onOpenChange={setStatusOpen}>
                      <PopoverTrigger asChild>
                        <Button type="button" variant="ghost" size="sm" className={summaryTriggerClass} aria-label={sprintf(/* translators: %s: the status shown, e.g. Draft. */ __("Status: %s", "eventful"), statusLabel)}>
                          <span className="truncate">{statusLabel}</span>
                          <ChevronsUpDown className="size-3.5 shrink-0 opacity-50" />
                        </Button>
                      </PopoverTrigger>
                      {/* A radio list: the states exclude each other, and the
                          one set now shows without opening anything twice. */}
                      <PopoverContent align="end" className="w-60 p-5 text-left">
                        <RadioGroup
                          value={form.status}
                          onValueChange={(v) => {
                            set({ status: v });
                            setStatusOpen(false);
                          }}
                          className="gap-3"
                        >
                          {statusOptions.map(([v, l]) => (
                            <label key={v} className="flex cursor-pointer items-center gap-2.5 text-sm text-foreground">
                              <RadioGroupItem value={v} />
                              {l}
                            </label>
                          ))}
                        </RadioGroup>
                      </PopoverContent>
                    </Popover>
                  </SummaryValue>
                </SummaryItem>

                {/* URL Slug: the last part of the event's address. A new event
                    gets one from its title when it is first saved. */}
                {!isNew && (
                  <SummaryItem>
                    <SummaryLabel>
                      {__("URL Slug", "eventful")}
                      {published && (
                        <a
                          href={meta.view_url}
                          target="_blank"
                          rel="noreferrer"
                          title={__("View event", "eventful")}
                          aria-label={__("View event", "eventful")}
                          className="text-muted-foreground hover:text-foreground"
                        >
                          <ExternalLink className="size-3.5" />
                        </a>
                      )}
                    </SummaryLabel>
                    <SummaryValue>
                      <Popover>
                        <PopoverTrigger asChild>
                          <Button type="button" variant="ghost" size="sm" className={summaryTriggerClass} title={form.slug} aria-label={form.slug ? sprintf(/* translators: %s: the event's URL slug. */ __("URL Slug: %s", "eventful"), form.slug) : __("URL Slug", "eventful")}>
                            <span className="break-all">{form.slug || __("Not set", "eventful")}</span>
                            <ChevronsUpDown className="size-3.5 shrink-0 opacity-50" />
                          </Button>
                        </PopoverTrigger>
                        <PopoverContent align="end" className="w-72 text-left">
                          <h4 className="m-0 mb-2 text-[15px] font-medium text-foreground">{__("URL", "eventful")}</h4>
                          <div className="grid gap-1.5">
                            <Label htmlFor="evf-post-slug" className="flex items-center gap-1.5 text-sm font-medium">
                              {__("Permalink", "eventful")}
                              <SummaryHint
                                content={__(
                                  "The last part of this event's address. Changing it breaks links that already point at the old one.",
                                  "eventful",
                                )}
                              />
                            </Label>
                            <Input
                              id="evf-post-slug"
                              value={form.slug}
                              onChange={(e) => onSlugChange(e.target.value)}
                              placeholder={__("Slug", "eventful")}
                            />
                          </div>
                          {published ? (
                            <div className="mt-4 flex flex-col gap-1.5">
                              <span className="text-sm font-medium text-foreground">{__("View Event", "eventful")}</span>
                              <div className="flex items-center gap-1.5">
                                <a
                                  href={meta.view_url}
                                  target="_blank"
                                  rel="noreferrer"
                                  className="min-w-0 flex-1 truncate text-xs text-primary underline-offset-2 hover:underline"
                                >
                                  {meta.view_url}
                                </a>
                                <Button
                                  type="button"
                                  variant="outline"
                                  size="icon"
                                  className="size-7 shrink-0"
                                  onClick={() => copyUrl(meta.view_url)}
                                  title={__("Copy event address", "eventful")}
                                  aria-label={__("Copy event address", "eventful")}
                                >
                                  {copied ? <Check className="text-green-600" /> : <Copy />}
                                </Button>
                              </div>
                            </div>
                          ) : (
                            <p className="m-0 mt-4 text-xs text-muted-foreground italic">
                              {__("The address goes live when the event is published.", "eventful")}
                            </p>
                          )}
                        </PopoverContent>
                      </Popover>
                    </SummaryValue>
                  </SummaryItem>
                )}

                {/* Event status: whether it still takes place (not whether it
                    is published). A reason shows on the event when it is
                    postponed, canceled or moved online. */}
                <SummaryItem>
                  <SummaryLabel>
                    {__("Event status", "eventful")}
                    <SummaryHint content={__("Postponed and canceled events stay on the calendar, marked as such.", "eventful")} />
                  </SummaryLabel>
                  <SummaryValue>
                    <Select value={d.status || "scheduled"} onValueChange={(v) => setD({ status: "scheduled" === v ? "" : v })}>
                      <SelectTrigger size="sm" className="w-full justify-end gap-1 border-0 text-[13px] font-medium shadow-none" aria-label={__("Event status", "eventful")}>
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent align="end">
                        {/* From the server: Eventful Pro adds "Moved online", Free lists it locked (D-83). */}
                        {eventStatuses().map((s) => (
                          <SelectItem key={s.value} value={s.value} disabled={!!s.pro && s.value !== d.status}>
                            {s.label}
                            {s.pro && (
                              <span className="ml-1.5 inline-flex items-center rounded-[3px] bg-slate-200 px-1 align-middle text-[10px] font-semibold uppercase leading-[16px] tracking-wide text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                                {__("Pro", "eventful")}
                              </span>
                            )}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </SummaryValue>
                </SummaryItem>
                {d.status && d.status !== "scheduled" && (
                  <SummaryItem stack>
                    <Label htmlFor="evf-reason" className="text-[13px] font-medium">
                      {__("Reason (shown on the event)", "eventful")}
                    </Label>
                    <Textarea id="evf-reason" rows={2} value={d.status_reason} onChange={(e) => setD({ status_reason: e.target.value })} />
                  </SummaryItem>
                )}
              </SummaryList>

              {/* Categories and tags, ruled off from the rows above. */}
              <div className="flex flex-col gap-4 border-t pt-4">
                <div>
                  <h4 className="m-0 mb-3 text-sm font-medium text-foreground">
                    <label htmlFor="evf-cats">{__("Categories", "eventful")}</label>
                  </h4>
                  <TermPicker
                    id="evf-cats"
                    terms={cats}
                    value={form.categories}
                    onChange={(ids) => set({ categories: ids })}
                    onCreate={createCat}
                    labels={{
                      placeholder: __("Select categories", "eventful"),
                      empty: __("No categories yet", "eventful"),
                      notFound: __("No categories found", "eventful"),
                      add: __("Add Category", "eventful"),
                      name: __("Category name", "eventful"),
                      /* translators: %s: category name. */
                      remove: __("Remove %s", "eventful"),
                    }}
                  />
                </div>
                <div className="border-t pt-4">
                  <h4 className="m-0 mb-3 text-sm font-medium text-foreground">
                    <label htmlFor="evf-tags">{__("Tags", "eventful")}</label>
                  </h4>
                  <TermPicker
                    id="evf-tags"
                    terms={[...new Set([...tagList, ...form.tags])].map((t) => ({ id: t, name: t, parent: 0 }))}
                    value={form.tags}
                    onChange={(names) => set({ tags: names })}
                    onCreate={createTag}
                    labels={{
                      placeholder: __("Select tags", "eventful"),
                      empty: __("No tags yet", "eventful"),
                      notFound: __("No tags found", "eventful"),
                      add: __("Add Tag", "eventful"),
                      name: __("Tag name", "eventful"),
                      /* translators: %s: tag name. */
                      remove: __("Remove %s", "eventful"),
                    }}
                  />
                </div>
                <Link to="/categories" className="text-xs text-muted-foreground">
                  {__("Manage categories", "eventful")}
                </Link>
              </div>
            </div>

            <Separator />

            {/* The record's actions: discard on the left, keep on the right. */}
            <div className="flex flex-wrap items-center justify-between gap-3 p-5">
              {!isNew ? (
                <button
                  type="button"
                  onClick={() => setTrashOpen(true)}
                  className="cursor-pointer bg-transparent p-0 text-sm font-medium text-destructive hover:underline"
                >
                  {cal.trashOff ? __("Delete permanently", "eventful") : __("Move to Trash", "eventful")}
                </button>
              ) : (
                <span />
              )}
              <div className="ml-auto flex items-center gap-2">
                {isNew ? (
                  <Button type="button" variant="outline" size="sm" onClick={() => save("draft")} disabled={saving}>
                    {__("Save draft", "eventful")}
                  </Button>
                ) : (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={reset}
                    disabled={saving || !dirty}
                    title={__("Discard unsaved changes", "eventful")}
                  >
                    {__("Reset", "eventful")}
                  </Button>
                )}
                <Button type="submit" size="sm" disabled={saving || (!isNew && !dirty)}>
                  {saving
                    ? __("Saving…", "eventful")
                    : isNew
                      ? canPublish
                        ? __("Publish", "eventful")
                        : __("Submit for review", "eventful")
                      : __("Update", "eventful")}
                </Button>
              </div>
            </div>
          </SectionCard>

          <Section title={__("Display", "eventful")}>
            <Toggle id="evf-featured" checked={d.featured} onChange={(v) => setD({ featured: v })} label={__("Featured event", "eventful")} />
            <Toggle
              id="evf-sticky"
              checked={d.sticky}
              onChange={(v) => setD({ sticky: v })}
              label={__("Sticky in month view", "eventful")}
              help={__("Shown first on its day in the month view.", "eventful")}
            />
            <Toggle
              id="evf-hide"
              checked={d.hide_from_listings}
              onChange={(v) => setD({ hide_from_listings: v })}
              label={__("Hide from event lists", "eventful")}
              help={__("The event page stays reachable by its address.", "eventful")}
            />
          </Section>

          <Section title={__("Featured image", "eventful")}>
            {form.thumbnail_url ? (
              <div className="relative">
                <img src={form.thumbnail_url} alt="" className="h-auto w-full rounded-md border border-border object-cover" />
                <Button
                  type="button"
                  size="icon"
                  variant="outline"
                  className="absolute top-2 right-2 bg-background"
                  aria-label={__("Remove image", "eventful")}
                  onClick={() => set({ thumbnail_id: 0, thumbnail_url: "" })}
                >
                  <X />
                </Button>
              </div>
            ) : null}
            <Button
              type="button"
              variant="outline"
              onClick={async () => {
                const img = await pickImage(__("Featured image", "eventful"), __("Use this image", "eventful"));
                if (img) set({ thumbnail_id: img.id, thumbnail_url: img.url });
              }}
            >
              <ImagePlus /> {form.thumbnail_url ? __("Replace image", "eventful") : __("Choose image", "eventful")}
            </Button>
          </Section>

          {eventPanelsFor("side").map(({ id: pid, Component }) => (
            <Component key={pid} details={d} setD={setD} form={form} set={set} lookups={L} isNew={isNew} />
          ))}
        </div>
      </form>

      <LinkedDrawer
        kind={drawer ? drawer.kind : "venue"}
        target={drawer ? drawer.target : null}
        onClose={() => setDrawer(null)}
        onSaved={(r, isNew) => onLinkedSaved(drawer.kind, r, isNew)}
      />

      <ConfirmDialog
        open={trashOpen}
        onOpenChange={setTrashOpen}
        onConfirm={() => {
          setTrashOpen(false);
          trash();
        }}
        title={cal.trashOff ? __("Delete permanently?", "eventful") : __("Move this event to the trash?", "eventful")}
        confirmLabel={cal.trashOff ? __("Delete permanently", "eventful") : __("Move to Trash", "eventful")}
        description={
          cal.trashOff
            ? deleteEventsText(1, Boolean(d.recurrence_info?.in_series) && Number(d.recurrence_info.root) === Number(id))
            : __("It leaves the calendar. You can restore it from the trash.", "eventful")
        }
      />
    </Page>
  );
}
