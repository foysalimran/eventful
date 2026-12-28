<?php
/**
 * Snapshot harness — shared helpers for render.php and case.php.
 *
 * @package Eventful\Tools\Snapshots
 */

/**
 * Abort unless running inside the isolated evfsnap_ install.
 *
 * @param string $script Script name for the message.
 * @return void
 */
function evfsnap_require_isolated( $script ) {
	if ( 'evfsnap_' !== $GLOBALS['wpdb']->prefix ) {
		WP_CLI::error( "{$script} must run against the isolated evfsnap_ install." );
	}
}

/**
 * Edition descriptor: REST namespace, nonce action, AJAX action names.
 *
 * @return array
 */
function evfsnap_edition() {
	$pro = 'pro' === ( getenv( 'EVF_EDITION' ) ?: 'free' );
	return array(
		'name'        => $pro ? 'pro' : 'free',
		'pro'         => $pro,
		'ns'          => $pro ? 'eventful-pro/v1' : 'eventful/v1',
		'main'        => $pro ? 'ThemeAtelier\\EventfulPro\\Includes\\EventfulPro' : 'ThemeAtelier\\Eventful\\Includes\\Eventful',
		'nonce'       => $pro ? 'eventful_pro_nonce' : 'eventful_nonce',
		'live_filter' => $pro ? 'eventful_pro_live_filter_reset' : 'eventful_live_filter_reset',
		'standalone'  => 'standalone' === getenv( 'EVF_MODE' ),
	);
}

/**
 * Run an internal REST request; abort on error.
 *
 * @param string $method HTTP method.
 * @param string $route  Route.
 * @param array  $params Params.
 * @return mixed Response data.
 */
function evfsnap_rest( $method, $route, array $params = array() ) {
	$req = new WP_REST_Request( $method, $route );
	foreach ( $params as $k => $val ) {
		$req->set_param( $k, $val );
	}
	$res = rest_do_request( $req );
	if ( $res->is_error() ) {
		WP_CLI::error( "{$method} {$route}: " . wp_json_encode( $res->get_data() ) );
	}
	return $res->get_data();
}

/**
 * Pin `eventful_settings` to the edition's schema defaults for this request.
 *
 * @return void
 */
function evfsnap_pin_settings() {
	$ed = evfsnap_edition();
	add_filter( 'pre_option_eventful_settings', '__return_empty_array', PHP_INT_MAX );
	$settings = evfsnap_rest( 'GET', "/{$ed['ns']}/settings" );
	remove_filter( 'pre_option_eventful_settings', '__return_empty_array', PHP_INT_MAX );
	$settings = isset( $settings['values'] ) && is_array( $settings['values'] ) ? $settings['values'] : array();
	add_filter( 'pre_option_eventful_settings', static function () use ( $settings ) {
		return $settings;
	}, PHP_INT_MAX );
}

/**
 * Normalize run-dependent tokens out of rendered HTML.
 *
 * Fixture IDs start at 800000/900000 (fixtures.php), so swapping them for
 * names can't hit an ordinary number.
 *
 * @param string $html       Rendered output.
 * @param array  $fx         Fixture map (option evfsnap_fixtures).
 * @param int[]  $layout_ids Layout IDs => token name.
 * @return string
 */
function evfsnap_normalize( $html, array $fx, array $layout_ids = array() ) {
	$map = array();
	foreach ( array( 'events' => 'E', 'venues' => 'V', 'organizers' => 'O', 'terms' => 'T' ) as $group => $letter ) {
		foreach ( $fx[ $group ] as $key => $id ) {
			$map[ (string) $id ] = "{{{$letter}:{$key}}}";
		}
	}
	$map[ (string) $fx['thumb'] ] = '{{IMG}}';
	foreach ( $layout_ids as $id => $name ) {
		$map[ (string) $id ] = '{{' . $name . '}}';
	}
	uksort( $map, static function ( $a, $b ) {
		return strlen( $b ) - strlen( $a );
	} );

	$home = untrailingslashit( home_url() );
	$html = str_replace( array( $home, str_replace( '/', '\/', $home ) ), '{{HOME}}', (string) $html );
	foreach ( $map as $id => $token ) {
		$html = preg_replace( '/(?<![0-9A-Za-z])' . preg_quote( $id, '/' ) . '(?![0-9A-Za-z])/', $token, $html );
	}
	// Nonces (attribute, query string, JSON — escaped or not).
	$html = preg_replace( '/(nonce[^0-9a-f]{1,8})[0-9a-f]{10}(?![0-9a-f])/i', '$1{{NONCE}}', $html );
	// antispambot() email addresses (randomly entity-encoded on every render).
	$html = preg_replace_callback( '/(?:[A-Za-z0-9._%+-]|&#0*\d+;)*(?:@|&#0*64;)(?:[A-Za-z0-9.-]|&#0*\d+;)+/', static function ( $m ) {
		return false === strpos( $m[0], '&#' ) ? $m[0] : html_entity_decode( $m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}, $html );
	// Calendar "today".
	$html = preg_replace( '/data-today="\d{4}-\d{2}-\d{2}"/', 'data-today="{{TODAY}}"', $html );
	// Countdown clocks (minimal-list theme five): live d/h/m/s values.
	$html = preg_replace( '/(class="event__clock-value" data-unit="[dhms]">)\d+(<)/', '$1{{N}}$2', $html );
	// Upcoming status badges: "In N days" counts down from today. Free's
	// theme four (event__status) and Pro's table theme four
	// (eventful_pro__table-status), found when the date moved on 2026-12-14.
	$html = preg_replace( '/(class="(?:event__status event__status|eventful_pro__table-status eventful_pro__table-status)--upcoming">)In \d+ days?(<)/', '$1In {{N}} days$2', $html );
	$html = str_replace( "\r\n", "\n", $html );
	return rtrim( $html ) . "\n";
}
