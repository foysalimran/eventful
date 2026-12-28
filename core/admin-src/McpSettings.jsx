/**
 * Settings → AI & MCP: lets AI apps (Claude, ChatGPT, Cursor…) work with
 * Eventful through MCP. Shows what MCP support needs (WordPress's Abilities
 * API, the MCP Adapter plugin, Application Passwords) and what is missing,
 * the on/off switch, the server address and ready-to-paste settings for AI
 * apps.
 *
 * The Application Password typed here only fills in the snippets on this
 * page: it is never sent to the server or stored.
 *
 * Shared by Free's and Pro's Settings pages (core/admin-src); the rail and
 * the UI kit come from the app that imports it.
 */
import { useMemo, useState } from "react";
import {
  AlertTriangle,
  Check,
  CheckCircle2,
  Copy,
  ExternalLink,
  PanelLeft,
  XCircle,
} from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import SettingsRail from "@/components/layout/SettingsRail";
import { useToast } from "@/hooks/use-toast";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";

import { api, cal, useLoad } from "./lib";
import { Section, Tabs, Toggle } from "./parts";

/** The section id in Settings (`?section=mcp`). */
export const MCP_SECTION = "mcp";

/**
 * The settings rail with "AI & MCP" in it, before License (or last). Only for
 * users who may change it (manage_options, as the REST route).
 *
 * @param {Array} rail The rail model (lib/settingsRailModel buildModel().rail).
 * @returns {Array}
 */
export function withMcpSection(rail) {
  if (!cal.canMode || rail.some((n) => n.id === MCP_SECTION)) return rail;
  const item = { type: "item", id: MCP_SECTION, title: __("AI & MCP", "eventful"), icon: "robot" };
  const at = rail.findIndex((n) => n.id === "license");
  if (at === -1) return [...rail, item];
  return [...rail.slice(0, at), item, ...rail.slice(at)];
}

/** Base64 of a UTF-8 string (the Basic auth header). */
function base64(text) {
  const bytes = new TextEncoder().encode(text);
  let bin = "";
  bytes.forEach((b) => {
    bin += String.fromCharCode(b);
  });
  return window.btoa(bin);
}

/** A copy button for a piece of text. */
function CopyButton({ text, label }) {
  const [done, setDone] = useState(false);
  const { toast } = useToast();
  const copy = () => {
    const ok = () => {
      setDone(true);
      setTimeout(() => setDone(false), 1500);
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(ok, () => fallback());
    } else {
      fallback();
    }
    function fallback() {
      const area = document.createElement("textarea");
      area.value = text;
      area.setAttribute("readonly", "");
      area.style.position = "fixed";
      area.style.opacity = "0";
      document.body.appendChild(area);
      area.select();
      let copied = false;
      try {
        copied = document.execCommand("copy");
      } catch {
        copied = false;
      }
      document.body.removeChild(area);
      if (copied) ok();
      else toast({ title: __("Could not copy. Select the text and copy it yourself.", "eventful"), variant: "destructive" });
    }
  };
  return (
    <Button type="button" variant="outline" size="sm" onClick={copy} aria-label={label}>
      {done ? <Check /> : <Copy />}
      {done ? __("Copied", "eventful") : __("Copy", "eventful")}
    </Button>
  );
}

/** One requirement: a status icon, a title, what it means and an action. */
function Requirement({ ok, warn, title, children, action }) {
  const Icon = ok ? CheckCircle2 : warn ? AlertTriangle : XCircle;
  return (
    <li className="flex flex-wrap items-start gap-3 border-b border-border py-3 last:border-b-0">
      <Icon
        aria-hidden="true"
        className={cn("mt-0.5 size-5 shrink-0", ok ? "text-green-600 dark:text-green-400" : warn ? "text-amber-600 dark:text-amber-400" : "text-destructive")}
      />
      <div className="min-w-0 flex-1">
        <p className="m-0 text-sm font-medium text-foreground">
          {title}
          <span className="sr-only">{ok ? __("(done)", "eventful") : __("(needs attention)", "eventful")}</span>
        </p>
        <div className="m-0 mt-0.5 text-sm text-muted-foreground">{children}</div>
      </div>
      {action && <div className="shrink-0">{action}</div>}
    </li>
  );
}

