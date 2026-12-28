/**
 * Event categories and event tags: add, rename, change the address (slug),
 * parent and description, and delete. One screen for both, set by `tax`.
 */
import { useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { Eye, Pencil, Plus, Tags, Trash2 } from "lucide-react";

import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import ConfirmDialog from "@/components/ConfirmDialog";
import { useToast } from "@/hooks/use-toast";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";

import { api, qs, useLoad } from "./lib";
import { Empty, Field, ListSkeleton, NativeSelect, Page, PageHeader, SearchBox, Section, useDebounced } from "./parts";

const WORDS = {
  categories: {
    title: () => __("Event Categories", "eventful"),
    add: () => __("Add Category", "eventful"),
    none: () => __("No categories yet.", "eventful"),
    hint: () => __("Categories group your events, for example “Workshops” or “Concerts”. Visitors can browse each one at its own address.", "eventful"),
  },
  tags: {
    title: () => __("Event Tags", "eventful"),
    add: () => __("Add Tag", "eventful"),
    none: () => __("No tags yet.", "eventful"),
    hint: () => __("Tags are shared with blog posts. Only events are counted here.", "eventful"),
  },
};

/** Categories in tree order, with their depth. */
function tree(items) {
  const by = {};
  items.forEach((t) => {
    (by[t.parent] = by[t.parent] || []).push(t);
  });
  const out = [];
  const walk = (parent, depth) => {
    (by[parent] || []).forEach((t) => {
      out.push({ ...t, depth });
      walk(t.id, depth + 1);
    });
  };
  walk(0, 0);
  // Orphans (parent not in the list, e.g. while searching).
  items.forEach((t) => {
    if (!out.find((o) => o.id === t.id)) out.push({ ...t, depth: 0 });
  });
  return out;
}

function TermFields({ value, onChange, hierarchical, parents, idPrefix, slugHelp }) {
  return (
    <>
      <Field label={__("Name", "eventful")} htmlFor={`${idPrefix}-name`}>
        <Input id={`${idPrefix}-name`} value={value.name} onChange={(e) => onChange({ ...value, name: e.target.value })} required />
      </Field>
      <Field label={__("Slug", "eventful")} htmlFor={`${idPrefix}-slug`} help={slugHelp || __("The last part of its address. Leave empty to make one from the name.", "eventful")}>
        <Input id={`${idPrefix}-slug`} value={value.slug} onChange={(e) => onChange({ ...value, slug: e.target.value })} />
      </Field>
      {hierarchical && (
        <Field label={__("Parent category", "eventful")} htmlFor={`${idPrefix}-parent`}>
          <NativeSelect id={`${idPrefix}-parent`} value={String(value.parent || 0)} onChange={(v) => onChange({ ...value, parent: Number(v) })}>
            <option value="0">{__("None", "eventful")}</option>
            {parents.map((p) => (
              <option key={p.id} value={p.id}>
                {"— ".repeat(p.depth)}
                {p.name}
              </option>
            ))}
          </NativeSelect>
        </Field>
      )}
      <Field label={__("Description", "eventful")} htmlFor={`${idPrefix}-desc`}>
        <Textarea id={`${idPrefix}-desc`} rows={3} value={value.description} onChange={(e) => onChange({ ...value, description: e.target.value })} />
      </Field>
    </>
  );
}

/**
 * @param {object} props
 * @param {string} props.tax   REST path: "categories", "tags", or one an app added
 *                             (eventful_standalone_term_screens).
 * @param {object} [props.words] Texts for another taxonomy: { title, add, none, hint, count, slugHelp } (functions).
 */
export default function Terms({ tax, words }) {
  const W = words || WORDS[tax];
  const { toast } = useToast();
  const [search, setSearch] = useState("");
  const s = useDebounced(search);
  const list = useLoad(() => api(`/admin/${tax}${qs({ search: s })}`), [tax, s]);
  const blank = { name: "", slug: "", parent: 0, description: "" };
  const [add, setAdd] = useState(blank);
  const [edit, setEdit] = useState(null);
  const [del, setDel] = useState(null);
  const [busy, setBusy] = useState(false);
  const hierarchical = Boolean(list.data?.hierarchical);
  const items = useMemo(() => (hierarchical ? tree(list.data?.items || []) : list.data?.items || []), [list.data, hierarchical]);

  const send = async (path, method, body, ok) => {
    setBusy(true);
    try {
      await api(path, { method, body });
      toast({ title: ok });
      list.reload();
      return true;
    } catch (e) {
      toast({ title: __("Something went wrong", "eventful"), description: e.message, variant: "destructive" });
      return false;
    } finally {
      setBusy(false);
    }
  };

  return (
    <Page>
      <PageHeader title={W.title()} subtitle={W.hint()} />
      <div className="grid gap-5 lg:grid-cols-[320px_minmax(0,1fr)]">
        <Section title={W.add()}>
          <form
            className="flex flex-col gap-4"
            onSubmit={async (e) => {
              e.preventDefault();
              if (await send(`/admin/${tax}`, "POST", add, __("Added.", "eventful"))) setAdd(blank);
            }}
          >
            <TermFields value={add} onChange={setAdd} hierarchical={hierarchical} parents={items} idPrefix="evf-term-add" slugHelp={W.slugHelp && W.slugHelp()} />
            <Button type="submit" disabled={busy || !add.name.trim()}>
              <Plus /> {W.add()}
            </Button>
          </form>
        </Section>

        <Card className="gap-0 overflow-hidden rounded-lg p-0 shadow-sm">
          <div className="flex items-center justify-end border-b border-border px-4 py-3">
            <SearchBox value={search} onChange={setSearch} placeholder={__("Search", "eventful")} />
          </div>
          {list.data === null ? (
            <ListSkeleton rows={4} />
          ) : items.length === 0 ? (
            <Empty icon={Tags} title={s ? __("Nothing matches that search.", "eventful") : W.none()} />
          ) : (
            <div className={cn("overflow-x-auto", list.loading && "opacity-60")}>
              <table className="w-full min-w-150 table-fixed border-collapse text-sm">
                <colgroup>
                  <col />
                  <col className="w-48" />
                  <col className="w-24" />
                  <col className="w-36" />
                </colgroup>
                <thead>
                  <tr className="border-b border-border bg-muted/40 text-muted-foreground">
                    <th className="px-5 py-3.5 text-left font-medium">{__("Name", "eventful")}</th>
                    <th className="px-5 py-3.5 text-left font-medium">{__("Slug", "eventful")}</th>
                    <th className="px-5 py-3.5 text-left font-medium">{W.count ? W.count() : __("Events", "eventful")}</th>
                    <th className="px-5 py-3.5 text-right font-medium">{__("Action", "eventful")}</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((t) => (
                    <tr key={t.id} className="border-b border-border last:border-0 hover:bg-muted/30">
                      <td className="px-5 py-3.5">
                        <div className="truncate font-medium text-foreground" style={{ paddingLeft: `${(t.depth || 0) * 16}px` }}>
                          {t.depth ? "— " : ""}
                          {t.name}
                        </div>
                        {t.description && <div className="truncate text-xs text-muted-foreground">{t.description}</div>}
                      </td>
                      <td className="truncate px-5 py-3.5 text-xs text-muted-foreground">{t.slug}</td>
                      <td className="px-5 py-3.5 text-xs">
                        {t.count > 0 && tax === "categories" ? (
                          <Link to={`/events?category=${t.id}&when=all`} className="text-primary">
                            {t.count}
                          </Link>
                        ) : (
                          t.count
                        )}
                      </td>
                      <td className="px-5 py-3.5">
                        <div className="flex justify-end gap-2">
                          {t.view_url && (
                            <Button asChild size="icon" variant="outline" title={__("View", "eventful")}>
                              <a href={t.view_url} target="_blank" rel="noreferrer" aria-label={sprintf(/* translators: %s: name. */ __("View %s", "eventful"), t.name)}>
                                <Eye />
                              </a>
                            </Button>
                          )}
                          <Button
                            size="icon"
                            variant="outline"
                            aria-label={sprintf(/* translators: %s: name. */ __("Edit %s", "eventful"), t.name)}
                            onClick={() => setEdit({ id: t.id, name: t.name, slug: t.slug, parent: t.parent, description: t.description })}
                          >
                            <Pencil />
                          </Button>
                          <Button
                            size="icon"
                            variant="outline"
                            className="text-destructive"
                            aria-label={sprintf(/* translators: %s: name. */ __("Delete %s", "eventful"), t.name)}
                            onClick={() => setDel(t)}
                          >
                            <Trash2 />
                          </Button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Card>
      </div>

      <Dialog open={Boolean(edit)} onOpenChange={(o) => !o && setEdit(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{__("Edit", "eventful")}</DialogTitle>
            <DialogDescription>{W.title()}</DialogDescription>
          </DialogHeader>
          {edit && (
            <form
              id="evf-term-edit-form"
              className="flex flex-col gap-4"
              onSubmit={async (e) => {
                e.preventDefault();
                if (await send(`/admin/${tax}/${edit.id}`, "POST", edit, __("Saved.", "eventful"))) setEdit(null);
              }}
            >
              <TermFields value={edit} onChange={setEdit} hierarchical={hierarchical} parents={items.filter((p) => p.id !== edit.id)} idPrefix="evf-term-edit" slugHelp={W.slugHelp && W.slugHelp()} />
            </form>
          )}
          <DialogFooter>
            <Button variant="outline" onClick={() => setEdit(null)}>
              {__("Cancel", "eventful")}
            </Button>
            <Button type="submit" form="evf-term-edit-form" disabled={busy}>
              {__("Save", "eventful")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <ConfirmDialog
        open={Boolean(del)}
        onOpenChange={(o) => !o && setDel(null)}
        onConfirm={() => {
          send(`/admin/${tax}/${del.id}`, "DELETE", undefined, __("Deleted.", "eventful"));
          setDel(null);
        }}
        title={sprintf(/* translators: %s: name. */ __("Delete “%s”?", "eventful"), del?.name || "")}
        confirmLabel={__("Delete", "eventful")}
        description={
          tax === "tags"
            ? __("The tag is removed from every event and blog post that has it. The events themselves are kept.", "eventful")
            : __("The category is removed from its events. The events themselves are kept; its sub-categories move up one level.", "eventful")
        }
      />
    </Page>
  );
}
