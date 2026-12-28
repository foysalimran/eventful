import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import {
  ChevronRight,
  LifeBuoy,
  PanelLeftClose,
  PanelLeftOpen,
} from "lucide-react";

import { cn } from "@/lib/utils";
import { buildModel, iconFor } from "@/lib/settingsRailModel";
import { __ } from "@/lib/i18n";

const RAIL_EXPANDED = 256;
const RAIL_COLLAPSED = 64;

const SIDEBAR_KEY = "dfs_settings_sidebar";

const ep = window.eventfulAdmin || {};

/**
 * The settings section rail — desktop column, mobile drawer and its backdrop.
 *
 * Extracted from Settings.jsx so the Help page can mount the SAME navigation
 * rather than a copy of it: Help is one of the destinations in this rail (the
 * "Get Help" row at the bottom), so it has to keep the rail on screen or the
 * user lands somewhere with no way back into the sections.
 *
 * Owns its own collapse state (persisted) because nothing outside the rail
 * needs it — the width lives entirely on the <nav> below. `mobileOpen` IS a
 * prop, because the toolbar that opens it belongs to the host page.
 *
 * `rail` is optional: pass the model when the host already built it (the
 * Settings page has it for the panels too), and the rail fetches the schema
 * itself when it doesn't (the Help page has no other reason to load it).
 */