/** The snippet for an AI app. */
function snippet(client, { url, name, user, password }) {
  const filled = user && password;
  const auth = filled ? base64(`${user}:${password}`) : "<base64 of username:application-password>";
  const u = user || "<username>";
  const p = password || "<application-password>";
  switch (client) {
    case "claude-desktop":
      return JSON.stringify(
        {
          mcpServers: {
            [name]: {
              command: "npx",
              args: ["-y", "@automattic/mcp-wordpress-remote@latest"],
              env: { WP_API_URL: url, WP_API_USERNAME: u, WP_API_PASSWORD: p, OAUTH_ENABLED: "false" },
            },
          },
        },
        null,
        2,
      );
    case "cursor":
      return JSON.stringify(
        { mcpServers: { [name]: { type: "http", url, headers: { Authorization: `Basic ${auth}` } } } },
        null,
        2,
      );
    case "other":
      return [
        `URL:    ${url}`,
        `Header: Authorization: Basic ${auth}`,
        "",
        "# Test from a terminal: the answer names the Eventful MCP Server",
        `curl -s -u '${u}:${p}' -X POST '${url}' \\`,
        `  -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \\`,
        `  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"test","version":"1"}}}'`,
      ].join("\n");
    case "claude-code":
    default:
      return `claude mcp add --transport http ${name} ${url} \\\n  --header "Authorization: Basic ${auth}"`;
  }
}

/** Where each snippet goes. */
function instructions(client) {
  switch (client) {
    case "claude-desktop":
      return __(
        "Add this to Claude Desktop's settings file (Settings → Developer → Edit Config), then restart Claude Desktop. It needs Node.js, which runs the WordPress MCP proxy (@automattic/mcp-wordpress-remote).",
        "eventful",
      );
    case "cursor":
      return __("Add this to Cursor's MCP settings (Settings → MCP → Add new MCP server, or .cursor/mcp.json), then restart Cursor.", "eventful");
    case "other":
      return __(
        "Any AI app that supports MCP over HTTP (Streamable HTTP) can connect with this address and header. The curl command checks the connection: it should answer with the server's name.",
        "eventful",
      );
    default:
      return __("Run this in a terminal. Then start Claude Code and type /mcp: the Eventful tools are listed under this server.", "eventful");
  }
}

const CLIENTS = [
  { key: "claude-code", label: "Claude Code" },
  { key: "claude-desktop", label: "Claude Desktop" },
  { key: "cursor", label: "Cursor" },
  { key: "other", label: __("Other apps", "eventful") },
];

