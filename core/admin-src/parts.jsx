/**
 * Building blocks shared by the calendar screens: page header, status tabs,
 * paging, empty state, form fields, a switch and the
 * notice shown when The Events Calendar still manages the events.
 */
import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { ArrowLeft, ArrowRight, CalendarCog, Search } from "lucide-react";

import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";
import { cal } from "./lib";

/** Page width and padding, as the app's other screens. */
/** Page container: the same width as the app's other pages (Layouts, layout editor). */
export function Page({ children }) {
  return (
    <div className="mx-auto w-full max-w-337.5 px-4 pt-4 pb-14 sm:px-6 sm:pt-6 min-[1920px]:max-w-[1680px]">
      {children}
    </div>
  );
}

/** Title row with actions on the right. */
export function PageHeader({ title, back, children, subtitle }) {
  return (
    <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
      <div className="min-w-0">
        {back && (
          <Link
            to={back.to}
            className="mb-1 inline-flex items-center gap-1 text-sm text-muted-foreground no-underline hover:text-foreground"
          >
            <ArrowLeft className="size-3.5" /> {back.label}
          </Link>
        )}
        <h1 className="m-0 text-xl font-semibold text-foreground">{title}</h1>
        {subtitle && <p className="m-0 mt-1 text-sm text-muted-foreground">{subtitle}</p>}
      </div>
      {children && <div className="flex flex-wrap items-center gap-2">{children}</div>}
    </div>
  );
}

/** Tabs with counts (status, upcoming/past). */
export function Tabs({ tabs, value, onChange, counts = {}, label }) {
  return (
    <div role="tablist" aria-label={label} className="inline-flex flex-wrap items-center gap-1">
      {tabs.map((t) => {
        const active = value === t.key;
        return (
          <button
            key={t.key}
            type="button"
            role="tab"
            aria-selected={active}
            onClick={() => onChange(t.key)}
            className={cn(
              "inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-md px-3 text-sm font-medium transition",
              active ? "bg-muted text-foreground" : "text-muted-foreground hover:bg-muted/60 hover:text-foreground",
            )}
          >
            {t.label}
            {counts[t.key] !== undefined && (
              <span className="text-xs text-muted-foreground">({counts[t.key]})</span>
            )}
          </button>
        );
      })}
    </div>
  );
}

/** Search box with the icon inside. */
export function SearchBox({ value, onChange, placeholder }) {
  return (
    <div className="relative">
      <Search className="pointer-events-none absolute !left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
      <Input
        type="search"
        aria-label={placeholder}
        placeholder={placeholder}
        className="w-full appearance-none !pl-9 sm:w-64 [&::-webkit-search-cancel-button]:appearance-none"
        value={value}
        onChange={(e) => onChange(e.target.value)}
      />
    </div>
  );
}

/** Debounce a value (search boxes). */
export function useDebounced(value, ms = 350) {
  const [v, setV] = useState(value);
  useEffect(() => {
    const t = setTimeout(() => setV(value), ms);
    return () => clearTimeout(t);
  }, [value, ms]);
  return v;
}

/** Previous / next under a list. */
export function Pager({ page, pages, total, perPage, count, onPage }) {
  if (!total) return null;
  const from = (page - 1) * perPage + 1;
  const to = (page - 1) * perPage + count;
  return (
    <div className="mt-4 flex flex-wrap items-center justify-end gap-3 text-sm text-muted-foreground">
      <span>
        {sprintf(
          /* translators: 1: first row shown, 2: last row shown, 3: total rows. */
          __("%1$s-%2$s of %3$s", "eventful"),
          from,
          to,
          total,
        )}
      </span>
      <Button variant="outline" disabled={page <= 1} onClick={() => onPage(page - 1)}>
        <ArrowLeft /> {__("Previous", "eventful")}
      </Button>
      <span className="flex size-9 items-center justify-center rounded-lg bg-primary/10 font-medium text-primary">
        {page}
      </span>
      <Button variant="outline" disabled={page >= pages} onClick={() => onPage(page + 1)}>
        {__("Next", "eventful")} <ArrowRight />
      </Button>
    </div>
  );
}

