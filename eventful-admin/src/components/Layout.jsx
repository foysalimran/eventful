import { memo, useEffect } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import { PAGE_SLUG, pathToSlug, pageSlugFromHref, slugToPath } from "../routes";

/** The WordPress menu element the plugin's items live in. */
const MENU_ID = `toplevel_page_${PAGE_SLUG}`;

/**
 * Keeps the WordPress sidebar and the React router in step.
 *
 * Two directions, both needed for the admin to behave like one application
 * rather than two that happen to share a page:
 *
 *  - a click on an Eventful menu item is routed through the SPA instead of
 *    reloading the whole admin, and
 *  - the menu's highlighting follows the current route, which WordPress cannot
 *    do on its own because the route lives in the URL fragment and the fragment
 *    is never sent to the server.
 *
 * Renders its children unchanged.
 */
function LayoutComponent({ children }) {
  const location = useLocation();
  const navigate = useNavigate();

  // Intercept clicks on the Eventful menu. Modified clicks (new tab,
  // middle-click, …) are left alone so the browser's own behaviour still works.
  useEffect(() => {
    const onClick = (e) => {
      if (
        e.defaultPrevented ||
        e.button !== 0 ||
        e.metaKey ||
        e.ctrlKey ||
        e.shiftKey ||
        e.altKey
      ) {
        return;
      }

      const menu = document.getElementById(MENU_ID);
      if (!menu) return;

      const link = e.target.closest("a");
      if (!link || !menu.contains(link)) return;

      const slug = pageSlugFromHref(link.getAttribute("href") || "");
      if (!slug) return;

      const path = slugToPath(slug);
      if (!path) return;

      e.preventDefault();
      navigate(path);
    };

    document.addEventListener("click", onClick);
    return () => document.removeEventListener("click", onClick);
  }, [navigate]);

  // Mirror the current route onto the sidebar's active state.
  useEffect(() => {
    const currentSlug = pathToSlug(location.pathname);
    const menu = document.getElementById(MENU_ID);
    if (!menu || !currentSlug) return;

    const items = menu.querySelectorAll(".wp-submenu li");
    items.forEach((li) => li.classList.remove("current"));

    // Editing an existing view has no menu item of its own — "Add New View" is
    // a different destination — so it falls back to highlighting the list.
    const path = location.pathname;
    const isExistingView = path.startsWith("/views/") && path !== "/views/new";

    items.forEach((li) => {
      const a = li.querySelector("a");
      if (!a) return;

      const menuSlug = pageSlugFromHref(a.getAttribute("href") || "");
      if (!menuSlug) return;

      if (menuSlug === currentSlug && !isExistingView) {
        li.classList.add("current");
      } else if (isExistingView && menuSlug === PAGE_SLUG) {
        li.classList.add("current");
      }
    });

    // The plugin's menu is always the open one while the SPA is on screen.
    menu.classList.add("wp-has-current-submenu", "wp-menu-open");
    menu.classList.remove("wp-not-current-submenu");
  }, [location.pathname]);

  return <>{children}</>;
}

export default memo(LayoutComponent);
