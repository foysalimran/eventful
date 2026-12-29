import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import {
  ArrowDown,
  ArrowLeft,
  ArrowRight,
  ArrowUp,
  ArrowUpDown,
  CopyPlus,
  Download,
  Eye,
  LayoutTemplate,
  MoreHorizontal,
  Pencil,
  Plus,
  RotateCcw,
  Search,
  Trash2,
  Upload,
} from "lucide-react";

import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import ConfirmDialog from "@/components/ConfirmDialog";
import ImportExportModal from "@/components/ImportExportModal";
import { ShortcodeChip, StatusPill } from "@/components/RecordChips";
import { apiUrl } from "@/lib/api";
import { cn, safeJson } from "@/lib/utils";
import { layoutLabel } from "@/lib/layoutLabels";
import { useToast } from "@/hooks/use-toast";
import { __, _n, sprintf } from "@/lib/i18n";

const ep = window.eventfulAdmin || {};

/** The status tabs, in the order the list offers them. */
const STATUS_FILTERS = [
  { key: "all", label: __("All", "eventful") },
  { key: "publish", label: __("Published", "eventful") },
  { key: "draft", label: __("Draft", "eventful") },
  { key: "trash", label: __("Trash", "eventful") },
];

/** Skeleton rows, shaped like the table so the page keeps its size while loading. */
function ListSkeleton({ rows = 6 }) {
  return (
    <div className="divide-y">
      {Array.from({ length: rows }).map((_, i) => (
        <div key={i} className="flex items-center gap-4 px-5 py-4 border-border">
          <Skeleton className="size-4 shrink-0 rounded" />
          <div className="min-w-0 flex-1">
            <Skeleton className="h-4 w-48" />
          </div>
          <Skeleton className="h-8 w-36 shrink-0 rounded-md" />
          <Skeleton className="h-5 w-20 shrink-0 rounded-full" />
          <Skeleton className="h-4 w-24 shrink-0" />
          <Skeleton className="h-8 w-20 shrink-0 rounded-md" />
        </div>
      ))}
    </div>
  );
}

/** The sort direction glyph for one column. */
function SortIcon({ col, sortBy, sortOrder }) {
  if (sortBy !== col) return <ArrowUpDown className="size-3.5 opacity-40" />;
  return sortOrder === "asc" ? (
    <ArrowUp className="size-3.5" />
  ) : (
    <ArrowDown className="size-3.5" />
  );
}

/**
 * The per-row actions.
 *
 * Declared here rather than inside the list component on purpose: a component
 * defined during render is a new type on every render, which makes React throw
 * away the whole subtree and build it again — closing any open menu and
 * flashing the buttons on every keystroke, sort or filter.
 */
function RowActions({ item, isTrash, onDuplicate, onBulk, onDelete }) {
  return (
    <div className="flex items-center justify-end gap-2">
      {!isTrash && (
        <Button asChild size="icon" variant="outline" title={__("Edit", "eventful")}>
          <Link to={`/views/${item.id}`}>
            <Pencil />
          </Link>
        </Button>
      )}
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button size="icon" variant="outline" title={__("More", "eventful")}>
            <MoreHorizontal />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
          {isTrash ? (
            <>
              <DropdownMenuItem onClick={() => onBulk("restore", [item.id])}>
                <RotateCcw /> {__("Restore", "eventful")}
              </DropdownMenuItem>
              <DropdownMenuItem variant="destructive" onClick={() => onDelete(item)}>
                <Trash2 /> {__("Delete permanently", "eventful")}
              </DropdownMenuItem>
            </>
          ) : (
            <>
              <DropdownMenuItem asChild>
                <Link to={`/views/${item.id}`}>
                  <Pencil /> {__("Edit", "eventful")}
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem onClick={() => onDuplicate(item.id)}>
                <CopyPlus /> {__("Duplicate", "eventful")}
              </DropdownMenuItem>
              <DropdownMenuItem
                variant="destructive"
                onClick={() => (ep.trashOff ? onDelete(item) : onBulk("trash", [item.id]))}
              >
                <Trash2 /> {ep.trashOff ? __("Delete permanently", "eventful") : __("Move to Trash", "eventful")}
              </DropdownMenuItem>
            </>
          )}
        </DropdownMenuContent>
      </DropdownMenu>
    </div>
  );
}

