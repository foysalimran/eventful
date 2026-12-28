<?php
/**
 * Round F: aliases of The Events Calendar's free `[tribe:event-details]`
 * shortcode and "Events List" widget, with TEC deactivated after a full
 * migration (run by migration.sh after 45, same state).
 *
 * Supported attributes only (read in the free TEC source): `id`, `align`;
 * widget title, limit, no_upcoming_events, featured_events_only,
 * jsonld_enable. Anything else is ignored, with a note only editors see.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Tec_Aliases;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Tec_Events_List_Widget;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Template;
use ThemeAtelier\EventfulCore\Standalone\Widget_Events_List;

$fx     = evfm_fx();
$editor = get_user_by( 'login', 'evfsnap' )->ID;
$php    = array();
set_error_handler(
	static function ( $no, $str, $file, $line ) use ( &$php ) {
		if ( ! ( $no & ( E_DEPRECATED | E_USER_DEPRECATED ) ) ) {
			$php[] = "$str ($file:$line)";
		}
		return false;
	}
);

evft_ok( 'TEC inactive and Standalone: the aliases are active', ! class_exists( 'Tribe__Events__Main', false ) && Mode::standalone_owns_data() && Tec_Aliases::active() );
global $shortcode_tags, $wp_widget_factory;
evft_ok( 'shortcode [tribe:event-details] is Eventful\'s alias', isset( $shortcode_tags['tribe:event-details'] ) && array( Tec_Aliases::class, 'event_details' ) === $shortcode_tags['tribe:event-details'] );
$w = null;
foreach ( $wp_widget_factory->widgets as $obj ) {
	if ( 'tribe-widget-events-list' === $obj->id_base ) {
		$w = $obj;
	}
}
evft_ok( 'widget tribe-widget-events-list is Eventful\'s alias', $w instanceof Tec_Events_List_Widget );

$tec_full = (int) $fx['events']['full'];
$full     = (int) $fx['copies']['full'];
// TEC's handler checks current_user_can( 'read_post' ), which logged-out
// visitors don't have: TEC 6.18.5 itself prints nothing for them (checked
// with TEC active). The alias keeps that rule. A subscriber can read.
$reader = wp_insert_user( array( 'user_login' => 'evfm-reader', 'user_pass' => wp_generate_password(), 'role' => 'subscriber', 'user_email' => 'reader@example.invalid' ) );
$visitor  = static function ( $sc ) use ( $reader ) {
	wp_set_current_user( $reader );
	$out = do_shortcode( $sc );
	wp_set_current_user( 0 );
	return $out;
};
$anon = static function ( $sc ) {
	wp_set_current_user( 0 );
	return do_shortcode( $sc );
};
$as_editor = static function ( $sc ) use ( $editor ) {
	wp_set_current_user( $editor );
	$out = do_shortcode( $sc );
	wp_set_current_user( 0 );
	return $out;
};

// A2: [tribe:event-details].
$details = Template::render( 'details', array( 'event' => get_post( $full ) ) );
$out     = $visitor( '[tribe:event-details id="' . $tec_full . '"]' );
evft_ok( 'old TEC event ID: the copy\'s details, not the raw shortcode', $full > 0 && '<div class="eventful-tec-alias eventful-tec-event-details eventful-align-left">' . $details . '</div>' === $out && false === strpos( $out, '[tribe:' ), substr( $out, 0, 200 ) );
evft_ok( 'details hold start, cost, categories, tags and website', false !== strpos( $out, 'eventful-single__details' ) && false !== strpos( $out, 'Start:' ) && false !== strpos( $out, 'Cost:' ) && false !== strpos( $out, 'Event Categories:' ) && false !== strpos( $out, 'https://example.com/full' ) );
evft_ok( 'logged out: nothing, as TEC\'s own handler', '' === $anon( '[tribe:event-details id="' . $tec_full . '"]' ) );
evft_ok( 'Eventful event ID gives the same', $visitor( '[tribe:event-details id="' . $full . '"]' ) === $out );
evft_ok( 'align="center" and "right"; an unknown align falls back to left', false !== strpos( $visitor( '[tribe:event-details id="' . $full . '" align="center"]' ), 'eventful-align-center' ) && false !== strpos( $visitor( '[tribe:event-details id="' . $full . '" align="right"]' ), 'eventful-align-right' ) && false !== strpos( $visitor( '[tribe:event-details id="' . $full . '" align="top"]' ), 'eventful-align-left' ) );
evft_ok( 'no id, a missing id, or garbage: nothing for readers (as TEC)', '' === $visitor( '[tribe:event-details]' ) && '' === $visitor( '[tribe:event-details id="99999999"]' ) && '' === $visitor( '[tribe:event-details id="abc" align="<script>"]' ) && '' === $visitor( '[tribe:event-details id="-3"]' ) );
$note = $as_editor( '[tribe:event-details]' );
evft_ok( 'no id: editors see a note', false !== strpos( $note, 'eventful-tec-alias-note' ) && false !== strpos( $note, 'Only editors see this note' ) );
$ign_v = $visitor( '[tribe:event-details id="' . $full . '" foo="1" view="month"]' );
$ign_e = $as_editor( '[tribe:event-details id="' . $full . '" foo="1" view="month"]' );
evft_ok( 'unsupported attributes: still rendered, no note for readers', $ign_v === $out );
evft_ok( 'unsupported attributes: editors see which were ignored', 0 === strpos( $ign_e, $out ) && false !== strpos( $ign_e, 'foo, view' ), $ign_e );
$priv = (int) $fx['copies']['private'];
evft_ok( 'private event: nothing for readers, details for editors', $priv > 0 && '' === $visitor( '[tribe:event-details id="' . (int) $fx['events']['private'] . '"]' ) && false !== strpos( $as_editor( '[tribe:event-details id="' . $priv . '"]' ), 'eventful-single__details' ) );
$misc = (int) $fx['copies']['misc'];
evft_ok( 'password-protected event: the password form', $misc > 0 && false !== strpos( $visitor( '[tribe:event-details id="' . $misc . '"]' ), 'post-password-form' ) );
evft_ok( 'a non-event post ID gives nothing', '' === $visitor( '[tribe:event-details id="' . (int) get_option( 'page_on_front' ) . '"]' ) && '' === $visitor( '[tribe:event-details id="' . (int) $fx['venues']['hall'] . '"]' ) );
wp_set_current_user( $editor );
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Alias page', 'post_content' => 'Before [tribe:event-details id="' . $tec_full . '"] after' ) );
wp_set_current_user( $reader );
$GLOBALS['post'] = get_post( $page );
setup_postdata( $GLOBALS['post'] );
$html = apply_filters( 'the_content', get_post_field( 'post_content', $page ) );
wp_reset_postdata();
wp_set_current_user( 0 );
evft_ok( 'in a page through the_content: details shown, no raw shortcode', false !== strpos( $html, 'eventful-single__details' ) && false === strpos( $html, '[tribe:' ) );
wp_delete_post( $page, true );

// A1: the Events List widget.
$args     = array( 'before_widget' => '<section class="widget">', 'after_widget' => '</section>', 'before_title' => '<h2>', 'after_title' => '</h2>' );
$render   = static function ( array $instance, $user = 0 ) use ( $w, $args ) {
	wp_set_current_user( $user );
	ob_start();
	$w->widget( $args, $instance );
	$out = (string) ob_get_clean();
	wp_set_current_user( 0 );
	return $out;
};
$upcoming = Widget_Events_List::events( array( 'limit' => 10, 'featured' => false ) );
$featured = Widget_Events_List::events( array( 'limit' => 10, 'featured' => true ) );
$saved    = array( 'title' => 'Upcoming Shows', 'limit' => 2, 'no_upcoming_events' => false, 'featured_events_only' => false, 'jsonld_enable' => true, 'tribe_is_list_widget' => true );
$out      = $render( $saved );
evft_ok( 'widget: title and at most "limit" events', count( $upcoming ) >= 2 && false !== strpos( $out, '<h2>Upcoming Shows</h2>' ) && 2 === substr_count( $out, 'eventful-events-list__event' ), $out );
preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $out, $m );
$ld = $m ? json_decode( $m[1], true ) : null;
evft_ok( 'widget: JSON-LD for the listed events when jsonld_enable is on', is_array( $ld ) && 2 === count( $ld ) && 'Event' === $ld[0]['@type'] );
evft_ok( 'widget: no JSON-LD when jsonld_enable is off', false === strpos( $render( array( 'jsonld_enable' => false ) + $saved ), 'ld+json' ) );
$fo = $render( array( 'featured_events_only' => true, 'limit' => 10 ) + $saved );
evft_ok( 'widget: featured_events_only lists only featured events', count( $featured ) >= 1 && count( $featured ) < count( $upcoming ) && count( $featured ) === substr_count( $fo, 'eventful-events-list__event' ) && false !== strpos( $fo, 'EVFM Full Event' ) );
evft_ok( 'widget: limit is kept within TEC\'s 1 to 10', 10 === Tec_Events_List_Widget::map( array( 'limit' => 50 ) )['limit'] && 1 === Tec_Events_List_Widget::map( array( 'limit' => 0 ) )['limit'] && 5 === Tec_Events_List_Widget::map( array( 'limit' => 'x' ) )['limit'] );
// No featured upcoming events: hidden only with no_upcoming_events.
global $wpdb;
$key   = Ids::eventful( 'META_FEATURED' );
$saved_meta = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", $key ), ARRAY_A );
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $key ) );
wp_cache_flush();
$shown  = $render( array( 'featured_events_only' => true, 'no_upcoming_events' => false ) + $saved );
$hidden = $render( array( 'featured_events_only' => true, 'no_upcoming_events' => true ) + $saved );
foreach ( $saved_meta as $row ) {
	add_post_meta( (int) $row['post_id'], $key, $row['meta_value'] );
}
wp_cache_flush();
evft_ok( 'widget: no events → "no upcoming events" text, or hidden with no_upcoming_events', false !== strpos( $shown, 'eventful-events-list__empty' ) && '' === $hidden );
$extra = array( 'foo' => 'bar', 'category' => 3 ) + $saved;
evft_ok( 'widget: unsupported settings ignored, no note for visitors', $render( $extra ) === $out );
$ed = $render( $extra, $editor );
evft_ok( 'widget: editors see the ignored settings (not TEC\'s internal keys)', false !== strpos( $ed, 'foo, category' ) && false === strpos( $ed, 'tribe_is_list_widget' ) );
evft_ok( 'widget: empty or odd saved settings don\'t fail', false !== strpos( $render( array() ), 'Upcoming Events' ) && false !== strpos( $render( array( 'limit' => array( 1 ), 'title' => '' ) ), 'eventful-events-list' ) );
// Saved while TEC was active, placed in a sidebar: classic and Legacy Widget block.
update_option( 'widget_tribe-widget-events-list', array( 7 => $saved, '_multiwidget' => 1 ) );
$sb_before = get_option( 'sidebars_widgets' );
$sb        = (array) $sb_before;
$sb['sidebar-1'] = array_merge( isset( $sb['sidebar-1'] ) ? (array) $sb['sidebar-1'] : array(), array( 'tribe-widget-events-list-7' ) );
update_option( 'sidebars_widgets', $sb );
wp_cache_flush();
register_sidebar( array( 'id' => 'sidebar-1', 'name' => 'Sidebar' ) ); // As a theme would (the suite runs without one).
$GLOBALS['_wp_sidebars_widgets']  = array();
$GLOBALS['wp_registered_widgets'] = array();
foreach ( $wp_widget_factory->widgets as $obj ) {
	$obj->_register();
}
$block = render_block( array( 'blockName' => 'core/legacy-widget', 'attrs' => array( 'id' => 'tribe-widget-events-list-7' ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
evft_ok( 'Legacy Widget block with a saved TEC widget: Eventful\'s list', false !== strpos( $block, 'Upcoming Shows' ) && 2 === substr_count( $block, 'eventful-events-list__event' ), substr( $block, 0, 300 ) );
$enc  = serialize( array( 'title' => 'Block list', 'limit' => 1, 'jsonld_enable' => false ) );
$blk2 = render_block( array( 'blockName' => 'core/legacy-widget', 'attrs' => array( 'idBase' => 'tribe-widget-events-list', 'instance' => array( 'encoded' => base64_encode( $enc ), 'hash' => wp_hash( $enc ) ) ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
evft_ok( 'Legacy Widget block by id base with saved settings: Eventful\'s list', false !== strpos( $blk2, 'Block list' ) && 1 === substr_count( $blk2, 'eventful-events-list__event' ) && false === strpos( $blk2, 'ld+json' ), substr( $blk2, 0, 300 ) );
update_option( 'sidebars_widgets', $sb_before );
delete_option( 'widget_tribe-widget-events-list' );

// Form and update keep TEC's keys.
$upd = $w->update( array( 'title' => '<b>T</b>', 'limit' => '40', 'featured_events_only' => '1' ), array( 'tribe_is_list_widget' => true, 'jsonld_enable' => true ) );
evft_ok( 'update keeps TEC\'s keys and limits', array( 'tribe_is_list_widget' => true, 'jsonld_enable' => false, 'title' => 'T', 'limit' => 10, 'no_upcoming_events' => false, 'featured_events_only' => true ) == $upd, wp_json_encode( $upd ) );

// The off switch.
add_filter( 'eventful_tec_aliases_enabled', '__return_false' );
evft_ok( 'filter eventful_tec_aliases_enabled turns them off', ! Tec_Aliases::active() );
remove_filter( 'eventful_tec_aliases_enabled', '__return_false' );

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $reader );
restore_error_handler();
evft_ok( 'no PHP warnings or notices', ! $php, implode( ' | ', $php ) );
evft_done( 'TEC aliases without TEC (' . getenv( 'EVF_FIXTURE' ) . ')' );
