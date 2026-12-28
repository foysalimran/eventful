<?php
/**
 * Every setting and every layout option survives a save from the React admin
 * (2026-12-15 audit): start from the schema's defaults, change every value by
 * its field type (text with quotes and ampersands, numbers, switches flipped,
 * colours, HTML for editors, code with "<" and ">"), save through the same
 * REST routes the admin uses, read back, and compare. Then render a layout
 * with the changed options to catch warnings.
 */
require __DIR__ . '/_lib.php';

$pro   = 'pro' === getenv( 'EVF_EDITION' );
$ns    = $pro ? 'eventful-pro/v1' : 'eventful/v1';
$ctl   = $pro ? '\\ThemeAtelier\\EventfulPro\\Admin\\Rest\\SettingsRest' : '\\ThemeAtelier\\Eventful\\Admin\\Rest\\SettingsRest';
$admin = get_user_by( 'login', 'evfsnap' )->ID;
wp_set_current_user( $admin );
$c = new $ctl();

$call = static function ( $method, $route, array $params = array() ) use ( $ns, $admin ) {
	wp_set_current_user( $admin );
	$req = new WP_REST_Request( $method, '/' . $ns . $route );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
};

/**
 * A changed value for a leaf of a type (null: leave as it is).
 */
$change = static function ( $type, $value ) {
	switch ( $type ) {
		case 'text':
			return 'Audit «x» & "q" it\'s';
		case 'number':
		case 'spinner':
			return '42';
		case 'switcher':
			if ( is_bool( $value ) ) {
				return ! $value;
			}
			return in_array( (string) $value, array( '1', 'true' ), true ) ? '0' : '1';
		case 'color':
			return '#123456';
		case 'wp_editor':
			return '<p>Hi <a href="https://example.invalid/">link</a> <strong>bold</strong></p>';
		case 'code_editor':
			return "a > b { content: \"<\"; }\nif (a < b && c > d) {}";
		case 'textarea':
			return "Line one\n  Line two & \"three\"";
	}
	return null;
};

/** Change every leaf the type map knows (nested composites: their colour and number leaves). */
$mutate = static function ( $values, $types ) use ( &$mutate, $change ) {
	foreach ( $types as $key => $type ) {
		if ( ! array_key_exists( $key, $values ) ) {
			continue;
		}
		if ( is_array( $type ) && isset( $type['__children'] ) ) {
			if ( is_array( $values[ $key ] ) ) {
				$values[ $key ] = $mutate( $values[ $key ], $type['__children'] );
			}
			continue;
		}
		if ( is_array( $values[ $key ] ) ) {
			// Composite (color_group, spacing, border, typography, …): change
			// colour and number leaves.
			array_walk_recursive(
				$values[ $key ],
				static function ( &$v ) {
					if ( is_string( $v ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $v ) ) {
						$v = '#abcdef';
					} elseif ( is_string( $v ) && preg_match( '/^\d+(\.\d+)?$/', $v ) ) {
						$v = '7';
					}
				}
			);
			continue;
		}
		$new = $change( is_string( $type ) ? $type : '', $values[ $key ] );
		if ( null !== $new ) {
			$values[ $key ] = $new;
		}
	}
	return $values;
};

/** Keys whose stored value differs from what was sent. */
$diff = static function ( $sent, $got, $prefix = '' ) use ( &$diff ) {
	$out = array();
	foreach ( $sent as $k => $v ) {
		$g = is_array( $got ) && array_key_exists( $k, $got ) ? $got[ $k ] : '«missing»';
		if ( is_array( $v ) && is_array( $g ) ) {
			$out = array_merge( $out, $diff( $v, $g, $prefix . $k . '.' ) );
		} elseif ( is_bool( $v ) && is_scalar( $g ) && $v === in_array( (string) $g, array( '1', 'true' ), true ) ) {
			// Switches inside repeater groups are stored as "1" / "" (as the
			// older settings framework stored them); the editor reads both.
			continue;
		} elseif ( $v !== $g && ! ( is_scalar( $v ) && is_scalar( $g ) && (string) $v === (string) $g && ! is_bool( $v ) ) ) {
			$out[] = $prefix . $k . ' sent ' . wp_json_encode( $v ) . ' got ' . wp_json_encode( $g );
		}
	}
	return $out;
};

