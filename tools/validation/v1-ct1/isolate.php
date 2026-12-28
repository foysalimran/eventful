<?php
/**
 * V1 lab: run WordPress against a throwaway install under the `evflab_` table
 * prefix. The site's own tables are never read or written.
 */
if ( class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_hook( 'after_wp_config_load', static function () {
		$GLOBALS['table_prefix'] = 'evflab_';
	} );
	WP_CLI::add_wp_hook( 'pre_http_request', static function () {
		return new WP_Error( 'evflab_offline', 'offline' );
	}, PHP_INT_MAX );
	foreach ( array( 'timezone_string' => 'America/Chicago', 'gmt_offset' => '', 'permalink_structure' => '/%postname%/' ) as $o => $v ) {
		WP_CLI::add_wp_hook( 'pre_option_' . $o, static function () use ( $v ) {
			return $v;
		}, PHP_INT_MAX );
	}
}
