import { useState } from "react";
import { CircleCheck, Info, ScanSearch, TriangleAlert } from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { apiUrl } from "@/lib/api";
import { safeJson } from "@/lib/utils";
import { __ } from "@/lib/i18n";

// The only two lines that differ between the Eventful and Eventful Pro copies.
const TD = "eventful";
const ep = () => window.eventfulAdmin || {};

/** GET the read-only compatibility report. */
async function fetchScan() {
  const res = await fetch(apiUrl(ep().restUrl, "/tools/compat-scan"), {
    headers: { "X-WP-Nonce": ep().nonce },
    credentials: "same-origin",
  });
  const json = await safeJson(res);
  if (!res.ok) {
    throw new Error(json?.message || __("The scan failed.", TD));
  }
  return json;
}

function Section({ title, children }) {
  return (
    <div className="flex flex-col gap-2 border-t border-border pt-4">
      <h3 className="m-0 text-sm font-semibold text-foreground">{title}</h3>
      {children}
    </div>
  );
}

function Row({ label, children }) {
  return (
    <div className="flex items-center justify-between gap-4 text-sm">
      <span className="text-muted-foreground">{label}</span>
      <span className="text-right font-medium text-foreground">{children}</span>
    </div>
  );
}

function Status({ ok, okText, badText, warn = false }) {
  if (ok) {
    return (
      <Badge variant="success">
        <CircleCheck /> {okText}
      </Badge>
    );
  }
  return (
    <Badge variant={warn ? "warning" : "destructive"}>
      <TriangleAlert /> {badText}
    </Badge>
  );
}

function FindingList({ items, empty }) {
  if (!items?.length) {
    return <p className="m-0 text-sm text-muted-foreground">{empty}</p>;
  }
  return (
    <ul className="m-0 max-h-56 list-none overflow-auto rounded-md border border-border p-0 font-mono text-xs">
      {items.map((f, i) => (
        <li key={i} className="border-b border-border px-3 py-1.5 last:border-b-0">
          {f.file}
          {f.line ? `:${f.line}` : ""}{" "}
          {f.symbol ? <span className="text-muted-foreground">{f.symbol}()</span> : null}
        </li>
      ))}
    </ul>
  );
}

const TYPE_LABELS = {
  tribe_events: () => __("Events", TD),
  tribe_venue: () => __("Venues", TD),
  tribe_organizer: () => __("Organizers", TD),
  tribe_event_series: () => __("Series", TD),
};

