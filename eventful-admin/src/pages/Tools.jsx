import { useEffect, useRef, useState } from "react";
import { AlertTriangle, CheckCircle2, Download, FileJson, Upload, X } from "lucide-react";

import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import { Skeleton } from "@/components/ui/skeleton";
import ImportExportModal from "@/components/ImportExportModal";
import CompatScan from "@/components/CompatScan";
import { exportAll, getTransfer, importAll, readExportFile } from "@/lib/viewsIo";
import { useToast } from "@/hooks/use-toast";
import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";

/** The parts of an export file, in the order the screen lists them. */
const PARTS = [
  {
    key: "layouts",
    label: () => __("Layouts", "eventful"),
    help: () => __("Every layout with all its options.", "eventful"),
  },
  {
    key: "settings",
    label: () => __("Settings", "eventful"),
    help: () => __("Everything on the Settings screen, Replace Layout included. The licence key is not exported.", "eventful"),
  },
  {
    key: "events",
    label: () => __("Events", "eventful"),
    help: () => __("With the venues, organizers, categories and tags they use, their featured images and comments.", "eventful"),
    records: true,
  },
  { key: "venues", label: () => __("Venues", "eventful"), records: true },
  { key: "organizers", label: () => __("Organizers", "eventful"), records: true },
  { key: "categories", label: () => __("Event Categories", "eventful"), records: true },
  { key: "tags", label: () => __("Event Tags", "eventful"), records: true },
];
const RECORD_KEYS = PARTS.filter((p) => p.records).map((p) => p.key);

/** A titled panel with an explanation, matching the settings screen's cards. */
function ToolCard({ title, description, children }) {
  return (
    <Card>
      <CardContent className="flex flex-col gap-4 p-5">
        <div>
          <h2 className="m-0 text-base font-semibold text-foreground">{title}</h2>
          <p className="mt-1 mb-0 text-sm text-muted-foreground">{description}</p>
        </div>
        {children}
      </CardContent>
    </Card>
  );
}

/**
 * A checklist of parts, each with its count.
 *
 * @param {object}   props
 * @param {string}   props.idPrefix  For the checkbox ids.
 * @param {object}   props.counts    key => count (parts without a count are not listed).
 * @param {string[]} props.value     Checked keys.
 * @param {Function} props.onChange  (keys) => void.
 * @param {object}   [props.locked]  key => reason it is checked and cannot be unchecked.
 * @param {object}   [props.disabled] key => reason it cannot be chosen.
 */
function PartList({ idPrefix, counts, value, onChange, locked = {}, disabled = {} }) {
  const shown = PARTS.filter((p) => counts[p.key] !== undefined);
  const toggle = (key) => onChange(value.includes(key) ? value.filter((k) => k !== key) : [...value, key]);
  return (
    <ul className="m-0 grid list-none gap-px overflow-hidden rounded-lg border border-border bg-border p-0 sm:grid-cols-2">
      {shown.map((p) => {
        const id = `${idPrefix}-${p.key}`;
        const off = Boolean(disabled[p.key]);
        const lock = !off && Boolean(locked[p.key]);
        const on = !off && (lock || value.includes(p.key));
        const note = disabled[p.key] || locked[p.key] || (p.help ? p.help() : "");
        return (
          <li key={p.key} className={cn("m-0 flex gap-3 bg-card px-4 py-3", p.help && "sm:col-span-2", off && "opacity-60")}>
            <Checkbox id={id} checked={on} disabled={off || lock} onCheckedChange={() => toggle(p.key)} className="mt-0.5" />
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
              <Label htmlFor={id} className="flex items-center gap-2 text-sm font-medium">
                {p.label()}
                {p.key !== "settings" && (
                  <span className="rounded-full bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground tabular-nums">
                    {counts[p.key]}
                  </span>
                )}
              </Label>
              {note && <span className="text-xs text-muted-foreground">{note}</span>}
            </div>
          </li>
        );
      })}
    </ul>
  );
}

