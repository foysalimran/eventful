<?php
// Fixture theme: mirrors patterns found in real themes (Nightingale, Blocksy).
require get_template_directory() . '/inc/breadcrumbs.php';

$active_plugins = (array) get_option( 'active_plugins', array() );
if ( in_array( 'the-events-calendar/the-events-calendar.php', $active_plugins, true ) ) {
	if ( ! is_admin() ) {
		require get_template_directory() . '/inc/events-calendar.php';
	}
}
require get_template_directory() . '/inc/guarded.php';
require get_template_directory() . '/inc/class-check.php';
require get_template_directory() . '/inc/mentions-only.php';
require get_template_directory() . '/inc/nearby.php';
require get_template_directory() . '/inc/far-check.php';
