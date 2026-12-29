/**
 * Events: every Eventful event, with upcoming / past / all, status tabs,
 * filters (category, venue, organizer, featured), search, paging, bulk
 * actions and per-row actions (edit, edit description, view, duplicate,
 * trash / restore / delete).
 */
import { useMemo, useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import {
  CalendarDays,
  CopyPlus,
  Eye,
  FileText,
  MoreHorizontal,
  Pencil,
  Plus,
  RotateCcw,
  Star,
  Trash2,
} from "lucide-react";

import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import ConfirmDialog from "@/components/ConfirmDialog";
import { StatusPill } from "@/components/RecordChips";
import { useToast } from "@/hooks/use-toast";
import { cn } from "@/lib/utils";
import { __, _n, sprintf } from "@/lib/i18n";

import { api, cal, deleteEventsText, qs, useLoad, useLookups } from "./lib";
import { eventsListActions } from "./extensions";
import { Empty, ListSkeleton, NativeSelect, Page, PageHeader, Pager, SearchBox, Tabs, useDebounced } from "./parts";

const PER_PAGE = 20;

/** Badges for an event row. */
function Badges({ item }) {
  const out = [];
  if (item.featured) out.push(["featured", __("Featured", "eventful"), "bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300"]);
  if (item.event_status === "canceled") out.push(["canceled", __("Canceled", "eventful"), "bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-400"]);
  if (item.event_status === "postponed") out.push(["postponed", __("Postponed", "eventful"), "bg-orange-100 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300"]);
  if (item.event_status === "moved-online") out.push(["moved-online", __("Moved online", "eventful"), "bg-sky-100 text-sky-800 dark:bg-sky-500/15 dark:text-sky-300"]);
  if (item.hidden) out.push(["hidden", __("Hidden from lists", "eventful"), "bg-muted text-muted-foreground"]);
  if (item.sticky) out.push(["sticky", __("Sticky", "eventful"), "bg-blue-100 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300"]);
  // Badges added on the server (Eventful Pro: "Recurring").
  (item.badges || []).forEach(([k, label]) => out.push([k, label, "bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300"]));
  return out.map(([k, label, cls]) => (
    <span key={k} className={cn("inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium", cls)}>
      {label}
    </span>
  ));
}

export default function EventsList() {
  const { toast } = useToast();
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const get = (k, d = "") => params.get(k) || d;
  const status = get("status", "all");
  const when = get("when", "upcoming");
  const page = Math.max(1, parseInt(get("paged", "1"), 10) || 1);
  const [search, setSearch] = useState(get("s"));
  const s = useDebounced(search);
  const [selected, setSelected] = useState([]);
  const [confirm, setConfirm] = useState(null);
  const [busy, setBusy] = useState(false);
  const lookups = useLookups();

  const set = (next) => {
    const p = new URLSearchParams(params);
    Object.entries(next).forEach(([k, v]) => (v ? p.set(k, String(v)) : p.delete(k)));
    if (!("paged" in next)) p.delete("paged");
    if (p.toString() !== params.toString()) setParams(p);
  };

  const filters = {
    status,
    when: status === "trash" ? "" : when === "all" ? "" : when,
    category: get("category"),
    venue: get("venue"),
    organizer: get("organizer"),
    featured: get("featured"),
    search: s,
    page,
    per_page: PER_PAGE,
  };
  const key = JSON.stringify(filters);
  const list = useLoad(() => api(`/admin/events${qs(filters)}`), [key]);
  const items = list.data?.items || [];
  const isTrash = status === "trash";

  const run = async (fn, done) => {
    setBusy(true);
    try {
      const r = await fn();
      if (done) done(r);
      setSelected([]);
      list.reload();
    } catch (e) {
      toast({ title: __("Something went wrong", "eventful"), description: e.message, variant: "destructive" });
    } finally {
      setBusy(false);
    }
  };
  const bulk = (action, ids, quiet) =>
    run(
      () => api("/admin/events/bulk", { method: "POST", body: { action, ids } }),
      (r) =>
        !quiet &&
        toast({
          title: sprintf(_n("%d event updated.", "%d events updated.", r.affected, "eventful"), r.affected),
        }),
    );
  const duplicate = (id) =>
    run(
      () => api(`/admin/events/${id}/duplicate`, { method: "POST" }),
      (r) => {
        toast({ title: __("Event duplicated as a draft.", "eventful") });
        navigate(`/events/${r.id}`);
      },
    );

  const venues = lookups.data?.venues || [];
  const organizers = lookups.data?.organizers || [];
  const categories = lookups.data?.categories || [];
  const allChecked = items.length > 0 && selected.length === items.length;

  const statusTabs = [
    { key: "all", label: __("All", "eventful") },
    { key: "publish", label: __("Published", "eventful") },
    { key: "draft", label: __("Drafts", "eventful") },
    { key: "pending", label: __("Pending", "eventful") },
    { key: "private", label: __("Private", "eventful") },
    { key: "trash", label: __("Trash", "eventful") },
  ].filter((t) => ["all", "publish", "trash"].includes(t.key) || (list.data?.counts?.[t.key] ?? 0) > 0 || status === t.key);

  const whenTabs = [
    { key: "upcoming", label: __("Upcoming", "eventful") },
    { key: "past", label: __("Past", "eventful") },
    { key: "all", label: __("All dates", "eventful") },
  ];

  const bulkOptions = useMemo(
    () =>
      isTrash
        ? [
            ["restore", __("Restore", "eventful")],
            ["delete", __("Delete permanently", "eventful")],
          ]
        : [
            cal.trashOff ? ["delete", __("Delete permanently", "eventful")] : ["trash", __("Move to Trash", "eventful")],
            ["publish", __("Publish", "eventful")],
            ["draft", __("Set to draft", "eventful")],
          ],
    [isTrash],
  );
  const [bulkAction, setBulkAction] = useState("");

  return (
    <Page>
      <PageHeader title={__("Events", "eventful")}>
        {cal.calendarUrl && (
          <Button asChild variant="outline">
            <a href={cal.calendarUrl} target="_blank" rel="noreferrer">
              <Eye /> {__("View calendar", "eventful")}
            </a>
          </Button>
        )}
        {eventsListActions().map(({ id: aid, Component }) => (
          <Component key={aid} />
        ))}
        <Button asChild>
          <Link to="/events/new">
            <Plus /> {__("Add Event", "eventful")}
          </Link>
        </Button>
      </PageHeader>
      {cal.tecLeftover && (
        <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-muted/40 px-4 py-3 text-sm">
          <span>{__("The Events Calendar left events in your database. Copy them into Eventful to manage and show them here.", "eventful")}</span>
          <Button asChild size="sm" variant="outline">
            <Link to="/calendar-mode">{__("Copy them into Eventful", "eventful")}</Link>
          </Button>
        </div>
      )}

      <Card className="gap-0 overflow-hidden rounded-lg p-0 shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-3">
          <Tabs
            label={__("Status", "eventful")}
            tabs={statusTabs}
            value={status}
            counts={list.data?.counts || {}}
            onChange={(v) => set({ status: v === "all" ? "" : v })}
          />
          <SearchBox
            value={search}
            onChange={(v) => {
              setSearch(v);
              set({ s: v });
            }}
            placeholder={__("Search events", "eventful")}
          />
        </div>

        {!isTrash && (
          <div className="flex flex-wrap items-center gap-2 border-b border-border px-4 py-3">
            <Tabs label={__("Dates", "eventful")} tabs={whenTabs} value={when} onChange={(v) => set({ when: v === "upcoming" ? "" : v })} />
            <span className="mx-1 hidden h-5 w-px bg-border sm:inline-block" />
            <NativeSelect
              aria-label={__("Category", "eventful")}
              className="w-auto min-w-40"
              value={get("category")}
              onChange={(v) => set({ category: v })}
            >
              <option value="">{__("All categories", "eventful")}</option>
              {categories.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.parent ? "— " : ""}
                  {c.name}
                </option>
              ))}
            </NativeSelect>
            <NativeSelect aria-label={__("Venue", "eventful")} className="w-auto min-w-40" value={get("venue")} onChange={(v) => set({ venue: v })}>
              <option value="">{__("All venues", "eventful")}</option>
              {venues.map((v) => (
                <option key={v.id} value={v.id}>
                  {v.title}
                </option>
              ))}
            </NativeSelect>
            <NativeSelect
              aria-label={__("Organizer", "eventful")}
              className="w-auto min-w-40"
              value={get("organizer")}
              onChange={(v) => set({ organizer: v })}
            >
              <option value="">{__("All organizers", "eventful")}</option>
              {organizers.map((o) => (
                <option key={o.id} value={o.id}>
                  {o.title}
                </option>
              ))}
            </NativeSelect>
            <Button
              variant={get("featured") ? "secondary" : "outline"}
              aria-pressed={Boolean(get("featured"))}
              onClick={() => set({ featured: get("featured") ? "" : "1" })}
            >
              <Star /> {__("Featured", "eventful")}
            </Button>
          </div>
        )}

        {selected.length > 0 && (
          <div className="flex flex-wrap items-center gap-3 border-b border-border bg-muted/30 px-4 py-2.5">
            <NativeSelect aria-label={__("Bulk actions", "eventful")} className="w-48" value={bulkAction} onChange={setBulkAction}>
              <option value="">{__("Bulk actions", "eventful")}</option>
              {bulkOptions.map(([v, l]) => (
                <option key={v} value={v}>
                  {l}
                </option>
              ))}
            </NativeSelect>
            <Button
              variant="secondary"
              disabled={!bulkAction || busy}
              onClick={() => (bulkAction === "delete" ? setConfirm({ ids: selected }) : bulk(bulkAction, selected))}
            >
              {__("Apply", "eventful")}
            </Button>
            <span className="text-sm text-muted-foreground">
              {sprintf(/* translators: %d: number selected. */ __("%d selected", "eventful"), selected.length)}
            </span>
          </div>
        )}

        {list.data === null ? (
          <ListSkeleton />
        ) : list.error ? (
          <Empty icon={CalendarDays} title={__("The events could not be loaded.", "eventful")} text={list.error.message} />
        ) : items.length === 0 ? (
          <Empty
            icon={CalendarDays}
            title={
              s
                ? __("No events match that search.", "eventful")
                : isTrash
                  ? __("The trash is empty.", "eventful")
                  : when === "upcoming"
                    ? __("No upcoming events.", "eventful")
                    : __("No events found.", "eventful")
            }
            action={
              !isTrash && (
                <Button asChild variant="outline">
                  <Link to="/events/new">
                    <Plus /> {__("Add Event", "eventful")}
                  </Link>
                </Button>
              )
            }
          />
        ) : (
          <div className={cn("overflow-x-auto transition-opacity", list.loading && "pointer-events-none opacity-60")} aria-busy={list.loading}>
            <table className="w-full min-w-245 table-fixed border-collapse text-sm">
              <colgroup>
                <col className="w-12" />
                <col />
                <col className="w-64" />
                <col className="w-48" />
                <col className="w-28" />
                <col className="w-32" />
              </colgroup>
              <thead>
                <tr className="border-b border-border bg-muted/40 text-muted-foreground">
                  <th className="px-5 py-3.5 text-left font-medium">
                    <input
                      type="checkbox"
                      className="size-4 align-middle accent-[var(--primary)]"
                      checked={allChecked}
                      onChange={() => setSelected(allChecked ? [] : items.map((i) => i.id))}
                      aria-label={__("Select all events", "eventful")}
                    />
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">{__("Event", "eventful")}</th>
                  <th className="px-5 py-3.5 text-left font-medium">{__("Date", "eventful")}</th>
                  <th className="px-5 py-3.5 text-left font-medium">{__("Venue", "eventful")}</th>
                  <th className="px-5 py-3.5 text-left font-medium">{__("Status", "eventful")}</th>
                  <th className="px-5 py-3.5 text-right font-medium">{__("Action", "eventful")}</th>
                </tr>
              </thead>
              <tbody>
                {items.map((item) => (
                  <tr key={item.id} className="border-b border-border transition-colors last:border-0 hover:bg-muted/30">
                    <td className="px-5 py-4 align-middle">
                      <input
                        type="checkbox"
                        className="size-4 align-middle accent-[var(--primary)]"
                        checked={selected.includes(item.id)}
                        onChange={() =>
                          setSelected((p) => (p.includes(item.id) ? p.filter((x) => x !== item.id) : [...p, item.id]))
                        }
                        aria-label={item.title}
                      />
                    </td>
                    <td className="px-5 py-4 align-middle">
                      <div className="flex min-w-0 items-center gap-3">
                        {item.thumbnail ? (
                          <img src={item.thumbnail} alt="" width="40" height="40" loading="lazy" className="size-10 shrink-0 rounded object-cover" />
                        ) : (
                          <span className="flex size-10 shrink-0 items-center justify-center rounded bg-muted text-muted-foreground">
                            <CalendarDays className="size-4" />
                          </span>
                        )}
                        <div className="min-w-0">
                          <div className="truncate font-medium text-foreground">
                            {isTrash ? (
                              item.title || __("(no title)", "eventful")
                            ) : (
                              <Link to={`/events/${item.id}`} className="text-foreground no-underline hover:underline">
                                {item.title || __("(no title)", "eventful")}
                              </Link>
                            )}
                          </div>
                          <div className="mt-1 flex flex-wrap gap-1">
                            <Badges item={item} />
                            {item.categories.length > 0 && (
                              <span className="truncate text-xs text-muted-foreground">{item.categories.join(", ")}</span>
                            )}
                          </div>
                        </div>
                      </div>
                    </td>
                    <td className="px-5 py-4 align-middle text-xs text-muted-foreground">
                      {item.when || "—"}
                    </td>
                    <td className="truncate px-5 py-4 align-middle text-xs text-muted-foreground">{item.venue ? item.venue.title : "—"}</td>
                    <td className="px-5 py-4 align-middle">
                      <StatusPill status={item.status} />
                    </td>
                    <td className="px-5 py-4 align-middle">
                      <div className="flex items-center justify-end gap-2">
                        {!isTrash && (
                          <Button asChild size="icon" variant="outline" title={__("Edit", "eventful")}>
                            <Link to={`/events/${item.id}`} aria-label={sprintf(/* translators: %s: event title. */ __("Edit %s", "eventful"), item.title)}>
                              <Pencil />
                            </Link>
                          </Button>
                        )}
                        <DropdownMenu>
                          <DropdownMenuTrigger asChild>
                            <Button size="icon" variant="outline" title={__("More", "eventful")} aria-label={__("More actions", "eventful")}>
                              <MoreHorizontal />
                            </Button>
                          </DropdownMenuTrigger>
                          <DropdownMenuContent align="end">
                            {isTrash ? (
                              <>
                                <DropdownMenuItem onClick={() => bulk("restore", [item.id], true)}>
                                  <RotateCcw /> {__("Restore", "eventful")}
                                </DropdownMenuItem>
                                <DropdownMenuItem variant="destructive" onClick={() => setConfirm({ ids: [item.id] })}>
                                  <Trash2 /> {__("Delete permanently", "eventful")}
                                </DropdownMenuItem>
                              </>
                            ) : (
                              <>
                                <DropdownMenuItem asChild>
                                  <Link to={`/events/${item.id}`}>
                                    <Pencil /> {__("Edit details", "eventful")}
                                  </Link>
                                </DropdownMenuItem>
                                {item.content_url && (
                                  <DropdownMenuItem asChild>
                                    <a href={item.content_url}>
                                      <FileText /> {__("Edit description", "eventful")}
                                    </a>
                                  </DropdownMenuItem>
                                )}
                                {item.view_url && (
                                  <DropdownMenuItem asChild>
                                    <a href={item.view_url} target="_blank" rel="noreferrer">
                                      <Eye /> {item.status === "publish" ? __("View", "eventful") : __("Preview", "eventful")}
                                    </a>
                                  </DropdownMenuItem>
                                )}
                                <DropdownMenuItem onClick={() => duplicate(item.id)}>
                                  <CopyPlus /> {__("Duplicate", "eventful")}
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                  variant="destructive"
                                  onClick={() => (cal.trashOff ? setConfirm({ ids: [item.id] }) : bulk("trash", [item.id], true))}
                                >
                                  <Trash2 /> {cal.trashOff ? __("Delete permanently", "eventful") : __("Move to Trash", "eventful")}
                                </DropdownMenuItem>
                              </>
                            )}
                          </DropdownMenuContent>
                        </DropdownMenu>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      <Pager
        page={page}
        pages={list.data?.pages || 1}
        total={list.data?.total || 0}
        perPage={PER_PAGE}
        count={items.length}
        onPage={(p) => set({ paged: String(p) })}
      />

      <ConfirmDialog
        open={Boolean(confirm)}
        onOpenChange={(o) => !o && setConfirm(null)}
        onConfirm={() => {
          bulk("delete", confirm.ids);
          setConfirm(null);
        }}
        title={__("Delete permanently?", "eventful")}
        confirmLabel={__("Delete permanently", "eventful")}
        description={deleteEventsText(
          confirm?.ids?.length ?? 0,
          items.some((i) => i.first_date && confirm?.ids?.includes(i.id)),
        )}
      />
    </Page>
  );
}
