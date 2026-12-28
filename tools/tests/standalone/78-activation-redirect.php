<?php
/**
 * BUG-023: the welcome redirect after activation ran on admin_init and
 * called exit. WP-CLI 3 fires admin_init in `wp plugin deactivate`, so within
 * 30 seconds of an activation (or with the transient left over) the command
 * stopped silently and the plugin stayed active (found by CI with WP-CLI
 * 3.0.1, 2026-12-15). The redirect now runs only for a page opened in the
 * browser, and WP-CLI activations set no redirect.
 */
require __DIR__ . '/_lib.php';

$finished = false;
register_shutdown_function( static function () use ( &$finished ) {
	if ( ! $finished ) {
		echo "FAIL the activation redirect ended the WP-CLI process (exit)\n";
		exit( 1 );
	}
} );

// The redirect callbacks of whichever edition is loaded.
$callbacks = array();
global $wp_filter;
foreach ( isset( $wp_filter['admin_init'] ) ? $wp_filter['admin_init']->callbacks : array() as $prio ) {
	foreach ( $prio as $cb ) {
		if ( is_array( $cb['function'] ) && in_array( $cb['function'][1], array( 'eventful_redirect_on_admin_init', 'eventful_pro_redirect_to' ), true ) ) {
			$callbacks[] = $cb['function'];
		}
	}
}
evft_ok( 'redirect callback found on admin_init', count( $callbacks ) > 0 );

set_transient( 'eventful_activation_redirect', true, 60 );
foreach ( $callbacks as $cb ) {
	call_user_func( $cb ); // Would redirect and exit before the fix.
}
evft_ok( 'WP-CLI: no redirect, no exit, transient left for the browser', (bool) get_transient( 'eventful_activation_redirect' ) );
delete_transient( 'eventful_activation_redirect' );

// Activations from WP-CLI set no redirect.
if ( defined( 'EVENTFUL_BASENAME' ) ) {
	do_action( 'activated_plugin', EVENTFUL_BASENAME, false );
}
if ( function_exists( 'eventful_pro_set_activation_redirect' ) ) {
	eventful_pro_set_activation_redirect();
}
evft_ok( 'activation from WP-CLI sets no redirect', false === get_transient( 'eventful_activation_redirect' ) );

$finished = true;
evft_done( 'activation redirect (BUG-023)' );
