<?php
/**
 * BUG-028 (2026-12-15 audit): every script and stylesheet the plugin
 * registers points at a file the plugin ships. Free registered (and the admin
 * screens and layout preview enqueued) a bxSlider script and stylesheet that
 * only Pro has: a 404 on every Eventful admin screen.
 */
require __DIR__ . '/_lib.php';

$pro  = 'pro' === getenv( 'EVF_EDITION' );
$dir  = $pro ? EVENTFUL_PRO_DIR_PATH : EVENTFUL_DIR_PATH;
$url  = $pro ? EVENTFUL_PRO_DIR_URL : EVENTFUL_DIR_URL;
$host = wp_parse_url( $url, PHP_URL_PATH );

// Register what the front end and the admin screens register.
do_action( 'wp_enqueue_scripts' );
set_current_screen( 'dashboard' );
do_action( 'admin_enqueue_scripts', 'toplevel_page_' . ( $pro ? 'eventful-pro' : 'eventful' ) );

$missing = array();
$checked = 0;
foreach ( array( wp_scripts(), wp_styles() ) as $deps ) {
	foreach ( $deps->registered as $handle => $item ) {
		$src = is_string( $item->src ) ? $item->src : '';
		$p   = (string) wp_parse_url( $src, PHP_URL_PATH );
		if ( '' === $p || 0 !== strpos( $p, $host ) ) {
			continue;
		}
		++$checked;
		$file = $dir . substr( $p, strlen( $host ) );
		// The .min / plain pair: the suffix depends on WP_DEBUG, so check both.
		$alt = preg_match( '/\.min\.(js|css)$/', $file ) ? preg_replace( '/\.min\.(js|css)$/', '.$1', $file ) : preg_replace( '/\.(js|css)$/', '.min.$1', $file );
		if ( ! file_exists( $file ) ) {
			$missing[] = $handle . ' → ' . substr( $p, strlen( $host ) );
		} elseif ( ! file_exists( $alt ) && preg_match( '#/src/(Frontend|Admin)/assets/(js|css)/#', $file ) ) {
			$missing[] = $handle . ' (no ' . basename( $alt ) . ')';
		}
	}
}
evft_ok( "registered plugin assets ($checked) all exist, with their .min / plain pair", $checked > 5 && ! $missing, implode( ' | ', $missing ) );

evft_done( 'asset files' );
