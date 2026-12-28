import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import {
  BookOpen,
  Clapperboard,
  LifeBuoy,
  Star,
  Play,
  ArrowUpRight,
  Check,
  Download,
  ExternalLink,
  Loader2,
  PanelLeft,
  X,
} from "lucide-react";

import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import SettingsRail from "@/components/layout/SettingsRail";
import { usePersistentTab } from "@/hooks/usePersistentTab";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";
import LITE_VS_PRO from "@/data/liteVsPro";

const LIST = "PLFuHGu8boBjk";

const epCfg = window.eventfulAdmin || {};

// Resolve a plugin image URL from the SPA's runtime config (mirrors the Free
// plugin's `asset()` helper). Icons live in src/Admin/assets/images/.
const asset = (file) => {
  const offers = window.eventfulAdmin || {};
  return `${offers.dirUrl || ""}src/Admin/assets/images/${file}`;
};

// Reviewer avatars live beside the rest of the Get Help artwork, in
// src/Admin/HelpPage/assets/images/ — a different directory from the plugin
// icons above, hence its own resolver rather than a second argument to asset().
const reviewAvatar = (file) => {
  const offers = window.eventfulAdmin || {};
  return `${offers.dirUrl || ""}src/Admin/HelpPage/assets/images/${file}`;
};

/**
 * Reviews left on WordPress.org, carried over verbatim from the classic Get
 * Help page (src/Admin/HelpPage/Help.php) — same wording, same reviewers, same
 * links to the original topics. Nothing here is written for the page: each one
 * is a real review, and the title links to it so a reader can check.
 */
const REVIEWS = [
  {
    name: "Bird House Digital",
    title: __("Awesome tool for sites with The Events Calendar", "eventful"),
    url: "https://wordpress.org/support/topic/awesome-tool-for-sites-with-the-events-calendar/",
    text: __(
      "I am loving the layout options for The Events Calendar. I\u2019m using this plugin for clients who want more control over their layouts but don\u2019t want to always come through a developer to get small changes. It\u2019s doing the job wonderfully. I am also impressed with the fast and responsive support. Thanks guys, keep it up!",
      "eventful",
    ),
    avatar: "bird-house-digital.png",
  },
  {
    name: "Robin",
    title: __("Invaluable help", "eventful"),
    url: "https://wordpress.org/support/topic/invaluable-help/",
    text: __(
      "After experiencing issues with the module that I couldn\u2019t resolve, the team offered to help and take direct action on my site, and they took the time to do so. Everything is back to normal now, and I\u2019m very happy about that. Thanks again to the Themeatelier team for their follow-up!",
      "eventful",
    ),
    avatar: "user_image.jpg",
  },
  {
    name: "Whitelily85",
    title: __("Good plugin and good support!", "eventful"),
    url: "https://wordpress.org/support/topic/good-plugin-and-good-support-86/",
    text: __(
      "I recently started using this plugin and ran into a few minor issues. I contacted the support team and they quickly provided a solution. Many thanks for the assistance and for the nice work with this plugin, very easy to set up!",
      "eventful",
    ),
    avatar: "user_image.jpg",
  },
];

const REVIEWS_URL = "https://wordpress.org/support/plugin/eventful/reviews/";

/** Marketing links, taken from the SPA config so a filter can override them. */
const PRO_URL = epCfg.proUrl || "https://wpeventful.com/pricing/";
const DEMO_URL = "https://wpeventful.com/";

/** The tabs across the top, in the order Domain For Sale presents them. */
const TABS = [
  { key: "get-start", label: __("Get Started", "eventful") },
  { key: "recommended", label: __("Recommended", "eventful") },
  { key: "lite-to-pro", label: __("Lite Vs Pro", "eventful") },
  { key: "pro-plugins", label: __("Pro Plugins", "eventful") },
];

const PRO_PLUGINS = [
  {
    name: __(
      "Domain For Sale - Domain Landing Pages & Auctions for WordPress",
      "eventful",
    ),
    desc: __(
      "Turn any parked domain into a landing page that takes offers and runs auctions, with templates, escrow payments and an offer inbox.",
      "eventful",
    ),
    url: "https://wpdomainforsale.com/pricing/",
    icon: asset("domain-for-sale-icon.webp"),
  },
  {
    name: __("Darkify - WordPress Dark Mode Plugin", "eventful"),
    desc: __(
      "Darkify – is an extremely advanced dark mode plugin for any WordPress website. The plugin has the option to enable a dark mode switcher for the front end and also WordPress admin.",
      "eventful",
    ),
    url: "https://darkifywp.com/pricing/",
    icon: asset("dark-sun.svg"),
  },
  {
    name: __(
      "WhatsApp Chat Help - Chat Support Plugin for WordPress",
      "eventful",
    ),
    desc: __(
      "WhatsApp Chat Help allows website owners to easily add a WhatsApp chat support button to their WordPress site.",
      "eventful",
    ),
    url: "http://wpchathelp.com/pricing/",
    icon: asset("chat-help.webp"),
  },
  {
    name: __(
      "Better Chat Support - WordPress Chat Plugin",
      "eventful",
    ),
    desc: __(
      "Add a Facebook Messenger live chat button to your WordPress site and connect with visitors in real time to turn them into loyal customers.",
      "eventful",
    ),
    url: "https://betterchatsupport.com/",
    icon: asset("messenger.webp"),
  },
  {
    name: __(
      "GreetPlayer – Video Player, Video Bubble & Audio Player Plugin",
      "eventful",
    ),
    desc: __(
      "Video and audio player, floating video bubble and playlists with call-to-action buttons and built-in analytics.",
      "eventful",
    ),
    url: "https://greetplayer.com/pricing/",
    icon: asset("greet-logo.webp"),
  },
  {
    name: __(
      "Eventful for Elementor - Events Showcase for The 'The Events Calendar'",
      "eventful",
    ),
    desc: __(
      "Easily display events from The Events Calendar plugin with Elementor widgets, offering seamless customization and powerful layout options.",
      "eventful",
    ),
    url: "https://themeatelier.net/downloads/eventful-for-elementor/",
    icon: asset("eventful-elementor.webp"),
  },
];

