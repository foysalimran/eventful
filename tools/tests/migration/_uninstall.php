<?php
/**
 * Run this edition's uninstall.php the way WordPress does (plugin
 * deactivated, WP_UNINSTALL_PLUGIN defined). With $hide_other, the other
 * edition is hidden from get_plugins(), as if it were not installed.
 *
 * @param bool $hide_other Hide the other edition.
 * @return void
 */
function evfm_run_uninstall( $hide_other ) {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$mine  = 'pro' === getenv( 'EVF_EDITION' ) ? 'eventful-pro' : 'eventful';
	$other = 'eventful' === $mine ? 'eventful-pro' : 'eventful';
	if ( $hide_other ) {
		$all = get_plugins();
		foreach ( array_keys( $all ) as $file ) {
			if ( 0 === strpos( $file, $other . '/' ) ) {
				unset( $all[ $file ] );
			}
		}
		wp_cache_set( 'plugins', array( '' => $all ), 'plugins' );
	}
	if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
		define( 'WP_UNINSTALL_PLUGIN', $mine . '/' . $mine . '.php' );
	}
	include WP_PLUGIN_DIR . '/' . $mine . '/uninstall.php';
}