/* ── Settings screens ───────────────────────────────────────────────── */

foreach ( array( '/settings' => 'eventful_settings', '/replace-layout' => 'eventful_replace_layout' ) as $route => $key ) {
	$types    = $c->collect_field_types( $c->get_registered_sections( $key ) );
	$defaults = $c->collect_defaults( $c->get_registered_sections( $key ) );
	$sent     = $mutate( $defaults, $types );
	unset( $sent['license_key'] );
	list( $st ) = $call( 'POST', $route, array( 'values' => $sent ) );
	$stored     = get_option( $key );
	$bad        = $diff( $sent, $stored );
	evft_ok( "$key: saved ($st), " . count( $types ) . ' fields come back as sent', 200 === $st && ! $bad, implode( ' | ', array_slice( $bad, 0, 8 ) ) );
	list( $st, $read ) = $call( 'GET', $route );
	$bad2              = $diff( $sent, isset( $read['values'] ) ? $read['values'] : array() );
	evft_ok( "$key: the screen reads them back", 200 === $st && ! $bad2, implode( ' | ', array_slice( $bad2, 0, 8 ) ) );
}

/* ── Layout options ─────────────────────────────────────────────────── */

list( $st, $made ) = $call( 'POST', '/posts/layout', array( 'title' => 'Round trip', 'status' => 'publish' ) );
$id                = isset( $made['id'] ) ? (int) $made['id'] : 0;
evft_ok( 'layout created', 200 === $st && $id > 0, wp_json_encode( $made ) );
foreach ( array( 'layouts' => 'eventful_layouts', 'options' => 'eventful_view_options' ) as $slot => $key ) {
	$types    = $c->collect_field_types( $c->get_registered_sections( $key ) );
	$defaults = $c->collect_defaults( $c->get_registered_sections( $key ) );
	$sent     = $mutate( $defaults, $types );
	list( $st ) = $call( 'POST', '/posts/layout/' . $id, array( $slot => $sent ) );
	$bad        = $diff( $sent, get_post_meta( $id, $key, true ) );
	evft_ok( "$key: saved ($st), " . count( $types ) . ' fields come back as sent', 200 === $st && ! $bad, implode( ' | ', array_slice( $bad, 0, 8 ) ) );
}

// Render the layout with every option changed: no PHP warnings or notices.
$errors = array();
set_error_handler(
	static function ( $no, $str, $file, $line ) use ( &$errors ) {
		if ( false !== strpos( $file, '/eventful' ) ) {
			$errors[] = basename( $file ) . ':' . $line . ' ' . $str;
		}
		return true;
	}
);
foreach ( array( 'grid_layout', 'list_layout', 'carousel_layout', 'slider', 'timeline', 'table_layout', 'accordion', 'masonry_layout', 'calendar', 'minimal_list', 'ticker', 'center', 'multi-rows' ) as $preset ) {
	$l                           = (array) get_post_meta( $id, 'eventful_layouts', true );
	$l['eventful_layout_preset'] = $preset;
	update_post_meta( $id, 'eventful_layouts', $l );
	ob_start();
	echo do_shortcode( '[eventful id="' . $id . '"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test.
	ob_end_clean();
}
restore_error_handler();
$errors = array_values( array_unique( $errors ) );
evft_ok( 'render with every option changed, 13 layout types: no warnings', ! $errors, implode( ' | ', array_slice( $errors, 0, 10 ) ) );

wp_delete_post( $id, true );
delete_option( 'eventful_replace_layout' );

evft_done( 'every option round trip' );