const VIDEOS = [
  {
    id: "ZX-mi4n9GPM",
    title: __(
      "Eventful Events Calendar - Complete Tutorial | The Events Calendar | Best Events Calendar Plugin",
      "eventful",
    ),
    duration: "11:25",
  },
  {
    id: "S2P0hOHBBsU",
    title: __(
      "How to Install and Set Up a Free Events Calendar in WordPress",
      "eventful",
    ),
    duration: "2:52",
  },
  {
    id: "8nzWk2235cI",
    title: __(
      "How to Add an Event - Eventful Events Calendar | The Events Calendar",
      "eventful",
    ),
    duration: "3:40",
  },
  {
    id: "lXH0dEXEewE",
    title: __(
      "How to Add Venues, Organizers, Categories and Tags to Your Events",
      "eventful",
    ),
    duration: "2:44",
  },
  {
    id: "fgXTvMk1Y7w",
    title: __(
      "How to Manage Events: Featured, Sticky, Postponed or Canceled",
      "eventful",
    ),
    duration: "2:05",
  },
  {
    id: "nonu8eST_QY",
    title: __(
      "How to Set Up Your Events Calendar Pages, Views and Settings",
      "eventful",
    ),
    duration: "3:05",
  },
  {
    id: "eDxbdXEPr7M",
    title: __(
      "How to Show Upcoming Events in a Grid on Your WordPress Site",
      "eventful",
    ),
    duration: "3:37",
  },
  {
    id: "NSYw5sh0UYg",
    title: __(
      "How to Create an Event Carousel or Slider in WordPress",
      "eventful",
    ),
    duration: "3:06",
  },
  {
    id: "oLxVr-LVKjU",
    title: __(
      "How to Show Events as a List or Timeline in WordPress",
      "eventful",
    ),
    duration: "2:23",
  },
  {
    id: "E9GPbzb2ers",
    title: __(
      "How to Let Visitors Search and Filter Your Events in WordPress",
      "eventful",
    ),
    duration: "3:01",
  },
  {
    id: "m8DsAEiuvf4",
    title: __(
      "How to Style Your Event Layout to Match Your WordPress Site",
      "eventful",
    ),
    duration: "3:14",
  },
  {
    id: "mwAb_2BZwHA",
    title: __(
      "How to Add Events to Any WordPress Page: Shortcode, Block or Elementor",
      "eventful",
    ),
    duration: "2:08",
  },
  {
    id: "Z0x7Ozox_XA",
    title: __(
      "Move from The Events Calendar to Eventful 3.0 (Step by Step)",
      "eventful",
    ),
    duration: "1:56",
  },
  {
    id: "LjkQbxX-uNc",
    title: __(
      "How to Back Up, Restore and Move Your WordPress Events",
      "eventful",
    ),
    duration: "2:03",
  },
  {
    id: "dvLJa-J14OU",
    title: __(
      "How to Fix Events Not Showing in WordPress: 5 Quick Checks",
      "eventful",
    ),
    duration: "2:06",
  },
];

/** Resource cards in the right-hand rail. */
const QUICK_LINKS = [
  {
    icon: BookOpen,
    label: __("Documentation", "eventful"),
    desc: __(
      "Explore everything Eventful can do in our documentation.",
      "eventful",
    ),
    cta: __("Browse Now", "eventful"),
    href: "https://wpeventful.com/docs/",
  },
  {
    icon: Clapperboard,
    label: __("Video Tutorials", "eventful"),
    desc: __(
      "Watch step-by-step video walkthroughs to get the most out of the plugin.",
      "eventful",
    ),
    cta: __("Watch Now", "eventful"),
    href: `https://www.youtube.com/playlist?list=${LIST}`,
  },
  {
    icon: LifeBuoy,
    label: __("Technical Support", "eventful"),
    desc: __(
      "For personalized assistance, reach out to our skilled support team for prompt help.",
      "eventful",
    ),
    cta: __("Get Support", "eventful"),
    href: "https://themeatelier.net/create-support-ticket/",
  },
  {
    icon: Star,
    label: __("Rate the Plugin", "eventful"),
    desc: __(
      "Enjoying Eventful? Leave us a 5-star review to support development.",
      "eventful",
    ),
    cta: __("Rate Now", "eventful"),
    href: "https://wordpress.org/support/plugin/eventful/reviews/#new-post",
  },
];

/**
 * Skeleton loading state for the Help page — hero banner, video player +
 * playlist, and the quick-link cards (same shimmer system as every other
 * section).
 */
/** Five filled stars — every review carried over is a five-star one. */
function Stars({ className = "size-[13px]" }) {
  return (
    <div className="flex text-amber-400" aria-hidden="true">
      {Array.from({ length: 5 }).map((_, i) => (
        <Star key={i} className={className} fill="currentColor" />
      ))}
    </div>
  );
}