/** The section's content. */
function McpPanel() {
  const { toast } = useToast();
  const { data, error, loading, setData, reload } = useLoad(() => api("/admin/mcp"), []);
  const [busy, setBusy] = useState("");
  const [client, setClient] = useState("claude-code");
  const [user, setUser] = useState(null);
  const [password, setPassword] = useState("");

  if (loading && !data) {
    return (
      <div className="flex flex-col gap-4">
        <Skeleton className="h-28 w-full rounded-lg" />
        <Skeleton className="h-48 w-full rounded-lg" />
      </div>
    );
  }
  if (error || !data) {
    return (
      <Card className="border-destructive/30 bg-destructive/5 p-5 text-sm text-destructive">
        {(error && error.message) || __("Could not load the MCP status. Please refresh.", "eventful")}
      </Card>
    );
  }

  const s = data;
  const login = user === null ? s.user : user;
  const run = (key, path, body, done) => {
    setBusy(key);
    api(path, { method: "POST", body })
      .then((next) => {
        setData(next);
        if (done) toast({ title: done(next) });
      })
      .catch((e) => toast({ title: e.message, variant: "destructive" }))
      .finally(() => setBusy(""));
  };
  const toggle = (on) =>
    run("toggle", "/admin/mcp", { enabled: on }, (next) =>
      next.enabled ? __("AI apps can connect to Eventful again.", "eventful") : __("MCP is off: AI apps can no longer use Eventful's tools.", "eventful"),
    );
  const activate = () => run("adapter", "/admin/mcp/adapter", {}, () => __("MCP Adapter activated.", "eventful"));

  const wpOk = s.wordpress.abilities_api;
  const ad = s.adapter;
  const apOk = s.app_passwords.available && s.app_passwords.for_user;
  const status = !s.enabled || s.forced === "off"
    ? { label: __("Off", "eventful"), variant: "secondary" }
    : s.ready
      ? { label: __("Ready", "eventful"), variant: "success" }
      : { label: __("Needs setup", "eventful"), variant: "warning" };
  const reads = s.tools.filter((t) => !t.write);
  const writes = s.tools.filter((t) => t.write);
  const text = snippet(client, { url: s.server.url, name: s.server.name, user: login.trim(), password: password.trim() });

  return (
    <div className="flex flex-col gap-5">
      <Section
        title={__("Connect AI apps to Eventful", "eventful")}
        action={<Badge variant={status.variant}>{status.label}</Badge>}
      >
        <p className="m-0 text-sm text-muted-foreground">
          {__(
            "AI apps such as Claude, ChatGPT and Cursor can read and manage your events, venues, organizers and views through MCP (Model Context Protocol). They sign in as a WordPress user and can do only what that user may do.",
            "eventful",
          )}
        </p>
        <Toggle
          id="eventful-mcp-enabled"
          checked={s.enabled}
          onChange={(on) => busy !== "toggle" && toggle(on)}
          label={__("Allow AI apps to use Eventful (MCP)", "eventful")}
          help={__("When off, Eventful's MCP tools and server are not loaded at all.", "eventful")}
        />
        {s.forced && (
          <p className="m-0 flex items-start gap-2 text-sm text-amber-700 dark:text-amber-400">
            <AlertTriangle aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            {s.forced === "off"
              ? __("Code on this site (the eventful_mcp_enabled filter) keeps MCP off, whatever this switch says.", "eventful")
              : __("Code on this site (the eventful_mcp_enabled filter) keeps MCP on, whatever this switch says.", "eventful")}
          </p>
        )}
      </Section>

      <Section title={__("What MCP needs", "eventful")}>
        <ul className="m-0 -my-3 list-none p-0">
          <Requirement
            ok={wpOk}
            title={sprintf(__("WordPress %s or later", "eventful"), s.wordpress.needs)}
            action={
              !wpOk && s.wordpress.can_update ? (
                <Button asChild variant="outline" size="sm">
                  <a href={s.wordpress.update_url}>{__("Update WordPress", "eventful")}</a>
                </Button>
              ) : null
            }
          >
            {wpOk
              ? sprintf(__("WordPress %s has the Abilities API that MCP tools are built on.", "eventful"), s.wordpress.version)
              : sprintf(__("This site runs WordPress %1$s. MCP tools need the Abilities API, added in WordPress %2$s.", "eventful"), s.wordpress.version, s.wordpress.needs)}
          </Requirement>
          <Requirement
            ok={ad.state === "active"}
            title={__("MCP Adapter plugin", "eventful")}
            action={
              ad.state === "inactive" && ad.can_activate ? (
                <Button type="button" size="sm" onClick={activate} disabled={busy === "adapter"}>
                  {busy === "adapter" ? __("Activating…", "eventful") : __("Activate", "eventful")}
                </Button>
              ) : ad.state === "missing" && ad.install_url ? (
                <Button asChild size="sm">
                  <a href={ad.install_url}>{__("Install", "eventful")}</a>
                </Button>
              ) : null
            }
          >
            {ad.state === "active" &&
              (ad.bundled
                ? __("Active (loaded by another plugin).", "eventful")
                : sprintf(__("Version %s is active. It runs the MCP server that AI apps connect to.", "eventful"), ad.version))}
            {ad.state === "inactive" &&
              (ad.can_activate
                ? __("Installed, but not active. Activate it to turn on the MCP server.", "eventful")
                : __("Installed, but not active. Ask an administrator who can activate plugins.", "eventful"))}
            {ad.state === "missing" && (
              <>
                {ad.install_url
                  ? __("Not installed. It is the WordPress team's free plugin on wordpress.org; Install opens WordPress's own install screen.", "eventful")
                  : __("Not installed. Ask an administrator who can install plugins to add it from wordpress.org.", "eventful")}{" "}
                <a href={ad.page_url} target="_blank" rel="noreferrer" className="text-primary underline">
                  {__("About the MCP Adapter", "eventful")}
                  <span className="sr-only">{__("(opens in a new tab)", "eventful")}</span>
                </a>
              </>
            )}
          </Requirement>
          <Requirement
            ok={apOk}
            warn={!apOk}
            title={__("Application Passwords", "eventful")}
          >
            {apOk
              ? __("AI apps sign in with an Application Password: a separate password for each app, which you can revoke at any time without changing your own.", "eventful")
              : !s.app_passwords.supported
                ? __("Application Passwords need HTTPS on a live site. Turn on HTTPS for this site first.", "eventful")
                : __("Application Passwords are turned off on this site or for your account (often by a security plugin). AI apps cannot sign in until they are allowed.", "eventful")}
          </Requirement>
        </ul>
      </Section>

      <Section title={__("Connect an AI app", "eventful")}>
        {!s.ready && (
          <p className="m-0 flex items-start gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
            <AlertTriangle aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            {!s.enabled || s.forced === "off"
              ? __("MCP is off, so an AI app cannot connect yet. Turn it on above.", "eventful")
              : __("Finish the steps under “What MCP needs” first; until then an AI app cannot connect.", "eventful")}
          </p>
        )}
        <div className="flex flex-col gap-1.5">
          <span className="text-sm font-medium text-foreground">{__("Server address", "eventful")}</span>
          <div className="flex flex-wrap items-center gap-2">
            <code className="m-0 min-w-0 flex-1 truncate rounded-md border border-border bg-muted/40 px-3 py-2 text-sm">{s.server.url}</code>
            <CopyButton text={s.server.url} label={__("Copy the server address", "eventful")} />
          </div>
        </div>

        <ol className="m-0 flex list-none flex-col gap-4 p-0">
          <li className="flex flex-col gap-1.5">
            <span className="text-sm font-medium text-foreground">{__("1. Create an Application Password", "eventful")}</span>
            <span className="text-sm text-muted-foreground">
              {__("In your profile, under Application Passwords, type a name (for example “Claude”), click Add, and copy the password WordPress shows once.", "eventful")}
            </span>
            <div>
              <Button asChild variant="outline" size="sm">
                <a href={s.app_passwords.url} target="_blank" rel="noreferrer">
                  {__("Open my profile", "eventful")}
                  <ExternalLink aria-hidden="true" />
                  <span className="sr-only">{__("(opens in a new tab)", "eventful")}</span>
                </a>
              </Button>
            </div>
          </li>
          <li className="flex flex-col gap-1.5">
            <span className="text-sm font-medium text-foreground">{__("2. Fill in the settings for your AI app", "eventful")}</span>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="flex flex-col gap-1 text-sm text-foreground" htmlFor="eventful-mcp-user">
                {__("Username", "eventful")}
                <Input id="eventful-mcp-user" value={login} autoComplete="off" spellCheck={false} onChange={(e) => setUser(e.target.value)} />
              </label>
              <label className="flex flex-col gap-1 text-sm text-foreground" htmlFor="eventful-mcp-password">
                {__("Application Password", "eventful")}
                <Input
                  id="eventful-mcp-password"
                  type="password"
                  value={password}
                  autoComplete="off"
                  spellCheck={false}
                  placeholder="xxxx xxxx xxxx xxxx xxxx xxxx"
                  onChange={(e) => setPassword(e.target.value)}
                />
              </label>
            </div>
            <span className="text-xs text-muted-foreground">
              {__("Only used on this page to fill in the settings below. It is not sent anywhere or saved.", "eventful")}
            </span>
          </li>
          <li className="flex flex-col gap-2">
            <span className="text-sm font-medium text-foreground">{__("3. Copy the settings into your AI app", "eventful")}</span>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Tabs tabs={CLIENTS} value={client} onChange={setClient} label={__("AI app", "eventful")} />
              <CopyButton text={text} label={__("Copy the settings", "eventful")} />
            </div>
            {/* Wrapped, not scrolled: Copy takes the text itself, not the lines. */}
            <pre className="m-0 max-h-80 overflow-auto rounded-md border border-border bg-muted/40 p-3 text-xs leading-relaxed break-all whitespace-pre-wrap">
              <code className="bg-transparent p-0 text-xs">{text}</code>
            </pre>
            <span className="text-sm text-muted-foreground">{instructions(client)}</span>
            {password && (
              <span className="text-xs text-amber-700 dark:text-amber-400">
                {__("These settings contain your Application Password. Keep them private; if they leak, revoke the password in your profile.", "eventful")}
              </span>
            )}
          </li>
        </ol>
      </Section>

      <Section title={sprintf(__("Eventful's tools (%d)", "eventful"), s.tools.length)}>
        <p className="m-0 text-sm text-muted-foreground">
          {__(
            "New events are saved as drafts unless you ask for another status. Nothing is deleted: removing moves items to the trash. Bulk changes and trashing show what would change first and wait for your yes.",
            "eventful",
          )}
        </p>
        <div className="grid gap-4 sm:grid-cols-2">
          {[
            [__("Read", "eventful"), reads],
            [__("Create and change", "eventful"), writes],
          ].map(([heading, list]) => (
            <div key={heading}>
              <h3 className="m-0 mb-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase">{heading}</h3>
              <ul className="m-0 list-none p-0">
                {list.map((t) => (
                  <li key={t.name} className="flex items-baseline justify-between gap-2 py-1 text-sm">
                    <span className="text-foreground">{t.label}</span>
                    <code className="truncate bg-transparent p-0 text-xs text-muted-foreground">{t.name}</code>
                  </li>
                ))}
              </ul>
            </div>
          ))}
        </div>
        <div>
          <Button type="button" variant="ghost" size="sm" onClick={reload}>
            {__("Check again", "eventful")}
          </Button>
        </div>
      </Section>
    </div>
  );
}

