import { useEffect, useMemo, useRef, useState } from "react";
import { useSearchParams } from "react-router-dom";
import {
  Check,
  PanelLeft,
  Save,
  RotateCcw,
  EllipsisVertical,
} from "lucide-react";

import { Card, CardContent } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { safeJson } from "@/lib/utils";
import { UpgradeOverlay } from "@/components/ProGate";
import FieldRenderer from "@/components/fields/FieldRenderer";
import SettingsRail from "@/components/layout/SettingsRail";
import { buildModel, readSectionParam } from "@/lib/settingsRailModel";
import { useSaveShortcut } from "@/hooks/useSaveShortcut";
import { useToast } from "@/hooks/use-toast";
import { __ } from "@/lib/i18n";

const ep = window.eventfulAdmin || {};

/* The settings sidebar, inlined into the page by PHP (SettingsRest::nav_tree)
   with every field stripped out. Seeding `schema` from it lets the rail, the
   section eyebrow and the panel title paint with the rest of the admin chrome
   instead of a network round-trip later — GET /settings then replaces it with
   the same tree carrying the fields. Absent (an older PHP side, a build served
   without it) it is simply empty, and the screen falls back to the full-card
   skeleton it showed before. */
const navBootstraps = {
  settings: Array.isArray(ep.settingsNav) ? ep.settingsNav : [],
  "replace-layout": Array.isArray(ep.replaceLayoutNav) ? ep.replaceLayoutNav : [],
};

/* ── Auto-save ────────────────────────────────────────────────────────────
   A field saves itself the moment it changes when two things hold: its value
   is committed by one deliberate action (a switch flipped, an option picked)
   rather than typed a character at a time, and the field carries no
   `dependency` of its own. A dependent field is one step of a group the
   seller is still assembling — the credentials under "Enable Escrow", say —
   so those keep the Save button, which commits the group as a unit. Being a
   dependency *parent* is no obstacle: "Show related domains" auto-saves and
   simply reveals its own dependents. */

// Committed in a single click.
const INSTANT_AUTOSAVE_TYPES = new Set([
  "switcher",
  "checkbox",
  "select",
  "button_set",
  "radio",
  "image_select",
]);

// Also click-committed, but reachable by dragging or press-and-hold, which
// emits a change per step. Saved once the value stops moving.
const SETTLED_AUTOSAVE_TYPES = new Set(["spinner", "slider", "color"]);

// How long a settled-type field must hold still before it saves.
const AUTOSAVE_SETTLE_MS = 600;

/**
 * Whether two field values are the same as far as saving is concerned.
 * Compared structurally because a multi-select holds an array.
 */
function sameValue(a, b) {
  if (a === b) return true;
  return JSON.stringify(a ?? null) === JSON.stringify(b ?? null);
}


/** The destinations of a rail, in the shape resolveSectionId reads. */
function sharedPanels(rail) {
  return rail.flatMap((n) =>
    n.type === "group" ? (n.children || []) : n.type === "item" ? [n] : [],
  );
}

/**
 * Resolve a requested section id to a real panel id. Accepts either a panel id
 * directly, or the id of a rail GROUP or LABEL (e.g. "payments") — in which
 * case its first child panel is used (e.g. Payments → Escrow Settings).
 *
 * Labels count here as well as groups. A flattened area keeps its own id on the
 * caption precisely so that links written before it was flattened — the
 * "configure payments" link in the offer drawer, a bookmarked ?section=payments
 * — still land on one of its sections rather than nothing at all.
 */
function resolveSectionId(requested, panels, rail) {
  if (!requested) return null;
  if (panels.some((p) => p.id === requested)) return requested;
  const parent = rail.find(
    (r) => (r.type === "group" || r.type === "label") && r.id === requested,
  );
  if (parent && parent.children?.length) return parent.children[0].id;
  return null;
}