/** One review, styled as the card Domain For Sale uses on its Get Help page. */
function ReviewCard({ review }) {
  return (
    <article className="relative flex h-full flex-col rounded-xl border border-border bg-card p-5 shadow-sm transition-shadow hover:shadow-md">
      <span
        className="absolute right-4 top-4 text-[32px] leading-none text-border"
        aria-hidden="true"
      >
        ❝
      </span>

      <Stars />

      <a
        href={review.url}
        target="_blank"
        rel="noreferrer"
        className="relative z-10 mb-1.5 mt-3 block text-sm font-bold leading-snug text-foreground no-underline hover:text-primary"
      >
        {review.title}
      </a>

      {/* Clamped rather than truncated in the data, so the full review is still
          in the DOM for anyone reading with assistive tech. */}
      <p className="relative z-10 m-0 line-clamp-4 text-sm leading-relaxed text-muted-foreground">
        {review.text}
      </p>

      <div className="mt-5 flex items-center gap-3 border-t border-border/50 pt-4">
        <img
          src={reviewAvatar(review.avatar)}
          alt=""
          className="h-9 w-9 rounded-full bg-muted object-cover"
        />
        <div className="min-w-0">
          <div className="truncate text-sm font-semibold text-foreground">
            {review.name}
          </div>
          <a
            href={REVIEWS_URL}
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-1 text-[11px] font-medium text-primary no-underline hover:underline"
          >
            {__("Verified on WordPress.org", "eventful")}{" "}
            <ExternalLink size={10} />
          </a>
        </div>
      </div>
    </article>
  );
}

/**
 * The reviews section.
 *
 * Deliberately shows no average or total-review count. Domain For Sale prints
 * "5.0 from 5 reviews" next to its stars, but that is a live figure on
 * WordPress.org: hard-coding one here would be a claim that silently goes stale
 * and cannot be checked from inside the plugin. The stars belong to the three
 * reviews shown — each of which is five stars — and anything beyond that is one
 * click away behind "Read all reviews".
 */
function Reviews() {
  return (
    <div>
      <div className="text-center">
        <h2 className="mb-0 mt-1 text-2xl font-bold text-foreground">
          {__("Our Users Love Eventful!", "eventful")}
        </h2>
        <div className="mt-2 flex items-center justify-center gap-2">
          <Stars className="size-4" />
          <span className="text-sm text-muted-foreground">
            {__("Reviews from WordPress.org", "eventful")}
          </span>
        </div>
      </div>

      <div className="mt-6 grid gap-4 @xl:grid-cols-2 @3xl:grid-cols-3">
        {REVIEWS.map((review) => (
          <ReviewCard key={review.url + review.name} review={review} />
        ))}
      </div>

      <div className="mt-5 flex justify-center">
        <a
          href={REVIEWS_URL}
          target="_blank"
          rel="noreferrer"
          className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-4 py-2 text-xs font-semibold text-muted-foreground no-underline transition-colors hover:border-border hover:bg-muted/50"
        >
          {__("Read all reviews", "eventful")}{" "}
          <ExternalLink className="size-3.5" />
        </a>
      </div>
    </div>
  );
}

/** A number the WordPress.org API returns as a raw count (1000 -> "1,000+"). */
function formatInstalls(n) {
  if (!n) return "";
  return `${new Intl.NumberFormat().format(n)}+`;
}

/** The 0-100 rating the API returns, drawn as five stars. */
function RatingStars({ rating, count }) {
  const filled = Math.round((rating || 0) / 20);

  return (
    <span className="inline-flex items-center gap-1">
      <span className="inline-flex text-amber-500" aria-hidden="true">
        {Array.from({ length: 5 }).map((_, i) => (
          <Star
            key={i}
            className={cn("size-3.5", i >= filled && "text-muted-foreground/30")}
            fill="currentColor"
          />
        ))}
      </span>
      <span className="text-xs text-muted-foreground">({count || 0})</span>
    </span>
  );
}