/**
 * The whole screen: the settings rail on the left and the section on the
 * right, the same shell as the other settings sections.
 *
 * @param {object}   props
 * @param {Array}    props.rail       The shared settings rail.
 * @param {Function} props.onSelect   Picks another section (id).
 */
export default function McpScreen({ rail, onSelect }) {
  const [mobileOpen, setMobileOpen] = useState(false);
  const title = useMemo(() => __("AI & MCP", "eventful"), []);
  return (
    <div className="ep-settings-shell">
      <Card className="relative h-full overflow-clip rounded-none p-0">
        <div className="flex h-full items-stretch">
          <SettingsRail
            rail={rail}
            active={MCP_SECTION}
            onSelect={(id) => {
              setMobileOpen(false);
              onSelect(id);
            }}
            mobileOpen={mobileOpen}
            setMobileOpen={setMobileOpen}
          />
          <div className="flex h-full min-w-0 flex-1 flex-col bg-background">
            <div className="flex min-h-15.25 shrink-0 flex-wrap items-center justify-between gap-3 border-b border-border bg-card px-4 py-2">
              <div className="flex items-center gap-2">
                <button
                  type="button"
                  onClick={() => setMobileOpen(true)}
                  aria-label={__("Open sections", "eventful")}
                  className="flex cursor-pointer items-center gap-1.5 rounded-lg border border-input bg-card px-2.5 py-1.5 text-sm font-medium text-foreground transition-colors hover:bg-accent md:hidden"
                >
                  <PanelLeft className="size-4" />
                </button>
                <h2 className="m-0 truncate text-sm font-semibold text-foreground 2xl:text-base">{title}</h2>
              </div>
            </div>
            <div className="ep-scroll-hidden min-h-0 flex-1 overflow-y-auto">
              <div className="mx-auto w-full max-w-5xl p-5 pb-10">
                <McpPanel />
              </div>
            </div>
          </div>
        </div>
      </Card>
    </div>
  );
}
