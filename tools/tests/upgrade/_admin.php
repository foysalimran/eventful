<?php
/**
 * Upgrade test: make the first-load request an admin request, as
 * wp-admin/admin.php does, so code that registers only when is_admin() is
 * true (Calendar Mode notices, database updaters) runs as on a real visit.
 * Loaded with `wp --require`, before WordPress loads.
 */
if ( ! defined( 'WP_ADMIN' ) ) {
	define( 'WP_ADMIN', true );
}
