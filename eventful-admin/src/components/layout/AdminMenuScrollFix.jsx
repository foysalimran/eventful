import { useEffect } from "react";

/**
 * Gives the WordPress admin menu its own scroll, independent of the plugin's
 * content pane — and keeps its hover flyouts working while it does.
 *
 * Why this is needed at all: `.ep-settings-shell` (index.css) locks the page
 * to the viewport height so the plugin's own rail and toolbar stay put, which
 * means the document never scrolls. A WP menu taller than the screen then has
 * no way to reach its bottom items, because nothing scrolls it.
 *
 * Why it needs JS rather than a CSS rule: making `#adminmenuwrap` a scroll
 * container clips every submenu flyout, since WP paints them at
 * `position: absolute; left: 160px` — outside the 160px menu box. Switching
 * them to `position: fixed` on its own does not help either: WP opens a flyout
 * with `top: -1px` measured against its own row, so as a fixed offset that
 * would stack every flyout at the top of the screen. Both earlier attempts at
 * this shipped the CSS without the re-anchoring and broke hover, which is what
 * `place()` below exists to prevent — it recomputes real viewport coordinates
 * for the flyout each time one opens.
 *
 * Only engages when the menu genuinely overflows on desktop. On an install
 * whose menu already fits, nothing here touches it and WP's own behaviour is
 * left completely alone.
 *
 * Renders nothing.
 */
const WRAP_ID = "adminmenuwrap";
const FIXED_CLASS = "ep-adminmenu-fixed";
const ADMIN_BAR = 32; // desktop only — see the >=783px guard in index.css.
const DESKTOP_MIN = 783;

export default function AdminMenuScrollFix() {
  useEffect(() => {
    const wrap = document.getElementById(WRAP_ID);
    if (!wrap) return undefined;

    let active = false;

    /** The flyout belonging to a top-level row, or null when it has none. */
    const flyoutFor = (li) => {
      if (!li) return null;
      const sub = li.querySelector(":scope > .wp-submenu");
      if (!sub) return null;
      // The current menu's submenu is expanded inline (not a flyout) unless
      // the whole menu is folded to icons, in which case everything flies out.
      const folded = document.body.classList.contains("folded");
      if (!folded && li.classList.contains("wp-has-current-submenu")) return null;
      return sub;
    };

    const clear = (sub) => {
      if (!sub) return;
      sub.removeAttribute("data-ep-flyout");
      sub.style.position = "";
      sub.style.top = "";
      sub.style.left = "";
    };

    /** Re-anchor an opening flyout to viewport coordinates. */
    const place = (li, sub) => {
      const row = li.getBoundingClientRect();
      const box = wrap.getBoundingClientRect();
      sub.setAttribute("data-ep-flyout", "");
      sub.style.position = "fixed";
      sub.style.left = `${Math.round(box.right)}px`;
      // Measured after `position: fixed` so the height is the flyout's own,
      // then clamped so a long submenu near the bottom stays on screen.
      const height = sub.offsetHeight;
      const top = Math.min(
        Math.max(row.top - 1, ADMIN_BAR),
        Math.max(ADMIN_BAR, window.innerHeight - height),
      );
      sub.style.top = `${Math.round(top)}px`;
    };

    const onOver = (e) => {
      if (!active) return;
      const li = e.target.closest?.("#adminmenu > li.menu-top");
      if (!li) return;
      const sub = flyoutFor(li);
      if (sub) place(li, sub);
    };

    const onOut = (e) => {
      const li = e.target.closest?.("#adminmenu > li.menu-top");
      if (!li) return;
      // Ignore moves that stay inside the same row (e.g. onto the flyout).
      if (li.contains(e.relatedTarget)) return;
      clear(li.querySelector(":scope > .wp-submenu"));
    };

    /** Turn the whole thing on only while the menu really overflows. */
    const measure = () => {
      const fits =
        window.innerWidth < DESKTOP_MIN ||
        wrap.scrollHeight <= window.innerHeight - ADMIN_BAR + 1;

      if (fits === !active) return; // no change
      active = !fits;
      document.body.classList.toggle(FIXED_CLASS, active);
      if (!active) {
        wrap
          .querySelectorAll(".wp-submenu[data-ep-flyout]")
          .forEach((sub) => clear(sub));
      }
    };

    measure();

    window.addEventListener("resize", measure);
    // childList only: reacting to attributes would re-enter on the inline
    // styles `place()` writes, and WP toggles classes on every hover.
    const observer = new MutationObserver(measure);
    observer.observe(wrap, { childList: true, subtree: true });
    wrap.addEventListener("mouseover", onOver);
    wrap.addEventListener("mouseout", onOut);

    return () => {
      window.removeEventListener("resize", measure);
      observer.disconnect();
      wrap.removeEventListener("mouseover", onOver);
      wrap.removeEventListener("mouseout", onOut);
      wrap
        .querySelectorAll(".wp-submenu[data-ep-flyout]")
        .forEach((sub) => clear(sub));
      document.body.classList.remove(FIXED_CLASS);
    };
  }, []);

  return null;
}
