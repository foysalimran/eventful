/**
 * Lite vs Pro feature comparison.
 *
 * Extracted verbatim from the classic Get Help page
 * (src/Admin/HelpPage/Help.php), which is where this table has always been
 * maintained — same features, same counts, same order. Nothing here is a new
 * claim about what either plugin does: when the comparison changes, it changes
 * there and is copied across, so the two screens can never disagree.
 *
 *  /  are either a boolean (a tick or a cross) or a string shown as
 * a value ("5", "Upcoming Only").
 */

const LITE_VS_PRO = [
  { feature: "All Free Version Features", lite: true, pro: true },
  { feature: "Layout Presets (Carousel, Slider, Grid, Minimal List, Timeline, Ticker Carousel, Center Carousel, Multi-row Carousel, Masonry, List, Timeline, Table style variants)", lite: "5", pro: "15", badge: "New" },
  { feature: "Timeline Layout Styles", lite: "1", pro: "5", badge: "New" },
  { feature: "Timeline Customization (Date Badge Color, Line Thickness & Color, Event Dot Color, Month/Year Separator)", lite: true, pro: true, badge: "New" },
  { feature: "Pre-made Templates for Quick Setup", lite: true, pro: true, badge: "New" },
  { feature: "Filter By Event Types (Latest, Featured, Specific)", lite: true, pro: true, badge: "Hot" },
  { feature: "Events View By (Upcoming, Past, All)", lite: "Upcoming Only", pro: "All options", badge: "Hot" },
  { feature: "Filter Order By (ID, Title, Event Start Date, Slug, Random, ASC, DESC, etc.)", lite: true, pro: true, badge: "Hot" },
  { feature: "Hide Free Events", lite: true, pro: true, badge: "New" },
  { feature: "Hide Events Without Featured Images", lite: true, pro: true, badge: "New" },
  { feature: "Advanced Live Search & Sort By Keyword", lite: true, pro: true },
  { feature: "Advanced Live Filter By Category & Tags", lite: true, pro: true },
  { feature: "Advanced Live Filter By Venue, Organizer & Event Type (Time Based)", lite: false, pro: true, badge: "Hot" },
  { feature: "Filter By Timeframe & Month", lite: false, pro: true, badge: "Hot" },
  { feature: "Ajax Live Filter Type (Button, Dropdown, Radio, Checkbox)", lite: "1", pro: "4", badge: "New" },
  { feature: "Filter by Event Date & Time Range", lite: false, pro: true },
  { feature: "Event Item Same Height", lite: false, pro: true },
  { feature: "Event Item Border, Radius, Box Shadow, Background, Inner Padding, etc.", lite: true, pro: true },
  { feature: "Event Content Position (Default, Right, Left, Overlay)", lite: "1", pro: "4" },
  { feature: "List Layout Image Position (Left, Right)", lite: false, pro: true },
  { feature: "Event Image Custom Dimensions and Retina Ready Supported", lite: true, pro: true },
  { feature: "Replace Default/Featured Event Image with First Resource (Image, Video, Audio)", lite: false, pro: true },
  { feature: "Enable Event Image Lazy Load", lite: false, pro: true },
  { feature: "Zoom In, Zoom Out, and Grayscale Modes for Event Images", lite: false, pro: true },
  { feature: "Event Title (HTML Tag, Character Limit, Margin)", lite: true, pro: true },
  { feature: "Event Meta (Venue, Price, Event Time, Organizer, Taxonomy, Series Archive)", lite: "3", pro: "6" },
  { feature: "Event Meta Icon", lite: false, pro: true },
  { feature: "Event Meta Styles (Separator, Margin, Meta Between Margin)", lite: true, pro: true },
  { feature: "Event Content (Display Type, Margin, HTML Tags)", lite: true, pro: true },
  { feature: "Event Read More Button (Type, Label, Color, Border, Padding)", lite: true, pro: true },
  { feature: "Custom Fields as Event Content Fields", lite: false, pro: true },
  { feature: "Social Share (Facebook, Twitter, LinkedIn, Pinterest, WhatsApp, Email, etc.)", lite: "5", pro: "13", badge: "Hot" },
  { feature: "Social Share (Icon Shape, Alignment, Margin)", lite: true, pro: true },
  { feature: "Social Share Custom Icon Color", lite: false, pro: true },
  { feature: "Pagination Type (Load More, Ajax Number, Infinite Scroll, No Ajax)", lite: "1", pro: "4" },
  { feature: "Separate Mobile Pagination Type", lite: false, pro: true },
  { feature: "Number Type Pagination (Ajax)", lite: false, pro: true },
  { feature: "Pagination Settings (Color, Alignment, Items Per Page, etc.)", lite: true, pro: true },
  { feature: "Carousel Mode (Standard, Center, Ticker, Multi-row)", lite: "1", pro: "4" },
  { feature: "Powerful Carousel Settings (AutoPlay, AutoPlay Speed, Carousel Speed, Pause on Hover, Infinite Loop, Carousel Direction, etc.)", lite: true, pro: true },
  { feature: "Carousel Transition Effect (Slide, Fade, Coverflow, Cube, Flip)", lite: "1", pro: "5" },
  { feature: "Navigation Arrows Positions", lite: "3", pro: "9" },
  { feature: "Navigation Arrows Icon Variants", lite: "1", pro: "7" },
  { feature: "Adaptive Carousel Height, Tab & Key Navigation, Touch Swipe, Mouse Drag, Mouse Wheel", lite: true, pro: true },
  { feature: "Detail Page Link Type (Popup, Single Page, None)", lite: "Single Page, None", pro: "All" },
  { feature: "Customize Popup Type, Max Width, Max Height, Color, Background, Close Button, etc.", lite: false, pro: true },
  { feature: "Content Field Drag and Drop Sorting for the Detail Page", lite: false, pro: true },
  { feature: "Advanced Typography for All Elements (800+ Google Fonts)", lite: true, pro: true },
  { feature: "Global Color Scheme", lite: true, pro: true },
  { feature: "Shortcode", lite: true, pro: true },
  { feature: "Gutenberg Block", lite: true, pro: true },
  { feature: "Compatible With Elementor", lite: true, pro: true },
  { feature: "Multilingual Support (WPML & Polylang)", lite: true, pro: true },
  { feature: "RTL Language Support", lite: true, pro: true },
  { feature: "Multisite Compatible", lite: true, pro: true },
  { feature: "Events Schema SEO Support", lite: true, pro: true },
  { feature: "Tools (Export / Import)", lite: true, pro: true },
];

export default LITE_VS_PRO;
