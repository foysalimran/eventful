import { useCallback, useEffect, useRef, useState } from "react";
import {
  CheckCircle2,
  Download,
  FileJson,
  Upload,
  X,
} from "lucide-react";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";
import LayoutMultiSelect from "@/components/LayoutMultiSelect";
import { cn } from "@/lib/utils";
import { exportViews, importViews, listViews } from "@/lib/viewsIo";
import { useToast } from "@/hooks/use-toast";
import { __, sprintf } from "@/lib/i18n";

/**
 * A determinate-looking bar for work whose real progress cannot be measured.
 *
 * The server does the export in one request, so there is nothing to report
 * against — but a transfer that shows nothing at all reads as a page that has
 * frozen. The bar advances through plausible stages and jumps to 100% when the
 * response actually lands, so it never claims to be finished before it is.
 */
function ProgressBar({ pct, label, hint }) {
  return (
    <div className="py-1">
      <p className="m-0 text-sm font-medium text-foreground">{label}</p>
      <div className="mt-1 flex items-center justify-between gap-3">
        <p className="m-0 text-xs text-muted-foreground">{hint}</p>
        <span className="shrink-0 text-xs font-medium text-primary">{pct}%</span>
      </div>
      <div className="mt-3 h-2 w-full overflow-hidden rounded-full bg-muted">
        <div
          className="h-full rounded-full bg-primary transition-[width] duration-300 ease-out"
          style={{ width: `${pct}%` }}
        />
      </div>
    </div>
  );
}

/** Step a progress bar through its stages; returns a cancel function. */
function animate(setPct) {
  const timers = [
    [0, 5],
    [400, 25],
    [1200, 55],
    [2500, 82],
  ].map(([delay, pct]) => setTimeout(() => setPct(pct), delay));

  return () => timers.forEach(clearTimeout);
}

/** The export panel: choose what, then download it. */
function ExportPanel({ onDone }) {
  const { toast } = useToast();
  const [layouts, setLayouts] = useState(null);
  const [selection, setSelection] = useState(["all"]);
  const [busy, setBusy] = useState(false);
  const [pct, setPct] = useState(0);
  const cancel = useRef(null);

  useEffect(() => {
    listViews()
      .then((items) =>
        setLayouts(items.map((v) => ({ value: v.id, label: v.title }))),
      )
      .catch(() => setLayouts([]));
  }, []);

  const isAll = selection.includes("all");
  const count = isAll ? (layouts?.length ?? 0) : selection.length;

  const run = async () => {
    setBusy(true);
    setPct(5);
    cancel.current = animate(setPct);

    try {
      await exportViews(selection);
      cancel.current?.();
      setPct(100);
      setTimeout(() => {
        setBusy(false);
        setPct(0);
        onDone?.();
      }, 600);
    } catch (e) {
      cancel.current?.();
      setPct(0);
      setBusy(false);
      toast({
        title: __("Export failed", "eventful"),
        description: e.message || __("Please try again.", "eventful"),
        variant: "destructive",
      });
    }
  };

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-2">
        <Label>{__("Layouts to export", "eventful")}</Label>
        <LayoutMultiSelect
          options={layouts || []}
          value={selection}
          onChange={setSelection}
        />
        <p className="m-0 text-xs text-muted-foreground">
          {isAll
            ? __(
                "Every layout will be included in the export file.",
                "eventful",
              )
            : __(
                "Only the selected layouts will be included in the export file.",
                "eventful",
              )}
        </p>
      </div>

      <div className="flex items-center gap-2 rounded-lg border bg-muted/30 px-3 py-2.5 text-sm text-muted-foreground">
        <FileJson className="size-4 shrink-0" />
        {__(
          "Exported as JSON — a layout's settings are nested, and only JSON carries them back intact.",
          "eventful",
        )}
      </div>

      {busy ? (
        <ProgressBar
          pct={pct}
          label={__("Exporting layouts…", "eventful")}
          hint={__("Preparing your file for download…", "eventful")}
        />
      ) : (
        <div className="flex justify-end">
          <Button onClick={run} disabled={!layouts || count === 0}>
            <Upload />
            {count > 0
              ? sprintf(
                  /* translators: %d: number of layouts being exported. */
                  __("Export %d layout(s)", "eventful"),
                  count,
                )
              : __("Export layouts", "eventful")}
          </Button>
        </div>
      )}
    </div>
  );
}

