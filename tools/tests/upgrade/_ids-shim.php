<?php
/**
 * Upgrade test, "before" phase only: the 2.5.x plugins have no Eventful Core,
 * but the snapshot fixtures name post types through Ids::tec(). Load the Ids
 * class (a list of names, no hooks, no writes) from this repo's core. The
 * 2.5.x code never references Eventful Core, so this changes nothing it does.
 */
if ( class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_hook(
		'after_wp_load',
		static function () {
			if ( ! class_exists( '\ThemeAtelier\EventfulCore\Ids' ) ) {
				require dirname( __DIR__, 3 ) . '/core/src/Ids.php';
			}
		}
	);
}
