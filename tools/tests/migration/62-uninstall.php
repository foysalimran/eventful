<?php
/**
 * G8 / D-38: "Delete all data on uninstall" (last edition) deletes
 * Eventful's own events, venues, organizers, event categories, comments on
 * them, the mapping table, capabilities and options; never The Events
 * Calendar's data, tags or attachments.
 */
require __DIR__ . '/_lib.php';
require __DIR__ . '/_uninstall.php';

use ThemeAtelier\EventfulCore\Ids;

$u = get_option( 'evfm_uninstall' );
evfm_run_uninstall( true );
wp_cache_flush();

global $wpdb;
$types = "'" . implode( "','", array( Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ) ) ) . "'";
evft_ok( "Eventful's events, venues and organizers deleted", 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ({$types})" ) && (int) $u['posts'] > 0 );
evft_ok( 'no meta, comments or term links left behind', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} m LEFT JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.ID IS NULL" ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE p.ID IS NULL" ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} r LEFT JOIN {$wpdb->posts} p ON p.ID = r.object_id LEFT JOIN {$wpdb->links} l ON l.link_id = r.object_id WHERE p.ID IS NULL AND l.link_id IS NULL AND r.term_taxonomy_id <> " . (int) $u['user_tt'] ) );
evft_ok( 'another plugin\'s non-post term link with the same object ID kept (security review)', 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE object_id = %d AND term_taxonomy_id = %d", $u['own'], $u['user_tt'] ) ) );
evft_ok( 'event categories deleted (with term meta)', 0 === evfm_eventful_terms() && ! get_term( (int) $u['cat_term'] ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE term_id = %d", $u['cat_term'] ) ) );
evft_ok( 'mapping table dropped', ! $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}eventful_migration_map'" ) );
$admin = get_role( 'administrator' );
evft_ok( "Eventful's capabilities removed", ! $admin->has_cap( 'edit_eventful_events' ) && ! $admin->has_cap( 'manage_eventful_event_terms' ) && ! get_role( 'editor' )->has_cap( 'edit_eventful_venues' ) );
$left = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE (option_name LIKE 'eventful%' OR option_name LIKE 'ta\\_eventful%' OR option_name LIKE '\\_transient\\_%eventful%' OR option_name LIKE 'widget\\_eventful%') AND option_name <> 'eventful_for_elementor_review_notice_dismiss'" );
evft_ok( 'no eventful options left', ! $left, implode( ',', $left ) );
$dangling = 0;
foreach ( (array) _get_cron_array() as $hooks ) {
	foreach ( isset( $hooks['publish_future_post'] ) ? $hooks['publish_future_post'] : array() as $e ) {
		$dangling += get_post( (int) $e['args'][0] ) ? 0 : 1;
	}
}
evft_ok( 'no scheduled publishing left for deleted copies', 0 === $dangling );
evft_ok( "The Events Calendar's data unchanged", evfm_tec_checksum() === $u['tec'] );
$blog = (int) get_page_by_path( 'evfm-blog-post', OBJECT, 'post' )->ID;
evft_ok( 'tags and the blog post\'s tags kept', (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'post_tag'" ) === $u['tags'] && wp_get_object_terms( $blog, 'post_tag', array( 'fields' => 'slugs' ) ) === $u['blog'] );
$after = $wpdb->get_results( "SELECT t.slug, tt.count FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = 'post_tag' AND t.slug LIKE 'evfm-%' ORDER BY t.slug", ARRAY_A );
$right = count( $after ) === count( $u['tag_counts'] ) && $after;
$ours  = 0;
foreach ( $u['tag_counts'] as $i => $c ) {
	$ours += (int) $c['ours'];
	$right = $right && $after[ $i ]['slug'] === $c['slug'] && (int) $after[ $i ]['count'] === max( 0, (int) $c['count'] - (int) $c['ours'] );
}
evft_ok( 'tag counts: only the deleted published events taken off', $right && $ours > 0, wp_json_encode( array( $u['tag_counts'], $after ) ) );
// D-56: everything else Eventful stored.
evft_ok( 'layouts deleted, with their meta', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'eventful'" ) && ! get_post( $u['layout'] ) );
evft_ok( 'revisions of layouts and events deleted', ! get_post( $u['revs'][0] ) && ! get_post( $u['revs'][1] ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} r LEFT JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.ID IS NULL" ) );
evft_ok( 'menu items for the event, the category and the events archive deleted; the page item kept', ! get_post( $u['menu']['event'] ) && ! get_post( $u['menu']['cat'] ) && ! get_post( $u['menu']['archive'] ) && get_post( $u['menu']['page'] ) );
$sb = get_option( 'sidebars_widgets' );
evft_ok( 'widget settings deleted and taken out of the sidebar; other widgets and TEC\'s kept', array( 'search-2', 'tribe-widget-events-list-2' ) === $sb['sidebar-1'] && get_option( 'widget_tribe-widget-events-list' ), wp_json_encode( $sb ) );
$um = $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s", $u['uid'], '%eventful%' ) );
evft_ok( 'per-user screen settings and notice dismissals deleted; other screens kept', ! $um && get_user_meta( $u['uid'], 'closedpostboxes_post', true ), implode( ',', $um ) );
evft_ok( 'transients deleted; another plugin\'s kept', false === get_transient( 'eventful_activation_redirect' ) && false === get_transient( 'eventful_preview_7_' . $u['uid'] ) && get_transient( 'evfm_other_plugin' ) );
evft_ok( 'stored rewrite rules cleared (rebuilt on the next request)', ! get_option( 'rewrite_rules' ) );
evft_ok( 'other plugins\' options kept (Elementor edition, ThemeAtelier banners)', get_option( 'eventful_for_elementor_review_notice_dismiss' ) && get_option( 'themeatelier_offer_banner_dismissed_evfm' ) );
if ( 'pro' === getenv( 'EVF_EDITION' ) ) {
	evft_ok( "Pro: licence status, weekly schedule and update cache deleted", false === get_option( 'eventful_pro_license_key_status' ) && ! wp_next_scheduled( 'eventful_pro_weekly_scheduled_events' ) && false === get_option( 'edd_api_request_' . md5( 'evfm-pro' ) ) && get_option( 'edd_api_request_' . md5( 'evfm-other' ) ) );
}
evft_ok( 'attachments kept', 'attachment' === get_post_type( $u['thumb'] ) );
evft_done( 'uninstall, delete all data (' . getenv( 'EVF_FIXTURE' ) . ')' );
