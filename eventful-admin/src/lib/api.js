/**
 * REST URL builder that works under BOTH permalink modes.
 *
 * With pretty permalinks, `rest_url()` gives `https://site/wp-json/domain-for-sale/v1`
 * and plain string concatenation works. With the "Plain" permalink structure it
 * gives `https://site/index.php?rest_route=/domain-for-sale/v1` — appending a
 * path that carries its own query string (`/posts/domain?page=1`) produces a
 * URL with two `?`, the params are swallowed into `rest_route`, the route no
 * longer matches and the request 404s (symptom: every admin list shows empty
 * after switching permalinks to Plain).
 *
 * This helper joins the endpoint path onto the base and, when the base already
 * has a query string, merges the path's own query with `&` instead of `?`.
 *
 * @param {string} base The localized REST base (e.g. `ep.restUrl`).
 * @param {string} path Endpoint path, optionally with a query string
 *                      (e.g. `/posts/domain?page=1`).
 * @returns {string} A URL valid under both permalink modes.
 */
export function apiUrl(base, path) {
  const b = base || "";
  if (b.includes("?")) {
    return b + path.replace("?", "&");
  }
  return b + path;
}