/** One recommended plugin, with its install/activate control. */
function PluginCard({ plugin, onChanged }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  // The two writes share a shape, so they share a caller: POST {slug}, then
  // let the parent re-read the list so installed/active state comes from the
  // server rather than being guessed here.
  const run = async (route) => {
    setBusy(true);
    setError("");
    try {
      const res = await fetch(`${epCfg.restUrl || ""}/help/${route}`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-WP-Nonce": epCfg.nonce || "",
        },
        body: JSON.stringify({ slug: plugin.slug }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || data.success === false) {
        throw new Error(data.message || __("Something went wrong.", "eventful"));
      }
      await onChanged();
    } catch (e) {
      setError(e.message || String(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="flex h-full flex-col overflow-hidden rounded-xl border border-border bg-card shadow-sm">
      <div className="flex flex-1 items-start gap-4 p-5">
        {plugin.icon ? (
          <img
            src={plugin.icon}
            alt=""
            className="size-14 shrink-0 rounded-lg object-contain"
            loading="lazy"
          />
        ) : (
          <div className="size-14 shrink-0 rounded-lg bg-muted" />
        )}

        <div className="min-w-0 flex-1">
          <div className="flex items-start justify-between gap-3">
            <h3 className="m-0 text-[15px] font-bold leading-snug text-foreground">
              {plugin.name}
            </h3>

            {plugin.is_active ? (
              <span className="inline-flex shrink-0 items-center gap-1 rounded-md border border-green-600/30 bg-green-600/10 px-2.5 py-1.5 text-xs font-semibold text-green-700 dark:text-green-400">
                <Check className="size-3.5" /> {__("Active", "eventful")}
              </span>
            ) : (
              <button
                type="button"
                disabled={busy}
                onClick={() => run(plugin.is_installed ? "activate-plugin" : "install-plugin")}
                className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-md border border-input bg-card px-2.5 py-1.5 text-xs font-semibold text-foreground transition-colors hover:bg-accent disabled:cursor-not-allowed disabled:opacity-60"
              >
                {busy ? (
                  <Loader2 className="size-3.5 animate-spin" />
                ) : (
                  <Download className="size-3.5" />
                )}
                {plugin.is_installed
                  ? __("Activate", "eventful")
                  : __("Install Now", "eventful")}
              </button>
            )}
          </div>

          <p className="m-0 mt-2 line-clamp-2 text-sm text-muted-foreground">
            {plugin.short_description}
          </p>
          <p className="m-0 mt-2 text-xs text-muted-foreground">
            {__("By ThemeAtelier", "eventful")}
          </p>
          {error && (
            <p className="m-0 mt-2 text-xs font-medium text-destructive">{error}</p>
          )}
        </div>
      </div>

      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-border bg-muted/30 px-5 py-3 text-xs text-muted-foreground">
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
          <RatingStars rating={plugin.rating} count={plugin.num_ratings} />
          {plugin.active_installs ? (
            <span className="inline-flex items-center gap-1">
              <Download className="size-3" />
              {sprintf(
                /* translators: %s: formatted install count, e.g. "1,000+". */
                __("%s active", "eventful"),
                formatInstalls(plugin.active_installs),
              )}
            </span>
          ) : null}
          {plugin.version ? <span>v{plugin.version}</span> : null}
        </div>

        <a
          href={plugin.details_url}
          target="_blank"
          rel="noreferrer"
          className="inline-flex items-center gap-1 font-semibold text-foreground no-underline hover:text-primary"
        >
          {__("More Details", "eventful")} <ArrowUpRight className="size-3" />
        </a>
      </div>
    </div>
  );
}

/** The "Recommended" tab — ThemeAtelier's free plugins from WordPress.org. */
function RecommendedTab() {
  const [plugins, setPlugins] = useState(null);
  const [failed, setFailed] = useState(false);

  const load = async () => {
    try {
      const res = await fetch(`${epCfg.restUrl || ""}/help/recommended-plugins`, {
        headers: { "X-WP-Nonce": epCfg.nonce || "" },
      });
      if (!res.ok) throw new Error("request failed");
      setPlugins(await res.json());
    } catch {
      setFailed(true);
      setPlugins([]);
    }
  };

  useEffect(() => {
    load();
  }, []);

  return (
    <div className="@container mx-auto max-w-[90rem] px-4 py-8 @md:px-6">
      <h2 className="m-0 text-2xl font-bold text-foreground">
        {__("Enhance your Website with our Free Robust Plugins", "eventful")}
      </h2>
      <p className="m-0 mt-1 text-sm text-muted-foreground">
        {__(
          "Free, high-quality plugins by ThemeAtelier — install in one click.",
          "eventful",
        )}
      </p>

      {plugins === null ? (
        <div className="mt-6 grid gap-5 @3xl:grid-cols-2">
          {Array.from({ length: 4 }).map((_, i) => (
            <Skeleton key={i} className="h-40 w-full rounded-xl" />
          ))}
        </div>
      ) : plugins.length === 0 ? (
        // An empty list and a failed request look the same to a reader, so say
        // which happened rather than showing a bare "nothing here".
        <p className="mt-6 text-sm text-muted-foreground">
          {failed
            ? __(
                "The plugin directory could not be reached. Check back shortly.",
                "eventful",
              )
            : __("No recommendations available right now.", "eventful")}
        </p>
      ) : (
        <div className="mt-6 grid gap-5 @3xl:grid-cols-2">
          {plugins.map((plugin) => (
            <PluginCard key={plugin.slug} plugin={plugin} onChanged={load} />
          ))}
        </div>
      )}
    </div>
  );
}

/** A single Lite/Pro cell: a tick, a cross, or a literal value. */
function CompareCell({ value }) {
  if (value === true) {
    return <Check className="mx-auto size-5 text-green-600" aria-label={__("Included", "eventful")} />;
  }
  if (value === false) {
    return <X className="mx-auto size-5 text-red-400" aria-label={__("Not included", "eventful")} />;
  }
  return <span className="font-semibold text-foreground">{value}</span>;
}

/** The "Lite Vs Pro" tab. */
function LiteVsProTab() {
  return (
    <div className="@container mx-auto max-w-[90rem] px-4 py-8 @md:px-6">
      <h2 className="m-0 text-2xl font-bold text-foreground">
        {__("Lite vs Pro Comparison", "eventful")}
      </h2>
      <p className="m-0 mt-1 text-sm text-muted-foreground">
        {__(
          "Get Eventful Pro today and unlock all the powerful features.",
          "eventful",
        )}
      </p>

      {/* Rounded/clipped on the outside, scrolling on the inside: the table is
          wider than this pane on a narrow screen, and letting the inner element
          scroll keeps the corners intact instead of the overflow squaring them
          off. */}
      <div className="mt-6 overflow-hidden rounded-xl border border-border shadow-sm">
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="bg-primary text-primary-foreground">
                <th className="px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide">
                  {__("Features", "eventful")}
                </th>
                <th className="w-32 px-4 py-4 text-center text-sm font-semibold">
                  {__("Lite", "eventful")}
                </th>
                <th className="w-32 px-4 py-4 text-center text-sm font-semibold">
                  🚀 {__("PRO", "eventful")}
                </th>
              </tr>
            </thead>
            <tbody className="bg-card">
              {LITE_VS_PRO.map((row) => (
                <tr
                  key={row.feature}
                  className="border-b border-border last:border-0 even:bg-primary/5"
                >
                  <td className="px-5 py-5 text-foreground">
                    {row.feature}
                    {row.badge && (
                      <span className="ml-2 inline-flex items-center rounded bg-primary/10 px-1.5 py-0.5 align-middle text-[10px] font-bold uppercase tracking-wide text-primary">
                        {row.badge}
                      </span>
                    )}
                  </td>
                  {/* The rules between the columns are carried by the middle
                      cell, so the Lite column reads as its own column rather
                      than as space between two others. */}
                  <td className="border-l border-r border-border px-4 py-5 text-center">
                    <CompareCell value={row.lite} />
                  </td>
                  <td className="px-4 py-5 text-center">
                    <CompareCell value={row.pro} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* The upgrade card that closes this tab on Domain For Sale. Deliberately
          makes no claim about how many sites run the plugin: that is a live
          figure on WordPress.org, and a number hard-coded here would go stale
          without anyone noticing. */}
      <div className="mt-6 rounded-xl border border-border bg-card p-8 text-center shadow-sm">
        <h3 className="m-0 mb-2 text-xl font-bold text-foreground">
          {__("Upgrade To PRO & Enjoy Advanced Features!", "eventful")}
        </h3>
        <p className="m-0 mb-6 text-sm text-muted-foreground">
          {__(
            "Unlock every layout preset, the full set of live filters and all the styling controls above.",
            "eventful",
          )}
        </p>
        <div className="flex flex-wrap items-center justify-center gap-3">
          <a
            href={PRO_URL}
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-2 rounded-lg bg-primary px-6 py-3 text-sm font-bold text-primary-foreground no-underline shadow-sm transition-opacity hover:text-primary-foreground hover:opacity-90"
          >
            {__("Upgrade to Pro Now!", "eventful")}
          </a>
          <Button variant="outline" asChild>
            <a href={`${DEMO_URL}features/`} target="_blank" rel="noreferrer">
              {__("See All Features", "eventful")}
            </a>
          </Button>
          <Button variant="outline" asChild>
            <a href={`${DEMO_URL}#demo`} target="_blank" rel="noreferrer">
              {__("Pro Live Demo", "eventful")}
            </a>
          </Button>
        </div>
        <p className="m-0 mt-3 text-xs text-muted-foreground">
          {__("14-Day No-Questions-Asked", "eventful")}{" "}
          <a
            href="https://themeatelier.net/refund-policy/"
            target="_blank"
            rel="noreferrer"
            className="text-primary no-underline hover:underline"
          >
            {__("Refund Policy", "eventful")}
          </a>
        </p>
      </div>

      {/* Domain For Sale closes this tab with the same reviews block it uses on
          Get Started, so the case for upgrading ends on other people's words. */}
      <div className="mt-8">
        <Reviews />
      </div>
    </div>
  );
}

/**
 * ThemeAtelier's channels, as they appear in the Get Help footer.
 *
 * All four are company-wide rather than plugin-specific, so they are the same
 * links Domain For Sale's footer carries — including the WordPress.org profile,
 * which lists every plugin rather than just this one.
 */
const SOCIALS = [
  {
    href: "https://www.facebook.com/ThemeAtelier/",
    label: "Facebook",
    icon: (
      <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        fill="currentColor"
        width="16"
        height="16"
        aria-hidden="true"
      >
        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
      </svg>
    ),
  },
  {
    href: "https://x.com/intent/follow?screen_name=themeatelier",
    label: "X (Twitter)",
    icon: (
      <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        fill="currentColor"
        width="15"
        height="15"
        aria-hidden="true"
      >
        <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.746l7.73-8.835L1.254 2.25H8.08l4.259 5.632L18.244 2.25zm-1.161 17.52h1.833L7.084 4.126H5.117L17.083 19.77z" />
      </svg>
    ),
  },
  {
    href: "https://profiles.wordpress.org/themeatelier/#content-plugins",
    label: "WordPress",
    icon: (
      <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 512 512"
        fill="currentColor"
        width="16"
        height="16"
        aria-hidden="true"
      >
        <path d="M256 8C119.3 8 8 119.2 8 256c0 136.7 111.3 248 248 248s248-111.3 248-248C504 119.2 392.7 8 256 8zM33 256c0-32.3 6.9-63 19.3-90.7l106.4 291.4C84.3 420.5 33 344.2 33 256zm223 223c-21.9 0-43-3.2-63-9.1l66.9-194.4 68.5 187.8c.5 1.1 1 2.1 1.6 3.1-23.1 8.1-48 12.6-74 12.6zm30.7-327.5c13.4-.7 25.5-2.1 25.5-2.1 12-1.4 10.6-19.1-1.4-18.4 0 0-36.1 2.8-59.4 2.8-21.9 0-58.7-2.8-58.7-2.8-12-.7-13.4 17.7-1.4 18.4 0 0 11.4 1.4 23.4 2.1l34.7 95.2L200.6 393l-81.2-241.5c13.4-.7 25.5-2.1 25.5-2.1 12-1.4 10.6-19.1-1.4-18.4 0 0-36.1 2.8-59.4 2.8-4.2 0-9.1-.1-14.4-.3C109.6 73 178.1 33 256 33c58 0 110.9 22.2 150.6 58.5-1-.1-1.9-.2-2.9-.2-21.9 0-37.4 19.1-37.4 39.6 0 18.4 10.6 33.9 21.9 52.3 8.5 14.8 18.4 33.9 18.4 61.5 0 19.1-7.3 41.2-17 72.1l-22.2 74.3-80.7-239.6zm81.4 297.2l68.1-196.9c12.7-31.8 17-57.2 17-79.9 0-8.2-.5-15.8-1.5-22.9 17.4 31.8 27.3 68.2 27.3 107 0 82.3-44.6 154.1-110.9 192.7z" />
      </svg>
    ),
  },
  {
    href: "https://www.youtube.com/@themeatelier",
    label: "YouTube",
    icon: (
      <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        fill="currentColor"
        width="17"
        height="17"
        aria-hidden="true"
      >
        <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z" />
      </svg>
    ),
  },
];

/**
 * The footer that closes the Get Help screen.
 *
 * Rendered after the tab panels rather than inside one, so it sits at the
 * bottom of whichever tab is open — the same arrangement Domain For Sale uses.
 */
function HelpFooter() {
  return (
    <footer className="border-t border-border bg-card pb-6">
      <div className="mx-auto flex max-w-[90rem] flex-col items-center gap-3 px-6 py-7 text-center">
        <p className="m-0 text-sm text-muted-foreground">
          {__("Made With", "eventful")}{" "}
          <span className="text-red-500">❤</span>{" "}
          {__("By the Team", "eventful")}{" "}
          <a
            href="https://themeatelier.net/"
            target="_blank"
            rel="noopener noreferrer"
            className="font-semibold text-primary no-underline hover:underline"
          >
            ThemeAtelier
          </a>
        </p>

        <p className="m-0 text-xs text-muted-foreground">
          {__("Get connected with", "eventful")}
        </p>

        <ul className="m-0 flex list-none items-center gap-3 p-0">
          {SOCIALS.map((s) => (
            <li key={s.label}>
              <a
                href={s.href}
                target="_blank"
                rel="noopener noreferrer"
                aria-label={s.label}
                className="flex h-9 w-9 items-center justify-center rounded-full bg-muted text-muted-foreground no-underline transition-all hover:bg-primary hover:text-primary-foreground"
              >
                {s.icon}
              </a>
            </li>
          ))}
        </ul>
      </div>
    </footer>
  );
}

/** The "Pro Plugins" tab — ThemeAtelier's premium plugins. */
function ProPluginsTab() {
  return (
    <div className="@container mx-auto max-w-[90rem] px-4 py-8 @md:px-6">
      <div className="">
        <h2 className="m-0 text-2xl font-bold text-foreground mb-2 text-center">
          {__(
            "Take your website beyond the typical with more WordPress plugins!",
            "eventful",
          )}
        </h2>
        <p className="m-0 text-base text-foreground mb-5 text-center">
          {__(
            "Some of our powerful premium plugins are ready to make your website awesome.",
            "eventful",
          )}
        </p>
        {/* Three across only once each card can hold a readable line. The
            viewport `lg:grid-cols-3` this replaced gave ~180px columns in
            this pane, which is what broke the titles onto one word per
            line and clipped the descriptions. */}
        <div className="grid gap-5 @lg:grid-cols-2 @4xl:grid-cols-3">
          {PRO_PLUGINS.map((plugin) => (
            <a
              key={plugin.name}
              href={plugin.url}
              target="_blank"
              rel="noreferrer"
              className="group flex h-full flex-col overflow-hidden rounded-xl border border-border bg-card p-6 shadow-sm no-underline transition-all hover:border-primary hover:shadow-md"
            >
              <img
                src={plugin.icon}
                alt={plugin.name}
                className="mb-4 h-16 w-16"
                loading="lazy"
              />
              {/* These names are long and hyphenated ("Eventful - Event
                  Showcase Addon for The Events Calendar"); balancing the
                  wrap keeps them from stacking into a ragged column. */}
              <h4 className="m-0 mb-2 text-balance break-words text-[15px] font-bold leading-snug text-foreground group-hover:text-primary">
                {plugin.name}
              </h4>
              <p className="m-0 line-clamp-3 text-sm text-muted-foreground">
                {plugin.desc}
              </p>
              <div className="mt-auto pt-4">
                <span className="inline-flex items-center gap-1 text-xs font-semibold text-primary">
                  {__("Learn More", "eventful")}{" "}
                  <ArrowUpRight size={12} />
                </span>
              </div>
            </a>
          ))}
        </div>
      </div>
    </div>
  );
}

function HelpSkeleton() {
  return (
    /* Mirrors the loaded layout's container breakpoints, so the skeleton does
       not lay out at a different width than the content that replaces it. */
    <div className="@container mx-auto max-w-[90rem] space-y-6 px-4 pt-4 pb-14 sm:px-5 sm:pt-5">
      <div className="grid items-start gap-6 @5xl:grid-cols-[minmax(0,1fr)_320px]">
        <div className="@container min-w-0 overflow-hidden rounded-xl border border-border bg-card shadow-sm">
          <div className="flex items-center gap-2 border-b px-5 py-4 border-border">
            <Skeleton className="size-8 rounded-md" />
            <Skeleton className="h-4 w-32" />
          </div>
          <div className="grid @3xl:grid-cols-[minmax(0,1fr)_280px]">
            <Skeleton className="aspect-video w-full rounded-none" />
            <div className="flex flex-col gap-1.5 border-t bg-muted/20 p-2 @3xl:border-l @3xl:border-t-0">
              {Array.from({ length: 2 }).map((_, i) => (
                <div key={i} className="flex items-start gap-3 p-2">
                  <Skeleton className="h-[52px] w-[92px] shrink-0 rounded-md" />
                  <div className="flex-1 space-y-1.5 pt-0.5">
                    <Skeleton className="h-3 w-full" />
                    <Skeleton className="h-3 w-2/3" />
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
        <div className="flex flex-col gap-3">
          {Array.from({ length: 4 }).map((_, i) => (
            <div key={i} className="rounded-xl border bg-card p-4 shadow-sm">
              <Skeleton className="size-10 rounded-lg" />
              <Skeleton className="mt-3 h-4 w-28" />
              <Skeleton className="mt-2 h-3 w-40" />
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}

function HelpContent() {
  // Tracked by position rather than by video id: a playlist may legitimately
  // list the same video twice, and when it did, selecting the second one set
  // state to the value it already held — React saw no change, and the player
  // never moved. An index is unique whatever the playlist contains.
  const [activeIndex, setActiveIndex] = useState(0);
  const activeVideo = VIDEOS[activeIndex] || VIDEOS[0];
  const [loading, setLoading] = useState(true);

  // Help has no API data, but its content depends on remote media (YouTube
  // thumbnails/embed). Gate the skeleton on the first thumbnail actually
  // loading so the page reveals when its imagery is ready — with a safety
  // timeout so a blocked/slow request never traps the page in a skeleton.
  useEffect(() => {
    let done = false;
    const finish = () => {
      if (done) return;
      done = true;
      setLoading(false);
    };
    const img = new Image();
    img.onload = finish;
    img.onerror = finish;
    img.src = `https://img.youtube.com/vi/${VIDEOS[0].id}/mqdefault.jpg`;
    const fallback = setTimeout(finish, 2000);
    return () => clearTimeout(fallback);
  }, []);

  if (loading) return <HelpSkeleton />;

  return (
    /* @container, not the viewport breakpoints this page used to carry. The
       pane these cards live in is not the window: the WordPress admin menu and
       the settings rail take roughly 420px before this content starts, so at a
       ~1050px window `lg:` fired and split a 600px pane into a 1fr column plus
       a 320px sidebar — then split that column again. The result was the
       clipped sidebar and the one-word-per-line plugin titles. Sizing against
       the container means each grid breaks when it has actually run out of
       room, whatever the window is doing and whether or not the rail is
       collapsed. */
    <div className="@container mx-auto max-w-[90rem] space-y-6 px-4 pt-4 pb-14 sm:px-5 sm:pt-5">
      {/* Main grid */}
      <div className="grid items-start gap-6 @5xl:grid-cols-[minmax(0,1fr)_320px] @7xl:grid-cols-[minmax(0,1fr)_400px]">
        {/* Video player + playlist. min-w-0 so a long title or a wide embed
            shrinks the column instead of pushing the sidebar off the edge —
            a grid track defaults to min-content, which is what overflowed. */}
        <div className="@container min-w-0">
          {/* Welcome card — title + version, channel link, then the video
              player and playlist inline (one card, matching Darkify). The
              dark hero banner that used to sit above this is gone: Darkify
              opens on this card, and the banner repeated its own copy. */}
          <div className="mb-5 rounded-xl border border-border bg-card p-7 shadow-sm">
            <div className="flex items-start justify-between gap-4">
              <div className="min-w-0">
                {/* flex-wrap + text-balance: the version chip used to force the
                    title to keep a whole line to itself, and the heading broke
                    to one word per line once the column narrowed. */}
                <h1 className="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-balance text-[26px] font-bold leading-tight text-foreground">
                  {__("Welcome to Eventful!", "eventful")}
                  {epCfg.version && (
                    <span className="rounded-md bg-muted px-2 py-0.5 text-xs font-bold text-muted-foreground">
                      {epCfg.version}
                    </span>
                  )}
                </h1>
                <p className="m-0 mt-3 text-sm leading-relaxed text-muted-foreground">
                  {__(
                    "Thank you for using Eventful! These videos will help you get started. Enjoy!",
                    "eventful",
                  )}
                </p>
              </div>
              <a
                href={`https://www.youtube.com/playlist?list=${LIST}`}
                target="_blank"
                rel="noreferrer"
                className="hidden shrink-0 items-center gap-1.5 text-sm font-semibold text-muted-foreground no-underline hover:text-foreground @md:inline-flex"
              >
                <Clapperboard className="size-4" />
                ThemeAtelier
              </a>
            </div>

            <div className="mb-5 mt-5 border-b border-border" />

            {/* The playlist only earns a column of its own once the card is
                wide enough for both; below that it stacks under the player
                rather than squeezing it into a sliver. */}
            <div className="grid gap-4 @3xl:grid-cols-[minmax(0,1fr)_220px] @5xl:grid-cols-[minmax(0,1fr)_300px]">
              {/* iframe */}
              <div
                className="relative bg-black rounded"
                style={{ paddingBottom: "56.25%", height: 0 }}
              >
                <iframe
                  key={activeIndex}
                  className="absolute left-0 top-0 size-full border-0 rounded"
                  src={`https://www.youtube.com/embed/${activeVideo.id}?list=${LIST}`}
                  title={__("Eventful Video", "eventful")}
                  allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                  referrerPolicy="strict-origin-when-cross-origin"
                  allowFullScreen
                />
              </div>

              {/* Playlist */}
              <div className="flex flex-col gap-1.5 bg-muted/20 max-h-96.25 overflow-y-auto p-1">
                {VIDEOS.map((v, i) => {
                  const active = i === activeIndex;
                  return (
                    <button
                      key={`${v.id}-${i}`}
                      onClick={() => setActiveIndex(i)}
                      className={cn(
                        "flex w-full cursor-pointer items-start gap-3 rounded-lg p-2 text-left transition-all",
                        active
                          ? "bg-card shadow-sm ring-1 ring-primary/30"
                          : "hover:bg-card/70",
                      )}
                    >
                      <div className="relative h-[52px] w-[92px] shrink-0 overflow-hidden rounded-md bg-slate-800">
                        <img
                          src={`https://img.youtube.com/vi/${v.id}/mqdefault.jpg`}
                          alt={v.title}
                          className="block size-full object-cover"
                          onError={(e) => {
                            e.currentTarget.style.display = "none";
                          }}
                        />
                        <div
                          className={cn(
                            "absolute inset-0 flex items-center justify-center text-white transition-colors",
                            active ? "bg-primary/30" : "bg-black/40",
                          )}
                        >
                          <span className="flex size-6 items-center justify-center rounded-full bg-white/90 text-primary">
                            <Play className="size-3 fill-current" />
                          </span>
                        </div>
                        <span className="absolute bottom-1 right-1 rounded bg-black/75 px-1 text-[10px] font-medium text-white">
                          {v.duration}
                        </span>
                      </div>

                      <div className="min-w-0 flex-1 pt-0.5">
                        <p
                          className={cn(
                            "m-0 overflow-hidden text-xs font-semibold leading-snug",
                            active ? "text-primary" : "text-foreground",
                          )}
                          style={{
                            display: "-webkit-box",
                            WebkitLineClamp: 3,
                            WebkitBoxOrient: "vertical",
                          }}
                        >
                          {v.title}
                        </p>
                      </div>
                    </button>
                  );
                })}
              </div>
            </div>
          </div>

          {/* Social proof sits between the tutorials and the plugin
              recommendations, which is where Domain For Sale puts it. */}
          <Reviews />
        </div>

        {/* Resource cards — mirrors the Free plugin's Get Started sidebar. */}
        <div className="flex min-w-0 flex-col gap-4">
          {QUICK_LINKS.map((link) => (
            <div
              key={link.label}
              className="rounded-xl border border-border bg-card p-5 shadow-sm"
            >
              <div className="mb-3 flex items-center gap-2.5">
                {/* One neutral chip for every card rather than a per-card
                    accent: the accents were literal palette colours
                    (orange-50/emerald-50/amber-50) that never resolved for
                    dark mode. `bg-secondary` is a theme token, so it follows
                    the scheme. */}
                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-secondary text-secondary-foreground">
                  <link.icon size={20} />
                </div>
                <h3 className="m-0 text-[15px] font-bold text-foreground">
                  {link.label}
                </h3>
              </div>
              <p className="mb-4 mt-0 text-sm text-muted-foreground">
                {link.desc}
              </p>
              <Button size="sm" variant="outline" asChild>
                <a href={link.href} target="_blank" rel="noreferrer">
                  {link.cta}
                </a>
              </Button>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}

/**
 * Get Help, rendered INSIDE the same shell as the settings screens — the
 * section rail on the left and a toolbar on top — so navigation stays put
 * instead of the page swapping out to a bare full-screen layout.
 *
 * The rail is the very same component Settings mounts (SettingsRail), not a
 * copy: "Get Help" is one of the rows in that rail, so landing here without
 * it would strand the user with no way back into the sections. Selecting any
 * section navigates into the settings routes.
 */
export default function Help() {
  const navigate = useNavigate();
  const [mobileOpen, setMobileOpen] = useState(false);

  // Remembered across reloads, the same way the settings screens remember the
  // section you had open.
  // The hook works in indices — it returns [index, select(index)] — so the key
  // is derived from the index rather than stored directly.
  const [tabIndex, selectTab] = usePersistentTab(
    "eventful_help_tab",
    TABS.map((t) => t.key),
  );
  const tab = (TABS[tabIndex] || TABS[0]).key;

  return (
    <div className="ep-settings-shell">
      <Card className="relative h-full overflow-clip rounded-none p-0">
        <div className="flex h-full items-stretch">
          <SettingsRail
            active="help"
            onSelect={(id) => {
              setMobileOpen(false);
              if (id) navigate(`/settings?section=${id}`);
            }}
            mobileOpen={mobileOpen}
            setMobileOpen={setMobileOpen}
          />

          <div className="flex h-full min-w-0 flex-1 flex-col bg-background">
            {/* Toolbar — matches the settings toolbar's height and divider,
                titled "Get Help". No Save/Reset: nothing here is editable. */}
            <div className="flex min-h-15.25 shrink-0 flex-wrap items-center justify-between gap-3 border-b border-border bg-card px-4 py-2">
              <div className="flex items-center gap-2">
                <button
                  type="button"
                  onClick={() => setMobileOpen((o) => !o)}
                  aria-expanded={mobileOpen}
                  aria-label={__("Open sections", "eventful")}
                  className="flex cursor-pointer items-center gap-1.5 rounded-lg border border-border border-input bg-card px-2.5 py-1.5 text-sm font-medium text-foreground transition-colors hover:bg-accent md:hidden"
                >
                  <PanelLeft className="size-4" />
                </button>
                <nav
                  className="flex min-w-0 flex-wrap items-stretch gap-x-1"
                  aria-label={__("Get Help", "eventful")}
                >
                  {TABS.map((t, i) => {
                    const active = tab === t.key;
                    return (
                      <button
                        key={t.key}
                        type="button"
                        onClick={() => selectTab(i)}
                        aria-current={active ? "page" : undefined}
                        className={cn(
                          "relative inline-flex shrink-0 cursor-pointer items-center whitespace-nowrap border-b-2 px-2.5 py-2.5 text-sm font-semibold transition-colors sm:px-3",
                          active
                            ? "border-primary text-primary"
                            : "border-transparent text-muted-foreground hover:text-foreground",
                        )}
                      >
                        {t.label}
                      </button>
                    );
                  })}
                </nav>
              </div>

              <a
                href={PRO_URL}
                target="_blank"
                rel="noreferrer"
                className="hidden shrink-0 items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground no-underline shadow-sm transition-opacity hover:text-primary-foreground hover:opacity-90 @2xl:inline-flex"
              >
                🚀 {__("Upgrade To Pro!", "eventful")}
              </a>
            </div>

            {/* Only this pane scrolls — the rail and toolbar stay put. */}
            <div className="ep-scroll-hidden min-h-0 flex-1 overflow-y-auto">
              {tab === "get-start" && <HelpContent />}
              {tab === "recommended" && <RecommendedTab />}
              {tab === "lite-to-pro" && <LiteVsProTab />}
              {tab === "pro-plugins" && <ProPluginsTab />}

              {/* Outside the panels, so it closes whichever tab is open. */}
              <HelpFooter />
            </div>
          </div>
        </div>
      </Card>
    </div>
  );
}