/**
 * All Layouts — every saved Eventful layout, with search, status tabs, sorting,
 * bulk actions and the per-row actions.
 *
 * Structured after Domain For Sale Pro's Templates screen: one card holding the
 * toolbar and the table, because they are a single control surface, with the
 * paging furniture below it on the page rather than inside another panel.
 */
export default function ViewsList() {
  const { toast } = useToast();

  // "Add Dummy Layouts": the demo layouts bundled with the plugin, imported the
  // same way a user's own export is — so a new install has working examples to
  // open, preview and copy a shortcode from before building its own.
  const [dummyOpen, setDummyOpen] = useState(false);
  const [addingDummy, setAddingDummy] = useState(false);

  const addDummyLayouts = async () => {
    setDummyOpen(false);
    setAddingDummy(true);
    try {
      const res = await fetch(apiUrl(ep.restUrl, "/tools/import-sample"), {
        method: "POST",
        headers: { "X-WP-Nonce": ep.nonce },
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok) {
        throw new Error(data.message || __("The sample layouts could not be added.", "eventful"));
      }
      toast({
        title: data.message || __("Sample layouts added.", "eventful"),
        variant: data.failed ? "destructive" : undefined,
      });
      load();
    } catch (e) {
      toast({
        title: __("Could not add the sample layouts", "eventful"),
        description: e.message,
        variant: "destructive",
      });
    } finally {
      setAddingDummy(false);
    }
  };
  const [searchParams, setSearchParams] = useSearchParams();

  const status = searchParams.get("status") || "all";
  const page = Math.max(1, parseInt(searchParams.get("paged") || "1", 10) || 1);
  const sortBy = searchParams.get("orderby") || "date";
  const sortOrder = searchParams.get("order") || "desc";

  const [search, setSearch] = useState(searchParams.get("s") || "");
  const [perPage, setPerPage] = useState(10);
  const [data, setData] = useState(null);
  // A refetch, as opposed to the very first load. Only the first has nothing
  // to show and so earns the skeleton.
  const [refreshing, setRefreshing] = useState(true);
  const [selected, setSelected] = useState([]);
  const [busy, setBusy] = useState(false);
  const [confirm, setConfirm] = useState(null);
  const [bulkAction, setBulkAction] = useState("");
  // Which direction the import/export dialog is open for, or null when closed.
  const [ioAction, setIoAction] = useState(null);

  const headers = useMemo(
    () => ({ "X-WP-Nonce": ep.nonce, "Content-Type": "application/json" }),
    [],
  );

  // Identifies the most recent request; see load().
  const requestToken = useRef(0);

  // The skeleton is for the first paint only. Once there are rows, a refetch
  // keeps them.
  const loading = data === null;

  const load = useCallback(() => {
    // Each request claims a token. Only the newest one is allowed to write to
    // state, so a slow earlier response can never land on top of a newer one
    // and flick the list back to what it used to show.
    const token = ++requestToken.current;

    setRefreshing(true);

    const query = new URLSearchParams({
      page: String(page),
      per_page: String(perPage),
      status,
      orderby: sortBy,
      order: sortOrder,
    });
    if (search) query.set("search", search);

    // Built through apiUrl(): under the "Plain" permalink structure the REST
    // base already carries a query string, and a second "?" would fold these
    // parameters into the route name.
    return fetch(apiUrl(ep.restUrl, `/posts/layout?${query.toString()}`), {
      headers,
    })
      .then(safeJson)
      .catch(() => null)
      .then((d) => {
        if (token !== requestToken.current) return;
        setData(d || { items: [], total: 0, pages: 1, counts: {} });
        setSelected([]);
        setRefreshing(false);
      });
  }, [headers, page, perPage, search, sortBy, sortOrder, status]);

  useEffect(() => {
    load();
  }, [load]);

  /**
   * Update query parameters, resetting paging whenever a filter changes.
   *
   * A write that would not change the query string is skipped: React Router
   * treats every call as navigation, so writing the same value back pushes a
   * history entry and re-renders the screen for nothing.
   */
  const setParams = (next) => {
    const params = new URLSearchParams(searchParams);
    Object.entries(next).forEach(([k, v]) => {
      if (v) params.set(k, String(v));
      else params.delete(k);
    });
    if (!("paged" in next)) params.delete("paged");

    if (params.toString() === searchParams.toString()) return;
    setSearchParams(params);
  };

  // Debounced so typing does not fire a request per keystroke. The guard in
  // setParams() also makes the run on mount a no-op.
  useEffect(() => {
    const t = setTimeout(() => setParams({ s: search }), 350);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search]);

  const toggleSort = (col) => {
    if (sortBy === col) {
      setParams({ orderby: col, order: sortOrder === "asc" ? "desc" : "asc" });
    } else {
      setParams({ orderby: col, order: col === "title" ? "asc" : "desc" });
    }
  };

  /** Run a request against the list, then refresh it. */
  const request = async (path, { method = "POST", body } = {}) => {
    setBusy(true);
    try {
      const res = await fetch(apiUrl(ep.restUrl, path), {
        method,
        headers,
        body: body ? JSON.stringify(body) : undefined,
      });
      const json = await safeJson(res);
      if (!res.ok) throw new Error(json?.message || "");
      load();
      return json;
    } catch (e) {
      toast({
        title: __("Something went wrong", "eventful"),
        description: e.message || __("Please try again.", "eventful"),
        variant: "destructive",
      });
      return null;
    } finally {
      setBusy(false);
    }
  };

  const bulk = (action, ids) =>
    request("/posts/layout/bulk", { body: { action, ids } }).then((json) => {
      // Whatever just happened to these rows, they should not stay ticked:
      // they may not exist any more (deleted), may have left the tab being
      // looked at (trashed, or published out of the Draft filter), or may
      // simply be done — and a selection that survives invites the same
      // action a second time. Only the ids acted on are dropped, so a
      // single row's own menu leaves the rest of a selection alone.
      if (json) setSelected((prev) => prev.filter((id) => !ids.includes(id)));
      return json;
    });

  const duplicate = (id) =>
    request(`/posts/layout/${id}/duplicate`).then((json) => {
      if (json) toast({ title: __("Layout duplicated.", "eventful") });
    });

  const items = data?.items || [];
  const counts = data?.counts || {};
  const total = data?.total || 0;
  const pages = data?.pages || 1;
  const isTrash = status === "trash";

  /**
   * What can be done to a selection, which depends on where you are.
   *
   * Trash offers the two things a trashed layout can be: brought back, or
   * finished off. Everywhere else offers what a single row's own menu already
   * offers, applied to the selection instead.
   */
  const bulkOptions = isTrash
    ? [
        { value: "restore", label: __("Restore", "eventful") },
        { value: "delete", label: __("Delete Permanently", "eventful") },
      ]
    : [
        ...(ep.trashOff ? [] : [{ value: "trash", label: __("Move To Trash", "eventful") }]),
        { value: "delete", label: __("Delete Permanently", "eventful") },
        { value: "publish", label: __("Publish", "eventful") },
        { value: "draft", label: __("Draft", "eventful") },
        { value: "duplicate", label: __("Duplicate", "eventful") },
      ];

  /**
   * Run a bulk action and say what it did.
   *
   * Only the bar and its confirmation report a count; a single row's own menu
   * stays quiet, because the row changing in front of you is the feedback.
   */
  const runBulk = (action, ids) =>
    bulk(action, ids).then((json) => {
      if (!json) return;
      setBulkAction("");
      const done = json.affected ?? 0;
      toast({
        title: sprintf(
          _n("%d layout updated.", "%d layouts updated.", done, "eventful"),
          done,
        ),
      });
    });

  /** Run the chosen action, asking first for the one that cannot be undone. */
  const applyBulk = () => {
    if (!bulkAction || selected.length === 0) return;
    if (bulkAction === "delete") {
      setConfirm({ ids: selected });
      return;
    }
    runBulk(bulkAction, selected);
  };

  const allChecked = items.length > 0 && selected.length === items.length;
  const toggleAll = () =>
    setSelected(allChecked ? [] : items.map((i) => i.id));
  const toggleOne = (id) =>
    setSelected((prev) =>
      prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id],
    );

  const fromN = total === 0 ? 0 : (page - 1) * perPage + 1;
  const toN = (page - 1) * perPage + items.length;


  return (
    <div className="mx-auto w-full max-w-337.5 px-4 pt-4 pb-14 sm:px-6 sm:pt-6 min-[1920px]:max-w-[1680px]">
      {/* Page header */}
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h1 className="m-0 text-xl font-semibold text-foreground">
          {__("All Layouts", "eventful")}
        </h1>
        <div className="flex items-center gap-2">
          <Button
            variant="outline"
            onClick={() => setDummyOpen(true)}
            disabled={addingDummy}
          >
            <LayoutTemplate />{" "}
            {addingDummy
              ? __("Adding…", "eventful")
              : __("Add Dummy Layouts", "eventful")}
          </Button>
          <Button asChild>
            <Link to="/views/new">
              <Plus /> {__("Add Layout", "eventful")}
            </Link>
          </Button>
        </div>
      </div>

      {/* Toolbar, bulk actions and rows share one card: they are one control
          surface, and splitting them leaves a strip of page showing between the
          filters and the rows they filter. */}
      <Card className="gap-0 overflow-hidden rounded-lg p-0 shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-3">
          {/* Status tabs. There are only ever four, so they all show at once
              and the one in force is visible without opening anything. */}
          <div
            role="tablist"
            aria-label={__("Status", "eventful")}
            className="inline-flex items-center gap-1"
          >
            {STATUS_FILTERS.map((f) => {
              const active = status === f.key;
              return (
                <button
                  key={f.key}
                  type="button"
                  role="tab"
                  aria-selected={active}
                  onClick={() => setParams({ status: f.key })}
                  className={cn(
                    "inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-md px-3 text-sm font-medium transition",
                    active
                      ? "bg-muted text-foreground"
                      : "text-muted-foreground hover:bg-muted/60 hover:text-foreground",
                  )}
                >
                  {f.label}
                  <span className="text-xs text-muted-foreground">
                    ({counts[f.key] ?? 0})
                  </span>
                </button>
              );
            })}
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <div className="relative">
              <Search className="pointer-events-none absolute !left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
              <Input
                type="search"
                placeholder={__("Search layout by name", "eventful")}
                className="w-full appearance-none !pl-9 sm:w-64 [&::-webkit-search-cancel-button]:appearance-none"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>

            <Button
              size="icon-lg"
              variant="outline"
              title={__("Export layouts", "eventful")}
              onClick={() => setIoAction("export")}
            >
              <Upload />
            </Button>
            <Button
              size="icon-lg"
              variant="outline"
              title={__("Import layouts", "eventful")}
              onClick={() => setIoAction("import")}
            >
              <Download />
            </Button>
          </div>
        </div>

        {/* Bulk actions. The bar only appears once something is ticked, so
            the toolbar is not carrying a control that does nothing most of
            the time — it grows in rather than snapping, since it appears
            directly above the rows the reader is looking at. */}
        <div
          className={cn(
            "grid transition-[grid-template-rows,opacity] duration-200 ease-in-out",
            selected.length > 0
              ? "grid-rows-[1fr] opacity-100"
              : "grid-rows-[0fr] opacity-0",
          )}
        >
          <div className="overflow-hidden">
            <div className="flex flex-wrap items-center gap-3 border-b border-border bg-muted/30 px-4 py-2.5">
              <Select value={bulkAction} onValueChange={setBulkAction}>
                <SelectTrigger
                  className="w-48"
                  aria-label={__("Bulk actions", "eventful")}
                >
                  <SelectValue
                    placeholder={__("Bulk Actions", "eventful")}
                  />
                </SelectTrigger>
                <SelectContent>
                  {bulkOptions.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                      {option.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <Button
                variant="secondary"
                onClick={applyBulk}
                disabled={!bulkAction || busy}
              >
                {__("Apply", "eventful")}
              </Button>
              <span className="text-sm text-muted-foreground">
                {sprintf(
                  /* translators: %d: number of selected layouts. */
                  __("%d selected", "eventful"),
                  selected.length,
                )}
              </span>
            </div>
          </div>
        </div>

        {loading ? (
          <ListSkeleton />
        ) : items.length === 0 ? (
          <div className="flex flex-col items-center gap-3 px-4 py-16 text-center">
            <span className="flex size-11 items-center justify-center rounded-lg bg-accent text-primary">
              <LayoutTemplate className="size-5" />
            </span>
            <p className="m-0 text-sm font-medium text-foreground">
              {search
                ? __("No layouts match that search.", "eventful")
                : isTrash
                  ? __("The trash is empty.", "eventful")
                  : __("You have not created a layout yet.", "eventful")}
            </p>
            {!search && !isTrash && (
              <>
                <p className="m-0 max-w-sm text-sm text-muted-foreground">
                  {__(
                    "A layout decides how your events are shown. Create one, then paste its shortcode anywhere on your site.",
                    "eventful",
                  )}
                </p>
                <Button asChild variant="outline">
                  <Link to="/views/new">
                    <Plus /> {__("Create your first layout", "eventful")}
                  </Link>
                </Button>
              </>
            )}
          </div>
        ) : (
          <div
            className={cn(
              "overflow-x-auto transition-opacity duration-150",
              // Dimmed, not replaced: the rows keep their place and their size
              // so nothing jumps while the next page is fetched.
              refreshing && "pointer-events-none opacity-60",
            )}
            aria-busy={refreshing}
          >
            <table className="w-full min-w-245 table-fixed border-collapse text-sm">
              {/* Fixed widths on everything but the title, which absorbs the
                  slack so the table fills its container when there is room.
                  The floor above is what makes that safe: the fixed columns
                  come to 800px, so under a container that narrow the title had
                  nothing left to absorb and collapsed to zero width — its
                  header sat on top of "Shortcode" and every layout name
                  disappeared. Below the floor the wrapper's overflow-x-auto
                  scrolls instead, which keeps every column at its intended
                  size. */}
              <colgroup>
                <col className="w-12" />
                <col />
                <col className="w-56" />
                <col className="w-36" />
                <col className="w-28" />
                <col className="w-36" />
                <col className="w-32" />
              </colgroup>
              <thead>
                <tr className="border-b bg-muted/40 text-muted-foreground border-border">
                  <th className="px-5 py-3.5 text-left font-medium">
                    <input
                      type="checkbox"
                      className="size-4 align-middle accent-[var(--primary)]"
                      checked={allChecked}
                      onChange={toggleAll}
                      aria-label={__("Select all layouts", "eventful")}
                    />
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">
                    <button
                      type="button"
                      onClick={() => toggleSort("title")}
                      className="inline-flex cursor-pointer items-center gap-1 transition-colors hover:text-foreground"
                    >
                      {__("Title", "eventful")}
                      <SortIcon col="title" sortBy={sortBy} sortOrder={sortOrder} />
                    </button>
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">
                    {__("Shortcode", "eventful")}
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">
                    {__("Layout", "eventful")}
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">
                    {__("Status", "eventful")}
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">
                    <button
                      type="button"
                      onClick={() => toggleSort("date")}
                      className="inline-flex cursor-pointer items-center gap-1 transition-colors hover:text-foreground"
                    >
                      {__("Date", "eventful")}
                      <SortIcon col="date" sortBy={sortBy} sortOrder={sortOrder} />
                    </button>
                  </th>
                  <th className="px-5 py-3.5 text-right font-medium">
                    {__("Action", "eventful")}
                  </th>
                </tr>
              </thead>
              <tbody>
                {items.map((item) => {
                  const label = layoutLabel(item.preset, item.style);
                  return (
                    <tr
                      key={item.id}
                      className="group border-b transition-colors last:border-0 hover:bg-muted/30 border-border"
                    >
                      <td className="px-5 py-4 align-middle">
                        <input
                          type="checkbox"
                          className="size-4 align-middle accent-[var(--primary)]"
                          checked={selected.includes(item.id)}
                          onChange={() => toggleOne(item.id)}
                          aria-label={item.title}
                        />
                      </td>
                      <td className="px-5 py-4 align-middle">
                        <div className="flex min-w-0 items-center gap-1.5 font-medium text-foreground">
                          <span className="truncate">
                            {isTrash ? (
                              item.title || __("(no title)", "eventful")
                            ) : (
                              <Link
                                to={`/views/${item.id}`}
                                className="text-foreground no-underline hover:underline"
                              >
                                {item.title || __("(no title)", "eventful")}
                              </Link>
                            )}
                          </span>
                          {/* Seeing what a layout looks like was only reachable
                              by opening it and pressing Preview. Beside the name
                              it is one click from the layout it belongs to, and
                              it stays hidden until the row is hovered so the
                              column still reads as a list of names.
                              `focus-visible` keeps it reachable from the
                              keyboard, where there is no hover to trigger it. */}
                          {item.preview_url && (
                            <a
                              href={item.preview_url}
                              target="_blank"
                              rel="noreferrer"
                              title={__("Preview", "eventful")}
                              aria-label={sprintf(
                                /* translators: %s: the layout's title. */
                                __("Preview %s", "eventful"),
                                item.title || __("(no title)", "eventful"),
                              )}
                              className="shrink-0 text-muted-foreground opacity-0 no-underline transition-[opacity,color] hover:text-primary focus-visible:opacity-100 group-hover:opacity-100"
                            >
                              <Eye className="size-3.5" />
                            </a>
                          )}
                        </div>
                      </td>
                      <td className="px-5 py-4 align-middle">
                        <ShortcodeChip code={item.shortcode} toast={toast} />
                      </td>
                      <td className="px-5 py-4 align-middle">
                        <span className="text-xs text-muted-foreground">
                          {label || __("Not set", "eventful")}
                        </span>
                      </td>
                      <td className="px-5 py-4 align-middle">
                        <StatusPill status={item.status} />
                      </td>
                      <td className="px-5 py-4 align-middle text-xs text-muted-foreground">
                        {item.date
                          ? new Date(item.date).toLocaleDateString(undefined, {
                              year: "numeric",
                              month: "short",
                              day: "numeric",
                            })
                          : "—"}
                      </td>
                      <td className="px-5 py-4 align-middle">
                        <RowActions
                          item={item}
                          isTrash={isTrash}
                          onDuplicate={duplicate}
                          onBulk={bulk}
                          onDelete={(row) => setConfirm({ ids: [row.id] })}
                        />
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      {/* Paging furniture — deliberately unstyled: it sits below the table as
          page furniture, not as another panel. */}
      {!loading && items.length > 0 && (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
          <div className="flex items-center gap-2">
            <span>{__("Rows per page:", "eventful")}</span>
            <Select
              value={String(perPage)}
              onValueChange={(v) => {
                setPerPage(Number(v));
                setParams({ paged: "" });
              }}
            >
              {/* An explicit background: this sits on the page, not on a card,
                  so a transparent control reads grey beside the white ones. */}
              <SelectTrigger
                className="min-w-37.5 bg-background"
                aria-label={__("Layouts per page", "eventful")}
              >
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {[10, 20, 50, 100].map((n) => (
                  <SelectItem key={n} value={String(n)}>
                    {n}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          <div className="flex items-center gap-3">
            <span>
              {sprintf(
                /* translators: 1: first row shown, 2: last row shown, 3: total rows. */
                __("%1$s-%2$s of %3$s", "eventful"),
                fromN,
                toN,
                total,
              )}
            </span>
            <Button
              variant="outline"
              disabled={page <= 1}
              onClick={() => setParams({ paged: String(page - 1) })}
            >
              <ArrowLeft /> {__("Previous", "eventful")}
            </Button>
            <span className="flex size-9 items-center justify-center rounded-lg bg-primary/10 font-medium text-primary">
              {page}
            </span>
            <Button
              variant="outline"
              disabled={page >= pages}
              onClick={() => setParams({ paged: String(page + 1) })}
            >
              {__("Next", "eventful")} <ArrowRight />
            </Button>
          </div>
        </div>
      )}

      <ImportExportModal
        open={Boolean(ioAction)}
        onOpenChange={(o) => !o && setIoAction(null)}
        action={ioAction || "export"}
        // An import adds rows behind the dialog, so the list re-reads itself
        // rather than leaving the reader to wonder whether anything landed.
        onImported={load}
      />

      <ConfirmDialog
        open={dummyOpen}
        onOpenChange={setDummyOpen}
        onConfirm={addDummyLayouts}
        destructive={false}
        title={__("Add dummy layouts?", "eventful")}
        confirmLabel={__("Add Dummy Layouts", "eventful")}
        description={__(
          "This adds a set of ready-made example layouts, published and ready to preview. Your existing layouts are not changed, and the examples can be deleted like any other layout.",
          "eventful",
        )}
      />

      <ConfirmDialog
        open={Boolean(confirm)}
        onOpenChange={(open) => !open && setConfirm(null)}
        onConfirm={() => {
          runBulk("delete", confirm.ids);
          setConfirm(null);
        }}
        title={__("Delete permanently?", "eventful")}
        confirmLabel={__("Delete permanently", "eventful")}
        description={sprintf(
          /* translators: %d: number of layouts being deleted. */
          __(
            "This will permanently delete %d layout(s). Any page still using their shortcodes will stop showing events. This cannot be undone.",
            "eventful",
          ),
          confirm?.ids?.length ?? 0,
        )}
      />
    </div>
  );
}
