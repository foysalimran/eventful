<?php
/**
 * The Eventful admin menu (2026-12-15):
 *  - first item "Events Layout" (was "All Layouts");
 *  - no "Add New Layout" or "Add New Event" items (their screens keep an
 *    Add New button);
 *  - no "Replace Layout" item: it is a section of Settings;
 *  - the calendar items come first (2026-12-18, owner): Events, Event
 *    Categories, Event Tags, Venues, Organizers (Pro: Venue Categories after
 *    Venues, Organizer Categories after Organizers, then Series); then
 *    Events Layout, Settings, Tools, Migration (was Calendar Mode; only
 *    while The Events Calendar is installed; owner, 2026-12-19, D-85) and
 *    "Get Help" last. No Calendar View and no Additional Fields (both
 *    removed 2026-12-18).
 */
require __DIR__ . '/_lib.php';

require_once ABSPATH . 'wp-admin/includes/admin.php';
global $submenu;

$slug = 'pro' === getenv( 'EVF_EDITION' ) ? 'eventful-pro' : 'eventful';
do_action( 'admin_menu' );
$items  = isset( $submenu[ $slug ] ) ? array_values( $submenu[ $slug ] ) : array();
$labels = wp_list_pluck( $items, 0 );
$hrefs  = wp_list_pluck( $items, 2 );
$list   = implode( ' | ', $labels );

evft_ok( 'menu built', count( $items ) >= 4, $list );
evft_ok( '"Events Layout" (the layouts list) comes right before Settings', 'Events Layout' === ( $labels[ array_search( 'Settings', $labels, true ) - 1 ] ?? '' ) && $slug === $hrefs[ array_search( 'Events Layout', $labels, true ) ], $list );
evft_ok( 'no Calendar View or Additional Fields item', ! array_intersect( array( 'Calendar View', 'Additional Fields' ), $labels ) && ! preg_grep( '~#/(events-calendar|fields)$~', $hrefs ), $list );
foreach ( array( 'All Layouts', 'Add New Layout', 'Add New Event', 'Replace Layout' ) as $gone ) {
	evft_ok( "no \"$gone\" item", ! in_array( $gone, $labels, true ), $list );
}
evft_ok( 'no item points at a "new" screen or #/replace-layout', ! preg_grep( '~#/(views/new|events/new|replace-layout)$~', $hrefs ), implode( ' ', $hrefs ) );
evft_ok( 'Settings and Tools are there', in_array( 'Settings', $labels, true ) && in_array( 'Tools', $labels, true ), $list );
evft_ok( '"Get Help" is the last item', 'Get Help' === end( $labels ) && $slug . '#/help' === end( $hrefs ), $list );
evft_ok( '"Get Help" appears once', 1 === count( array_keys( $labels, 'Get Help', true ) ), $list );
// The full order. Migration shows only while The Events Calendar is installed (D-85).
$migration = \ThemeAtelier\EventfulCore\Standalone\Admin\Spa::show_mode() ? array( 'Migration' ) : array();
evft_ok( 'Migration item only while The Events Calendar is installed', ( array() !== $migration ) === in_array( 'Migration', $labels, true ), $list );
evft_ok( 'no "Calendar Mode" item', ! in_array( 'Calendar Mode', $labels, true ), $list );
$calendar = array();
if ( \ThemeAtelier\EventfulCore\Standalone\Admin\Spa::ready() && \ThemeAtelier\EventfulCore\Mode::standalone_owns_data() ) {
	// Pro adds Venue Categories after Venues, Organizer Categories after Organizers (D-69), then Series (D-73).
	// The labels are short since the menu groups (D-86): each one sits under its Events, Venues or Organizers group.
	$pro      = 'pro' === getenv( 'EVF_EDITION' );
	$calendar = array_merge(
		array( 'Events', 'Categories', 'Tags', 'Venues' ),
		$pro ? array( 'Categories', 'Organizers', 'Categories', 'Series' ) : array( 'Organizers' )
	);
	evft_ok( 'Standalone: the event items are in the menu', in_array( 'Events', $labels, true ), $list );
}
evft_ok(
	'order: the calendar items, Events Layout, Settings, Tools, Migration, Get Help',
	array_merge( $calendar, array( 'Events Layout', 'Settings', 'Tools' ), $migration, array( 'Get Help' ) ) === $labels,
	$list
);

evft_done( 'admin menu' );
