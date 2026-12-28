<?php
/**
 * 5.3/5.4: event editor, venue and organizer screens (meta box saves through
 * the real save_post path, with nonce and capability checks).
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Editor;

evft_ok( 'classified new / provider standalone', 'new' === ( Mode::state()['status'] ?? '' ) && Mode::STANDALONE === Mode::provider() );
evft_ok( 'Standalone owns data', Mode::standalone_owns_data() );
evft_ok( 'event post type registered', post_type_exists( Ids::EVENT() ) && post_type_exists( Ids::VENUE() ) && post_type_exists( Ids::ORGANIZER() ) && taxonomy_exists( Ids::CATEGORY() ) );

if ( ! has_action( 'save_post_' . Ids::EVENT(), array( Editor::class, 'save_event' ) ) ) {
	Editor::init(); // CLI is not an admin request.
}

// Meta boxes render.
global $wp_meta_boxes;
set_current_screen( 'post' );
// Classic editor: the PHP meta boxes edit the event (D-53).
add_filter( 'use_block_editor_for_post_type', '__return_false', 99 );
do_action( 'add_meta_boxes', Ids::EVENT(), get_default_post_to_edit( Ids::EVENT() ) );
remove_filter( 'use_block_editor_for_post_type', '__return_false', 99 );
evft_ok( 'custom fields box hidden by default', ! isset( $wp_meta_boxes[ Ids::EVENT() ]['normal']['core']['postcustom'] ) || false === $wp_meta_boxes[ Ids::EVENT() ]['normal']['core']['postcustom'] );
evft_ok( 'classic editor: event meta boxes registered', isset( $wp_meta_boxes[ Ids::EVENT() ]['normal']['high']['eventful-event-details'], $wp_meta_boxes[ Ids::EVENT() ]['side']['default']['eventful-event-options'] ) );
// Block editor with the React admin: the "Event details" panel replaces them.
if ( \ThemeAtelier\EventfulCore\Standalone\Admin\Spa::panel_replaces_meta_boxes() ) {
	$wp_meta_boxes = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	do_action( 'add_meta_boxes', Ids::EVENT(), get_default_post_to_edit( Ids::EVENT() ) );
	evft_ok( 'block editor: details panel instead of the event meta boxes', ! isset( $wp_meta_boxes[ Ids::EVENT() ]['normal']['high']['eventful-event-details'] ) && ! isset( $wp_meta_boxes[ Ids::EVENT() ]['side']['default']['eventful-event-options'] ) );
}
$draft = get_default_post_to_edit( Ids::EVENT(), true );
ob_start();
Editor::box_event( $draft );
Editor::box_event_venue( $draft );
Editor::box_event_organizers( $draft );
Editor::box_event_options( $draft );
$html = ob_get_clean();
evft_ok( 'new event defaults 08:00–17:00', false !== strpos( $html, 'value="08:00"' ) && false !== strpos( $html, 'value="17:00"' ) );
evft_ok( 'time zone choices rendered', false !== strpos( $html, 'eventful_event[timezone]' ) && false !== strpos( $html, 'America/New_York' ) );

// Save via the real save path.
$post_as = static function ( array $post, $id, $nonce = true ) {
	$_POST = $post;
	if ( $nonce ) {
		$_POST[ Editor::NONCE ] = wp_create_nonce( Editor::NONCE );
	}
	$p = get_post( $id );
	wp_update_post( array( 'ID' => $id, 'post_status' => 'publish', 'post_title' => $p->post_title ) );
	$_POST = array();
};

$org1 = wp_insert_post( array( 'post_type' => Ids::ORGANIZER(), 'post_title' => 'Org One', 'post_status' => 'publish' ) );
$post_as( array( 'eventful_organizer_fields' => array( Ids::ORGANIZER_EMAIL() => 'org@example.invalid', Ids::ORGANIZER_PHONE() => '555', Ids::ORGANIZER_WEBSITE() => 'https://org.example' ) ), $org1 );
evft_ok( 'organizer screen saves email/phone/website', 'org@example.invalid' === get_post_meta( $org1, Ids::ORGANIZER_EMAIL(), true ) && '555' === get_post_meta( $org1, Ids::ORGANIZER_PHONE(), true ) && 'https://org.example' === get_post_meta( $org1, Ids::ORGANIZER_WEBSITE(), true ) );

$ev = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => 'Launch', 'post_status' => 'draft' ) );
$post_as(
	array(
		'eventful_event'         => array(
			'start_date' => '2030-05-01', 'start_time' => '09:30', 'end_date' => '2030-05-01', 'end_time' => '11:00',
			'timezone' => 'America/New_York', 'cost' => '10-20', 'url' => 'https://ev.example', 'organizer_ids' => array( $org1 ),
			'featured' => '1', 'sticky' => '1', 'show_map' => '1', 'status' => 'postponed', 'status_reason' => 'Rain',
		),
		'eventful_new_venue'     => array( 'name' => 'Hall', Ids::VENUE_CITY() => 'Boston', Ids::VENUE_STATE_PROVINCE() => 'MA' ),
		'eventful_new_organizer' => array( 'name' => 'Org Two', Ids::ORGANIZER_EMAIL() => 'two@example.invalid' ),
	),
	$ev
);
$meta = static function ( $k ) use ( $ev ) {
	return get_post_meta( $ev, $k, true );
};
evft_ok( 'start/end saved (local)', '2030-05-01 09:30:00' === $meta( Ids::META_START() ) && '2030-05-01 11:00:00' === $meta( Ids::META_END() ), $meta( Ids::META_START() ) );
evft_ok( 'UTC + duration + timezone', '2030-05-01 13:30:00' === $meta( Ids::META_START_UTC() ) && '5400' === (string) $meta( Ids::META_DURATION() ) && 'America/New_York' === $meta( Ids::META_TIMEZONE() ), $meta( Ids::META_START_UTC() ) );
evft_ok( 'cost + min/max', '10-20' === $meta( Ids::META_COST() ) && '10' === (string) $meta( Ids::META_COST_MIN() ) && '20' === (string) $meta( Ids::META_COST_MAX() ) );
evft_ok( 'featured, sticky, status', '1' === $meta( Ids::META_FEATURED() ) && -1 === (int) get_post( $ev )->menu_order && 'postponed' === $meta( Ids::META_STATUS() ) && 'Rain' === $meta( Ids::META_STATUS_REASON() ) );
$venue = (int) $meta( Ids::META_VENUE_ID() );
evft_ok( 'inline venue created and linked', $venue && 'Hall' === get_the_title( $venue ) && 'Boston' === get_post_meta( $venue, Ids::VENUE_CITY(), true ) && 'MA' === get_post_meta( $venue, Ids::VENUE_STATE(), true ) );
$orgs = array_map( 'intval', get_post_meta( $ev, Ids::META_ORGANIZER_ID() ) );
evft_ok( 'organizers: chosen + inline new', 2 === count( $orgs ) && $orgs[0] === $org1 && 'Org Two' === get_the_title( $orgs[1] ), wp_json_encode( $orgs ) );

$keep = array( 'venue_id' => $venue, 'organizer_ids' => $orgs );
$post_as( array( 'eventful_event' => $keep + array( 'start_date' => '2030-06-01', 'all_day' => '1', 'end_date' => '2030-06-02' ) ), $ev );
evft_ok( 'all-day spans whole days', '2030-06-01 00:00:00' === $meta( Ids::META_START() ) && '2030-06-02 23:59:59' === $meta( Ids::META_END() ) && 'yes' === $meta( Ids::META_ALL_DAY() ), $meta( Ids::META_ALL_DAY() ) );
evft_ok( 'unchecked featured cleared', '1' !== $meta( Ids::META_FEATURED() ) );

$post_as( array( 'eventful_event' => array( 'start_date' => '2031-01-01' ) ), $ev, false );
evft_ok( 'no nonce → nothing saved', '2030-06-01 00:00:00' === $meta( Ids::META_START() ) );
wp_set_current_user( wp_insert_user( array( 'user_login' => 'evfsub', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) ) );
$post_as( array( 'eventful_event' => array( 'start_date' => '2031-01-01' ) ), $ev );
evft_ok( 'no capability → nothing saved', '2030-06-01 00:00:00' === $meta( Ids::META_START() ) );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );

// D-45: creating a venue/organizer from the event screen needs Eventful's
// publish capability or The Events Calendar's one, not publish_posts.
require_once ABSPATH . 'wp-admin/includes/user.php';
$create = new ReflectionMethod( Editor::class, 'create_linked' );
$create->setAccessible( true );
$try = static function ( $role ) use ( $create ) {
	$u = wp_insert_user( array( 'user_login' => 'evfcap_' . $role, 'user_pass' => wp_generate_password(), 'role' => $role ) );
	wp_set_current_user( $u );
	$v = $create->invoke( null, Ids::VENUE(), array( 'name' => 'Cap venue ' . $role ), Ids::venue_meta_keys( Ids::SET_EVENTFUL ) );
	$o = $create->invoke( null, Ids::ORGANIZER(), array( 'name' => 'Cap org ' . $role ), Ids::organizer_meta_keys( Ids::SET_EVENTFUL ) );
	foreach ( array( $v, $o ) as $id ) {
		if ( $id ) {
			wp_delete_post( $id, true );
		}
	}
	wp_delete_user( $u );
	return array( (bool) $v, (bool) $o );
};
add_role( 'evf_tec_linked', 'TEC venue/organizer only', array( 'read' => true, 'publish_' . Ids::tec( 'VENUE' ) . 's' => true, 'publish_' . Ids::tec( 'ORGANIZER' ) . 's' => true ) );
add_role( 'evf_tec_venue', 'TEC venue only', array( 'read' => true, 'publish_' . Ids::tec( 'VENUE' ) . 's' => true ) );
add_role( 'evf_blog_only', 'Blog posts only', array( 'read' => true, 'publish_posts' => true, 'edit_posts' => true ) );
evft_ok( 'custom role with only TEC\'s venue/organizer capabilities can create both', array( true, true ) === $try( 'evf_tec_linked' ) );
evft_ok( 'TEC venue capability alone: venue yes, organizer no', array( true, false ) === $try( 'evf_tec_venue' ) );
evft_ok( 'publish_posts alone is not enough', array( false, false ) === $try( 'evf_blog_only' ) );
evft_ok( 'author (Eventful capabilities) can create both', array( true, true ) === $try( 'author' ) );
evft_ok( 'subscriber cannot', array( false, false ) === $try( 'subscriber' ) );
remove_role( 'evf_tec_linked' );
remove_role( 'evf_tec_venue' );
remove_role( 'evf_blog_only' );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );

// Venue screen.
$post_as( array( 'eventful_venue_fields' => array( Ids::VENUE_ADDRESS() => '1 Main St', Ids::VENUE_CITY() => 'Cambridge', Ids::VENUE_SHOW_MAP() => '1' ) ), $venue );
evft_ok( 'venue screen saves address, map flags', '1 Main St' === get_post_meta( $venue, Ids::VENUE_ADDRESS(), true ) && 'Cambridge' === get_post_meta( $venue, Ids::VENUE_CITY(), true ) && 'false' === get_post_meta( $venue, Ids::VENUE_SHOW_MAP_LINK(), true ) );

// List tables.
ob_start();
Editor::event_column( 'eventful_venue_col', $ev );
Editor::linked_column( 'eventful_event_count', $venue );
$cells = ob_get_clean();
evft_ok( 'list columns: event venue + venue event count', 'Hall1' === $cells, $cells );
evft_ok( 'event list has Start/End/Venue', isset( Editor::event_columns( array( 'title' => 'T', 'date' => 'D' ) )['eventful_start'] ) );

// Duplicate.
wp_set_object_terms( $ev, array( 'music' ), Ids::CATEGORY() );
$copy = Editor::duplicate_event( $ev );
evft_ok( 'duplicate copies meta, organizers, terms as draft', is_int( $copy ) && 'draft' === get_post_status( $copy ) && get_post_meta( $copy, Ids::META_START(), true ) === $meta( Ids::META_START() ) && 2 === count( get_post_meta( $copy, Ids::META_ORGANIZER_ID() ) ) && has_term( 'music', Ids::CATEGORY(), $copy ) );

evft_done( 'editor' );
