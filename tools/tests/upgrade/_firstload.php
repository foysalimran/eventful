<?php
/**
 * Upgrade test: what a site owner's first admin visit after the upgrade
 * triggers, as far as WP-CLI can play it. Loaded with _admin.php (WP_ADMIN),
 * run as the admin user: admin_init, the admin menu, the Dashboard screen and
 * every admin notice (captured). Prints the text of the notices.
 */
if ( ! function_exists( 'set_current_screen' ) ) {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
}
do_action( 'admin_init' );
do_action( 'admin_menu' );
set_current_screen( 'dashboard' );
ob_start();
do_action( 'admin_notices' );
do_action( 'all_admin_notices' );
$html = (string) ob_get_clean();
$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) ) );
echo 'notices: ' . ( '' === $text ? '(none)' : $text ) . "\n";
