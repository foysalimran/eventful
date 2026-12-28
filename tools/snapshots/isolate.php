<?php
/**
 * Snapshot harness — database isolation, loaded with `wp --require=…/isolate.php`.
 *
 * Switches WordPress to a separate table prefix (`evfsnap_`) right after
 * wp-config.php is read, so every harness command talks to a throwaway install
 * in the same database. The site's real tables (`wp_` on eventful.local) are
 * never read or written by the harness.
 *
 * Uploads are redirected to `wp-content/uploads/evfsnap/` for the same reason.
 *
 * @package Eventful\Tools\Snapshots
 */

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

WP_CLI::add_hook(
	'after_wp_config_load',
	static function () {
		$GLOBALS['table_prefix'] = 'evfsnap_';
	}
);

WP_CLI::add_wp_hook(
	'upload_dir',
	static function ( $dirs ) {
		$base           = WP_CONTENT_DIR . '/uploads/evfsnap';
		$url            = content_url( 'uploads/evfsnap' );
		$dirs['path']    = $base;
		$dirs['url']     = $url;
		$dirs['subdir']  = '';
		$dirs['basedir'] = $base;
		$dirs['baseurl'] = $url;
		if ( ! is_dir( $base ) ) {
			wp_mkdir_p( $base );
		}
		return $dirs;
	},
	PHP_INT_MAX
);
