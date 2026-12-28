<?php
/**
 * G8: uninstalling one edition while the other is still installed keeps the
 * shared data (settings, layouts, Eventful's events).
 */
require __DIR__ . '/_lib.php';
require __DIR__ . '/_uninstall.php';

$mine = 'pro' === getenv( 'EVF_EDITION' ) ? 'eventful-pro' : 'eventful';
evft_ok( 'plugin deactivated', ! is_plugin_active( $mine . '/' . $mine . '.php' ) );
$u = get_option( 'evfm_uninstall' );
evfm_run_uninstall( false );
wp_cache_flush();
global $wpdb;
$posts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('eventful_events','eventful_venue','eventful_organizer')" );
evft_ok( 'other edition installed: events, settings and the mapping table kept', $posts === (int) $u['posts'] && get_option( 'eventful_settings' ) && get_option( 'eventful_install' ) && $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}eventful_migration_map'" ) );
$menu_left = static function () use ( $u ) {
	return array_filter( $u['menu'], static function ( $id ) {
		return (bool) get_post( $id );
	} );
};
evft_ok( 'other edition installed: shared options, layout, menu items, widget and screen settings kept', get_option( 'eventful_replace_layout' ) && get_option( 'eventful_tools' ) && get_post( $u['layout'] ) && 4 === count( $menu_left() ) && get_option( 'widget_eventful_events_list' ) && get_user_meta( $u['uid'], 'manageedit-eventful_eventscolumnshidden', true ) );
if ( 'pro' === getenv( 'EVF_EDITION' ) ) {
	evft_ok( "Pro's own data deleted even so: licence status, weekly schedule, update cache", false === get_option( 'eventful_pro_license_key_status' ) && ! wp_next_scheduled( 'eventful_pro_weekly_scheduled_events' ) && false === get_option( 'edd_api_request_' . md5( 'evfm-pro' ) ) && get_option( 'edd_api_request_' . md5( 'evfm-other' ) ) );
} else {
	evft_ok( "Free uninstalled, Pro installed: Pro's licence status and schedule kept", get_option( 'eventful_pro_license_key_status' ) && wp_next_scheduled( 'eventful_pro_weekly_scheduled_events' ) );
}
evft_done( 'uninstall with the other edition installed (' . getenv( 'EVF_FIXTURE' ) . ')' );
