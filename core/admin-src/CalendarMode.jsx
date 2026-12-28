/**
 * Calendar Mode: who manages the events (The Events Calendar, or Eventful
 * itself), and the move between them: check → preview → backup → copy →
 * verify and switch → deactivate The Events Calendar. Also returning to The
 * Events Calendar, rolling back, the paused state (off switch) and the
 * diagnostic report. Same rules as the classic page (`&legacy=1`).
 */
import { useEffect, useRef, useState } from "react";
import {
  AlertTriangle,
  ArrowRight,
  CalendarCheck,
  CheckCircle2,
  CircleDashed,
  Download,
  ExternalLink,
  Loader2,
  PauseCircle,
  RotateCcw,
  Undo2,
  XCircle,
} from "lucide-react";

import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { useToast } from "@/hooks/use-toast";
import { cn } from "@/lib/utils";
import { __, _n, sprintf } from "@/lib/i18n";

import { api, useLoad } from "./lib";
import { Page, PageHeader, Section } from "./parts";

/** Full reload onto a route: menus and permissions change with the mode. */
function reloadTo(route) {
  const url = new URL(window.location.href);
  url.hash = `#/${route}`;
  window.location.assign(url.toString());
  window.location.reload();
}

function Stat({ label, value }) {
  return (
    <div className="rounded-md border border-border px-4 py-3">
      <div className="text-xs text-muted-foreground">{label}</div>
      <div className="text-lg font-semibold text-foreground">{value}</div>
    </div>
  );
}

function Counts({ counts }) {
  return (
    <div className="grid grid-cols-3 gap-3">
      <Stat label={__("Events", "eventful")} value={counts.events} />
      <Stat label={__("Venues", "eventful")} value={counts.venues} />
      <Stat label={__("Organizers", "eventful")} value={counts.organizers} />
    </div>
  );
}

function Notice({ tone = "info", icon: Icon, title, children }) {
  const tones = {
    info: "border-border bg-muted/40",
    warn: "border-amber-300 bg-amber-50 dark:border-amber-500/40 dark:bg-amber-500/10",
    error: "border-red-300 bg-red-50 dark:border-red-500/40 dark:bg-red-500/10",
    ok: "border-green-300 bg-green-50 dark:border-green-500/40 dark:bg-green-500/10",
  };
  return (
    <div role={tone === "error" ? "alert" : undefined} className={cn("flex gap-3 rounded-md border p-4 text-sm", tones[tone])}>
      {Icon && <Icon className="mt-0.5 size-4 shrink-0" />}
      <div className="flex min-w-0 flex-col gap-1">
        {title && <strong className="font-semibold text-foreground">{title}</strong>}
        {children}
      </div>
    </div>
  );
}

const STEP_LABELS = () => ({
  categories: __("Categories", "eventful"),
  venues: __("Venues", "eventful"),
  organizers: __("Organizers", "eventful"),
  events: __("Events", "eventful"),
  verify: __("Verify", "eventful"),
  switch: __("Switch", "eventful"),
  comments: __("Comments", "eventful"),
  slugs: __("Addresses", "eventful"),
  finish: __("Finish", "eventful"),
});

const KIND_LABELS = () => ({
  category: __("Categories", "eventful"),
  venue: __("Venues", "eventful"),
  organizer: __("Organizers", "eventful"),
  event: __("Events", "eventful"),
});

/** The run's steps, with the current one marked. */
function Steps({ run }) {
  const labels = STEP_LABELS();
  const at = run.steps.indexOf(run.step);
  const done = run.status === "done";
  return (
    <ol className="m-0 flex list-none flex-wrap gap-2 p-0">
      {run.steps.map((s, i) => {
        const state = done || i < at ? "done" : i === at ? "now" : "todo";
        return (
          <li
            key={s}
            className={cn(
              "inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs",
              state === "done" && "border-green-300 text-green-700 dark:text-green-400",
              state === "now" && "border-primary font-medium text-foreground",
              state === "todo" && "border-border text-muted-foreground",
            )}
          >
            {state === "done" ? <CheckCircle2 className="size-3.5" /> : state === "now" ? <Loader2 className="size-3.5 animate-spin" /> : <CircleDashed className="size-3.5" />}
            {labels[s] || s}
          </li>
        );
      })}
    </ol>
  );
}

