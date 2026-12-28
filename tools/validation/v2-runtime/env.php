<?php
/**
 * V2 runtime lab environment (loaded with `wp --require` before WordPress):
 *  - throwaway install under the `evflab2_` table prefix;
 *  - plugins and themes loaded from EVF_V2_DIR (downloaded copies), so the
 *    site's own wp-content/plugins and themes folders are never touched;
 *  - The Events Calendar is NOT available at all (Standalone situation);
 *  - HTTP disabled.
 */
$evf_v2 = rtrim( (string) getenv( 'EVF_V2_DIR' ), '/' );
if ( ! $evf_v2 || ! is_dir( $evf_v2 . '/plugins' ) ) {
	fwrite( STDERR, "EVF_V2_DIR must contain plugins/ and themes/\n" );
	exit( 1 );
}
define( 'WP_PLUGIN_DIR', $evf_v2 . '/plugins' );
define( 'WPMU_PLUGIN_DIR', $evf_v2 . '/mu-plugins' );
WP_CLI::add_hook( 'after_wp_config_load', static function () {
	$GLOBALS['table_prefix'] = 'evflab2_';
} );
WP_CLI::add_wp_hook( 'theme_root', static function () use ( $evf_v2 ) {
	return $evf_v2 . '/themes';
}, PHP_INT_MAX );
WP_CLI::add_wp_hook( 'pre_http_request', static function () {
	return new WP_Error( 'evflab_offline', 'offline' );
}, PHP_INT_MAX );
foreach ( array( 'timezone_string' => 'America/Chicago', 'gmt_offset' => '', 'permalink_structure' => '/%postname%/' ) as $o => $v ) {
	WP_CLI::add_wp_hook( 'pre_option_' . $o, static function () use ( $v ) {
		return $v;
	}, PHP_INT_MAX );
}