/**
 * A schema-driven, option-backed settings screen.
 *
 * Both option screens in the admin — Settings and Replace Layout — are the same
 * thing: a REST endpoint that returns `{schema, values}` and accepts `{values}`
 * back. They differ only in which endpoint that is and what the screen is
 * called, so they are one component configured twice rather than two files that
 * would immediately start drifting.
 *
 * @param {object} props
 * @param {string} props.endpoint  REST path under the plugin namespace,
 *                                 e.g. "/settings".
 * @param {string} props.navKey    Which inlined nav tree to paint from before
 *                                 the fetch lands ("settings" | "replace-layout").
 * @param {string} props.storageKey Where the last-opened section is remembered.
 * @param {Array}  [props.sharedRail] A rail drawn in place of this screen's own,
 *                                 when one rail spans several option screens
 *                                 (Settings + Replace Layout, pages/Settings.jsx).
 *                                 Picking an entry this screen does not own only
 *                                 writes `?section=`; the page then swaps screens.
 */
export default function SettingsScreen({
  endpoint = "/settings",
  navKey = "settings",
  storageKey = "eventful_settings_active_section",
  sharedRail = null,
  // A screen whose whole feature is Pro-only. The settings still render — so
  // the reader can see what they would get — but blurred under an upgrade card,
  // and with nothing to save.
  locked = false,
  lockedDescription = "",
  // Shown in the toolbar when the active panel has no title of its own.
  title = "",
}) {
  const bootstrapNav = navBootstraps[navKey] || [];
  const SETTINGS_TAB_KEY = storageKey;
  const { toast } = useToast();
  const [schema, setSchema] = useState(bootstrapNav);
  const [values, setValues] = useState({});
  const [initial, setInitial] = useState({});
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState(false);
  // Server-side rejections, keyed by field id. Rendered against the control
  // that caused them rather than as a toast, so on a long settings screen the
  // message arrives where the fix has to be made.
  const [fieldErrors, setFieldErrors] = useState({});
  const [active, setActive] = useState(null);
  const [searchParams, setSearchParams] = useSearchParams();

  /* Pull the schema and the stored values from the server. Runs on mount, and
     again after an import writes settings underneath this screen. */
  const loadSettings = ({ silent = false } = {}) => {
    if (!silent) setLoading(true);

    // The page already carried this screen's first payload (see
    // Assets::inline_data()), so the opening render costs no request at all —
    // a REST call is a whole WordPress bootstrap, and the screen would sit
    // blank until it returned.
    //
    // Taken once and then dropped: it is a snapshot from page-render time, so
    // leaving it in place would let a later remount — after a save, or after
    // navigating away and back — restore values the user has since changed.
    // Every load after the first goes to the server as before.
    const preloaded = ep.bootstrap && ep.bootstrap[endpoint];
    if (preloaded && !silent) {
      delete ep.bootstrap[endpoint];
      setSchema(preloaded.schema || []);
      setValues(preloaded.values || {});
      setInitial(preloaded.values || {});
      setFieldErrors({});
      setSaved(false);
      setLoading(false);
      return Promise.resolve(true);
    }

    return fetch(`${ep.restUrl}${endpoint}`, { headers: { "X-WP-Nonce": ep.nonce } })
      .then((r) => {
        if (!r.ok) throw new Error();
        return r.json();
      })
      .then((d) => {
        setSchema(d.schema || []);
        setValues(d.values || {});
        setInitial(d.values || {});
        setFieldErrors({});
        setSaved(false);
        setLoading(false);
        return true;
      })
      .catch(() => {
        // A failed refresh must not blank a screen that is already working —
        // only the first load has nothing to fall back on.
        if (!silent) setError(true);
        setLoading(false);
        return false;
      });
  };

  useEffect(() => {
    loadSettings();
  }, []);

  const { panels, rail: ownRail } = useMemo(() => buildModel(schema), [schema]);
  const rail = sharedRail || ownRail;

  // The URL `?section=` is the source of truth for the active tab. This effect
  // keeps `active` in sync with it — covering initial load, deep links (e.g.
  // Payments → Escrow Settings) and browser back/forward. When the URL has no
  // valid section, fall back to the last-opened (localStorage) or first tab and
  // write it back to the URL so every tab always has its own unique permalink.
  useEffect(() => {
    if (!panels.length) return;
    const requested = readSectionParam(searchParams);
    const resolved = resolveSectionId(requested, panels, ownRail);
    // A section of the shared rail that another screen owns: the page is
    // about to swap to that screen, so leave the URL alone.
    if (!resolved && sharedRail && resolveSectionId(requested, sharedPanels(sharedRail), sharedRail)) return;
    if (resolved) {
      setActive((cur) => (cur === resolved ? cur : resolved));
      return;
    }
    let stored = null;
    try {
      stored = localStorage.getItem(SETTINGS_TAB_KEY);
    } catch {
      stored = null;
    }
    const initial =
      stored && panels.some((p) => p.id === stored) ? stored : panels[0].id;
    setActive((cur) => (cur === initial ? cur : initial));
    setSearchParams(
      (prev) => {
        const next = new URLSearchParams(prev);
        next.set("section", initial);
        return next;
      },
      { replace: true },
    );
  }, [SETTINGS_TAB_KEY, panels, ownRail, sharedRail, searchParams, setSearchParams]);

  const selectSection = (id) => {
    try {
      localStorage.setItem(SETTINGS_TAB_KEY, id);
    } catch {
      /* ignore storage failures (private mode, etc.) */
    }
    // Push the tab into the URL (?section=) so each tab has a unique, shareable
    // permalink and browser back/forward steps through tabs. `active` then syncs
    // from the URL via the effect above; set it here too for an instant switch.
    // (Not for a section of another screen: the page swaps to that screen.)
    if (panels.some((p) => p.id === id)) setActive(id);
    setSearchParams(
      (prev) => {
        const next = new URLSearchParams(prev);
        next.set("section", id);
        return next;
      },
      { replace: false },
    );
  };

  const dirty = useMemo(
    () => JSON.stringify(values) !== JSON.stringify(initial),
    [values, initial],
  );

  // Which fields save themselves, and how — see the type sets above. Built
  // from the schema rather than a hand-kept list of ids so a field added to a
  // section behaves like its neighbours without anyone remembering to come
  // back here. Only top-level panel fields qualify: the children of a
  // field_group or a repeater are parts of one composite value, not settings
  // in their own right.
  const autoSaveModes = useMemo(() => {
    const modes = {};
    panels.forEach((panel) => {
      (panel.fields || []).forEach((field) => {
        if (!field.id) return;
        // A schema `autosave` flag overrides the rule either way — see the
        // Escrow credential fields, which are checked against Escrow.com as a
        // set and so must be saved together rather than one at a time.
        if (field.autosave === false) return;
        if (field.dependency && field.autosave !== true) return;
        if (INSTANT_AUTOSAVE_TYPES.has(field.type)) modes[field.id] = "instant";
        else if (SETTLED_AUTOSAVE_TYPES.has(field.type))
          modes[field.id] = "settled";
      });
    });
    return modes;
  }, [panels]);

  // Pending saves for settled-type fields, keyed by field id.
  const settleTimers = useRef({});

  useEffect(() => {
    const timers = settleTimers.current;
    return () => {
      Object.values(timers).forEach(clearTimeout);
    };
  }, []);

  // The confirmation names what was saved, so a switch flipped in passing is
  // still identifiable a second later — see lib/recordLabels. A response
  // carrying a notice of its own (credentials verified, or
  // saved-but-unverifiable) says that instead: it already confirms the save,
  // and stacking both would put two toasts on screen for one action.
  const notifySaved = (payload) => {
    if (payload?.notice?.message) {
      toast({
        title:
          payload.notice.type === "success"
            ? __("Verified", "eventful")
            : __("Saved with a warning", "eventful"),
        description: payload.notice.message,
        variant: payload.notice.type === "success" ? "default" : "destructive",
        duration: payload.notice.type === "success" ? 5000 : 12000,
      });
      return;
    }
    toast({
      title: __("Success", "eventful"),
      description: __("Setting has been saved.", "eventful"),
    });
  };

  /* Persist one field on its own. The endpoint merges what it is given into
     the stored option, so the payload is just this field — a half-typed API
     key elsewhere on the page is not swept along with a switch being
     flipped, and the response is not allowed to overwrite it either. */
  const saveField = (id, val) => {
    setSaving(true);
    fetch(`${ep.restUrl}${endpoint}`, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-WP-Nonce": ep.nonce },
      body: JSON.stringify({ values: { [id]: val } }),
    })
      .then(async (r) => {
        const payload = await safeJson(r);

        if (r.status === 422 && payload) {
          setFieldErrors((prev) => ({ ...prev, ...(payload.errors || {}) }));
          toast({
            title: __("Not saved", "eventful"),
            description:
              payload.message ||
              __("Some settings could not be saved.", "eventful"),
            variant: "destructive",
          });
          return;
        }

        if (!r.ok || !payload) throw new Error();

        // Only this field's baseline moves, so the Save button still reflects
        // whatever else is genuinely unsaved. The stored value comes back from
        // the server because sanitizing can normalise what was sent.
        const stored = payload.values?.[id] !== undefined ? payload.values[id] : val;
        setValues((prev) =>
          sameValue(prev[id], val) ? { ...prev, [id]: stored } : prev,
        );
        setInitial((prev) => ({ ...prev, [id]: stored }));
        notifySaved(payload);
      })
      .catch(() =>
        toast({
          title: __("Error", "eventful"),
          description: __("Failed to save settings.", "eventful"),
          variant: "destructive",
        }),
      )
      .finally(() => setSaving(false));
  };

  const setField = (id, val) => {
    setValues((prev) => ({ ...prev, [id]: val }));
    setSaved(false);
    // Editing a rejected field clears its message: the objection was to the
    // old value, and leaving it there makes a corrected field still look wrong.
    setFieldErrors((prev) => {
      if (!(id in prev)) return prev;
      const next = { ...prev };
      delete next[id];
      return next;
    });

    const mode = autoSaveModes[id];
    if (!mode) return;

    // Re-picking the option a field already holds is not a change worth a
    // request. `initial` is the last value the server confirmed.
    const pending = settleTimers.current[id];
    if (!pending && sameValue(initial[id], val)) return;

    if (mode === "instant") {
      saveField(id, val);
      return;
    }

    if (pending) clearTimeout(pending);
    settleTimers.current[id] = setTimeout(() => {
      delete settleTimers.current[id];
      // The drag may have ended back where it started.
      if (sameValue(initial[id], val)) return;
      saveField(id, val);
    }, AUTOSAVE_SETTLE_MS);
  };

  const saveValues = (vals) => {
    setSaving(true);
    setFieldErrors({});
    fetch(`${ep.restUrl}${endpoint}`, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-WP-Nonce": ep.nonce },
      body: JSON.stringify({ values: vals }),
    })
      .then(async (r) => {
        const payload = await safeJson(r);

        // A validation rejection is not a failed request — it is the server
        // answering. The entered values are deliberately left untouched so the
        // seller can correct one field rather than retype the whole section.
        if (r.status === 422 && payload) {
          const errs = payload.errors || {};
          setFieldErrors(errs);

          // Ctrl+S saves from any section, so the rejected field may be one
          // the seller cannot currently see. Move to it — a message rendered
          // under a control on a hidden panel is no message at all.
          const firstBadField = Object.keys(errs)[0];
          if (firstBadField) {
            const panel = panels.find((p) =>
              (p.fields || []).some((f) => f.id === firstBadField),
            );
            if (panel && panel.id !== active) selectSection(panel.id);
          }

          toast({
            title: __("Not saved", "eventful"),
            description:
              payload.message ||
              __("Some settings could not be saved.", "eventful"),
            variant: "destructive",
          });
          return;
        }

        if (!r.ok || !payload) throw new Error();

        setValues(payload.values || vals);
        setInitial(payload.values || vals);
        setSaved(true);
        setTimeout(() => setSaved(false), 3000);
        notifySaved(payload);
      })
      .catch(() =>
        toast({
          title: __("Error", "eventful"),
          description: __("Failed to save settings.", "eventful"),
          variant: "destructive",
        }),
      )
      .finally(() => setSaving(false));
  };

  const save = () => saveValues(values);

  // Ctrl/Cmd+S saves from anywhere on the page.
  // Held off until the values are in: with the nav painting before them, the
  // screen now looks ready to save a beat before there is anything to save.
  useSaveShortcut(save, saving || loading);

  // A rail with one destination navigates nowhere: Replace Layout has a single
  // section, so the sidebar was a list whose only entry was the page already on
  // screen, plus the vertical rule and 260px it cost. Those screens get the
  // content column on its own.
  //
  // Keyed on the panel count rather than on which screen this is, so a section
  // added to Replace Layout brings the rail back by itself — and so Settings
  // never has to know it is the one that keeps it.
  //
  // `!== 1` rather than `> 1`: zero panels means the schema has not arrived
  // yet, and hiding the rail there would make a multi-section screen paint
  // once without it and then jump.
  const showRail = !!sharedRail || panels.length !== 1;

  const activePanel = panels.find((p) => p.id === active);

  // The group owning the active panel, if any — the breadcrumb kicker above
  // the panel's own title ("Payments / Escrow Settings"). A top-level panel
  // that belongs to no group (e.g. License) has no kicker of its own.
  // The eyebrow above the panel title. Labels count as well as groups, so a
  // flattened area still names itself over its sections — the caption is the
  // only thing left in the rail saying they belong together.
  const activeGroup = rail.find(
    (r) =>
      (r.type === "group" || r.type === "label") &&
      r.children?.some((c) => c.id === active),
  );

  /* Reset the fields in the CURRENT section to their schema defaults and
     immediately save — no separate "Save Settings" click required. */
  const resetSection = () => {
    if (!activePanel) return;
    if (
      !window.confirm(
        __("Reset this section to its default values?", "eventful"),
      )
    )
      return;
    const next = { ...values };
    (activePanel.fields || []).forEach((f) => {
      if (f.id) next[f.id] = f.default ?? "";
    });
    setValues(next);
    saveValues(next);
  };

  const [mobileOpen, setMobileOpen] = useState(false);

  /* The field column's placeholder. Only the fields are ever missing at this
     point — the nav and the panel title come from the inlined tree — so the
     skeleton is scoped to them rather than thrown over the whole card. */
  const fieldSkeleton = (
    <div className="mx-auto flex w-full max-w-400 flex-col gap-6">
      {Array.from({ length: 5 }).map((_, i) => (
        <div key={i} className="flex flex-col gap-2">
          <Skeleton className="h-3 w-40" />
          <Skeleton className="h-9 w-full max-w-md rounded-md" />
        </div>
      ))}
    </div>
  );

  // Nothing inlined and nothing fetched yet: there is no nav to draw, so the
  // placeholder stands in for the card as a whole.
  if (loading && !panels.length) {
    return (
      <div className="">
        <Card className="overflow-clip rounded-none p-0">
          <div className="flex flex-col">
            <div className="flex min-h-15.25 items-center border-b border-border px-4 py-2">
              <Skeleton className="h-4 w-32" />
            </div>
            <div className="p-5">{fieldSkeleton}</div>
          </div>
        </Card>
      </div>
    );
  }

  if (error) {
    return (
      <div className="">
        <Card className="border-destructive/30 bg-destructive/5">
          <CardContent className="text-sm text-destructive">
            {__(
              "Failed to load settings. Please refresh.",
              "eventful",
            )}
          </CardContent>
        </Card>
      </div>
    );
  }

  const isLicensePanel = activePanel?.fields?.some((f) => f.type === "license");
  // Held back while the fields are still in flight, when there is not yet
  // anything for Save to write or for Reset to overwrite.
  const showButtons = !loading && !isLicensePanel && !locked;

  const actionButtons = (
    <div className="flex flex-wrap items-center gap-2">
      <Button
        type="button"
        onClick={save}
        disabled={saving || (!dirty && !saved)}
        className="min-w-25"
      >
        {saved ? <Check /> : <Save />}
        {saving
          ? __("Saving…", "eventful")
          : saved
            ? __("Saved", "eventful")
            : __("Save", "eventful")}
      </Button>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button
            type="button"
            variant="outline"
            size="icon"
            disabled={saving}
            aria-label={__("More actions", "eventful")}
          >
            <EllipsisVertical />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="w-52">
          <DropdownMenuItem
            variant="destructive"
            onSelect={resetSection}
          >
            <RotateCcw />
            {__("Reset this section", "eventful")}
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>
    </div>
  );

  return (
    // `ep-settings-shell` (index.css) pins this to exactly the viewport
    // height below the admin bar and app header, with `overflow: hidden` — so
    // the PAGE itself never scrolls. The sidebar and the content column below
    // are then each their own scroll region (FluentCart's settings screen
    // does the same: the sidebar and the wp-admin bar never move, only the
    // fields under the toolbar do), rather than one long page where a sticky
    // sidebar rides along.
    <div className="ep-settings-shell">
      {/* `rounded-none`: this card sits flush against the WP admin chrome —
          no page padding around it (see the outer div above) — so any
          rounding on it would show as a stray curve with nothing around to
          justify it, instead of reading as a floating card. */}
      <Card className="relative h-full overflow-clip rounded-none p-0">
        <div className="flex h-full items-stretch">
          {showRail && (
            <SettingsRail
              rail={rail}
              active={active}
              onSelect={selectSection}
              mobileOpen={mobileOpen}
              setMobileOpen={setMobileOpen}
            />
          )}

          {/* ── Content ──────────────────────────────── */}
          {/* `bg-background`, not `bg-card`: Darkify's page area behind the
              section cards is the app's muted background, not white — the
              toolbar strip below is the one part of this column that stays
              `bg-card`, matching Darkify's white toolbar over a grey page. A
              flex column of its own: the toolbar stays put (`shrink-0`) and
              only the scroll region below it moves — the sidebar (a sibling,
              not an ancestor) is never part of this scroll, which is what
              keeps it visually fixed while the fields scroll. */}
          <div className="flex h-full min-w-0 flex-1 flex-col bg-background">
            {activePanel && (
              <div className="flex min-h-15.25 shrink-0 flex-wrap items-center justify-between gap-3 border-b border-border bg-card px-4 py-2">
                <div className="flex items-center gap-2">
                  {/* Opens the rail on a narrow screen — and only exists
                      where there is a rail to open. */}
                  {showRail && (
                    <button
                      type="button"
                      onClick={() => setMobileOpen(true)}
                      aria-label={__("Open sections", "eventful")}
                      className="flex cursor-pointer items-center gap-1.5 rounded-lg border border-input bg-card px-2.5 py-1.5 text-sm font-medium text-foreground transition-colors hover:bg-accent md:hidden"
                    >
                      <PanelLeft className="size-4" />
                    </button>
                  )}
                  <div className="flex min-w-0 flex-col">
                    {activeGroup && (
                      <span className="text-[11px] font-medium uppercase leading-none tracking-wide text-muted-foreground">
                        {activeGroup.title}
                      </span>
                    )}
                    <h2 className="m-0 mt-0.5 truncate text-sm font-semibold text-foreground 2xl:text-base">
                      {activePanel.title || title}
                    </h2>
                  </div>
                </div>
                {showButtons && actionButtons}
              </div>
            )}
            {activePanel && (
              <div className="ep-scroll-hidden min-h-0 flex-1 overflow-y-auto">
                <div className="mx-auto w-full max-w-5xl p-5 pb-10">
                  {loading ? (
                    fieldSkeleton
                  ) : locked ? (
                    <UpgradeOverlay description={lockedDescription}>
                      <FieldRenderer
                        fields={activePanel.fields || []}
                        values={values}
                        onChange={setField}
                        variant="row-full"
                        errors={fieldErrors}
                        sectioned
                      />
                    </UpgradeOverlay>
                  ) : (
                    <FieldRenderer
                      fields={activePanel.fields || []}
                      values={values}
                      onChange={setField}
                      variant="row-full"
                      errors={fieldErrors}
                      sectioned
                    />
                  )}
                </div>
              </div>
            )}
          </div>
        </div>
      </Card>
    </div>
  );
}