export default function SettingsRail({
  rail: railProp,
  active = null,
  onSelect,
  mobileOpen,
  setMobileOpen,
}) {
  const [fetchedRail, setFetchedRail] = useState([]);
  const rail = railProp ?? fetchedRail;
  const needsFetch = !railProp;

  useEffect(() => {
    if (!needsFetch) return undefined;
    let cancelled = false;
    fetch(`${ep.restUrl}/settings`, { headers: { "X-WP-Nonce": ep.nonce } })
      .then((r) => {
        if (!r.ok) throw new Error();
        return r.json();
      })
      .then((d) => {
        if (!cancelled) setFetchedRail(buildModel(d.schema || []).rail);
      })
      .catch(() => {
        /* The rail simply stays empty; the page it frames still renders. */
      });
    return () => {
      cancelled = true;
    };
  }, [needsFetch]);

  const [collapsed, setCollapsed] = useState(() => {
    try {
      return localStorage.getItem(SIDEBAR_KEY) === "1";
    } catch {
      return false;
    }
  });
  const toggleSidebar = () => {
    setCollapsed((p) => {
      try {
        localStorage.setItem(SIDEBAR_KEY, p ? "0" : "1");
      } catch {
        /* ignore storage failures (private mode, etc.) */
      }
      return !p;
    });
  };

  // Collapsible rail groups. One id, not a set: the rail shows a single open
  // group at a time, and a lone value makes that structural rather than
  // something every writer has to remember to enforce.
  const [openGroup, setOpenGroup] = useState(null);

  /**
   * A group header is a destination, not just a disclosure: opening one loads
   * its first section, so the panel beside the rail is never left showing the
   * group you just navigated away from.
   *
   * Re-clicking the group you are already inside collapses it and leaves the
   * selection alone — closing a drawer should not change what you were reading.
   */
  const selectGroup = (node) => {
    const first = node.children?.[0];
    const isOpen = openGroup === node.id;
    const ownsActive = node.children?.some((c) => c.id === active);

    if (isOpen && ownsActive) {
      setOpenGroup(null);
      return;
    }

    // Opening this one closes whichever was open, in a single state write —
    // so the two heights animate against each other instead of fighting.
    setOpenGroup(node.id);
    if (first && !ownsActive) onSelect?.(first.id);
  };

  // The rail always shows the trail to the active section: the group owning it
  // is open, and nothing else is.
  //
  // The `: null` matters as much as the id. Selecting a top-level section that
  // belongs to no group has to *close* whatever was open — leaving it expanded
  // strands a trail pointing at a section you are no longer in.
  useEffect(() => {
    if (!active || !rail.length) return;
    const group = rail.find(
      (r) => r.type === "group" && r.children?.some((c) => c.id === active),
    );
    setOpenGroup(group ? group.id : null);
  }, [active, rail]);

  return (
    <>
      {/* ── Mobile backdrop — fades smoothly ─────── */}
      <div
        className="fixed inset-0 z-20 md:hidden"
        onClick={() => setMobileOpen(false)}
        style={{
          background: "rgba(0,0,0,0.3)",
          opacity: mobileOpen ? 1 : 0,
          pointerEvents: mobileOpen ? "auto" : "none",
          transition: "opacity 250ms ease",
        }}
      />

      {/* ── Desktop sidebar — width collapses, fixed in place ─────── */}
      <nav
        className="hidden h-full shrink-0 border-r bg-card md:block"
        style={{
          width: collapsed ? RAIL_COLLAPSED : RAIL_EXPANDED,
          transition: "width 300ms cubic-bezier(0.2,0,0,1)",
          overflow: "hidden",
        }}
      >
        <div className="flex h-full flex-col overflow-hidden">
          <div
            className={cn(
              "flex min-h-15.25 shrink-0 items-center justify-between gap-2 border-b border-border px-4 py-2",
              collapsed && "justify-center",
            )}
          >
            {/* The column titles itself now that the product mark lives in the
                top bar. Collapsed, the title has nowhere to go, so the header
                becomes the expand control on its own — the icon badge that used
                to serve that purpose has moved. */}
            {collapsed ? (
              <button
                type="button"
                onClick={toggleSidebar}
                aria-label={__("Expand sidebar", "eventful")}
                title={__("Expand sidebar", "eventful")}
                className="flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
              >
                <PanelLeftOpen className="size-4.5" />
              </button>
            ) : (
              <>
                <h2 className="m-0 min-w-0 truncate text-base font-semibold text-foreground">
                  {__("Settings", "eventful")}
                </h2>
                <button
                  type="button"
                  onClick={toggleSidebar}
                  aria-label={__("Collapse sidebar", "eventful")}
                  title={__("Collapse sidebar", "eventful")}
                  className="flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                >
                  <PanelLeftClose className="size-4.5" />
                </button>
              </>
            )}
          </div>

          <div className="flex min-h-0 flex-1 flex-col overflow-y-auto overflow-x-hidden pb-4">
            {rail.map((node) => {
              const Icon = iconFor(node.icon);

              // Draws nothing. A flattened area's sections are top-level rows
              // in their own right, so the node exists only to record that
              // they belong together — which is what the panel eyebrow and
              // ?section=<area> links read. See buildModel.
              if (node.type === "label") return null;

              return node.type === "group" ? (
                <NavGroup
                  key={node.id}
                  icon={Icon}
                  label={node.title}
                  open={openGroup === node.id}
                  onToggle={() => selectGroup(node)}
                  collapsed={collapsed}
                  hasActive={node.children?.some((c) => c.id === active)}
                >
                  {node.children.map((child) => (
                    <NavItem
                      key={child.id}
                      icon={iconFor(child.icon)}
                      label={child.title}
                      active={active === child.id}
                      onClick={() => onSelect?.(child.id)}
                      nested
                    />
                  ))}
                </NavGroup>
              ) : (
                <NavItem
                  key={node.id}
                  icon={Icon}
                  label={node.title}
                  active={active === node.id}
                  onClick={() => onSelect?.(node.id)}
                  collapsed={collapsed}
                />
              );
            })}
          </div>

          <div className="shrink-0 border-t">
            <Link
              to="/help"
              title={collapsed ? __("Get Help", "eventful") : undefined}
              className={cn(
                "flex w-full items-center text-sm no-underline transition-colors",
                collapsed ? "justify-center px-0 py-2.5" : "gap-3 px-4 py-2.5",
                active === "help"
                  ? "bg-accent font-medium text-foreground"
                  : "text-muted-foreground hover:bg-accent/60 hover:text-foreground",
              )}
            >
              <LifeBuoy className="size-4 shrink-0" aria-hidden="true" />
              {!collapsed && <span>{__("Get Help", "eventful")}</span>}
            </Link>
          </div>
        </div>
      </nav>

      {/* ── Mobile sidebar — slides in/out ─────────── */}
      <nav
        className="fixed inset-y-0 left-0 z-30 w-64 border-r bg-card md:hidden"
        style={{
          transform: mobileOpen ? "translateX(0)" : "translateX(-100%)",
          transition: "transform 300ms cubic-bezier(0.2,0,0,1)",
          willChange: "transform",
        }}
      >
        <div className="flex h-full flex-col overflow-y-auto overflow-x-hidden pb-4 pt-10.25">
          <div className="flex min-h-15.25 shrink-0 items-center justify-between border-b border-border px-4 py-2">
            {/* Titled the same as the desktop column. The drawer keeps its
                tap-to-close, which is the only way back out of it. */}
            <button
              type="button"
              onClick={() => setMobileOpen(false)}
              className="flex min-w-0 cursor-pointer items-center rounded-md transition-colors"
            >
              <span className="text-base font-semibold whitespace-nowrap text-foreground">
                {__("Settings", "eventful")}
              </span>
            </button>
          </div>
          <div className="flex min-h-0 flex-1 flex-col overflow-y-auto">
            {rail.map((node) => {
              const Icon = iconFor(node.icon);
              const pick = (id) => {
                onSelect?.(id);
                setMobileOpen(false);
              };

              if (node.type === "label") return null;

              return node.type === "group" ? (
                <NavGroup
                  key={node.id}
                  icon={Icon}
                  label={node.title}
                  open={openGroup === node.id}
                  onToggle={() => selectGroup(node)}
                  collapsed={false}
                  hasActive={node.children?.some((c) => c.id === active)}
                >
                  {node.children.map((child) => (
                    <NavItem
                      key={child.id}
                      icon={iconFor(child.icon)}
                      label={child.title}
                      active={active === child.id}
                      onClick={() => pick(child.id)}
                      nested
                    />
                  ))}
                </NavGroup>
              ) : (
                <NavItem
                  key={node.id}
                  icon={Icon}
                  label={node.title}
                  active={active === node.id}
                  onClick={() => pick(node.id)}
                  collapsed={false}
                />
              );
            })}
          </div>
          <div className="shrink-0 border-t">
            <Link
              to="/help"
              onClick={() => setMobileOpen(false)}
              className={cn(
                "flex w-full items-center gap-3 px-4 py-2.5 text-sm no-underline transition-colors",
                active === "help"
                  ? "bg-accent font-medium text-foreground"
                  : "text-muted-foreground hover:bg-accent/60 hover:text-foreground",
              )}
            >
              <LifeBuoy className="size-4 shrink-0" aria-hidden="true" />
              <span>{__("Get Help", "eventful")}</span>
            </Link>
          </div>
        </div>
      </nav>
    </>
  );
}

