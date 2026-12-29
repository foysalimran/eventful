/**
 * Venues and organizers: list (with the number of events using each) and the
 * add / edit form. One component pair for both, set by `kind`.
 */
import { useEffect, useState } from "react";
import { Link, useNavigate, useParams, useSearchParams } from "react-router-dom";
import { Building2, Eye, MoreHorizontal, Pencil, Plus, RotateCcw, Save, Trash2, Users } from "lucide-react";

import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { Skeleton } from "@/components/ui/skeleton";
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

import { api, cal, linkedDefaults, qs, useLoad } from "./lib";
import { linkedPanelsFor } from "./extensions";
import { Empty, Field, ListSkeleton, Page, PageHeader, Pager, SearchBox, Section, Tabs, Toggle, useDebounced } from "./parts";

const PER_PAGE = 20;

/** Words and fields per kind. */
export const KINDS = {
  venue: {
    path: "venues",
    icon: Building2,
    plural: () => __("Venues", "eventful"),
    add: () => __("Add Venue", "eventful"),
    none: () => __("No venues yet.", "eventful"),
    noneText: () => __("Venues are the places your events happen. Add one here or while editing an event.", "eventful"),
    fields: () => [
      ["address", __("Address", "eventful"), "text", "sm:col-span-2"],
      ["city", __("City", "eventful"), "text"],
      ["state_province", __("State or province", "eventful"), "text"],
      ["zip", __("Postal code", "eventful"), "text"],
      ["country", __("Country", "eventful"), "text"],
      ["phone", __("Phone", "eventful"), "tel"],
      ["url", __("Website", "eventful"), "url"],
    ],
  },
  organizer: {
    path: "organizers",
    icon: Users,
    plural: () => __("Organizers", "eventful"),
    add: () => __("Add Organizer", "eventful"),
    none: () => __("No organizers yet.", "eventful"),
    noneText: () => __("Organizers are the people or groups behind your events. Add one here or while editing an event.", "eventful"),
    fields: () => [
      ["email", __("Email", "eventful"), "email"],
      ["phone", __("Phone", "eventful"), "tel"],
      ["website", __("Website", "eventful"), "url", "sm:col-span-2"],
    ],
  },
};

