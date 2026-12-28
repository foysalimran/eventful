<?php
/**
 * Free shows what Eventful Pro adds, locked (owner, 2026-12-18; D-81): Pro's
 * layout and settings fields and choices that a Free user can reach carry the
 * Pro lock (`pro_only` in the admin REST schema, the PRO pill in the app), and
 * the event, venue and organizer forms show Pro's cards locked. In Pro the same
 * fields and choices are not locked. Fields that only appear after choosing a
 * Pro layout or Pro choice (table, accordion, calendar, popup, ticker, …) stay
 * out of Free: they can't be reached, and their Pro choice already says "Pro".
 */
require __DIR__ . '/_lib.php';

wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
$pro = 'pro' === getenv( 'EVF_EDITION' );
$ns  = $pro ? 'eventful-pro/v1' : 'eventful/v1';
$get = static function ( $path ) use ( $ns ) {
	return rest_do_request( new WP_REST_Request( 'GET', '/' . $ns . $path ) )->get_data();
};
$index = static function ( $sections ) {
	$out  = array();
	$walk = static function ( $n ) use ( &$walk, &$out ) {
		if ( ! is_array( $n ) ) {
			return;
		}
		if ( isset( $n['id'], $n['type'] ) && ! isset( $out[ $n['id'] ] ) ) {
			$out[ $n['id'] ] = $n;
		}
		foreach ( $n as $k => $v ) {
			if ( 'options' !== $k && 'default' !== $k ) {
				$walk( $v );
			}
		}
	};
	foreach ( $sections as $s ) {
		$walk( $s['fields'] ?? array() );
	}
	return $out;
};
$layout   = $index( $get( '/schema/layout' )['options']['schema'] );
$settings = $index( $get( '/settings' )['schema'] );
$replace  = $get( '/replace-layout' )['schema'];

$opt_locked = static function ( $fields, $field, $value ) {
	$o = $fields[ $field ]['options'][ $value ] ?? null;
	return null === $o ? null : ( is_array( $o ) && ! empty( $o['pro_only'] ) );
};
$field_locked = static function ( $fields, $field ) {
	return isset( $fields[ $field ] ) ? ! empty( $fields[ $field ]['pro_only'] ) : null;
};
$want = ! $pro; // Locked in Free, open in Pro.

foreach ( array(
	array( 'filter_option', 'event_year', 'Advanced Filtering: Event Year' ),
	array( 'eventful_advanced_filter', 'current_terms', "Filter Type: Match Current Page's Terms" ),
	array( 'meta_venue_settings', 'website', 'Venue Settings: Website' ),
	array( 'eventful_page_link_type', 'custom', 'Detail Page Link Type: Custom' ),
) as list( $f, $v, $label ) ) {
	evft_ok( "layout choice $label: " . ( $pro ? 'open' : 'listed, Pro' ), $want === $opt_locked( $layout, $f, $v ), wp_json_encode( $layout[ $f ]['options'][ $v ] ?? 'missing' ) );
}
foreach ( array( 'multiday_date_badge' => 'Multi-day Event Date', 'timeframe_include_ongoing' => 'Include ongoing multi-day events (layout)' ) as $f => $label ) {
	evft_ok( "layout field $label: " . ( $pro ? 'open' : 'shown, Pro' ), $want === $field_locked( $layout, $f ) );
}
foreach ( array( 'timeframe_include_ongoing', 'eventful_bx_js', 'eventful_bx_css' ) as $f ) {
	evft_ok( "settings field $f: " . ( $pro ? 'open' : 'shown, Pro' ), $want === $field_locked( $settings, $f ) );
}
evft_ok( 'the already locked choices are still locked in Free', $pro || ( $opt_locked( $layout, 'filter_option', 'venue' ) && $opt_locked( $layout, 'eventful_page_link_type', 'popup' ) ) );
evft_ok( 'Replace Layout section has a name in the Settings rail', 'replace_layout' === ( $replace[0]['id'] ?? '' ) && 'Replace Layout' === ( $replace[0]['title'] ?? '' ), wp_json_encode( array( $replace[0]['id'] ?? null, $replace[0]['title'] ?? null ) ) );

// Saving Free's settings keeps a value Pro saved in a field Free shows locked.
if ( ! $pro ) {
	$opt = get_option( 'eventful_settings', array() );
	update_option( 'eventful_settings', array_merge( (array) $opt, array( 'eventful_bx_js' => false ) ) );
	$data = $get( '/settings' );
	$req  = new WP_REST_Request( 'POST', '/eventful/v1/settings' );
	$req->set_header( 'content-type', 'application/json' );
	$req->set_body( wp_json_encode( array( 'values' => $data['values'] ) ) );
	$res = rest_do_request( $req );
	$now = get_option( 'eventful_settings', array() );
	evft_ok( 'Free settings save keeps a locked field as Pro saved it', 200 === $res->get_status() && array_key_exists( 'eventful_bx_js', $now ) && empty( $now['eventful_bx_js'] ), wp_json_encode( array( $res->get_status(), $now['eventful_bx_js'] ?? 'unset' ) ) );
	update_option( 'eventful_settings', $opt );
}

// The form cards: Free's app registers Pro's cards locked, Pro's app the real ones.
$js = (string) file_get_contents( $pro ? EVENTFUL_PRO_DIR_PATH . 'src/Admin/assets/app/eventful-pro-admin-app.js' : EVENTFUL_DIR_PATH . 'src/Admin/assets/app/eventful-admin-app.js' );
if ( $pro ) {
	evft_ok( 'Pro app: no locked cards', false === strpos( $js, 'evf-pro-locked' ) );
} else {
	evft_ok( 'Free app: the Recurrence card is not locked (D-88)', false !== strpos( $js, 'evf-rr-on' ) && false === strpos( $js, 'evf-pro-rr-on' ) );
	evft_ok( 'Free app: locked cards', false !== strpos( $js, 'evf-pro-locked' ) );
	foreach ( array( 'virtual', 'series', 'location', 'categories' ) as $card ) {
		evft_ok( "Free app: locked \"$card\" card registered", 1 === preg_match( '~id:"' . $card . '",(area|kind)~', $js ) );
	}
}
evft_done( 'Pro fields shown locked in Free' );
