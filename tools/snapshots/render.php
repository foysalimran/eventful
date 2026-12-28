<?php
/**
 * Snapshot harness — renderer.
 *
 * 1. Shortcode variants (variants.php): create a layout through the edition's
 *    own REST endpoint (so values pass the real sanitizer), render
 *    `[eventful id]`, normalize, write `<variant>.html` into EVF_OUT.
 * 2. Request cases (cases.php): create the layouts and settings that AJAX
 *    handlers and Replace Layout pages need, and write one JSON case file per
 *    request into EVF_CASES. run.sh then executes each case in its own process
 *    through case.php, because the handlers end in die().
 *
 * Runs only against the isolated `evfsnap_` install.
 *
 * Env: EVF_EDITION=free|pro, EVF_OUT=<dir>, EVF_CASES=<dir>.
 *
 * @package Eventful\Tools\Snapshots
 */

require __DIR__ . '/lib.php';
evfsnap_require_isolated( 'render.php' );

$ed    = evfsnap_edition();
$out   = rtrim( (string) getenv( 'EVF_OUT' ), '/' );
$cases = rtrim( (string) getenv( 'EVF_CASES' ), '/' );
$fx    = get_option( 'evfsnap_fixtures' );

if ( '' === $out || '' === $cases ) {
	WP_CLI::error( 'EVF_OUT and EVF_CASES must be set.' );
}
if ( ! class_exists( $ed['main'] ) ) {
	WP_CLI::error( "Edition '{$ed['name']}' is not loaded." );
}
if ( $ed['standalone'] === function_exists( 'tribe_get_events' ) ) {
	WP_CLI::error( $ed['standalone'] ? 'The Events Calendar must not be loaded in a Standalone run.' : 'The Events Calendar is not loaded.' );
}
if ( ! is_array( $fx ) || empty( $fx['events'] ) ) {
	WP_CLI::error( 'Fixtures missing; run fixtures.php first.' );
}
if ( ! current_user_can( 'manage_options' ) ) {
	WP_CLI::error( 'Run with --user=<admin of the evfsnap install>.' );
}

evfsnap_pin_settings();

$schema      = evfsnap_rest( 'GET', "/{$ed['ns']}/schema/layout" );
$def_layouts = $schema['layouts']['defaults'];
$def_options = $schema['options']['defaults'];

// Every field id the edition's schema declares (not only those with defaults).
$known_keys = array();
$collect    = static function ( $node ) use ( &$collect, &$known_keys ) {
	if ( ! is_array( $node ) ) {
		return;
	}
	if ( isset( $node['id'], $node['type'] ) && is_string( $node['id'] ) ) {
		$known_keys[] = $node['id'];
	}
	foreach ( $node as $child ) {
		$collect( $child );
	}
};
$collect( $schema['layouts']['schema'] );
$collect( $schema['options']['schema'] );
$known_keys = array_unique( $known_keys );

/**
 * Create a published layout from defaults + overrides (deep-merged).
 */
$create_layout = static function ( $title, array $l_over, array $o_over ) use ( $ed, $def_layouts, $def_options ) {
	$created = evfsnap_rest( 'POST', "/{$ed['ns']}/posts/layout", array(
		'title'   => $title,
		'status'  => 'publish',
		'layouts' => array_replace_recursive( $def_layouts, $l_over ),
		'options' => array_replace_recursive( $def_options, $o_over ),
	) );
	return (int) $created['id'];
};

$resolve = static function ( $val, $ids ) use ( $fx ) {
	if ( is_array( $val ) ) {
		foreach ( $val as $k => $v ) {
			$val[ $k ] = $GLOBALS['evfsnap_resolve']( $v, $ids );
		}
		return $val;
	}
	$val = preg_replace_callback( '/\{L:([a-z0-9_]+)\}/', static function ( $m ) use ( $ids ) {
		return (string) $ids[ $m[1] ];
	}, (string) $val );
	return preg_replace_callback( '/\{(term|event|venue|organizer):([a-z0-9_]+)\}/', static function ( $m ) use ( $fx ) {
		$group = array( 'term' => 'terms', 'event' => 'events', 'venue' => 'venues', 'organizer' => 'organizers' );
		return (string) $fx[ $group[ $m[1] ] ][ $m[2] ];
	}, $val );
};
$GLOBALS['evfsnap_resolve'] = $resolve;

if ( ! is_dir( $out ) && ! wp_mkdir_p( $out ) ) {
	WP_CLI::error( "Cannot create {$out}." );
}
if ( ! is_dir( $cases ) && ! wp_mkdir_p( $cases ) ) {
	WP_CLI::error( "Cannot create {$cases}." );
}

