<?php
/**
 * Plan v2 G6: content that uses The Events Calendar's shortcodes or blocks
 * is found (read-only) and shown in the migration preview and preflight.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Compat\Content_Scan;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;

$fx = evfm_fx();
evfm_reset();
$parts = evfm_tec_parts();

$scan = Content_Scan::run();
evft_ok( 'fixtures: nothing found', 0 === $scan['total'] && ! $scan['widgets'] && ! in_array( 'content', wp_list_pluck( Preflight::run()['warnings'], 0 ), true ), wp_json_encode( $scan ) );

$made = array();
$post = static function ( $type, $status, $content, $title ) use ( &$made ) {
	$id     = wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => $title, 'post_content' => $content ) );
	$made[] = $id;
	return $id;
};
$page  = $post( 'page', 'publish', "Our calendar:\n[tribe_events view=\"month\" category=\"music\"]\n[tribe_mini_calendar]", 'Calendar page' );
$draft = $post( 'post', 'draft', '<!-- wp:paragraph --><p>Next</p><!-- /wp:paragraph --><!-- wp:tribe/event-datetime /--><!-- wp:tec/events-list {"limit":3} /-->', 'Draft with blocks' );
$post( 'page', 'trash', '[tribe_events]', 'Trashed' );
$post( 'post', 'publish', 'Members of the [tribe] and [tribes] are welcome.', 'Prose' );
$rev = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $page, 'post_content' => '[tribe_events]' ) );
$made[] = $rev;
// TEC's own Site Editor templates (seen in the browser test): not reported.
$post( 'wp_template', 'publish', '<!-- wp:template-part {"slug":"header"} /--><!-- wp:tec/archive-events /-->', 'Calendar Views (Event Archive)' );
wp_update_post( array( 'ID' => end( $made ), 'post_name' => 'archive-events' ) );
$post( 'wp_template', 'publish', '<!-- wp:tec/single-event /-->', 'Single Event' );
wp_update_post( array( 'ID' => end( $made ), 'post_name' => 'single-event' ) );
$tpl_other = $post( 'wp_template', 'publish', '<!-- wp:tec/events-list /-->', 'My page template' );
// TEC event content: blocks are expected there (not reported), shortcodes are.
global $wpdb;
$ev_blocks = (int) $fx['events']['misc'];
$ev_sc     = (int) $fx['events']['money'];
$orig      = array( $ev_blocks => get_post_field( 'post_content', $ev_blocks ), $ev_sc => get_post_field( 'post_content', $ev_sc ) );
$wpdb->update( $wpdb->posts, array( 'post_content' => '<!-- wp:tribe/event-datetime /--><!-- wp:tribe/event-venue /-->' ), array( 'ID' => $ev_blocks ) );
$wpdb->update( $wpdb->posts, array( 'post_content' => 'See also [tribe_event_inline id="1"]{title}[/tribe_event_inline]' ), array( 'ID' => $ev_sc ) );
// Widgets: one placed legacy TEC widget, one inactive, one block widget.
update_option( 'widget_tribe-widget-events-list', array( 2 => array( 'title' => 'Upcoming' ), 3 => array( 'title' => 'Unused' ), '_multiwidget' => 1 ) );
$blocks = (array) get_option( 'widget_block', array() );
$blocks[90] = array( 'content' => '<!-- wp:tribe/events-list /-->' );
$blocks[91] = array( 'content' => '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->' );
update_option( 'widget_block', $blocks );
$sidebars_before = get_option( 'sidebars_widgets' );
$sidebars        = (array) $sidebars_before;
$sidebars['sidebar-1']           = array_merge( isset( $sidebars['sidebar-1'] ) ? (array) $sidebars['sidebar-1'] : array(), array( 'tribe-widget-events-list-2', 'block-90', 'block-91' ) );
$sidebars['wp_inactive_widgets'] = array_merge( isset( $sidebars['wp_inactive_widgets'] ) ? (array) $sidebars['wp_inactive_widgets'] : array(), array( 'tribe-widget-events-list-3' ) );
update_option( 'sidebars_widgets', $sidebars );
wp_cache_flush();

$mid  = evfm_tec_checksum();
$scan = Content_Scan::run();
$ids  = wp_list_pluck( $scan['items'], 'id' );
evft_ok( 'page with TEC shortcodes found', in_array( $page, $ids, true ) && array( 'tribe_events', 'tribe_mini_calendar' ) === $scan['items'][ array_search( $page, $ids, true ) ]['shortcodes'] );
evft_ok( 'draft with TEC blocks found (tribe/ and tec/)', in_array( $draft, $ids, true ) && array( 'tribe/event-datetime', 'tec/events-list' ) === $scan['items'][ array_search( $draft, $ids, true ) ]['blocks'] );
evft_ok( 'TEC event: shortcode reported, its own event blocks not', in_array( $ev_sc, $ids, true ) && ! in_array( $ev_blocks, $ids, true ) );
evft_ok( 'trash, revisions, prose like [tribe] and TEC\'s own templates not reported; another template is', 4 === $scan['total'] && in_array( $tpl_other, $ids, true ), wp_json_encode( $ids ) );
$widgets = $scan['widgets'];
sort( $widgets );
evft_ok( 'placed widgets found, inactive and unrelated ones not', array( 'block-90', 'tribe-widget-events-list-2' ) === $widgets, wp_json_encode( $scan['widgets'] ) );
evft_ok( 'counts per name', 1 === $scan['shortcodes']['tribe_events'] && 1 === $scan['shortcodes']['tribe_event_inline'] && 2 === $scan['blocks']['tec/events-list'] );
$limited = Content_Scan::run( 1 );
evft_ok( 'list limit keeps the total', 1 === count( $limited['items'] ) && 4 === $limited['total'] );

$pre = Preflight::run();
$w   = array_values( array_filter( $pre['warnings'], static function ( $w ) {
	return 'content' === $w[0];
} ) );
evft_ok( 'preflight: a warning (not a blocker) with the names', $w && ! $pre['blockers'] && false !== strpos( $w[0][1], '4 pages or posts' ) && false !== strpos( $w[0][1], '[tribe_events]' ) && false !== strpos( $w[0][1], '2 widgets' ), $w ? $w[0][1] : '' );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
ob_start();
Migration::render_step( 'preview' );
$html = (string) ob_get_clean();
evft_ok( 'scan, preflight and preview wrote nothing of The Events Calendar\'s', evfm_tec_checksum() === $mid );
evft_ok( 'preview: table with edit links and what each uses', false !== strpos( $html, 'Calendar page' ) && false !== strpos( $html, 'post.php?post=' . $page . '&#038;action=edit' ) && false !== strpos( $html, '[tribe_mini_calendar]' ) && false !== strpos( $html, 'tribe-widget-events-list-2' ) );

// Until aliases exist, the user must confirm that these pages will break (round E).
evft_ok( 'preflight: these pages are said to break after the switch', false !== strpos( $w[0][1], 'will break after the switch' ) );
evft_ok( 'preflight: a "content" confirmation is required', in_array( 'content', $pre['acks'], true ) );
$no_ack = Engine::start( array( 'backup' ) );
evft_ok( 'start without the content confirmation is refused', is_wp_error( $no_ack ) && 'eventful_ack' === $no_ack->get_error_code() && 0 === evfm_copy_count() );
ob_start();
Migration::render_step( 'confirm' );
$confirm = (string) ob_get_clean();
evft_ok( 'confirm step: a required checkbox for the content confirmation, shown as an error notice', false !== strpos( $confirm, 'value="content" required' ) && false !== strpos( $confirm, 'will break after the switch (they show nothing, or the shortcode as text)' ) && false !== strpos( $confirm, 'notice-error inline"><p>4 pages or posts' ) );
$valid = Migration::validate_start( array( 'confirm' => 'SWITCH', 'ack' => array( 'backup' ) ), $pre );
evft_ok( 'start form without the content box is refused', is_wp_error( $valid ), is_wp_error( $valid ) ? $valid->get_error_message() : wp_json_encode( $valid ) );

// Put everything back.
foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
foreach ( $orig as $id => $content ) {
	$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $id ) );
}
delete_option( 'widget_tribe-widget-events-list' );
unset( $blocks[90], $blocks[91] );
update_option( 'widget_block', $blocks );
update_option( 'sidebars_widgets', $sidebars_before );
wp_cache_flush();
// TEC stamps tribe_last_updated_option itself when the test edits widgets.
$now = evfm_tec_parts();
unset( $now['option tribe_last_updated_option'], $parts['option tribe_last_updated_option'] );
evft_ok( 'fixtures restored', $now === $parts, wp_json_encode( array( array_keys( array_diff_assoc( $now, $parts ) ), array_keys( array_diff_key( $parts, $now ) ) ) ) );
// Round F: what Eventful shows itself after the switch (Tec_Aliases).
global $shortcode_tags, $wp_widget_factory;
$tec_handler = isset( $shortcode_tags['tribe:event-details'] ) ? $shortcode_tags['tribe:event-details'] : null;
$tec_widget  = null;
foreach ( $wp_widget_factory->widgets as $obj ) {
	if ( 'tribe-widget-events-list' === $obj->id_base ) {
		$tec_widget = $obj;
	}
}
\ThemeAtelier\EventfulCore\Standalone\Frontend\Tec_Aliases::register_shortcode();
\ThemeAtelier\EventfulCore\Standalone\Frontend\Tec_Aliases::register_widget();
$after = null;
foreach ( $wp_widget_factory->widgets as $obj ) {
	if ( 'tribe-widget-events-list' === $obj->id_base ) {
		$after = $obj;
	}
}
evft_ok( 'TEC active: aliases off; TEC\'s own shortcode and widget stay', ! \ThemeAtelier\EventfulCore\Standalone\Frontend\Tec_Aliases::active() && is_array( $tec_handler ) && is_object( $tec_handler[0] ) && 0 === strpos( get_class( $tec_handler[0] ), 'Tribe__Events__Shortcode' ) && $shortcode_tags['tribe:event-details'] === $tec_handler && $tec_widget === $after && 0 === strpos( get_class( $after ), 'Tribe\\Events\\Views\\V2\\Widgets' ), is_array( $tec_handler ) ? get_class( $tec_handler[0] ) . ' / ' . get_class( $after ) : 'none' );

$ok_id   = (int) $fx['events']['full'];
$made    = array();
$made[]  = $p_ok = $post( 'page', 'publish', 'Details: [tribe:event-details id="' . $ok_id . '" align="center"]', 'Alias page' );
$made[]  = $p_esc = $post( 'post', 'publish', 'Write [[tribe_events]] to show a calendar.', 'Escaped shortcode' );
$f       = Content_Scan::find( 'Text [tribe:event-details id="1" foo="x" view=month] and [tribe:event-details id="2" bar]' );
evft_ok( 'find: [tribe:event-details] with unsupported attributes is "partly", names listed', 'partly' === $f['result'] && array( 'foo', 'view', 'bar' ) === $f['ignored'], wp_json_encode( $f ) );
$f = Content_Scan::find( '[tec_event_qr] [tribe:event-details id="1"]' );
evft_ok( 'find: [tec_event_qr] is found and breaks', array( 'tec_event_qr', 'tribe:event-details' ) === $f['shortcodes'] && 'breaks' === $f['result'] );
$f = Content_Scan::find( '<!-- wp:tribe/event-datetime /--> [tribe:event-details id="1"]' );
evft_ok( 'find: any TEC block breaks', 'breaks' === $f['result'] );
update_option( 'widget_tribe-widget-events-list', array( 4 => array( 'title' => 'Kept', 'limit' => 3, 'tribe_is_list_widget' => true, 'jsonld_enable' => true ), '_multiwidget' => 1 ) );
$sb = (array) get_option( 'sidebars_widgets' );
$sb['sidebar-1'] = array_merge( isset( $sb['sidebar-1'] ) ? (array) $sb['sidebar-1'] : array(), array( 'tribe-widget-events-list-4' ) );
update_option( 'sidebars_widgets', $sb );
wp_cache_flush();
$scan = Content_Scan::run();
$pre  = Preflight::run();
$w    = array_values( array_filter( $pre['warnings'], static function ( $w ) {
	return 0 === strpos( $w[0], 'content' );
} ) );
$res  = array_column( $scan['items'], 'result', 'id' );
evft_ok( 'scan: only supported shortcodes and the TEC widget → shown by Eventful', 'rendered' === $res[ $p_ok ] && 'rendered' === $scan['results']['tribe-widget-events-list-4']['result'] && array( 'rendered' => 2, 'partly' => 0, 'breaks' => 0 ) === $scan['counts'], wp_json_encode( array( $scan['counts'], $res ) ) );
evft_ok( 'scan: an escaped [[tribe_events]] (printed as text) is not reported', ! isset( $res[ $p_esc ] ) );
evft_ok( 'preflight: no content confirmation when everything is shown, an info notice instead', ! in_array( 'content', $pre['acks'], true ) && $w && 'content-info' === $w[0][0] && false !== strpos( $w[0][1], 'will be shown by Eventful' ) && false === strpos( $w[0][1], 'will break' ), $w ? $w[0][1] : '' );
$made[] = $p_part = $post( 'page', 'publish', '[tribe:event-details id="' . $ok_id . '" view="month"]', 'Partly page' );
$opt    = get_option( 'widget_tribe-widget-events-list' );
$opt[4]['category'] = 7;
update_option( 'widget_tribe-widget-events-list', $opt );
wp_cache_flush();
$scan = Content_Scan::run();
$pre  = Preflight::run();
$res  = array_column( $scan['items'], 'result', 'id' );
$ign  = array_column( $scan['items'], 'ignored', 'id' );
evft_ok( 'scan: ignored attributes and widget settings → "partly", with the names', 'partly' === $res[ $p_part ] && array( 'view' ) === $ign[ $p_part ] && 'partly' === $scan['results']['tribe-widget-events-list-4']['result'] && array( 'category' ) === $scan['results']['tribe-widget-events-list-4']['ignored'] );
evft_ok( 'preflight: "partly" needs the content confirmation', in_array( 'content', $pre['acks'], true ) );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
ob_start();
Migration::render_step( 'preview' );
$html = (string) ob_get_clean();
evft_ok( 'preview: each page and widget says what happens after the switch', false !== strpos( $html, 'After the switch' ) && false !== strpos( $html, 'Shown by Eventful</td>' ) && false !== strpos( $html, 'Shown by Eventful; ignored settings: view' ) && false !== strpos( $html, 'tribe-widget-events-list-4 (Shown by Eventful; ignored settings: category)' ) );
$made[] = $post( 'page', 'publish', '[tec_event_qr id="1"]', 'QR page' );
$scan   = Content_Scan::run();
evft_ok( 'scan: [tec_event_qr] page will break', 1 === $scan['counts']['breaks'] && false !== strpos( Content_Scan::summary( $scan ), '1 will break after the switch' ) );
foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
delete_option( 'widget_tribe-widget-events-list' );
update_option( 'sidebars_widgets', $sidebars_before );
wp_cache_flush();
evft_ok( 'scan clean again', 0 === Content_Scan::run()['total'] );
evft_done( 'content scan (' . getenv( 'EVF_FIXTURE' ) . ')' );
