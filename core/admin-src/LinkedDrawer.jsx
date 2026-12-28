/**
 * Add or edit a venue or organizer without leaving the event form.
 *
 * A drawer from the right rather than a modal: it is a whole form (address,
 * contact, map switches, description), taller than a dialog should be, and
 * the event being edited stays in view beside it. It saves the record itself
 * (the same endpoint as the Venues and Organizers screens) and hands the
 * result back, so the event form only has to select it.
 */
import { useEffect, useState } from "react";
import { ExternalLink } from "lucide-react";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { useToast } from "@/hooks/use-toast";
import { __ } from "@/lib/i18n";

import { api, linkedDefaults } from "./lib";
import { KINDS, LinkedFields } from "./Linked";

const WORDS = {
  venue: {
    add: () => __("Add Venue", "eventful"),
    edit: () => __("Edit Venue", "eventful"),
    addHelp: () => __("Saved as a venue you can choose for other events too.", "eventful"),
    editHelp: () => __("Changes apply to every event at this venue.", "eventful"),
  },
  organizer: {
    add: () => __("Add Organizer", "eventful"),
    edit: () => __("Edit Organizer", "eventful"),
    addHelp: () => __("Saved as an organizer you can choose for other events too.", "eventful"),
    editHelp: () => __("Changes apply to every event with this organizer.", "eventful"),
  },
};

/**
 * @param {object}   props
 * @param {string}   props.kind      venue|organizer.
 * @param {object|null} props.target  null = closed; { id: 0, title } = add
 *                                    (title prefilled); { id } = edit.
 * @param {Function} props.onClose   () => void.
 * @param {Function} props.onSaved   (record, isNew) => void; record is the
 *                                    saved item as the REST API returns it.
 */
export default function LinkedDrawer({ kind, target, onClose, onSaved }) {
  const { toast } = useToast();
  const W = WORDS[kind];
  const isNew = !!target && !target.id;
  const blank = (title = "") => ({ title, content: "", fields: linkedDefaults(kind) });
  const [form, setForm] = useState(null);
  const [meta, setMeta] = useState({});
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    if (!target) return undefined;
    setError("");
    setMeta({});
    if (!target.id) {
      setForm(blank(target.title || ""));
      return undefined;
    }
    let live = true;
    setForm(null);
    api(`/admin/${KINDS[kind].path}/${target.id}`)
      .then((r) => {
        if (!live) return;
        setForm({ title: r.title, content: r.content, fields: r.fields });
        setMeta({ view_url: r.status === "publish" ? r.view_url : "" });
      })
      .catch((e) => live && setError(e.message));
    return () => {
      live = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [target, kind]);

  const save = async (e) => {
    e.preventDefault();
    // The drawer is portalled, but React still bubbles this submit to the
    // event form around the picker; it must not save the event too.
    e.stopPropagation();
    if (!form.title.trim()) {
      toast({ title: __("Enter a name.", "eventful"), variant: "destructive" });
      return;
    }
    setSaving(true);
    try {
      const body = { title: form.title, content: form.content, fields: form.fields, ...(isNew ? { status: "publish" } : {}) };
      const r = await api(isNew ? `/admin/${KINDS[kind].path}` : `/admin/${KINDS[kind].path}/${target.id}`, { method: "POST", body });
      onSaved(r, isNew);
    } catch (err) {
      toast({ title: __("It was not saved", "eventful"), description: err.message, variant: "destructive" });
    } finally {
      setSaving(false);
    }
  };

  return (
    <Sheet open={!!target} onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="w-full gap-0 sm:max-w-md">
        <form onSubmit={save} className="flex h-full min-h-0 flex-col">
          <SheetHeader className="border-b border-border px-5 py-4">
            <SheetTitle>{isNew ? W.add() : W.edit()}</SheetTitle>
            <SheetDescription>{isNew ? W.addHelp() : W.editHelp()}</SheetDescription>
          </SheetHeader>
          <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-5 py-5">
            {error ? (
              <p className="m-0 text-sm text-destructive">{error}</p>
            ) : form ? (
              <LinkedFields kind={kind} form={form} setForm={setForm} compact idPrefix={`evf-drawer-${kind}`} autoFocus />
            ) : (
              <>
                <Skeleton className="h-9 w-full" />
                <Skeleton className="h-9 w-full" />
                <Skeleton className="h-9 w-full" />
                <Skeleton className="h-24 w-full" />
              </>
            )}
          </div>
          <SheetFooter className="flex-row items-center justify-between gap-2 border-t border-border px-5 py-4">
            {meta.view_url ? (
              <a href={meta.view_url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground">
                <ExternalLink className="size-3.5" /> {__("View page", "eventful")}
              </a>
            ) : (
              <span />
            )}
            <div className="flex items-center gap-2">
              <Button type="button" variant="outline" onClick={onClose} disabled={saving}>
                {__("Cancel", "eventful")}
              </Button>
              <Button type="submit" disabled={saving || !form || !!error}>
                {saving ? __("Saving…", "eventful") : isNew ? W.add() : __("Save changes", "eventful")}
              </Button>
            </div>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}
