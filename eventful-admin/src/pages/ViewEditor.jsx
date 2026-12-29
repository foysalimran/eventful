import { useCallback, useEffect, useMemo, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import {
  ArrowLeft,
  Check,
  Copy,
  ExternalLink,
  Eye,
  EyeOff,
  Monitor,
  Plus,
  RefreshCw,
  Smartphone,
  Tablet,
} from "lucide-react";

import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { ButtonGroup, ButtonGroupItem } from "@/components/ui/button-group";
import { Card } from "@/components/ui/card";
import { Separator } from "@/components/ui/separator";
import SectionCard from "@/components/ui/section-card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Skeleton } from "@/components/ui/skeleton";
import {
  SummaryHint,
  SummaryItem,
  SummaryLabel,
  SummaryList,
  SummaryValue,
} from "@/components/ui/summary-list";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import ConfirmDialog from "@/components/ConfirmDialog";
import FieldRenderer from "@/components/fields/FieldRenderer";
import { apiUrl } from "@/lib/api";
import { cn, safeJson } from "@/lib/utils";
import { collectFieldIds, sectionAppliesToLayout } from "@/lib/layoutSections";
import { sectionTabIcon } from "@/lib/sectionTabIcon";
import { usePersistentTab } from "@/hooks/usePersistentTab";
import { useToast } from "@/hooks/use-toast";
import { useSaveShortcut } from "@/hooks/useSaveShortcut";
import { __ } from "@/lib/i18n";

const ep = window.eventfulAdmin || {};

/**
 * The widths the preview can be framed at.
 *
 * The same three the classic editor offered, and the same three the domain
 * editor uses — a layout is judged at a viewport width, and the column left
 * beside the sidebar is not one any visitor has.
 */
const PREVIEW_DEVICES = [
  { key: "desktop", label: __("Desktop", "eventful"), icon: Monitor, width: "100%" },
  { key: "tablet", label: __("Tablet", "eventful"), icon: Tablet, width: "768px" },
  { key: "mobile", label: __("Mobile", "eventful"), icon: Smartphone, width: "390px" },
];

/**
 * How long the return-to-top takes. Long enough to read as movement rather than
 * a jump, short enough not to hold the page away from a reader who has started
 * scrolling again.
 */
const SCROLL_MS = 420;

/**
 * Smoothly return the window to the top, and actually arrive there.
 *
 * `window.scrollTo({ top: 0, behavior: "smooth" })` looks like it should be
 * enough, and it is the reason this only worked sometimes. Three things get in
 * its way, all of them specific to what pressing Preview does:
 *
 *  - The preview pane is a ~70vh card inserted ABOVE the form. Committing it
 *    grows the document and pushes everything below it down, mid-animation.
 *  - Chrome's scroll anchoring exists to hide exactly that: when content is
 *    inserted above the viewport it ADDS the inserted height to scrollTop to
 *    keep what you were looking at still. So the browser scrolls down by the
 *    height of the pane while the smooth scroll is trying to reach the top.
 *  - A native smooth scroll is cancelled outright by any user scroll input,
 *    including the trailing momentum from the trackpad flick that brought the
 *    button into reach in the first place.
 *
 * So the scroll is animated here instead of being handed to the browser. Each
 * frame writes an absolute offset, which means an anchoring adjustment or a
 * layout shift between frames is simply overwritten on the next one rather than
 * leaving the page parked half way. Anchoring is switched off for the duration
 * as well, so the two are not fighting in the first place.
 *
 * @returns {Function} Cancels the animation and restores scroll anchoring.
 */
function scrollWindowToTop() {
  const root = document.scrollingElement || document.documentElement;
  const from = window.scrollY || root?.scrollTop || 0;

  if (!root || from <= 0) return () => {};

  const anchoring = root.style.overflowAnchor;
  root.style.overflowAnchor = "none";

  const restore = () => {
    root.style.overflowAnchor = anchoring;
  };

  // A reader who has asked for less motion gets the destination, not the trip.
  const reduced = window.matchMedia?.("(prefers-reduced-motion: reduce)")?.matches;
  if (reduced) {
    window.scrollTo(0, 0);
    restore();
    return () => {};
  }

  const began = performance.now();
  const easeOut = (t) => 1 - Math.pow(1 - t, 3);
  let frame = 0;

  const step = (now) => {
    const progress = Math.min(1, (now - began) / SCROLL_MS);
    window.scrollTo(0, Math.round(from * (1 - easeOut(progress))));

    if (progress < 1) {
      frame = requestAnimationFrame(step);
      return;
    }

    // The document may have grown or shrunk while this ran; land on 0 rather
    // than on whatever the last eased value rounded to.
    window.scrollTo(0, 0);
    restore();
  };

  frame = requestAnimationFrame(step);

  return () => {
    cancelAnimationFrame(frame);
    restore();
  };
}

/**
 * Where the open View Options tab is remembered.
 *
 * One key for every layout rather than one per layout id: the sections are the
 * same seven whichever layout is open, and someone working through a set of
 * layouts is working on the same aspect of each. It is also what the sub-tab
 * strips inside these sections already do.
 */
const VIEW_OPTIONS_TAB_KEY = "eventful_view_options_tab";

/** Badge variant per post status, so the header reads the same as the list. */
const STATUS_BADGE = {
  publish: "success",
  draft: "secondary",
  pending: "warning",
  private: "outline",
};

/** A blank editor state, so the first render has a shape to work with. */
const EMPTY = {
  post: { id: 0, title: "", status: "publish" },
  values: { layouts: {}, options: {} },
  schema: {
    layouts: { schema: [], defaults: {} },
    options: { schema: [], defaults: {} },
  },
  shortcode: "",
  preview_url: "",
};

/**
 * The layout editor.
 *
 * Draws itself entirely from the schema the server sends, which is the same
 * field configuration the previous admin rendered — so every field, default,
 * conditional rule and stored value carries over untouched.
 *
 * The page is laid out the way the previous admin laid it out: the Layout
 * picker at the top as the primary choice, and the View Options for whatever
 * was picked directly beneath it. They are not two tabs of equal weight,
 * because they are not two equal things — the layout is the decision, and the
 * options only make sense once it has been made.
 */
export default function ViewEditor() {
  const { id } = useParams();
  const navigate = useNavigate();
  const { toast } = useToast();

  const postId = id ? parseInt(id, 10) : 0;
  const isNew = !postId;

  const [state, setState] = useState(EMPTY);
  // What Reset restores: the values as last loaded from, or written to, the
  // server. Held separately so an edit can be discarded without refetching.
  const [initial, setInitial] = useState(EMPTY.values);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [dirty, setDirty] = useState(false);
  const [preview, setPreview] = useState({ loading: false, open: false });
  // Bumped on every refresh. It is the iframe's key, so a bump remounts the
  // frame — which is what reloads the document. Re-assigning the same `src`
  // would not, and the pane would keep showing the state before the edit.
  const [previewKey, setPreviewKey] = useState(0);
  const [previewDevice, setPreviewDevice] = useState("desktop");
  // Bumped by every press of the preview button. It is a counter rather than a
  // boolean so that pressing again — with the pane already open — is a distinct
  // request and scrolls again, instead of being swallowed as "no change".
  const [scrollRequest, setScrollRequest] = useState(0);
  const [confirmTrash, setConfirmTrash] = useState(false);
  const [copied, setCopied] = useState(false);

  const headers = useMemo(
    () => ({ "X-WP-Nonce": ep.nonce, "Content-Type": "application/json" }),
    [],
  );

  // ── Load ────────────────────────────────────────────────────────────────

  useEffect(() => {
    setLoading(true);

    // A new layout has no record to read, so only the schema is fetched and the
    // values start from the schema's own defaults — exactly what the previous
    // admin seeded a freshly created post with.
    const url = isNew ? "/schema/layout" : `/posts/layout/${postId}`;

    fetch(apiUrl(ep.restUrl, url), { headers })
      .then(safeJson)
      .then((d) => {
        if (!d) throw new Error();

        if (isNew) {
          const values = {
            layouts: { ...(d.layouts?.defaults || {}) },
            options: { ...(d.options?.defaults || {}) },
          };
          setState({ ...EMPTY, schema: d, values });
          setInitial(values);
        } else {
          setState({ ...EMPTY, ...d });
          setInitial(d.values || EMPTY.values);
        }
        setDirty(false);
        setLoading(false);
      })
      .catch(() => {
        setLoading(false);
        toast({
          title: __("Could not open this layout", "eventful"),
          description: __(
            "Reload the page, or go back to the list and try again.",
            "eventful",
          ),
          variant: "destructive",
        });
      });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [postId, isNew]);

  // ── Values ──────────────────────────────────────────────────────────────

  /**
   * Both blobs as one map.
   *
   * Almost every View Options field is conditioned on `eventful_layout_preset`,
   * which lives in the *layouts* blob — so a rule evaluated against one blob
   * alone can never see the value it depends on. The renderer and the section
   * visibility check both read this merged map.
   */
  /** Which blob each field id belongs to, derived from the schema itself. */
  const layoutFieldIds = useMemo(
    () => collectFieldIds(state.schema.layouts?.schema),
    [state.schema.layouts],
  );

  // The layout's own fields (Layout Preset, Carousel Style, Timeline Style) are
  // read from the layouts blob even when the options blob carries a key of the
  // same name. Views saved by older versions can hold a stale copy there, and
  // letting it win made the editor disagree with the front end, which reads
  // those keys from the layouts meta only: a Multi Row carousel rendered with
  // rows while the editor, seeing a leftover "standard", hid the Rows field.
  const merged = useMemo(() => {
    const layouts = state.values.layouts || {};
    const out = { ...layouts, ...state.values.options };
    layoutFieldIds.forEach((id) => {
      if (Object.prototype.hasOwnProperty.call(layouts, id)) out[id] = layouts[id];
    });
    return out;
  }, [state.values, layoutFieldIds]);

  const setField = useCallback(
    (fieldId, value) => {
      setState((prev) => {
        const slot = layoutFieldIds.has(fieldId) ? "layouts" : "options";
        return {
          ...prev,
          values: {
            ...prev.values,
            [slot]: { ...prev.values[slot], [fieldId]: value },
          },
        };
      });
      setDirty(true);
    },
    [layoutFieldIds],
  );

  const setTitle = (title) => {
    setState((prev) => ({ ...prev, post: { ...prev.post, title } }));
    setDirty(true);
  };

  const setStatus = (status) => {
    setState((prev) => ({ ...prev, post: { ...prev.post, status } }));
    setDirty(true);
  };

  // Runs after React has committed the preview pane, so the animation starts
  // against the document height it will actually be travelling through.
  // Returning the canceller means a second press mid-flight cleanly replaces
  // the first rather than leaving two animations writing scroll positions.
  useEffect(() => {
    if (!scrollRequest) return undefined;
    return scrollWindowToTop();
  }, [scrollRequest]);

  // ── Sections ────────────────────────────────────────────────────────────

  const layoutSections = state.schema.layouts?.schema || [];

  /** The View Options sections that apply to the layout currently chosen. */
  const visibleSections = useMemo(
    () =>
      (state.schema.options?.schema || []).filter((s) =>
        sectionAppliesToLayout(s, merged),
      ),
    [state.schema.options, merged],
  );

  const sectionIds = useMemo(
    () => visibleSections.map((section) => String(section.id)),
    [visibleSections],
  );

  // Which View Options tab is open survives a reload, the same way the sub-tab
  // strips inside these sections already did — this one was plain component
  // state, so every reload dropped back to the first section.
  //
  // The hook is what keeps that valid, too. It remembers the section's *id* and
  // resolves it to a position on every render, so:
  //
  //  - the schema arriving late (the editor mounts before the fetch lands, with
  //    no sections at all) no longer settles the strip on the first tab;
  //  - switching layout, which can retire the very section being looked at —
  //    Carousel Controls, once the layout stops being a carousel — falls back
  //    to the first tab while it is gone, and returns to it if the layout comes
  //    back, rather than forgetting outright.
  //
  // Both of those were what the effect this replaces had to hand-roll, and the
  // second one it got wrong: it overwrote the remembered id instead of standing
  // aside for it.
  const [sectionIndex, selectSection] = usePersistentTab(
    VIEW_OPTIONS_TAB_KEY,
    sectionIds,
  );

  const openSection = visibleSections[sectionIndex];

  /**
   * The framed preview's address.
   *
   * `previewKey` rides along in the query string as well as being the iframe's
   * React key. The key is what remounts the frame; the parameter is what stops
   * the remount being answered out of the browser cache, so pressing Update
   * Preview twice on the same edit still shows the second one.
   */
  const previewSrc = state.preview_url
    ? `${state.preview_url}${state.preview_url.includes("?") ? "&" : "?"}v=${previewKey}`
    : "";

  // ── Save ────────────────────────────────────────────────────────────────

  const save = useCallback(async () => {
    if (saving) return;
    setSaving(true);

    // Both blobs are always sent. The server merges each into what is already
    // stored and carries over any key the current schema no longer declares,
    // so a save can never silently drop a setting an older release wrote.
    const body = JSON.stringify({
      title: state.post.title,
      status: state.post.status,
      layouts: state.values.layouts,
      options: state.values.options,
    });

    try {
      const res = await fetch(
        apiUrl(ep.restUrl, isNew ? "/posts/layout" : `/posts/layout/${postId}`),
        { method: isNew ? "POST" : "PUT", headers, body },
      );
      const json = await safeJson(res);
      if (!res.ok) throw new Error(json?.message || "");

      setDirty(false);
      setInitial(state.values);
      toast({ title: __("Layout saved.", "eventful") });

      // A brand new layout now has an id, so the editor moves onto its own
      // route — which also means a refresh reopens what was just created.
      if (isNew && json?.id) {
        navigate(`/views/${json.id}`, { replace: true });
      }
    } catch (e) {
      toast({
        title: __("Could not save this layout", "eventful"),
        description: e.message || __("Please try again.", "eventful"),
        variant: "destructive",
      });
    } finally {
      setSaving(false);
    }
  }, [headers, isNew, navigate, postId, saving, state, toast]);

  useSaveShortcut(save, saving);

  // Warn before leaving with unsaved edits. The admin is a single page, so a
  // stray browser Back is the likeliest way to lose work.
  useEffect(() => {
    if (!dirty) return undefined;
    const onUnload = (e) => {
      e.preventDefault();
      e.returnValue = "";
    };
    window.addEventListener("beforeunload", onUnload);
    return () => window.removeEventListener("beforeunload", onUnload);
  }, [dirty]);

  /** Discard unsaved edits, returning to what the server last confirmed. */
  const reset = () => {
    setState((prev) => ({ ...prev, values: initial }));
    setDirty(false);
  };

  const copyShortcode = async () => {
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(state.shortcode);
      } else {
        // Fallback for a non-HTTPS admin, where the clipboard API is refused.
        const textarea = document.createElement("textarea");
        textarea.value = state.shortcode;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand("copy");
        document.body.removeChild(textarea);
      }
      setCopied(true);
      setTimeout(() => setCopied(false), 1500);
      // The same confirmation All Layouts gives (see ShortcodeChip). The tick
      // on the button is easy to miss when the pointer is still over it, and
      // the failure path already spoke up — so success said nothing at all.
      toast({ title: __("Shortcode copied to clipboard.", "eventful") });
    } catch {
      toast({
        title: __("Could not copy the shortcode", "eventful"),
        description: __("Select it and copy manually.", "eventful"),
        variant: "destructive",
      });
    }
  };

  const trash = async () => {
    setConfirmTrash(false);
    try {
      const res = await fetch(apiUrl(ep.restUrl, `/posts/layout/${postId}${ep.trashOff ? "?force=1" : ""}`), {
        method: "DELETE",
        headers,
      });
      if (!res.ok) throw new Error();
      setDirty(false);
      toast({ title: ep.trashOff ? __("Layout deleted.", "eventful") : __("Layout moved to trash.", "eventful") });
      navigate("/views");
    } catch {
      toast({
        title: ep.trashOff
          ? __("Could not delete this layout", "eventful")
          : __("Could not move this layout to the trash", "eventful"),
        variant: "destructive",
      });
    }
  };

  // ── Preview ─────────────────────────────────────────────────────────────

  /**
   * Push the editor's unsaved state to the preview screen, then reload it.
   *
   * The pane is an iframe onto a real preview document rather than markup
   * injected into this page: the layout's own scripts have to run for a
   * carousel, an accordion or a popup to be anything but a static list, and
   * markup set through innerHTML never executes the script tags it contains.
   * A document of its own also keeps the layout's stylesheet from having to
   * share a page with the admin's, and gives it a viewport width to lay out
   * against.
   */
  const refreshPreview = useCallback(async () => {
    setPreview({ loading: true, open: true });
    // Not a call to the scroller: that would run here, in the click handler,
    // before React has committed the pane this is scrolling to reveal. The
    // effect below runs after the commit instead.
    setScrollRequest((n) => n + 1);

    try {
      // A layout that has not been saved yet is previewed too: its values
      // are parked without creating anything (see preview_unsaved()).
      const res = await fetch(
        apiUrl(
          ep.restUrl,
          isNew ? "/preview/layout" : `/posts/layout/${postId}/preview`,
        ),
        {
          method: "POST",
          headers,
          body: JSON.stringify({
            layouts: state.values.layouts,
            options: state.values.options,
            title: state.post.title,
          }),
        },
      );
      const json = await safeJson(res);
      if (!res.ok) throw new Error(json?.message || "");
      if (json?.preview_url) {
        setState((prev) => ({ ...prev, preview_url: json.preview_url }));
      }
      setPreviewKey((k) => k + 1);
      setPreview({ loading: false, open: true });
    } catch {
      setPreview({ loading: false, open: true });
      toast({
        title: __("Could not refresh the preview", "eventful"),
        description: __("Please try again.", "eventful"),
        variant: "destructive",
      });
    }
  }, [headers, isNew, postId, state.values, state.post.title, toast]);

  // ── Render ──────────────────────────────────────────────────────────────

  if (loading) {
    return (
      <div className="mx-auto w-full max-w-337.5 px-4 pt-4 pb-14 sm:px-6 sm:pt-6 min-[1920px]:max-w-[1680px]">
        <Skeleton className="mb-4 h-10 w-72" />
        <div className="flex flex-col gap-5 lg:flex-row">
          <div className="min-w-0 flex-1 space-y-5">
            <Skeleton className="h-56 w-full rounded-lg" />
            <Skeleton className="h-96 w-full rounded-lg" />
          </div>
          <Skeleton className="h-64 w-full shrink-0 rounded-lg lg:w-80" />
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto w-full max-w-337.5 px-4 pt-4 pb-14 sm:px-6 sm:pt-6 min-[1920px]:max-w-[1680px]">
      {/* Page header: what this screen is, which record it is on, and the one
          action that leaves it for a new record. The eyebrow carries the
          screen's name so the heading below can be the layout's own title —
          which is what the reader is actually looking for when several layouts
          are open in several tabs. */}
      <div className="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <Button
            variant="outline"
            size="icon"
            className="shrink-0"
            onClick={() => navigate("/views")}
            title={__("Back to all layouts", "eventful")}
            aria-label={__("Back to all layouts", "eventful")}
          >
            <ArrowLeft />
          </Button>
          <div className="min-w-0">
            <p className="m-0 text-xs font-medium uppercase tracking-wide text-muted-foreground">
              {isNew
                ? __("New Layout", "eventful")
                : __("Edit Layout", "eventful")}
            </p>
            <div className="flex items-center gap-2">
              <h1 className="m-0 truncate text-lg font-semibold text-foreground">
                {state.post.title || __("Untitled layout", "eventful")}
              </h1>
              <Badge
                variant={STATUS_BADGE[state.post.status] || "secondary"}
                className="shrink-0 capitalize"
              >
                {isNew
                  ? __("New", "eventful")
                  : {
                      publish: __("Published", "eventful"),
                      draft: __("Draft", "eventful"),
                      pending: __("Pending", "eventful"),
                      private: __("Private", "eventful"),
                    }[state.post.status] || state.post.status}
              </Badge>
            </div>
          </div>
        </div>

        <Button asChild variant="outline" className="shrink-0">
          <Link to="/views/new">
            <Plus /> {__("Add New Layout", "eventful")}
          </Link>
        </Button>
      </div>

      {/* The preview, above the form rather than below it. It used to render
          at the far end of the main column, past the whole View Options form —
          so pressing Show Preview opened a pane several screens down and looked
          like nothing had happened at all. Full width for the same reason the
          device toggle exists: a layout is judged at a viewport width, and the
          column left beside the sidebar is not one.

          It renders through the helper the shortcode renders through, in a
          document of its own — so the layout's scripts run and its styles are
          not sharing a page with the admin's. */}
      {preview.open && state.preview_url && (
        <Card className="mb-5 gap-0 overflow-hidden rounded-lg p-0 shadow-sm">
            {/* No window dots here: the rendered preview draws its own
                (`.eventful_preview_header`), and two sets stacked one above
                the other read as two windows. */}
            <div className="flex items-center gap-2 border-b border-border bg-muted/40 px-3 py-2">
              <h2 className="m-0 shrink-0 text-sm font-semibold text-foreground">
                {__("Preview", "eventful")}
              </h2>

              {/* Which width the layout is being judged at. A grid that
                  collapses to one column on a phone is a thing you have to
                  see, and the editor column is not a width any visitor has. */}
              <ButtonGroup
                role="radiogroup"
                aria-label={__("Preview width", "eventful")}
                className="mx-auto"
              >
                {PREVIEW_DEVICES.map((device) => {
                  const Icon = device.icon;
                  const active = previewDevice === device.key;
                  return (
                    <ButtonGroupItem
                      key={device.key}
                      size="icon"
                      role="radio"
                      aria-checked={active}
                      selected={active}
                      onClick={() => setPreviewDevice(device.key)}
                      title={device.label}
                    >
                      <Icon className="size-4" />
                    </ButtonGroupItem>
                  );
                })}
              </ButtonGroup>

              <div className="flex shrink-0 items-center gap-1">
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  className="size-7"
                  title={__("Refresh preview", "eventful")}
                  onClick={refreshPreview}
                  disabled={preview.loading}
                >
                  <RefreshCw
                    className={cn("size-4", preview.loading && "animate-spin")}
                  />
                </Button>
                <Button
                  asChild
                  variant="ghost"
                  size="icon"
                  className="size-7"
                  title={__("Open in new tab", "eventful")}
                >
                  <a href={previewSrc} target="_blank" rel="noreferrer">
                    <ExternalLink className="size-4" />
                  </a>
                </Button>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  className="size-7"
                  title={__("Hide preview", "eventful")}
                  onClick={() => setPreview((p) => ({ ...p, open: false }))}
                >
                  <EyeOff className="size-4" />
                </Button>
              </div>
            </div>

            <div className="flex justify-center bg-[#f1f1f1] dark:bg-background">
              <iframe
                key={previewKey}
                title={__("Preview", "eventful")}
                src={previewSrc}
                className="h-[70vh] border-0 bg-white transition-[width] duration-200 dark:bg-background"
                style={{
                  width:
                    PREVIEW_DEVICES.find((d) => d.key === previewDevice)
                      ?.width || "100%",
                  maxWidth: "100%",
                }}
              />
            </div>
          </Card>
        )}
      <div className="flex flex-col gap-5 lg:flex-row lg:items-start">
        {/* Main column */}
        <div className="min-w-0 flex-1 space-y-5">
          <Card className="gap-0 overflow-hidden rounded-lg p-0 shadow-sm">
            <div className="border-b px-5 py-4 border-border">
              <Label
                htmlFor="ep-layout-title"
                className="mb-2 block text-sm font-medium"
              >
                {__("Layout title", "eventful")}
              </Label>
              <Input
                id="ep-layout-title"
                value={state.post.title}
                onChange={(e) => setTitle(e.target.value)}
                placeholder={__("e.g. Homepage event grid", "eventful")}
                // Full width: the row is its own block now that the branding
                // band below it is gone, and a long layout name should be
                // readable without scrolling the field.
                className="h-10 w-full text-base font-medium"
              />
            </div>

            {/* Layout — the primary choice, and the one every option below it
                depends on. It sits directly on the page rather than behind a
                tab of its own, so the page reads as one decision followed by
                its settings.

                `row-full` rather than the split row the options use: the
                controls here are grids of layout tiles, which want the whole
                width rather than the column left over beside a label. Not
                `sectioned` either — that wraps its fields in a bordered box,
                and this already sits inside one. */}
            <div>
              {layoutSections.map((section) => (
                <div key={section.id}>
                  {section.title && (
                    <h2 className="m-0 border-b px-5 pb-4 pt-5 text-base font-semibold text-foreground">
                      {section.title}
                    </h2>
                  )}
                  <FieldRenderer
                    fields={section.fields || []}
                    values={merged}
                    onChange={setField}
                    variant="row-full"
                  />
                </div>
              ))}
            </div>
          </Card>

          {/* View Options — beneath the layout, not beside it. Its own sections
              are tabs because there are seven of them and they are peers of one
              another; the layout above is not one of those peers. */}
          {visibleSections.length > 0 && (
            <Card className="gap-0 overflow-hidden rounded-lg p-0 shadow-sm">
              <div className="border-b px-5 pt-4 border-border">
                <div
                  role="tablist"
                  aria-label={__("View Options", "eventful")}
                  className="-mb-px flex flex-wrap gap-1 overflow-x-auto"
                >
                  {visibleSections.map((section, i) => {
                    const Icon = sectionTabIcon(section.title);
                    const active = i === sectionIndex;
                    return (
                      <button
                        key={section.id}
                        type="button"
                        role="tab"
                        aria-selected={active}
                        onClick={() => selectSection(i)}
                        className={cn(
                          "inline-flex shrink-0 cursor-pointer items-center gap-2 whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-medium transition-colors",
                          active
                            ? "border-primary text-foreground"
                            : "border-transparent text-muted-foreground hover:text-foreground",
                        )}
                      >
                        {Icon && <Icon className="size-4 shrink-0" />}
                        {section.title}
                      </button>
                    );
                  })}
                </div>
              </div>

              {/* Full-bleed: the rows carry their own padding and the rule
                  between them should meet the card's edges, so the body does
                  not add any of its own. */}
              <div>
                {openSection ? (
                  <FieldRenderer
                    fields={openSection.fields || []}
                    values={merged}
                    onChange={setField}
                    variant="row"
                  />
                ) : (
                  <p className="m-0 px-5 py-5 text-sm text-muted-foreground">
                    {__("This section has no settings.", "eventful")}
                  </p>
                )}
              </div>
            </Card>
          )}

        </div>

        {/* Sidebar. Sticky so Save stays reachable from anywhere in what is a
            very long form. */}
        {/* Sidebar. One card: the preview controls, what the layout's state
            is, how to place it, and the actions that commit or discard —
            everything you do to the record as a whole, in the order you reach
            for it. Sticky so those actions stay in view down a long form. */}
        <aside className="w-full shrink-0 lg:sticky lg:top-25 lg:w-80">
          {/* `bodyClassName="p-0"`: the card's two regions pad themselves,
              because only the upper one scrolls — see `.ep-editor-sticky` in
              index.css, which pins the footer to the card's bottom edge. */}
          <SectionCard bodyClassName="p-0" className="ep-editor-sticky">
            <div className="ep-editor-sticky-scroll flex flex-col gap-4 p-5">
              {/* The inline preview's toggle. Its label follows what pressing
                  it will actually do: refresh when there are unsaved edits to
                  show, otherwise open or close the pane. */}
              <Button
                type="button"
                className="w-full"
                onClick={() =>
                  preview.open && !dirty
                    ? setPreview((p) => ({ ...p, open: false }))
                    : refreshPreview()
                }
                disabled={preview.loading}
              >
                {preview.loading ? (
                  <RefreshCw className="animate-spin" />
                ) : dirty ? (
                  <RefreshCw />
                ) : preview.open ? (
                  <EyeOff />
                ) : (
                  <Eye />
                )}
                {dirty
                  ? __("Update Preview", "eventful")
                  : preview.open
                    ? __("Hide Preview", "eventful")
                    : __("Show Preview", "eventful")}
              </Button>

              {/* Opens the layout on a page of its own. The link carries a
                  nonce, and the screen it opens shows the editor's unsaved
                  state once the preview has been refreshed at least once —
                  otherwise the layout as last saved. */}
              {state.preview_url && (
                <Button asChild variant="secondary" className="w-full">
                  <a href={previewSrc} target="_blank" rel="noreferrer">
                    <ExternalLink />
                    {__("Open preview in new tab", "eventful")}
                  </a>
                </Button>
              )}

              <SummaryList>
                <SummaryItem>
                  <SummaryLabel>
                    <span id="evf-layout-status-label">{__("Status", "eventful")}</span>
                    <SummaryHint
                      content={__(
                        "Only a published layout renders where its shortcode is used. Draft and Pending are private edits; Private is visible to administrators only.",
                        "eventful",
                      )}
                    />
                  </SummaryLabel>
                  <SummaryValue>
                    <Select value={state.post.status} onValueChange={setStatus}>
                      <SelectTrigger
                        id="evf-layout-status"
                        aria-labelledby="evf-layout-status-label evf-layout-status"
                        className="w-full border-0 shadow-none"
                      >
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent align="end">
                        <SelectItem value="publish">
                          {__("Published", "eventful")}
                        </SelectItem>
                        <SelectItem value="draft">
                          {__("Draft", "eventful")}
                        </SelectItem>
                        <SelectItem value="private">
                          {__("Private", "eventful")}
                        </SelectItem>
                      </SelectContent>
                    </Select>
                  </SummaryValue>
                </SummaryItem>
              </SummaryList>

              {/* How the layout is placed is part of publishing it, so the
                  shortcode belongs in this card rather than in one of its own
                  further down the column. A layout has no shortcode until it
                  has an id. */}
              {!isNew && state.shortcode && (
                <div className="flex flex-col gap-2 border-t pt-4">
                  <p className="m-0 text-xs text-muted-foreground">
                    {__(
                      "To display this layout anywhere, paste this into a post, page, widget or block editor.",
                      "eventful",
                    )}
                  </p>
                  <div className="flex items-center gap-1.5">
                    <code className="flex-1 truncate rounded-md border bg-muted/50 px-2 py-1.5 font-mono text-xs text-foreground size-9 flex items-center justify-center">
                      {state.shortcode}
                    </code>
                    <Button
                      type="button"
                      variant="outline"
                      size="icon"
                      className="shrink-0"
                      onClick={copyShortcode}
                      title={__("Copy shortcode", "eventful")}
                    >
                      {copied ? <Check className="text-green-600" /> : <Copy />}
                    </Button>
                  </div>
                </div>
              )}
            </div>

            <Separator />

            <div className="flex flex-wrap items-center justify-between gap-3 p-5">
              {/* Deleting the layout sits with the other things you do to the
                  record as a whole, at the opposite end of the row from the
                  actions that keep it. */}
              {!isNew ? (
                <button
                  type="button"
                  onClick={() => setConfirmTrash(true)}
                  className="cursor-pointer bg-transparent p-0 text-sm font-medium text-destructive hover:underline"
                >
                  {ep.trashOff ? __("Delete permanently", "eventful") : __("Move to Trash", "eventful")}
                </button>
              ) : (
                <span />
              )}
              <div className="ml-auto flex items-center gap-2">
                {/* Disabled until something has actually changed, so it reads
                    as "there is nothing to discard" rather than as a button
                    that does nothing. */}
                <Button
                  variant="outline"
                  size="sm"
                  onClick={reset}
                  disabled={saving || !dirty}
                  title={__("Discard unsaved changes", "eventful")}
                >
                  {__("Reset", "eventful")}
                </Button>
                <Button onClick={save} disabled={saving} size="sm">
                  {saving
                    ? __("Saving…", "eventful")
                    : isNew
                      ? __("Publish", "eventful")
                      : __("Update", "eventful")}
                </Button>
              </div>
            </div>
          </SectionCard>
        </aside>
      </div>

      <ConfirmDialog
        open={confirmTrash}
        onOpenChange={setConfirmTrash}
        onConfirm={trash}
        title={ep.trashOff ? __("Delete permanently?", "eventful") : __("Move this layout to the trash?", "eventful")}
        confirmLabel={ep.trashOff ? __("Delete permanently", "eventful") : __("Move to trash", "eventful")}
        description={
          ep.trashOff
            ? __("Any page using its shortcode will stop showing events. This cannot be undone.", "eventful")
            : __("Any page using its shortcode will stop showing events. You can restore it from the Trash tab.", "eventful")
        }
      />
    </div>
  );
}