export function LinkedList({ kind }) {
  const K = KINDS[kind];
  const { toast } = useToast();
  const [params, setParams] = useSearchParams();
  const status = params.get("status") || "all";
  const page = Math.max(1, parseInt(params.get("paged") || "1", 10) || 1);
  const [search, setSearch] = useState(params.get("s") || "");
  const s = useDebounced(search);
  const [confirm, setConfirm] = useState(null);
  const set = (next) => {
    const p = new URLSearchParams(params);
    Object.entries(next).forEach(([k, v]) => (v ? p.set(k, String(v)) : p.delete(k)));
    if (!("paged" in next)) p.delete("paged");
    if (p.toString() !== params.toString()) setParams(p);
  };
  const filters = { status, search: s, page, per_page: PER_PAGE, orderby: "title", order: "asc" };
  const list = useLoad(() => api(`/admin/${K.path}${qs(filters)}`), [kind, JSON.stringify(filters)]);
  const items = list.data?.items || [];
  const isTrash = status === "trash";

  const bulk = async (action, ids) => {
    try {
      await api(`/admin/${K.path}/bulk`, { method: "POST", body: { action, ids } });
      list.reload();
    } catch (e) {
      toast({ title: __("Something went wrong", "eventful"), description: e.message, variant: "destructive" });
    }
  };

  return (
    <Page>
      <PageHeader title={K.plural()}>
        <Button asChild>
          <Link to={`/${K.path}/new`}>
            <Plus /> {K.add()}
          </Link>
        </Button>
      </PageHeader>
      <Card className="gap-0 overflow-hidden rounded-lg p-0 shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-3">
          <Tabs
            label={__("Status", "eventful")}
            tabs={[
              { key: "all", label: __("All", "eventful") },
              { key: "trash", label: __("Trash", "eventful") },
            ]}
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
            placeholder={sprintf(/* translators: %s: "Venues" or "Organizers". */ __("Search %s", "eventful"), K.plural().toLowerCase())}
          />
        </div>
        {list.data === null ? (
          <ListSkeleton />
        ) : items.length === 0 ? (
          <Empty
            icon={K.icon}
            title={s ? __("Nothing matches that search.", "eventful") : isTrash ? __("The trash is empty.", "eventful") : K.none()}
            text={!s && !isTrash ? K.noneText() : ""}
          />
        ) : (
          <div className={cn("overflow-x-auto", list.loading && "pointer-events-none opacity-60")} aria-busy={list.loading}>
            <table className="w-full min-w-180 table-fixed border-collapse text-sm">
              <colgroup>
                <col />
                <col className="w-72" />
                <col className="w-24" />
                <col className="w-28" />
                <col className="w-32" />
              </colgroup>
              <thead>
                <tr className="border-b border-border bg-muted/40 text-muted-foreground">
                  <th className="px-5 py-3.5 text-left font-medium">{__("Name", "eventful")}</th>
                  <th className="px-5 py-3.5 text-left font-medium">{kind === "venue" ? __("Address", "eventful") : __("Contact", "eventful")}</th>
                  <th className="px-5 py-3.5 text-left font-medium">{__("Events", "eventful")}</th>
                  <th className="px-5 py-3.5 text-left font-medium">{__("Status", "eventful")}</th>
                  <th className="px-5 py-3.5 text-right font-medium">{__("Action", "eventful")}</th>
                </tr>
              </thead>
              <tbody>
                {items.map((it) => (
                  <tr key={it.id} className="border-b border-border last:border-0 hover:bg-muted/30">
                    <td className="truncate px-5 py-4 font-medium">
                      {isTrash ? (
                        it.title
                      ) : (
                        <Link to={`/${K.path}/${it.id}`} className="text-foreground no-underline hover:underline">
                          {it.title || __("(no title)", "eventful")}
                        </Link>
                      )}
                    </td>
                    <td className="truncate px-5 py-4 text-xs text-muted-foreground">{it.subtitle || "—"}</td>
                    <td className="px-5 py-4 text-xs">
                      {it.events > 0 ? (
                        <Link to={`/events?${kind}=${it.id}&when=all`} className="text-primary">
                          {it.events}
                        </Link>
                      ) : (
                        <span className="text-muted-foreground">0</span>
                      )}
                    </td>
                    <td className="px-5 py-4">
                      <StatusPill status={it.status} />
                    </td>
                    <td className="px-5 py-4">
                      <div className="flex justify-end gap-2">
                        {!isTrash && (
                          <Button asChild size="icon" variant="outline" title={__("Edit", "eventful")}>
                            <Link to={`/${K.path}/${it.id}`} aria-label={sprintf(/* translators: %s: name. */ __("Edit %s", "eventful"), it.title)}>
                              <Pencil />
                            </Link>
                          </Button>
                        )}
                        <DropdownMenu>
                          <DropdownMenuTrigger asChild>
                            <Button size="icon" variant="outline" aria-label={__("More actions", "eventful")}>
                              <MoreHorizontal />
                            </Button>
                          </DropdownMenuTrigger>
                          <DropdownMenuContent align="end">
                            {isTrash ? (
                              <>
                                <DropdownMenuItem onClick={() => bulk("restore", [it.id])}>
                                  <RotateCcw /> {__("Restore", "eventful")}
                                </DropdownMenuItem>
                                <DropdownMenuItem variant="destructive" onClick={() => setConfirm(it)}>
                                  <Trash2 /> {__("Delete permanently", "eventful")}
                                </DropdownMenuItem>
                              </>
                            ) : (
                              <DropdownMenuItem
                                variant="destructive"
                                onClick={() => (cal.trashOff ? setConfirm(it) : bulk("trash", [it.id]))}
                              >
                                <Trash2 /> {cal.trashOff ? __("Delete permanently", "eventful") : __("Move to Trash", "eventful")}
                              </DropdownMenuItem>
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
      <Pager page={page} pages={list.data?.pages || 1} total={list.data?.total || 0} perPage={PER_PAGE} count={items.length} onPage={(p) => set({ paged: String(p) })} />
      <ConfirmDialog
        open={Boolean(confirm)}
        onOpenChange={(o) => !o && setConfirm(null)}
        onConfirm={() => {
          bulk("delete", [confirm.id]);
          setConfirm(null);
        }}
        title={__("Delete permanently?", "eventful")}
        confirmLabel={__("Delete permanently", "eventful")}
        description={
          confirm && confirm.events > 0
            ? sprintf(
                /* translators: %d: number of events. */
                _n(
                  "%d event uses it and will show no venue or organizer for it. This cannot be undone.",
                  "%d events use it and will show no venue or organizer for it. This cannot be undone.",
                  confirm.events,
                  "eventful",
                ),
                confirm.events,
              )
            : __("This cannot be undone.", "eventful")
        }
      />
    </Page>
  );
}

/**
 * One venue's or organizer's fields: name, the kind's own fields, the map
 * switches (venue) and the description. Shared by the full-page form and the
 * drawer the event form opens (LinkedDrawer), so the two cannot drift.
 *
 * @param {object}   props
 * @param {string}   props.kind     venue|organizer.
 * @param {object}   props.form     { title, content, fields }.
 * @param {Function} props.setForm  Setter for `form`.
 * @param {boolean}  [props.compact] One column (the drawer).
 * @param {string}   [props.idPrefix] Prefix for the inputs' ids.
 * @param {boolean}  [props.autoFocus] Focus the name field.
 */
export function LinkedFields({ kind, form, setForm, compact = false, idPrefix = "evf-linked", autoFocus = false }) {
  const K = KINDS[kind];
  const idp = idPrefix;
  const setF = (patch) => setForm((f) => ({ ...f, fields: { ...f.fields, ...patch } }));
  return (
    <>
      <Field label={__("Name", "eventful")} htmlFor={`${idp}-title`}>
        <Input id={`${idp}-title`} value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} required autoFocus={autoFocus} />
      </Field>
      <div className={cn("grid gap-4", compact ? "grid-cols-1" : "sm:grid-cols-2")}>
        {K.fields().map(([key, label, type, cls]) => (
          <Field key={key} label={label} htmlFor={`${idp}-${key}`} className={compact ? undefined : cls}>
            <Input
              id={`${idp}-${key}`}
              type={type}
              value={form.fields[key] || ""}
              placeholder={type === "url" ? "https://" : undefined}
              onChange={(e) => setF({ [key]: e.target.value })}
            />
          </Field>
        ))}
      </div>
      {kind === "venue" && (
        <div className={cn("flex flex-col gap-3", !compact && "sm:flex-row sm:gap-6")}>
          <Toggle id={`${idp}-map`} checked={form.fields.show_map} onChange={(v) => setF({ show_map: v })} label={__("Show a map on its events", "eventful")} />
          <Toggle id={`${idp}-maplink`} checked={form.fields.show_map_link} onChange={(v) => setF({ show_map_link: v })} label={__("Show a map link", "eventful")} />
        </div>
      )}
      <Field label={__("Description", "eventful")} htmlFor={`${idp}-content`} help={__("Optional. Shown on its page. Basic HTML is allowed.", "eventful")}>
        <Textarea id={`${idp}-content`} rows={compact ? 4 : 6} value={form.content} onChange={(e) => setForm({ ...form, content: e.target.value })} />
      </Field>
    </>
  );
}

export function LinkedForm({ kind }) {
  const K = KINDS[kind];
  const { id } = useParams();
  const isNew = !id || id === "new";
  const navigate = useNavigate();
  const { toast } = useToast();
  const blank = { title: "", content: "", fields: linkedDefaults(kind) };
  const [form, setForm] = useState(isNew ? blank : null);
  const [saved, setSaved] = useState("");
  const [meta, setMeta] = useState({});
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    if (isNew) {
      setForm(blank);
      setSaved(JSON.stringify(blank));
      return;
    }
    setForm(null);
    api(`/admin/${K.path}/${id}`)
      .then((r) => {
        const f = { title: r.title, content: r.content, fields: r.fields };
        setForm(f);
        setSaved(JSON.stringify(f));
        setMeta({ view_url: r.view_url, status: r.status });
      })
      .catch((e) => setError(e.message));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id, kind]);

  if (error) {
    return (
      <Page>
        <PageHeader title={__("Not found", "eventful")} back={{ to: `/${K.path}`, label: K.plural() }} subtitle={error} />
      </Page>
    );
  }
  if (!form) {
    return (
      <Page>
        <Skeleton className="mb-5 h-7 w-64" />
        <Skeleton className="h-72 w-full rounded-lg" />
      </Page>
    );
  }
  const dirty = JSON.stringify(form) !== saved;

  const save = async (e) => {
    e && e.preventDefault();
    if (!form.title.trim()) {
      toast({ title: __("Enter a name.", "eventful"), variant: "destructive" });
      return;
    }
    setSaving(true);
    try {
      const body = { title: form.title, content: form.content, fields: form.fields, ...(isNew ? { status: "publish" } : {}) };
      const r = await api(isNew ? `/admin/${K.path}` : `/admin/${K.path}/${id}`, { method: "POST", body });
      const f = { title: r.title, content: r.content, fields: r.fields };
      setForm(f);
      setSaved(JSON.stringify(f));
      setMeta({ view_url: r.view_url, status: r.status });
      toast({ title: __("Saved.", "eventful") });
      if (isNew) navigate(`/${K.path}/${r.id}`, { replace: true });
    } catch (err) {
      toast({ title: __("It was not saved", "eventful"), description: err.message, variant: "destructive" });
    } finally {
      setSaving(false);
    }
  };

  return (
    <Page>
      <PageHeader title={isNew ? K.add() : form.title} back={{ to: `/${K.path}`, label: K.plural() }}>
        {!isNew && meta.view_url && (
          <Button asChild variant="outline">
            <a href={meta.view_url} target="_blank" rel="noreferrer">
              <Eye /> {__("View", "eventful")}
            </a>
          </Button>
        )}
        <Button onClick={save} disabled={saving || (!isNew && !dirty)}>
          <Save /> {saving ? __("Saving…", "eventful") : __("Save", "eventful")}
        </Button>
      </PageHeader>
      <form onSubmit={save} className="flex flex-col gap-5">
        <Section>
          <LinkedFields kind={kind} form={form} setForm={setForm} autoFocus={isNew} />
        </Section>
        {linkedPanelsFor(kind).map(({ id: panel, Component }) => (
          <Component key={panel} kind={kind} form={form} setForm={setForm} />
        ))}
      </form>
    </Page>
  );
}
