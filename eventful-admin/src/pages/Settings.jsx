import { useMemo } from "react";
import { useSearchParams } from "react-router-dom";
import McpScreen, { MCP_SECTION, withMcpSection } from "@core/McpSettings";

import SettingsScreen from "@/components/SettingsScreen";
import { buildModel, readSectionParam } from "@/lib/settingsRailModel";
import { __ } from "@/lib/i18n";

const ep = window.eventfulAdmin || {};

/** Remembered section, shared by both screens so the page reopens where it was. */
const STORAGE_KEY = "eventful_settings_active_section";

/** Replace Layout's one section (its option tab id). */
const REPLACE_LAYOUT = "replace_layout";

/**
 * The Settings route.
 *
 * Two options live here under one rail: `eventful_settings` (colours,
 * accessibility strings, advanced toggles, under the field ids the previous
 * admin used) and `eventful_replace_layout` (the rules that swap The Events
 * Calendar's archive and single-event output for an Eventful layout). Each
 * keeps its own endpoint and Save, so this page shows one screen or the other
 * by `?section=`, and both draw the same rail.
 */
export default function Settings() {
  const [searchParams, setSearchParams] = useSearchParams();

  // Built from the inlined nav trees (fields stripped), so it is there on the
  // first paint. Replace Layout goes after the settings sections, before License.
  const sharedRail = useMemo(() => {
    const settings = buildModel(Array.isArray(ep.settingsNav) ? ep.settingsNav : []).rail;
    const replace = buildModel(Array.isArray(ep.replaceLayoutNav) ? ep.replaceLayoutNav : []).rail;
    const at = settings.findIndex((n) => n.id === "license");
    // AI & MCP (Eventful Core's screen) goes before License too.
    if (at === -1) return withMcpSection([...settings, ...replace]);
    return withMcpSection([...settings.slice(0, at), ...replace, ...settings.slice(at)]);
  }, []);

  let section = readSectionParam(searchParams);
  if (!section) {
    try {
      section = localStorage.getItem(STORAGE_KEY);
    } catch {
      section = null;
    }
  }

  // AI & MCP: not an option screen (status, a switch and set-up help), so
  // it draws its own content beside the same rail.
  if (section === MCP_SECTION && sharedRail.some((n) => n.id === MCP_SECTION)) {
    return (
      <McpScreen
        rail={sharedRail}
        onSelect={(id) => {
          try {
            localStorage.setItem(STORAGE_KEY, id);
          } catch {
            /* ignore storage failures (private mode, etc.) */
          }
          setSearchParams((prev) => {
            const next = new URLSearchParams(prev);
            next.set("section", id);
            return next;
          });
        }}
      />
    );
  }

  if (section === REPLACE_LAYOUT) {
    return (
      <SettingsScreen
        key="replace-layout"
        endpoint="/replace-layout"
        navKey="replace-layout"
        storageKey={STORAGE_KEY}
        sharedRail={sharedRail}
      // Replace Layout is Eventful Pro in its entirety: the front-end engine
      // behind these rules only ships with Pro, so in the free plugin every
      // setting here would save and then do nothing.
      locked
      title={__("Replace Layout", "eventful")}
      lockedDescription={__(
        "Unlock Replace Layout and show your own Eventful layouts in place of The Events Calendar's archive, category, tag and related events sections with Eventful Pro.",
        "eventful",
      )}
      />
    );
  }

  return (
    <SettingsScreen
      key="settings"
      endpoint="/settings"
      navKey="settings"
      storageKey={STORAGE_KEY}
      sharedRail={sharedRail}
    />
  );
}