/** The outcome of an import, per part, and anything that needs a look. */
function ImportReport({ result }) {
  const rows = PARTS.filter((p) => result.report?.[p.key]);
  const problems = result.problems || [];
  const failed = rows.some((p) => result.report[p.key].failed);
  const cell = "px-3 py-2 text-right tabular-nums";
  return (
    <div className="flex flex-col gap-3" role="status">
      <p className={cn("m-0 flex items-center gap-2 text-sm font-medium", failed ? "text-destructive" : "text-foreground")}>
        {failed ? <AlertTriangle className="size-4" /> : <CheckCircle2 className="size-4 text-emerald-600" />}
        {result.message}
      </p>
      <div className="overflow-x-auto rounded-lg border border-border">
        <table className="w-full border-collapse text-sm">
          <thead className="bg-muted/50 text-xs text-muted-foreground">
            <tr>
              <th scope="col" className="px-3 py-2 text-left font-medium">{__("Imported", "eventful")}</th>
              <th scope="col" className={cn(cell, "font-medium")}>{__("Added", "eventful")}</th>
              <th scope="col" className={cn(cell, "font-medium")}>{__("Updated", "eventful")}</th>
              <th scope="col" className={cn(cell, "font-medium")}>{__("Already here", "eventful")}</th>
              <th scope="col" className={cn(cell, "font-medium")}>{__("Failed", "eventful")}</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((p) => {
              const r = result.report[p.key];
              return (
                <tr key={p.key} className="border-t border-border">
                  <th scope="row" className="px-3 py-2 text-left font-medium text-foreground">{p.label()}</th>
                  <td className={cell}>{r.created}</td>
                  <td className={cell}>{r.updated}</td>
                  <td className={cell}>{r.skipped}</td>
                  <td className={cn(cell, r.failed && "font-medium text-destructive")}>{r.failed}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      {problems.length > 0 && (
        <div className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
          <p className="m-0 mb-1 font-medium">{__("Worth a look", "eventful")}</p>
          <ul className="m-0 list-disc space-y-0.5 pl-5">
            {problems.map((t, i) => (
              <li key={i}>{t}</li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}

/**
 * Tools: one export file for layouts, settings and Eventful's own events,
 * venues, organizers, categories and tags, and one import that reads it (and
 * the older layouts and settings files).
 */
export default function Tools() {
  const { toast } = useToast();
  const fileRef = useRef(null);

  const [site, setSite] = useState(null);
  const [exportParts, setExportParts] = useState(PARTS.map((p) => p.key));
  const [exporting, setExporting] = useState(false);

  const [file, setFile] = useState(null);
  const [contents, setContents] = useState(null);
  const [importParts, setImportParts] = useState([]);
  const [existing, setExisting] = useState("skip");
  const [images, setImages] = useState(false);
  const [importing, setImporting] = useState(false);
  const [result, setResult] = useState(null);

  // Which direction the layouts dialog is open for, or null when closed.
  const [ioAction, setIoAction] = useState(null);

  const load = () =>
    getTransfer()
      .then(setSite)
      .catch((e) => toast({ title: __("Something went wrong", "eventful"), description: e.message, variant: "destructive" }));
  useEffect(() => {
    load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const noRecords = site && !site.records;
  const recordsOff = noRecords
    ? Object.fromEntries(
        RECORD_KEYS.map((k) => [
          k,
          __("The Events Calendar manages your events. Move to Eventful under Migration to export or import them here.", "eventful"),
        ]),
      )
    : {};
  const exportCounts = site ? { ...site.counts, settings: 1 } : {};
  const chosenExport = exportParts.filter((k) => !recordsOff[k]);

  const runExport = async () => {
    setExporting(true);
    try {
      await exportAll(chosenExport);
      toast({ title: __("Export file downloaded.", "eventful") });
    } catch (e) {
      toast({ title: __("Export failed.", "eventful"), description: e.message, variant: "destructive" });
    } finally {
      setExporting(false);
    }
  };

  const pick = async (f) => {
    setResult(null);
    try {
      const c = await readExportFile(f);
      setFile(f);
      setContents(c);
      setImportParts(Object.keys(c));
    } catch (e) {
      setFile(null);
      setContents(null);
      toast({ title: __("That file cannot be imported", "eventful"), description: e.message, variant: "destructive" });
    }
  };
  const clearFile = () => {
    setFile(null);
    setContents(null);
    setResult(null);
  };

  // Events need what they point to: in the file, those come along.
  const eventsChosen = importParts.includes("events") && !recordsOff.events;
  const importLocked = eventsChosen
    ? Object.fromEntries(
        ["venues", "organizers", "categories", "tags"]
          .filter((k) => contents?.[k])
          .map((k) => [k, __("Those the events use are imported with them.", "eventful")]),
      )
    : {};
  const chosenImport = importParts.filter((k) => !recordsOff[k]);
  const hasRecords = contents && RECORD_KEYS.some((k) => contents[k] && chosenImport.includes(k));

  const runImport = async () => {
    setImporting(true);
    setResult(null);
    try {
      const r = await importAll(file, { types: chosenImport, existing, images });
      setResult(r);
      load();
    } catch (e) {
      toast({ title: __("Import failed.", "eventful"), description: e.message, variant: "destructive" });
    } finally {
      setImporting(false);
    }
  };

  return (
    <div className="mx-auto flex w-full max-w-4xl flex-col gap-5 p-5">
      <div>
        <h1 className="m-0 text-xl font-semibold text-foreground">{__("Tools", "eventful")}</h1>
        <p className="mt-1 mb-0 text-sm text-muted-foreground">
          {__("Move your events, layouts and settings to another site, or keep a backup of them.", "eventful")}
        </p>
      </div>

      <ToolCard
        title={__("Export", "eventful")}
        description={__("Choose what to include. Everything goes into one JSON file that you can import on this or another site.", "eventful")}
      >
        {site ? (
          <PartList idPrefix="evf-export" counts={exportCounts} value={exportParts} onChange={setExportParts} disabled={recordsOff} />
        ) : (
          <Skeleton className="h-48 w-full" />
        )}
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
          <Button onClick={runExport} disabled={!site || exporting || chosenExport.length === 0}>
            <Download className="size-4" />
            {exporting ? __("Preparing…", "eventful") : __("Download export file", "eventful")}
          </Button>
          <button
            type="button"
            onClick={() => setExportParts(exportParts.length === PARTS.length ? [] : PARTS.map((p) => p.key))}
            className="cursor-pointer bg-transparent p-0 text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
          >
            {exportParts.length === PARTS.length ? __("Clear all", "eventful") : __("Select all", "eventful")}
          </button>
          <button
            type="button"
            onClick={() => setIoAction("export")}
            className="cursor-pointer bg-transparent p-0 text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
          >
            {__("Export only some layouts…", "eventful")}
          </button>
        </div>
      </ToolCard>

      <ToolCard
        title={__("Import", "eventful")}
        description={__("Import a file exported from Eventful: the export above, or an older layouts or settings file.", "eventful")}
      >
        <input
          ref={fileRef}
          id="evf-import-file"
          type="file"
          accept="application/json,.json"
          className="hidden"
          onChange={(e) => {
            const f = e.target.files?.[0];
            e.target.value = "";
            if (f) pick(f);
          }}
        />
        {!file ? (
          <button
            type="button"
            onClick={() => fileRef.current?.click()}
            onDragOver={(e) => e.preventDefault()}
            onDrop={(e) => {
              e.preventDefault();
              const f = e.dataTransfer.files?.[0];
              if (f) pick(f);
            }}
            className="flex w-full cursor-pointer flex-col items-center gap-2 rounded-lg border border-dashed border-border bg-muted/30 px-4 py-8 text-center transition-colors hover:border-ring hover:bg-muted/60"
          >
            <Upload className="size-6 text-muted-foreground" />
            <span className="text-sm font-medium text-foreground">{__("Choose a file", "eventful")}</span>
            <span className="text-xs text-muted-foreground">{__("or drop it here (.json)", "eventful")}</span>
          </button>
        ) : (
          <>
            <div className="flex items-center gap-3 rounded-lg border border-border px-3 py-2.5">
              <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                <FileJson className="size-4" />
              </span>
              <span className="min-w-0 flex-1 truncate text-sm font-medium text-foreground">{file.name}</span>
              <Button
                type="button"
                variant="ghost"
                size="icon"
                className="size-8 text-muted-foreground"
                onClick={clearFile}
                disabled={importing}
                aria-label={__("Choose another file", "eventful")}
                title={__("Choose another file", "eventful")}
              >
                <X className="size-4" />
              </Button>
            </div>

            <div className="flex flex-col gap-2">
              <p className="m-0 text-sm font-medium text-foreground">{__("What to import", "eventful")}</p>
              <PartList
                idPrefix="evf-import"
                counts={contents}
                value={importParts}
                onChange={setImportParts}
                locked={importLocked}
                disabled={recordsOff}
              />
            </div>

            {hasRecords && (
              <div className="flex flex-col gap-2">
                <p className="m-0 text-sm font-medium text-foreground" id="evf-import-existing">
                  {__("When an event, venue, organizer, category or tag already exists here (same address)", "eventful")}
                </p>
                <RadioGroup value={existing} onValueChange={setExisting} aria-labelledby="evf-import-existing" className="gap-2">
                  <div className="flex items-start gap-2">
                    <RadioGroupItem value="skip" id="evf-import-skip" className="mt-0.5" />
                    <Label htmlFor="evf-import-skip" className="flex flex-col items-start gap-0.5 font-normal">
                      <span className="text-sm text-foreground">{__("Keep the one on this site", "eventful")}</span>
                      <span className="text-xs text-muted-foreground">{__("Imported events still link to it.", "eventful")}</span>
                    </Label>
                  </div>
                  <div className="flex items-start gap-2">
                    <RadioGroupItem value="update" id="evf-import-update" className="mt-0.5" />
                    <Label htmlFor="evf-import-update" className="flex flex-col items-start gap-0.5 font-normal">
                      <span className="text-sm text-foreground">{__("Replace it with the one in the file", "eventful")}</span>
                      <span className="text-xs text-muted-foreground">{__("Its details, categories and tags are set from the file.", "eventful")}</span>
                    </Label>
                  </div>
                </RadioGroup>
                <div className="flex items-start gap-2 pt-1">
                  <Checkbox id="evf-import-images" checked={images} onCheckedChange={(v) => setImages(Boolean(v))} className="mt-0.5" />
                  <Label htmlFor="evf-import-images" className="flex flex-col items-start gap-0.5 font-normal">
                    <span className="text-sm text-foreground">{__("Download featured images that are not in this site's Media Library", "eventful")}</span>
                    <span className="text-xs text-muted-foreground">
                      {__("From the site the file came from. Images already in this Media Library (same file) are used as they are.", "eventful")}
                    </span>
                  </Label>
                </div>
              </div>
            )}

            <ul className="m-0 list-disc space-y-0.5 pl-5 text-xs text-muted-foreground">
              {chosenImport.includes("layouts") && <li>{__("Layouts are added as new layouts, next to the ones you have.", "eventful")}</li>}
              {chosenImport.includes("settings") && (
                <li>{__("Settings replace your current settings. This site's licence key is kept.", "eventful")}</li>
              )}
            </ul>

            <div className="flex flex-wrap items-center gap-2">
              <Button onClick={runImport} disabled={importing || chosenImport.length === 0}>
                <Upload className="size-4" />
                {importing ? __("Importing…", "eventful") : __("Import", "eventful")}
              </Button>
              <Button variant="outline" onClick={clearFile} disabled={importing}>
                {__("Cancel", "eventful")}
              </Button>
            </div>

            {result && <ImportReport result={result} />}
          </>
        )}
      </ToolCard>

      <ToolCard
        title={__("Compatibility scan", "eventful")}
        description={__(
          "A read-only check of how this site depends on The Events Calendar: its version and add-ons, your event data, recurring events, and theme code that calls The Events Calendar directly.",
          "eventful",
        )}
      >
        <CompatScan />
      </ToolCard>

      <ImportExportModal open={Boolean(ioAction)} onOpenChange={(o) => !o && setIoAction(null)} action={ioAction || "export"} />
    </div>
  );
}