// ── 1. Shortcode variants ───────────────────────────────────────────────────
$manifest = array();
$skipped  = array();
$variants = ( require __DIR__ . '/variants.php' )( $fx );

foreach ( $variants as $variant ) {
	list( $name, $l_over, $o_over, $get ) = $variant;

	$unknown = array_diff( array_keys( $l_over + $o_over ), $known_keys );
	if ( $unknown ) {
		$skipped[ $name ] = array_values( $unknown );
		continue;
	}

	$o_over    = $resolve( $o_over, array() );
	$layout_id = $create_layout( 'Snapshot ' . $name, $l_over, $o_over );

	$query = $resolve( $get, array() );
	foreach ( $query as $k => $val ) {
		$query[ $k ] = str_replace( '{ID}', (string) $layout_id, $val );
	}
	$_GET                    = $query;
	$_REQUEST                = $query;
	$_SERVER['QUERY_STRING'] = http_build_query( $query );
	// What a real request gets on init (TEC filter names in shared links, D-38).
	if ( class_exists( 'ThemeAtelier\\EventfulCore\\Saved_Config' ) ) {
		ThemeAtelier\EventfulCore\Saved_Config::alias_query_args();
	}

	$html = do_shortcode( '[eventful id="' . $layout_id . '"]' );

	$_GET                    = array();
	$_REQUEST                = array();
	$_SERVER['QUERY_STRING'] = '';

	file_put_contents( "{$out}/{$name}.html", evfsnap_normalize( $html, $fx, array( $layout_id => 'LAYOUT' ) ) );
	$manifest[ $name ] = array(
		'layouts' => $l_over,
		'options' => $o_over,
		'get'     => $get,
	);
}

// ── 2. Request cases (AJAX handlers, Replace Layout pages) ─────────────────
$spec     = ( require __DIR__ . '/cases.php' )( $fx, $ed );
$case_ids = array();
foreach ( $spec['layouts'] as $key => $layout ) {
	$unknown = array_diff( array_keys( $layout[0] + $layout[1] ), $known_keys );
	if ( $unknown ) {
		$skipped[ 'layout:' . $key ] = array_values( $unknown );
		continue;
	}
	$case_ids[ $key ] = $create_layout( 'Snapshot case ' . $key, $layout[0], $resolve( $layout[1], array() ) );
}
foreach ( $spec['options'] as $option => $value ) {
	update_option( $option, $resolve( $value, $case_ids ) );
}
$n = 0;
foreach ( $spec['cases'] as $case ) {
	if ( isset( $case['needs'] ) && array_diff( $case['needs'], array_keys( $case_ids ) ) ) {
		$skipped[ $case['name'] ] = array( 'layout not available' );
		continue;
	}
	$case['post']   = isset( $case['post'] ) ? $resolve( $case['post'], $case_ids ) : array();
	$case['layout_ids'] = array_flip( array_map( 'strval', $case_ids ) );
	file_put_contents( sprintf( '%s/%03d.json', $cases, ++$n ), wp_json_encode( $case ) );
	$manifest[ $case['name'] ] = array(
		'type'   => $case['type'],
		'action' => isset( $case['action'] ) ? $case['action'] : '',
		'path'   => isset( $case['path'] ) ? $case['path'] : '',
	);
}
ksort( $manifest );
file_put_contents( "{$out}/manifest.json", wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );

// Run info: versions and skips. Not compared by `check`.
file_put_contents(
	"{$out}/_run.json",
	wp_json_encode(
		array(
			'edition'  => $ed['name'],
			'eventful' => $ed['pro'] ? EVENTFUL_PRO_VERSION : EVENTFUL_VERSION,
			'tec'      => class_exists( 'Tribe__Events__Main' ) ? Tribe__Events__Main::VERSION : '',
			'mode'     => $ed['standalone'] ? 'standalone' : 'tec',
			'provider' => class_exists( '\\ThemeAtelier\\EventfulCore\\Mode' ) ? \ThemeAtelier\EventfulCore\Mode::provider() : '(2.5.x: no Calendar Mode)',
			'wp'       => get_bloginfo( 'version' ),
			'php'      => PHP_VERSION,
			'variants' => count( $manifest ) - $n,
			'cases'    => $n,
			'skipped'  => $skipped,
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
	) . "\n"
);

WP_CLI::success( sprintf( '%s: rendered %d shortcode variants, prepared %d request cases, skipped %d', $ed['name'], count( $manifest ) - $n, $n, count( $skipped ) ) );