/** The verification checks of the last run. */
function VerifyReport({ verify }) {
  if (!verify || !Array.isArray(verify.checks)) return null;
  return (
    <ul className="m-0 flex list-none flex-col gap-1.5 p-0 text-sm">
      {verify.checks.map((c, i) => (
        <li key={i} className="flex gap-2">
          {c.ok ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-green-600" /> : <XCircle className="mt-0.5 size-4 shrink-0 text-red-600" />}
          <span>
            {c.label}
            {c.detail ? <span className="text-muted-foreground"> — {c.detail}</span> : null}
          </span>
        </li>
      ))}
    </ul>
  );
}

/** Typed confirmation dialog (rollback, return). */
function ConfirmTyped({ open, onOpenChange, title, text, word, understood, confirmLabel, onConfirm, busy, destructive }) {
  const [typed, setTyped] = useState("");
  const [ok, setOk] = useState(false);
  useEffect(() => {
    if (open) {
      setTyped("");
      setOk(false);
    }
  }, [open]);
  const ready = (!word || typed.trim() === word) && ok;
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>{text}</DialogDescription>
        </DialogHeader>
        <label className="flex items-start gap-2 text-sm">
          <input type="checkbox" className="mt-0.5 size-4 accent-[var(--primary)]" checked={ok} onChange={(e) => setOk(e.target.checked)} />
          <span>{understood}</span>
        </label>
        {word && (
          <div className="flex flex-col gap-1.5">
            <label htmlFor="evf-typed" className="text-sm">
              {sprintf(/* translators: %s: word to type. */ __("Type %s to confirm.", "eventful"), word)}
            </label>
            <Input id="evf-typed" value={typed} onChange={(e) => setTyped(e.target.value)} autoComplete="off" />
          </div>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            {__("Cancel", "eventful")}
          </Button>
          <Button variant={destructive ? "destructive" : "default"} disabled={!ready || busy} onClick={onConfirm}>
            {confirmLabel}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/** Scan → preview → confirm, then start. */
function MoveWizard({ status, onStarted }) {
  const { toast } = useToast();
  const pre = useLoad(() => api("/admin/migration/preflight"), []);
  const [acks, setAcks] = useState([]);
  const [word, setWord] = useState("");
  const [busy, setBusy] = useState(false);
  const p = pre.data;

  if (pre.loading && !p) {
    return (
      <Section title={__("Checking your calendar data…", "eventful")}>
        <Skeleton className="h-24 w-full" />
      </Section>
    );
  }
  if (pre.error) {
    return <Notice tone="error" icon={XCircle} title={__("The check could not run.", "eventful")}>{pre.error.message}</Notice>;
  }

  const blocked = p.blockers.length > 0;
  const ackLabels = {
    backup: __("I have a recent backup of the database and can restore it.", "eventful"),
    theme: __("I have checked the theme warning above, or will fix it.", "eventful"),
    content: __("I have read the list of pages above that use The Events Calendar's shortcodes or blocks.", "eventful"),
  };
  const start = async () => {
    setBusy(true);
    try {
      await api("/admin/migration/start", { method: "POST", body: { ack: acks, confirm: word } });
      onStarted();
    } catch (e) {
      toast({ title: __("The move did not start", "eventful"), description: e.message, variant: "destructive" });
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <Section title={__("1. What will be copied", "eventful")}>
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
          <Stat label={__("Events", "eventful")} value={p.counts.events} />
          <Stat label={__("Venues", "eventful")} value={p.counts.venues} />
          <Stat label={__("Organizers", "eventful")} value={p.counts.organizers} />
          <Stat label={__("Categories", "eventful")} value={p.counts.categories} />
          <Stat label={__("Tags", "eventful")} value={p.counts.tags} />
        </div>
        {p.counts.events_skip > 0 && (
          <p className="m-0 text-sm text-muted-foreground">
            {sprintf(
              /* translators: %d: number of events. */
              _n("%d event in the trash or an unfinished draft is not copied.", "%d events in the trash or unfinished drafts are not copied.", p.counts.events_skip, "eventful"),
              p.counts.events_skip,
            )}
          </p>
        )}
        <p className="m-0 text-sm text-muted-foreground">
          {sprintf(
            /* translators: %s: the events address slug, e.g. "events". */
            __("Your calendar stays at /%s/. Event pages keep their addresses; any that must change get a permanent redirect.", "eventful"),
            p.events_slug,
          )}
        </p>
        <Notice icon={CalendarCheck}>
          {__("The Events Calendar's data is not changed. Eventful works on copies, checks every copy before it switches, and you can go back at any time.", "eventful")}
        </Notice>
      </Section>

      {(p.blockers.length > 0 || p.warnings.length > 0 || p.slugs.total > 0 || p.content.total > 0) && (
        <Section title={__("2. Check these first", "eventful")}>
          {p.blockers.map((b, i) => (
            <Notice key={`b${i}`} tone="error" icon={XCircle} title={__("This blocks the move", "eventful")}>
              {b.text}
            </Notice>
          ))}
          {p.warnings.map((w, i) => (
            <Notice key={`w${i}`} tone="warn" icon={AlertTriangle}>
              {w.text}
            </Notice>
          ))}
          {p.slugs.total > 0 && (
            <div className="text-sm">
              <strong>{__("Addresses that change (with a redirect):", "eventful")}</strong>
              <ul className="mt-1 mb-0 pl-5">
                {p.slugs.items.slice(0, 20).map((s, i) => (
                  <li key={i}>
                    {s.old_url} → <code>{s.new_slug}</code> <span className="text-muted-foreground">({s.title})</span>
                  </li>
                ))}
              </ul>
            </div>
          )}
          {p.content.total > 0 && (
            <div className="text-sm">
              <strong>{__("Pages that use The Events Calendar's shortcodes or blocks:", "eventful")}</strong>
              <ul className="mt-1 mb-0 pl-5">
                {p.content.items.slice(0, 30).map((c) => (
                  <li key={c.id}>
                    <a href={c.edit_url}>{c.title}</a> <span className="text-muted-foreground">{c.uses.join(", ")}</span>{" "}
                    <span className={c.result === "breaks" ? "text-red-600" : "text-green-700"}>
                      {c.result === "breaks" ? __("stops working", "eventful") : __("keeps working", "eventful")}
                    </span>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </Section>
      )}

      {!blocked && (
        <Section title={__("3. Confirm and move", "eventful")}>
          {p.acks.map((a) => (
            <label key={a} className="flex items-start gap-2 text-sm">
              <input
                type="checkbox"
                className="mt-0.5 size-4 accent-[var(--primary)]"
                checked={acks.includes(a)}
                onChange={(e) => setAcks(e.target.checked ? [...acks, a] : acks.filter((x) => x !== a))}
              />
              <span>{ackLabels[a] || a}</span>
            </label>
          ))}
          <div className="flex max-w-sm flex-col gap-1.5">
            <label htmlFor="evf-switch-word" className="text-sm">
              {sprintf(/* translators: %s: word to type. */ __("Type %s to start.", "eventful"), p.confirm)}
            </label>
            <Input id="evf-switch-word" value={word} autoComplete="off" onChange={(e) => setWord(e.target.value)} />
          </div>
          <div>
            <Button
              onClick={start}
              disabled={busy || !status.switch_enabled || word.trim() !== p.confirm || p.acks.some((a) => !acks.includes(a))}
            >
              {__("Copy, verify and switch to Eventful", "eventful")} <ArrowRight />
            </Button>
          </div>
        </Section>
      )}
    </>
  );
}

/** Loops `continue` while a run is in progress. */
function Progress({ status, onDone }) {
  const [s, setS] = useState(status);
  const [err, setErr] = useState("");
  const stop = useRef(false);
  useEffect(() => {
    stop.current = false;
    const loop = async () => {
      while (!stop.current) {
        try {
          const next = await api("/admin/migration/continue", { method: "POST" });
          setS(next);
          if (!next.in_progress) {
            onDone(next);
            return;
          }
        } catch (e) {
          setErr(e.message);
          return;
        }
      }
    };
    loop();
    return () => {
      stop.current = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
  const run = s.run;
  const rollback = run && run.mode === "rollback";
  return (
    <Section title={rollback ? __("Rolling back…", "eventful") : __("Copying and checking…", "eventful")}>
      {run && <Steps run={run} />}
      {run && run.counts && (
        <p className="m-0 text-sm text-muted-foreground">
          {Object.entries(run.counts)
            .filter(([k, v]) => v && typeof v === "object" && KIND_LABELS()[k])
            .map(([k, v]) => {
              const n = rollback ? v.deleted || 0 : (v.created || 0) + (v.updated || 0) + (v.unchanged || 0);
              return `${KIND_LABELS()[k]}: ${n}`;
            })
            .join(" · ")}
        </p>
      )}
      <p className="m-0 text-sm">
        {__("Keep this page open. The work runs a few seconds at a time; if you leave, it waits and continues when you come back.", "eventful")}
      </p>
      {err && (
        <Notice tone="error" icon={XCircle} title={__("It stopped", "eventful")}>
          {err}
        </Notice>
      )}
    </Section>
  );
}

export default function CalendarMode() {
  const { toast } = useToast();
  const st = useLoad(() => api("/admin/mode"), []);
  const [running, setRunning] = useState(false);
  const [dialog, setDialog] = useState("");
  const [busy, setBusy] = useState(false);
  const [moving, setMoving] = useState(false);
  const s = st.data;

  useEffect(() => {
    if (s && s.in_progress && s.switch_enabled) setRunning(true);
  }, [s]);

  const post = async (path, body, after) => {
    setBusy(true);
    try {
      const r = await api(path, { method: "POST", body });
      if (after) after(r);
      else st.reload();
      return r;
    } catch (e) {
      toast({ title: __("Nothing was changed", "eventful"), description: e.message, variant: "destructive" });
      return null;
    } finally {
      setBusy(false);
    }
  };

  if (!s) {
    return (
      <Page>
        <PageHeader title={__("Migrate from The Events Calendar", "eventful")} />
        {st.error ? <Notice tone="error" icon={XCircle}>{st.error.message}</Notice> : <Skeleton className="h-64 w-full rounded-lg" />}
      </Page>
    );
  }

  const standalone = s.provider === "standalone";
  const pending = s.provider === "pending";
  const run = s.run;
  const failed = run && run.status === "verify_failed";

  const header = (
    <PageHeader
      title={__("Migrate from The Events Calendar", "eventful")}
      subtitle={
        standalone
          ? __("Eventful manages your events, venues and organizers.", "eventful")
          : __("The Events Calendar manages your events and Eventful shows them. Move them to Eventful here: they are copied and checked first, The Events Calendar's data is never changed, and you can switch back at any time.", "eventful")
      }
    >
      {s.diagnostics_url && (
        <Button asChild variant="outline">
          <a href={s.diagnostics_url}>
            <Download /> {__("Download diagnostic report", "eventful")}
          </a>
        </Button>
      )}
    </PageHeader>
  );

  const finished = (r) => {
    st.setData(r);
    setRunning(false);
    if (r.provider === "standalone" && r.run && r.run.status === "done" && r.run.mode !== "rollback") {
      toast({ title: __("Done: Eventful now manages your calendar.", "eventful") });
    }
  };

  return (
    <Page>
      {header}
      <div className="flex flex-col gap-5">
        {!s.switch_enabled && (
          <Notice tone="warn" icon={PauseCircle} title={__("Moving is paused on this site", "eventful")}>
            {s.paused_message}
          </Notice>
        )}
        {s.beta_note && <Notice icon={AlertTriangle}>{s.beta_note}</Notice>}
        {s.slug_collision && (
          <Notice tone="warn" icon={AlertTriangle} title={__("The calendar address is taken", "eventful")}>
            {__("Another page or post uses the events address, so the calendar is not served. Change that page's address, or the events address in Settings.", "eventful")}
          </Notice>
        )}

        <Section title={__("Now", "eventful")}>
          <div className="flex flex-wrap items-center gap-2 text-sm">
            <span className={cn("inline-flex items-center rounded-full px-3 py-1 text-xs font-medium", standalone ? "bg-green-100 text-green-700 dark:bg-green-500/15 dark:text-green-400" : "bg-muted text-foreground")}>
              {standalone ? __("Eventful (Standalone)", "eventful") : pending ? __("Not chosen yet", "eventful") : __("The Events Calendar", "eventful")}
            </span>
            <span className="text-muted-foreground">
              {s.served_by === "eventful"
                ? __("The calendar pages are served by Eventful.", "eventful")
                : s.served_by === "tec"
                  ? __("The calendar pages are served by The Events Calendar.", "eventful")
                  : __("No plugin serves the calendar pages right now.", "eventful")}
            </span>
          </div>
          <Counts counts={s.counts} />
          <p className="m-0 text-sm text-muted-foreground">
            {s.tec.installed
              ? sprintf(
                  /* translators: 1: version, 2: active or not. */
                  __("The Events Calendar %1$s is installed and %2$s.", "eventful"),
                  s.tec.version,
                  s.tec.active ? __("active", "eventful") : __("not active", "eventful"),
                )
              : __("The Events Calendar is not installed.", "eventful")}
          </p>
          {standalone && s.calendar_url && (
            <div className="flex flex-wrap gap-2">
              <Button asChild>
                <a href="#/events" onClick={(e) => { e.preventDefault(); reloadTo("events"); }}>
                  {__("Manage events", "eventful")} <ArrowRight />
                </a>
              </Button>
              <Button asChild variant="outline">
                <a href={s.calendar_url} target="_blank" rel="noreferrer">
                  <ExternalLink /> {__("View calendar", "eventful")}
                </a>
              </Button>
            </div>
          )}
        </Section>

        {!s.tec.active && !standalone && !pending && s.tec_data && (
          <Notice tone="warn" icon={AlertTriangle} title={__("The Events Calendar is not active", "eventful")}>
            <span>
              {__("Your events are still in The Events Calendar's data, but nothing shows them. Activate The Events Calendar again, or move them to Eventful below.", "eventful")}
            </span>
            {s.can_plugins && s.tec.installed && (
              <span>
                <Button size="sm" variant="outline" disabled={busy} onClick={() => post("/admin/mode/tec", { action: "activate" }, () => window.location.reload())}>
                  {__("Activate The Events Calendar", "eventful")}
                </Button>
              </span>
            )}
          </Notice>
        )}

        {running ? (
          <Progress status={s} onDone={finished} />
        ) : (
          <>
            {failed && (
              <Section title={__("Verification found differences", "eventful")}>
                <Notice tone="error" icon={XCircle}>
                  {__("Nothing was switched. The copies stay as they are, and The Events Calendar still manages your events. Copy again and verify, or roll back to delete the copies.", "eventful")}
                </Notice>
                <VerifyReport verify={run.verify} />
                <div className="flex flex-wrap gap-2">
                  <Button disabled={busy || !s.switch_enabled} onClick={() => post("/admin/migration/verify", undefined, () => setRunning(true))}>
                    <RotateCcw /> {__("Copy again and verify", "eventful")}
                  </Button>
                  <Button variant="outline" disabled={busy} onClick={() => setDialog("rollback")}>
                    {__("Roll back", "eventful")}
                  </Button>
                </div>
              </Section>
            )}

            {pending && (
              <Section title={__("Choose who manages your events", "eventful")}>
                <div className="grid gap-3 sm:grid-cols-2">
                  <Card className="gap-2 rounded-lg p-4">
                    <strong>{__("Keep The Events Calendar", "eventful")}</strong>
                    <p className="m-0 text-sm text-muted-foreground">{__("Eventful shows events you manage in The Events Calendar.", "eventful")}</p>
                    <Button variant="outline" disabled={busy} onClick={() => post("/admin/mode/choose", { provider: "tec" }, () => window.location.reload())}>
                      {__("Keep The Events Calendar", "eventful")}
                    </Button>
                  </Card>
                  <Card className="gap-2 rounded-lg p-4">
                    <strong>{__("Use Eventful on its own", "eventful")}</strong>
                    <p className="m-0 text-sm text-muted-foreground">{__("Add and edit events in Eventful. Existing events are copied first.", "eventful")}</p>
                    <Button
                      disabled={busy}
                      onClick={() =>
                        post("/admin/mode/choose", { provider: "standalone" }, (r) => {
                          if (r.result === "migrate") {
                            st.setData({ ...r, provider: "tec" });
                            setMoving(true);
                          } else if (r.result === "chose-standalone") reloadTo("events");
                          else st.reload();
                        })
                      }
                    >
                      {__("Use Eventful", "eventful")}
                    </Button>
                  </Card>
                </div>
              </Section>
            )}

            {!standalone && !pending && !failed && s.tec_data && (
              moving ? (
                <MoveWizard status={s} onStarted={() => { st.reload(); setRunning(true); }} />
              ) : (
                <Section title={__("Move to Eventful", "eventful")}>
                  <p className="m-0 text-sm">
                    {__("Manage your events in Eventful instead of The Events Calendar. Your events, venues, organizers, categories and tags are copied, every copy is checked, and only then does Eventful take over. The Events Calendar's data is left as it is, so you can return at any time.", "eventful")}
                  </p>
                  {s.copies > 0 && (
                    <p className="m-0 text-sm text-muted-foreground">
                      {__("Copies from an earlier move exist. Moving again updates them.", "eventful")}
                    </p>
                  )}
                  <div className="flex flex-wrap gap-2">
                    <Button disabled={!s.switch_enabled} onClick={() => setMoving(true)}>
                      {__("Start: check my data", "eventful")} <ArrowRight />
                    </Button>
                    {s.copies > 0 && (
                      <Button variant="outline" disabled={busy} onClick={() => setDialog("rollback")}>
                        {__("Delete the copies (roll back)", "eventful")}
                      </Button>
                    )}
                  </div>
                </Section>
              )
            )}

            {!standalone && !pending && !failed && !s.tec_data && (
              <Section title={__("Use Eventful on its own", "eventful")}>
                <p className="m-0 text-sm">
                  {__("The Events Calendar has no events, venues or organizers on this site, so there is nothing to copy. Eventful can manage your events itself: you add them under Eventful → Events. You can come back to The Events Calendar on this page.", "eventful")}
                </p>
                <div>
                  <Button
                    disabled={busy}
                    onClick={() => post("/admin/mode/choose", { provider: "standalone" }, (r) => (r.result === "chose-standalone" ? reloadTo("events") : st.reload()))}
                  >
                    {__("Use Eventful", "eventful")} <ArrowRight />
                  </Button>
                </div>
              </Section>
            )}

            {standalone && (
              <>
                {s.tec.active && (
                  <Section title={__("Last step: deactivate The Events Calendar", "eventful")}>
                    <p className="m-0 text-sm">
                      {__("Eventful now manages your calendar. The Events Calendar is still active; deactivate it so only one plugin handles the event pages. Its data stays in the database.", "eventful")}
                    </p>
                    {s.can_plugins ? (
                      <div>
                        <Button disabled={busy} onClick={() => post("/admin/mode/tec", { action: "deactivate" }, () => window.location.reload())}>
                          {__("Deactivate The Events Calendar", "eventful")}
                        </Button>
                      </div>
                    ) : (
                      <p className="m-0 text-sm text-muted-foreground">{__("Ask an administrator to deactivate it under Plugins.", "eventful")}</p>
                    )}
                  </Section>
                )}
                {s.can_import && s.tec_data && !failed && (
                  moving ? (
                    <MoveWizard status={s} onStarted={() => { st.reload(); setRunning(true); }} />
                  ) : (
                    <Section title={__("Events left by The Events Calendar", "eventful")}>
                      <p className="m-0 text-sm">
                        {s.copies > 0
                          ? __("The Events Calendar is not installed, but its data is still in your database. Copying again updates Eventful's copies with any changes.", "eventful")
                          : __("The Events Calendar is not installed, but it left these in your database. Copy them into Eventful to manage and show them here: every copy is checked, and The Events Calendar's data is left as it is.", "eventful")}
                      </p>
                      <Counts counts={s.tec_counts} />
                      <p className="m-0 text-xs text-muted-foreground">
                        {__("Your site already runs on Eventful, so copied events appear as they are copied. If the check finds a difference, roll back to delete the copies.", "eventful")}
                      </p>
                      <div>
                        <Button disabled={!s.switch_enabled} onClick={() => setMoving(true)}>
                          {s.copies > 0 ? __("Copy again", "eventful") : __("Copy them into Eventful", "eventful")} <ArrowRight />
                        </Button>
                      </div>
                    </Section>
                  )
                )}
                {run && run.verify && run.mode !== "rollback" && (
                  <Section title={__("Migration report", "eventful")}>
                    <VerifyReport verify={run.verify} />
                  </Section>
                )}
                {(s.tec.installed || s.copies > 0) && (
                  <Section title={__("Go back", "eventful")}>
                    <p className="m-0 text-sm text-muted-foreground">
                      {!s.tec.installed
                        ? __("Roll back: delete the copies made from The Events Calendar's data. Events you created in Eventful yourself are kept, and Eventful keeps managing your calendar.", "eventful")
                        : s.tec_data
                          ? __("Return to The Events Calendar: it manages the events again and Eventful's copies are kept (changes made in Eventful since the move are not copied back). Roll back: return, and delete the copies.", "eventful")
                          : __("Return to The Events Calendar: it manages the events again. Events you added in Eventful stay in Eventful; The Events Calendar does not show them.", "eventful")}
                    </p>
                    <div className="flex flex-wrap gap-2">
                      {s.tec.installed && (
                        <Button variant="outline" disabled={busy} onClick={() => setDialog("return")}>
                          <Undo2 /> {__("Return to The Events Calendar", "eventful")}
                        </Button>
                      )}
                      {s.copies > 0 && (
                        <Button variant="outline" className="text-destructive" disabled={busy} onClick={() => setDialog("rollback")}>
                          {__("Roll back", "eventful")}
                        </Button>
                      )}
                    </div>
                  </Section>
                )}
              </>
            )}
          </>
        )}

        <p className="m-0 text-xs text-muted-foreground">
          <a href={s.legacy_url} className="text-primary underline underline-offset-2">{__("Open the classic Migration page", "eventful")}</a>
        </p>
      </div>

      <ConfirmTyped
        open={dialog === "return"}
        onOpenChange={(o) => !o && setDialog("")}
        title={__("Return to The Events Calendar?", "eventful")}
        text={__("The Events Calendar manages your events again (activate it if it is not active). Eventful's copies are kept; events added or changed in Eventful since the move are not in The Events Calendar.", "eventful")}
        understood={__("I understand that changes made in Eventful are not copied back.", "eventful")}
        confirmLabel={__("Return", "eventful")}
        busy={busy}
        onConfirm={() =>
          post("/admin/mode/return", { understood: 1 }, () => {
            setDialog("");
            reloadTo("calendar-mode");
          })
        }
      />
      <ConfirmTyped
        open={dialog === "rollback"}
        onOpenChange={(o) => !o && setDialog("")}
        destructive
        title={__("Roll back?", "eventful")}
        text={
          s.tec.installed
            ? __("Eventful's copies of your events, venues, organizers and categories are deleted, with anything added or changed in Eventful since the move. The Events Calendar manages your events again.", "eventful")
            : __("Eventful's copies of The Events Calendar's events, venues, organizers and categories are deleted, with any changes made to them in Eventful. Events you created in Eventful yourself are kept.", "eventful")
        }
        understood={__("I understand that everything added or changed in Eventful since the move is deleted.", "eventful")}
        word="ROLLBACK"
        confirmLabel={__("Roll back", "eventful")}
        busy={busy}
        onConfirm={() =>
          post("/admin/migration/rollback", { confirm: "ROLLBACK", understood: 1 }, (r) => {
            setDialog("");
            st.setData(r);
            setRunning(true);
          })
        }
      />
    </Page>
  );
}
