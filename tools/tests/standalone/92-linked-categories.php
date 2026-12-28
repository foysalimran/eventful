<?php
/**
 * D-69: venue and organizer categories. Core: the taxonomies (private, no
 * screens). Pro: the term screens' REST routes, the categories in the venue /
 * organizer form values (read and save, existing terms only), the category
 * line on the venue page and the admin config flag; Default Content (settings,
 * the defaults for new events and venues). Free: none of it.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Records;

$pro = 'pro' === getenv( 'EVF_EDITION' );
$vt  = Ids::eventful( 'VENUE_CATEGORY' );
$ot  = Ids::eventful( 'ORGANIZER_CATEGORY' );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );

evft_ok( 'taxonomies registered, private, on the venue/organizer types', taxonomy_exists( $vt ) && taxonomy_exists( $ot ) && ! get_taxonomy( $vt )->public && in_array( Ids::eventful( 'VENUE' ), get_taxonomy( $vt )->object_type, true ) && in_array( Ids::eventful( 'ORGANIZER' ), get_taxonomy( $ot )->object_type, true ) );

$routes = rest_get_server()->get_routes();
$venue  = wp_insert_post( array( 'post_type' => Ids::eventful( 'VENUE' ), 'post_title' => 'Cat Hall', 'post_status' => 'publish' ) );

if ( $pro ) {
	evft_ok( 'REST: term screens for both', isset( $routes['/eventful/v1/admin/venue-categories'], $routes['/eventful/v1/admin/organizer-categories'] ) );
	$req = new WP_REST_Request( 'POST', '/eventful/v1/admin/venue-categories' );
	$req->set_param( 'name', 'Outdoor' );
	$res = rest_do_request( $req );
	evft_ok( 'POST /admin/venue-categories → added', 200 === $res->get_status() || 201 === $res->get_status(), wp_json_encode( $res->get_data() ) );
	$term = get_term_by( 'name', 'Outdoor', $vt );
	$list = rest_do_request( new WP_REST_Request( 'GET', '/eventful/v1/admin/venue-categories' ) )->get_data();
	evft_ok( 'GET lists it, no public view link', $term && 'Outdoor' === $list['items'][0]['name'] && '' === $list['items'][0]['view_url'] && true === $list['hierarchical'] );

	Records::save_linked( 'venue', $venue, array( 'categories' => array( $term->term_id, 999999, 'x' ) ) );
	$vals = Records::linked_values( 'venue', $venue );
	evft_ok( 'form values: categories saved (unknown terms ignored) and read back', array( (int) $term->term_id ) === $vals['categories'], wp_json_encode( $vals ) );
	Records::save_linked( 'venue', $venue, array( 'phone' => '1' ) );
	evft_ok( 'a save without "categories" keeps them', array( (int) $term->term_id ) === Records::linked_values( 'venue', $venue )['categories'] );
	$h = ThemeAtelier\EventfulPro\Calendar\Linked::render( get_post( $venue ), '' );
	evft_ok( 'venue page: "Category: Outdoor"', false !== strpos( $h, 'Category: Outdoor' ) );
	$cfg = apply_filters( 'eventful_calendar_admin_config', array() );
	evft_ok( 'admin config: canTerms', ! empty( $cfg['canTerms'] ) );
	// Default content (TEC Pro's Default Content settings).
	$orig_s = get_option( ThemeAtelier\EventfulCore\Standalone\Settings::OPTION, false );
	$org    = wp_insert_post( array( 'post_type' => Ids::eventful( 'ORGANIZER' ), 'post_title' => 'Cat Org', 'post_status' => 'publish' ) );
	$clean  = ThemeAtelier\EventfulCore\Standalone\Settings::sanitize( array( 'default_venue' => $venue, 'default_organizer' => $venue, 'default_city' => ' <b>Sydney</b> ' ) );
	evft_ok( 'defaults sanitized: venue kept, a venue as organizer dropped, text cleaned', $venue === $clean['default_venue'] && 0 === $clean['default_organizer'] && 'Sydney' === $clean['default_city'] );
	update_option( ThemeAtelier\EventfulCore\Standalone\Settings::OPTION, array( 'ev_default_venue' => $venue, 'ev_default_organizer' => $org, 'ev_default_city' => 'Sydney' ) );
	ThemeAtelier\EventfulCore\Standalone\Settings::flush();
	$cfg = apply_filters( 'eventful_calendar_admin_config', array() );
	evft_ok( 'admin config: event and venue defaults', $venue === $cfg['eventDefaults']->venue_id && array( $org ) === $cfg['eventDefaults']->organizer_ids && 'Sydney' === $cfg['linkedDefaults']['venue']->city && ! isset( $cfg['linkedDefaults']['venue']->address ) );
	$ids      = array();
	$sections = ThemeAtelier\EventfulCore\Standalone\Admin\Settings_Section::sections();
	array_walk_recursive( $sections, static function ( $v, $k ) use ( &$ids ) {
		if ( 'id' === $k && is_string( $v ) ) {
			$ids[] = $v;
		}
	} );
	evft_ok( 'Events → Default Content section', in_array( 'events_defaults', $ids, true ) && in_array( 'ev_default_venue', $ids, true ) );
	false === $orig_s ? delete_option( ThemeAtelier\EventfulCore\Standalone\Settings::OPTION ) : update_option( ThemeAtelier\EventfulCore\Standalone\Settings::OPTION, $orig_s );
	ThemeAtelier\EventfulCore\Standalone\Settings::flush();
	wp_delete_post( $org, true );

	Records::save_linked( 'venue', $venue, array( 'categories' => array() ) );
	evft_ok( 'categories can be cleared', array() === Records::linked_values( 'venue', $venue )['categories'] );
	wp_delete_term( $term->term_id, $vt );
} else {
	evft_ok( 'Free: no category screens', ! isset( $routes['/eventful/v1/admin/venue-categories'] ) && ! isset( $routes['/eventful/v1/admin/organizer-categories'] ) );
	evft_ok( 'Free: no categories in the form values', ! array_key_exists( 'categories', Records::linked_values( 'venue', $venue ) ) );
	$cfg = apply_filters( 'eventful_calendar_admin_config', array() );
	evft_ok( 'Free: no default content', ! isset( $cfg['eventDefaults'] ) && ! isset( $cfg['linkedDefaults'] ) );
}
wp_delete_post( $venue, true );
evft_done( 'venue and organizer categories' );