/** The import panel: drop a file, then import it. */
function ImportPanel({ onDone }) {
  const { toast } = useToast();
  const inputRef = useRef(null);
  const [file, setFile] = useState(null);
  const [dragging, setDragging] = useState(false);
  const [busy, setBusy] = useState(false);
  const [pct, setPct] = useState(0);
  const [result, setResult] = useState(null);
  const cancel = useRef(null);

  const accept = useCallback((chosen) => {
    if (!chosen) return;
    setResult(null);
    setFile(chosen);
  }, []);

  const run = async () => {
    if (!file) return;
    setBusy(true);
    setPct(5);
    cancel.current = animate(setPct);

    try {
      const json = await importViews(file);
      cancel.current?.();
      setPct(100);
      setTimeout(() => {
        setBusy(false);
        setPct(0);
        setResult(json);
        setFile(null);
        onDone?.();
      }, 400);
    } catch (e) {
      cancel.current?.();
      setPct(0);
      setBusy(false);
      toast({
        title: __("Import failed", "eventful"),
        description: e.message || __("Please try again.", "eventful"),
        variant: "destructive",
      });
    }
  };

  if (result) {
    return (
      <div className="flex flex-col items-center gap-3 py-8 text-center">
        <span className="flex size-11 items-center justify-center rounded-full bg-green-100 text-green-700 dark:bg-green-500/15 dark:text-green-400">
          <CheckCircle2 className="size-5" />
        </span>
        <p className="m-0 text-sm font-medium text-foreground">
          {result.message}
        </p>
        <Button variant="outline" onClick={() => setResult(null)}>
          {__("Import another file", "eventful")}
        </Button>
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-5">
      <input
        ref={inputRef}
        type="file"
        accept="application/json,.json"
        className="hidden"
        onChange={(e) => {
          const chosen = e.target.files?.[0];
          e.target.value = "";
          accept(chosen);
        }}
      />

      {/* A drop target as well as a button: an export file has just been
          downloaded, so it is usually sitting in a folder next to the window. */}
      <div
        role="button"
        tabIndex={0}
        onClick={() => inputRef.current?.click()}
        onKeyDown={(e) => {
          if (e.key === "Enter" || e.key === " ") inputRef.current?.click();
        }}
        onDragOver={(e) => {
          e.preventDefault();
          setDragging(true);
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={(e) => {
          e.preventDefault();
          setDragging(false);
          accept(e.dataTransfer.files?.[0]);
        }}
        className={cn(
          "flex cursor-pointer flex-col items-center gap-2 rounded-lg border-2 border-dashed px-4 py-10 text-center transition-colors",
          dragging
            ? "border-primary bg-primary/5"
            : "border-border hover:border-primary/50 hover:bg-muted/40",
        )}
      >
        <span className="flex size-11 items-center justify-center rounded-full bg-accent text-primary">
          <Download className="size-5" />
        </span>
        <p className="m-0 text-sm font-medium text-foreground">
          {__("Drop a JSON export here, or click to choose one", "eventful")}
        </p>
        <p className="m-0 text-xs text-muted-foreground">
          {__(
            "Imported layouts are added alongside your existing ones — nothing is overwritten.",
            "eventful",
          )}
        </p>
      </div>

      {file && !busy && (
        <div className="flex items-center gap-3 rounded-lg border px-3 py-2.5">
          <FileJson className="size-4 shrink-0 text-muted-foreground" />
          <span className="min-w-0 flex-1 truncate text-sm">{file.name}</span>
          <Button
            size="icon"
            variant="ghost"
            title={__("Remove", "eventful")}
            onClick={() => setFile(null)}
          >
            <X className="size-4" />
          </Button>
        </div>
      )}

      {busy ? (
        <ProgressBar
          pct={pct}
          label={__("Importing layouts…", "eventful")}
          hint={__("Reading your file…", "eventful")}
        />
      ) : (
        <div className="flex justify-end">
          <Button onClick={run} disabled={!file}>
            <Download /> {__("Import layouts", "eventful")}
          </Button>
        </div>
      )}
    </div>
  );
}

/**
 * The layouts import/export dialog.
 *
 * One modal with both directions, opened on whichever the toolbar button asked
 * for — the same shape Domain For Sale Pro uses for its templates, so the two
 * plugins' tools behave the same way.
 *
 * @param {object}   props
 * @param {boolean}  props.open
 * @param {Function} props.onOpenChange
 * @param {"import"|"export"} [props.action] Which panel to show.
 * @param {Function} [props.onImported] Called after a successful import, so the
 *                                      list behind the modal can refresh.
 */
export default function ImportExportModal({
  open,
  onOpenChange,
  action = "export",
  onImported,
}) {
  const isImport = action === "import";
  const Icon = isImport ? Download : Upload;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2">
            <span className="flex size-7 items-center justify-center rounded-lg bg-primary/10 text-primary">
              <Icon className="size-4" />
            </span>
            {isImport
              ? __("Import Layouts", "eventful")
              : __("Export Layouts", "eventful")}
          </DialogTitle>
          <DialogDescription>
            {isImport
              ? __(
                  "Add layouts from a file exported by Eventful, on this site or another one.",
                  "eventful",
                )
              : __(
                  "Download your layouts as a file you can import on another site.",
                  "eventful",
                )}
          </DialogDescription>
        </DialogHeader>

        {isImport ? (
          <ImportPanel onDone={onImported} />
        ) : (
          <ExportPanel onDone={() => onOpenChange(false)} />
        )}
      </DialogContent>
    </Dialog>
  );
}