function Report({ r }) {
  const c = r.counts || {};
  const rec = r.recurring || {};
  const tec = r.tec || {};
  const addons = r.addons?.addons || [];
  const eventful = r.addons?.eventful || [];
  const tecState = !tec.installed
    ? __("Not installed", TD)
    : tec.loaded
      ? __("Active", TD)
      : tec.active
        ? __("Active, failed to load", TD)
        : __("Installed, inactive", TD);

  return (
    <div className="flex flex-col gap-4">
      <Section title={__("The Events Calendar", TD)}>
        <Row label={__("Status", TD)}>{tecState}</Row>
        <Row label={__("Version", TD)}>{tec.version || "—"}</Row>
      </Section>

      <Section title={__("Event data", TD)}>
        {Object.keys(TYPE_LABELS).map((t) => (
          <Row key={t} label={TYPE_LABELS[t]()}>
            {c[t]?.total ?? 0}
            {c[t]?.by_status?.publish !== undefined && c[t].total !== c[t].by_status.publish
              ? ` (${c[t].by_status.publish} ${__("published", TD)})`
              : ""}
          </Row>
        ))}
        <Row label={__("Event categories", TD)}>{c.categories ?? 0}</Row>
        <Row label={__("Tags used on events", TD)}>{c.tags ?? 0}</Row>
        <Row label={__("Featured events", TD)}>{c.featured ?? 0}</Row>
        <Row label={__("Hidden from listings", TD)}>{c.hidden ?? 0}</Row>
        <Row label={__("Events with tickets (approx.)", TD)}>{c.with_tickets ?? 0}</Row>
      </Section>

      <Section title={__("Recurring events and series", TD)}>
        <Row label={__("Recurring events found", TD)}>
          <Status
            ok={!rec.has_recurring}
            okText={__("None", TD)}
            badText={__("Yes", TD)}
            warn
          />
        </Row>
        <Row label={__("Events with several dates", TD)}>{rec.events_with_multiple_dates ?? 0}</Row>
        <Row label={__("Series", TD)}>{rec.series ?? 0}</Row>
        <Row label={__("Events with recurrence rules", TD)}>{rec.events_with_recurrence_rules ?? 0}</Row>
        {rec.has_recurring ? (
          <p className="m-0 text-xs text-muted-foreground">
            {__(
              "Without The Events Calendar Pro, recurring events would show only their first date.",
              TD,
            )}
          </p>
        ) : null}
      </Section>

      <Section title={__("Active add-ons and integrations", TD)}>
        {addons.length ? (
          addons.map((a) => (
            <Row key={a.file} label={a.label || a.name}>
              {a.version}{" "}
              <Badge variant={a.kind === "tec_addon" ? "warning" : "info"}>
                {a.kind === "tec_addon"
                  ? __("TEC add-on", TD)
                  : a.kind === "tec_extension"
                    ? __("TEC extension", TD)
                    : __("Integration", TD)}
              </Badge>
            </Row>
          ))
        ) : (
          <p className="m-0 text-sm text-muted-foreground">
            {__("No active add-ons for The Events Calendar.", TD)}
          </p>
        )}
        {eventful.length ? (
          <p className="m-0 text-xs text-muted-foreground">
            {__("Eventful plugins active:", TD)} {eventful.map((e) => `${e.name} ${e.version}`).join(", ")}
          </p>
        ) : null}
      </Section>

      {(r.theme || []).map((t) => (
        <Section
          key={t.theme}
          title={`${__("Theme", TD)}: ${t.theme} (${t.role === "parent" ? __("parent", TD) : t.role === "child" ? __("child", TD) : __("active", TD)})`}
        >
          <Row label={__("PHP files scanned", TD)}>{t.files_scanned}</Row>
          <Row label={__("Unguarded calls to The Events Calendar", TD)}>
            <Status
              ok={!t.unguarded?.length}
              okText={__("None", TD)}
              badText={String(t.summary?.unguarded ?? t.unguarded.length)}
            />
          </Row>
          {t.unguarded?.length ? (
            <>
              <p className="m-0 text-xs text-muted-foreground">
                {__(
                  "These lines call The Events Calendar without checking that it is active. They work today, but would cause errors if The Events Calendar were missing.",
                  TD,
                )}
              </p>
              <FindingList items={t.unguarded} />
            </>
          ) : null}
          {t.review?.length ? (
            <>
              <Row label={__("Calls to review", TD)}>{t.review.length}</Row>
              <p className="m-0 text-xs text-muted-foreground">
                {__(
                  "In files with a general check for The Events Calendar, or in template parts loaded by name. Whether they can run without it depends on the theme and its settings.",
                  TD,
                )}
              </p>
              <FindingList items={t.review} />
            </>
          ) : null}
          <Row label={__("The Events Calendar template overrides", TD)}>{t.tec_templates}</Row>
        </Section>
      ))}

      <Section title={__("Theme overrides of Eventful templates", TD)}>
        {(r.overrides || []).length ? (
          r.overrides.map((o) => (
            <div key={`${o.theme}-${o.folder}`} className="flex flex-col gap-2">
              <Row label={`${o.theme}/${o.folder}`}>
                {o.files.length} {__("files", TD)}
              </Row>
              <Row label={__("Direct calls to The Events Calendar", TD)}>
                <Status
                  ok={!o.direct_tec_calls.length}
                  okText={__("None", TD)}
                  badText={String(o.direct_tec_calls.length)}
                  warn
                />
              </Row>
              <FindingList items={o.direct_tec_calls} empty={o.files.join(", ")} />
            </div>
          ))
        ) : (
          <p className="m-0 text-sm text-muted-foreground">{__("No overrides found.", TD)}</p>
        )}
      </Section>
    </div>
  );
}

/**
 * Tools → Compatibility scan. Strictly read-only: one GET request, nothing is
 * stored or changed.
 */
export default function CompatScan() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [report, setReport] = useState(null);

  const run = async () => {
    setBusy(true);
    setError("");
    try {
      setReport(await fetchScan());
    } catch (e) {
      setError(e.message || __("The scan failed.", TD));
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-3">
        <Button variant="outline" onClick={run} disabled={busy}>
          <ScanSearch className="size-4" />
          {busy ? __("Scanning…", TD) : report ? __("Scan again", TD) : __("Run scan", TD)}
        </Button>
        <span className="flex items-center gap-1 text-xs text-muted-foreground">
          <Info className="size-3.5" />
          {__("Read-only: nothing on your site is changed.", TD)}
        </span>
      </div>
      {error ? <p className="m-0 text-sm text-destructive">{error}</p> : null}
      {report ? <Report r={report} /> : null}
    </div>
  );
}