/** Rows of grey bars while a list loads. */
export function ListSkeleton({ rows = 6 }) {
  return (
    <div className="divide-y">
      {Array.from({ length: rows }).map((_, i) => (
        <div key={i} className="flex items-center gap-4 border-border px-5 py-4">
          <Skeleton className="size-4 shrink-0 rounded" />
          <div className="min-w-0 flex-1">
            <Skeleton className="h-4 w-56" />
          </div>
          <Skeleton className="h-4 w-40 shrink-0" />
          <Skeleton className="h-5 w-20 shrink-0 rounded-full" />
          <Skeleton className="h-8 w-20 shrink-0 rounded-md" />
        </div>
      ))}
    </div>
  );
}

/** Empty list. */
export function Empty({ icon: Icon, title, text, action }) {
  return (
    <div className="flex flex-col items-center gap-3 px-4 py-16 text-center">
      {Icon && (
        <span className="flex size-11 items-center justify-center rounded-lg bg-accent text-primary">
          <Icon className="size-5" />
        </span>
      )}
      <p className="m-0 text-sm font-medium text-foreground">{title}</p>
      {text && <p className="m-0 max-w-md text-sm text-muted-foreground">{text}</p>}
      {action}
    </div>
  );
}

/** A labelled form row. */
export function Field({ label, htmlFor, help, children, className }) {
  return (
    <div className={cn("flex flex-col gap-1.5", className)}>
      {label && (
        <label htmlFor={htmlFor} className="text-sm font-medium text-foreground">
          {label}
        </label>
      )}
      {children}
      {help && <p className="m-0 text-xs text-muted-foreground">{help}</p>}
    </div>
  );
}

/** A card section of a form. */
export function Section({ title, children, className, action }) {
  return (
    <Card className={cn("gap-0 rounded-lg p-0 shadow-sm", className)}>
      {title && (
        <div className="flex items-center justify-between gap-2 border-b border-border px-5 py-3">
          <h2 className="m-0 text-sm font-semibold text-foreground">{title}</h2>
          {action}
        </div>
      )}
      <div className="flex flex-col gap-4 p-5">{children}</div>
    </Card>
  );
}

/** An on/off switch (a real checkbox underneath, so it is keyboard-usable). */
export function Toggle({ id, checked, onChange, label, help }) {
  return (
    <div className="flex items-start gap-3">
      <span className="relative mt-0.5 inline-flex shrink-0">
        <input
          id={id}
          type="checkbox"
          role="switch"
          className="peer absolute inset-0 m-0 size-full cursor-pointer opacity-0"
          checked={Boolean(checked)}
          onChange={(e) => onChange(e.target.checked)}
        />
        <span
          aria-hidden="true"
          className={cn(
            "pointer-events-none inline-flex h-5 w-9 items-center rounded-full p-0.5 transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-ring peer-focus-visible:ring-offset-2",
            checked ? "bg-primary" : "bg-input",
          )}
        >
          <span
            className={cn(
              "size-4 rounded-full bg-background shadow transition-transform",
              checked ? "translate-x-4" : "translate-x-0",
            )}
          />
        </span>
      </span>
      <span className="flex flex-col">
        <label htmlFor={id} className="cursor-pointer text-sm font-medium text-foreground">
          {label}
        </label>
        {help && <span className="text-xs text-muted-foreground">{help}</span>}
      </span>
    </div>
  );
}

/** A native select styled like the inputs (long lists, groups). */
export function NativeSelect({ id, value, onChange, children, className, ...rest }) {
  return (
    <select
      id={id}
      value={value}
      onChange={(e) => onChange(e.target.value)}
      className={cn(
        "h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50",
        className,
      )}
      {...rest}
    >
      {children}
    </select>
  );
}

/** Shown instead of a record screen while The Events Calendar manages the events. */
export function NotStandalone() {
  return (
    <Page>
      <PageHeader title={__("Events", "eventful")} />
      <Card className="rounded-lg p-0 shadow-sm">
        <Empty
          icon={CalendarCog}
          title={__("The Events Calendar manages your events", "eventful")}
          text={__(
            "Eventful is showing The Events Calendar's events. Add and edit them in The Events Calendar. To manage events here instead, move to Eventful under Migration: your events, venues and organizers are copied and checked first, and you can go back at any time.",
            "eventful",
          )}
          action={
            cal.canMode ? (
              <Button asChild>
                <Link to="/calendar-mode">{__("Open Migration", "eventful")}</Link>
              </Button>
            ) : null
          }
        />
      </Card>
    </Page>
  );
}

/** Wrap a record screen: the notice in TEC mode, else the screen. */
export function standaloneOnly(Component) {
  return function StandaloneOnly(props) {
    if (!cal.standalone) return <NotStandalone />;
    return <Component {...props} />;
  };
}
