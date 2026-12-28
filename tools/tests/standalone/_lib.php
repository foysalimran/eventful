<?php
/**
 * Shared helpers for tools/tests/standalone/*.php (run by standalone.sh in
 * the isolated evfsnap_ install).
 */
require_once dirname( __DIR__, 2 ) . '/snapshots/lib.php';
evfsnap_require_isolated( 'standalone tests' );

if ( ! function_exists( 'evft_ok' ) ) {
	$GLOBALS['evft_fail'] = 0;
	function evft_ok( $label, $cond, $detail = '' ) {
		echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . ( ! $cond && '' !== $detail ? "  [{$detail}]" : '' ) . "\n";
		if ( ! $cond ) {
			$GLOBALS['evft_fail']++;
		}
	}
	function evft_done( $name ) {
		$f = $GLOBALS['evft_fail'];
		echo $f ? "-- {$name}: {$f} FAILED\n" : "-- {$name}: all passed\n";
		exit( $f ? 1 : 0 );
	}
}
