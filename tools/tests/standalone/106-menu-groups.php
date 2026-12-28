<?php
/**
 * WordPress menu groups (owner, 2026-12-19; D-86), as in Academy LMS:
 * Events → All Events, Event Categories, Event Tags; Pro adds Venues → All
 * Venues, Venue Categories and Organizers → All Organizers, Organizer
 * Categories. The items stay ordinary submenu items; the script printed after
 * the sidebar nests them. Standalone only (the suite runs in Standalone).
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Standalone\Admin\Menu_Groups;
use ThemeAtelier\EventfulCore\Standalone\Admin\Spa;

require_once ABSPATH . 'wp-admin/includes/admin.php';
global $submenu;
$pro  = 'pro' === getenv( 'EVF_EDITION' );
$slug = $pro ? 'eventful-pro' : 'eventful';
do_action( 'admin_menu' );

$groups = Menu_Groups::groups();
evft_ok( 'Events groups Event Categories and Event Tags', isset( $groups['events'] ) && array( 'categories', 'tags' ) === $groups['events']['children'] && 'All Events' === $groups['events']['all'] );
if ( $pro ) {
	evft_ok( 'Pro: Venues groups Venue Categories', isset( $groups['venues'] ) && array( 'venue-categories' ) === $groups['venues']['children'] && 'All Venues' === $groups['venues']['all'] );
	evft_ok( 'Pro: Organizers groups Organizer Categories', isset( $groups['organizers'] ) && array( 'organizer-categories' ) === $groups['organizers']['children'] && 'All Organizers' === $groups['organizers']['all'] );
} else {
	evft_ok( 'Free: only Events is a group (no venue or organizer categories)', array( 'events' ) === array_keys( $groups ) );
}

// The items are still ordinary submenu items, so their addresses and capabilities are unchanged.
$hrefs = wp_list_pluck( isset( $submenu[ $slug ] ) ? $submenu[ $slug ] : array(), 2 );
$want  = $pro ? array( 'categories', 'tags', 'venue-categories', 'organizer-categories' ) : array( 'categories', 'tags' );
foreach ( $want as $route ) {
	evft_ok( "#/$route is still a submenu item", in_array( $slug . '#/' . $route, $hrefs, true ) );
}

// The style and script after the sidebar.
ob_start();
Menu_Groups::print_script();
$out = ob_get_clean();
evft_ok( 'printed: style and script for this menu', false !== strpos( $out, 'id="eventful-menu-groups"' ) && false !== strpos( $out, '#toplevel_page_' . $slug ) && false !== strpos( $out, 'eventful-menu-groups-js' ) );
evft_ok( 'printed: the groups', false !== strpos( $out, '"events":{"all":"All Events","children":["categories","tags"]}' ) );
evft_ok( 'hover: a closed group opens its flyout on Eventful\'s page too, not only on other pages', false !== strpos( $out, '.wp-has-current-submenu li.evf-menu-group:not(.evf-open):hover>.evf-menu-sub' ) && false !== strpos( $out, '.wp-not-current-submenu li.evf-menu-group:hover>.evf-menu-sub' ) );
evft_ok( 'hover: the flyout is placed on screen when the sidebar scrolls on its own', false !== strpos( $out, "ul.style.position = 'fixed'" ) && false !== strpos( $out, "getElementById( 'adminmenuwrap' )" ) );
evft_ok( 'printed: Pro groups only in Pro', $pro === ( false !== strpos( $out, '"venue-categories"' ) ) );

// A filter can drop a group; a group without children is left flat.
add_filter( 'eventful_calendar_admin_menu_groups', static function ( $g ) {
	$g['events']['children'] = array();
	$g['bad']                = 'x';
	return $g;
} );
evft_ok( 'a group without children, or not an array, is ignored', ! isset( Menu_Groups::groups()['events'] ) && ! isset( Menu_Groups::groups()['bad'] ) );
add_filter( 'eventful_calendar_admin_menu_groups', '__return_empty_array', 99 );
ob_start();
Menu_Groups::print_script();
evft_ok( 'no groups: nothing printed', '' === ob_get_clean() );
remove_all_filters( 'eventful_calendar_admin_menu_groups' );

evft_done( 'menu groups' );
