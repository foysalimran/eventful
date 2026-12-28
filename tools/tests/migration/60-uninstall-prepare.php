<?php
/**
 * G8 / D-38, before 61 and 62: a migrated site with some of Eventful's own
 * data, and "Delete all data on uninstall" turned on. migration.sh then
 * deactivates the plugin and runs its uninstall.php (61: the other edition
 * is still installed; 62: it is not).
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$fx = evfm_fx();
evft_ok( 'migrated site (from 44)', Mode::STANDALONE === Mode::provider() && evfm_copy_count() > 0 && Map::total() > 0 );

$cat = wp_insert_term( 'Own Category', Ids::eventful( 'CATEGORY' ), array( 'slug' => 'evfm-own-category' ) );
$own = wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_title' => 'Own event', 'post_status' => 'publish', 'tax_input' => array( 'post_tag' => array( 'evfm-live' ) ) ) );
wp_set_object_terms( $own, array( (int) $cat['term_id'] ), Ids::eventful( 'CATEGORY' ) );
wp_insert_comment( array( 'comment_post_ID' => $own, 'comment_content' => 'Own comment', 'comment_approved' => 1 ) );
// A taxonomy of another plugin whose objects are not posts (e.g. user groups):
// a row whose object_id happens to equal the own event's ID (security review).
register_taxonomy( 'evfm_user_group', 'user' );
$ug = wp_insert_term( 'EVFM user group', 'evfm_user_group' );
$GLOBALS['wpdb']->insert( $GLOBALS['wpdb']->term_relationships, array( 'object_id' => $own, 'term_taxonomy_id' => (int) $ug['term_taxonomy_id'] ) );

// Everything else Eventful stores, and look-alikes that are not Eventful's (kept).
$uid = get_current_user_id();
foreach ( array( 'eventful_replace_layout' => array( 'x' => 1 ), 'eventful_tools' => array( 'x' => 1 ), 'eventful_mcp_enabled' => 'no', 'eventful_review_notice_dismiss' => array( 'time' => 1 ), 'ta_eventful_settings' => array( 'x' => 1 ), 'eventful_for_elementor_review_notice_dismiss' => array( 'kept' => 1 ), 'themeatelier_offer_banner_dismissed_evfm' => 1, 'widget_tribe-widget-events-list' => array( 2 => array( 'title' => 'TEC widget' ) ) ) as $k => $v ) {
	update_option( $k, $v );
}
update_option( 'eventful_pro_license_key_status', array( 'license' => 'valid' ) ); // Pro's own (Free keeps it while Pro is installed).
set_transient( 'eventful_activation_redirect', true, 300 );
set_transient( 'eventful_preview_7_' . $uid, array( 'layouts' => array() ), 300 );
set_transient( 'evfm_other_plugin', 1, 300 );
foreach ( array( 'manageedit-eventful_eventscolumnshidden', 'closedpostboxes_eventful', 'metaboxhidden_eventful_venue', 'edit_eventful_organizer_per_page', 'eventful_notice_dismissals' ) as $k ) {
	update_user_meta( $uid, $k, array( 'x' ) );
}
update_user_meta( $uid, 'closedpostboxes_post', array( 'kept' ) );
// The Events List widget in a sidebar, next to another widget.
update_option( 'widget_eventful_events_list', array( 3 => array( 'title' => 'Events' ), '_multiwidget' => 1 ) );
update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'eventful_events_list-3', 'search-2', 'tribe-widget-events-list-2' ), 'array_version' => 3 ) );
// A layout with a revision; an event revision.
$layout = wp_insert_post( array( 'post_type' => 'eventful', 'post_title' => 'EVFM layout', 'post_status' => 'publish' ) );
update_post_meta( $layout, 'eventful_layouts', array( 'x' => 1 ) );
$lrev = wp_insert_post( array( 'post_type' => 'revision', 'post_parent' => $layout, 'post_status' => 'inherit', 'post_title' => 'EVFM layout' ) );
$erev = wp_insert_post( array( 'post_type' => 'revision', 'post_parent' => $own, 'post_status' => 'inherit', 'post_title' => 'Own event' ) );
// A menu with items for an event, a category, the events archive, and a page (kept).
$menu = wp_create_nav_menu( 'EVFM menu ' . wp_rand() );
$page = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'EVFM page', 'post_status' => 'publish' ) );
$mi   = array(
	'event'   => wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => Ids::eventful( 'EVENT' ), 'menu-item-object-id' => $own, 'menu-item-status' => 'publish' ) ),
	'cat'     => wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'taxonomy', 'menu-item-object' => Ids::eventful( 'CATEGORY' ), 'menu-item-object-id' => (int) $cat['term_id'], 'menu-item-status' => 'publish' ) ),
	'archive' => wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'post_type_archive', 'menu-item-object' => Ids::eventful( 'EVENT' ), 'menu-item-status' => 'publish' ) ),
	'page'    => wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $page, 'menu-item-status' => 'publish' ) ),
);
// Pro: the weekly schedule and the update checker's cache (and another plugin's, kept).
if ( ! wp_next_scheduled( 'eventful_pro_weekly_scheduled_events' ) ) {
	wp_schedule_event( time() + 3600, 'weekly', 'eventful_pro_weekly_scheduled_events' );
}
update_option( 'edd_api_request_' . md5( 'evfm-pro' ), array( 'timeout' => 1, 'value' => '{"slug":"eventful-pro"}' ) );
update_option( 'edd_api_request_' . md5( 'evfm-other' ), array( 'timeout' => 1, 'value' => '{"slug":"other-plugin"}' ) );
flush_rewrite_rules( false );

$settings                  = (array) get_option( 'eventful_settings', array() );
$settings['clean_up_data'] = true;
update_option( 'eventful_settings', $settings );

global $wpdb;
update_option(
	'evfm_uninstall',
	array(
		'tec'      => evfm_tec_checksum(),
		'user_tt'  => (int) $ug['term_taxonomy_id'],
		'own'      => (int) $own,
		'posts'    => evfm_eventful_posts(),
		'tags'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'post_tag'" ),
		'blog'     => wp_get_object_terms( (int) get_page_by_path( 'evfm-blog-post', OBJECT, 'post' )->ID, 'post_tag', array( 'fields' => 'slugs' ) ),
		'thumb'    => (int) $fx['thumb'],
		'cat_term' => (int) $cat['term_id'],
		'uid'      => $uid,
		'layout'   => (int) $layout,
		'revs'     => array( (int) $lrev, (int) $erev ),
		'menu'     => $mi,
		'page'     => (int) $page,
		// Per tag: its stored count, and how many published Eventful posts use it.
		'tag_counts' => $wpdb->get_results( $wpdb->prepare( "SELECT t.slug, tt.count, ( SELECT COUNT(*) FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_status = 'publish' AND p.post_type IN (%s, %s, %s) WHERE tr.term_taxonomy_id = tt.term_taxonomy_id ) AS ours FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = 'post_tag' AND t.slug LIKE 'evfm-%%' ORDER BY t.slug", Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ) ), ARRAY_A ),
	),
	false
);
evft_ok( 'rewrite rules stored (precondition)', (bool) get_option( 'rewrite_rules' ) );
evft_ok( 'menu items, widget, layout and revisions created', ! in_array( false, array_map( 'is_int', $mi ), true ) && $layout && $lrev && $erev );
evft_ok( 'own data added, delete-all-data on', $own > 0 && ! is_wp_error( $cat ) && evfm_eventful_posts() > evfm_copy_count() && evfm_eventful_terms() > 0 );
evft_done( 'uninstall prepare (' . getenv( 'EVF_FIXTURE' ) . ')' );