/* ── Sidebar nav components ─────────────────────────────────────────────── */

const LABEL_STYLE = (collapsed) => ({
  maxWidth: collapsed ? 0 : 160,
  opacity: collapsed ? 0 : 1,
  overflow: "hidden",
  whiteSpace: "nowrap",
  transition: "max-width 300ms cubic-bezier(0.2,0,0,1), opacity 200ms ease",
});

function NavItem({ icon: Icon, label, active, onClick, collapsed, nested }) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-current={active ? "page" : undefined}
      title={collapsed ? label : undefined}
      className={cn(
        "flex w-full cursor-pointer items-center overflow-hidden text-left text-sm transition-colors duration-150",
        // Every child draws its own left border. Together they form the rail,
        // and the border's colour *is* the state — so there is no separate
        // marker to keep aligned with anything.
        nested && !collapsed
          ? "ml-3 gap-2.5 border-l-2 py-1.5 pl-3 pr-4"
          : collapsed
            ? "justify-center gap-3 px-0 py-3"
            : "gap-3 px-4 py-3",
        nested && !collapsed
          ? active
            ? "border-primary font-medium text-foreground"
            : "border-border text-muted-foreground hover:border-gray-400 hover:text-foreground"
          : active
            ? "bg-accent font-medium text-foreground"
            : "text-muted-foreground hover:bg-accent hover:text-foreground",
      )}
    >
      {Icon && <Icon className="size-4 shrink-0" />}
      <span className="text-sm" style={LABEL_STYLE(collapsed)}>
        {label}
      </span>
    </button>
  );
}

function NavGroup({
  icon: Icon,
  label,
  open,
  onToggle,
  collapsed,
  hasActive,
  children,
}) {
  return (
    <div>
      <button
        type="button"
        onClick={onToggle}
        aria-expanded={open}
        title={collapsed ? label : undefined}
        className={cn(
          "flex w-full cursor-pointer items-center overflow-hidden text-left text-sm transition-colors duration-150",
          collapsed ? "justify-center px-0 py-3" : "px-4 py-3 gap-3",
          // An open group stays filled while you read its children, so the
          // trail back up to where you are never disappears.
          hasActive || open
            ? "bg-accent font-medium text-foreground"
            : "text-muted-foreground hover:bg-accent hover:text-foreground",
        )}
      >
        {Icon ? (
          <Icon className="size-4 shrink-0" />
        ) : (
          <span className="size-4 shrink-0 text-xs font-bold">
            {label.charAt(0)}
          </span>
        )}
        <span className="flex-1 text-sm" style={LABEL_STYLE(collapsed)}>
          {label}
        </span>
        <ChevronRight
          className={cn(
            "size-3.5 shrink-0 text-muted-foreground/50 transition-transform duration-300",
            open && "rotate-90",
          )}
          style={{
            opacity: collapsed ? 0 : 1,
            transition: "opacity 200ms ease, transform 300ms ease",
          }}
        />
      </button>
      {/* Height animates via grid-template-rows 0fr → 1fr. Children stay
          mounted, so there is nothing to measure and nothing to jump: the
          transition is correct for any number of items and interrupts cleanly
          when a group is closed mid-open. `invisible` (not `hidden`) keeps the
          collapsed links out of the tab order while still allowing the close to
          animate. */}
      <div
        className={cn(
          "grid transition-all duration-300 ease-out motion-reduce:transition-none",
          open && !collapsed
            ? "grid-rows-[1fr] opacity-100"
            : "grid-rows-[0fr] opacity-0 invisible",
        )}
      >
        {/* min-h-0 is load-bearing: a grid item's min-height resolves to auto,
            so without it the row refuses to shrink below its content and the
            close snaps instead of animating. */}
        <div className="min-h-0 overflow-hidden">
          <div className="flex flex-col">{children}</div>
        </div>
      </div>
    </div>
  );
}

