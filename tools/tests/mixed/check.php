<?php
/**
 * Mixed-version tests: what the active Eventful plugins report (one JSON
 * line). Runs with whatever versions are active; never writes anything.
 */
$out = array(
	'free'      => defined( 'EVENTFUL_VERSION' ) ? EVENTFUL_VERSION : null,
	'pro'       => defined( 'EVENTFUL_PRO_VERSION' ) ? EVENTFUL_PRO_VERSION : null,
	'core'      => class_exists( '\EventfulCore_Versions' ) && method_exists( '\EventfulCore_Versions', 'loaded_version' ) ? \EventfulCore_Versions::loaded_version() : null,
	'core_from' => null,
	'mode'      => class_exists( '\ThemeAtelier\EventfulCore\Mode' ) ? \ThemeAtelier\EventfulCore\Mode::provider() : null,
	'preflight' => null,
);
if ( class_exists( '\ThemeAtelier\EventfulCore\Mode' ) ) {
	$r = new ReflectionClass( '\ThemeAtelier\EventfulCore\Mode' );
	$out['core_from'] = str_replace( WP_PLUGIN_DIR . '/', '', (string) realpath( $r->getFileName() ) );
}
if ( class_exists( '\ThemeAtelier\EventfulCore\Standalone\Migration\Preflight' ) ) {
	$pre              = \ThemeAtelier\EventfulCore\Standalone\Migration\Preflight::run();
	$out['preflight'] = array(
		'versions_seen' => \ThemeAtelier\EventfulCore\Standalone\Migration\Preflight::plugin_versions(),
		'blockers'      => wp_list_pluck( $pre['blockers'], 0 ),
		'blocker_text'  => wp_list_pluck( $pre['blockers'], 1 ),
		'warnings'      => wp_list_pluck( $pre['warnings'], 0 ),
	);
}
// What an Eventful layout would list (the plugins' own event query).
$q = get_posts( array( 'post_type' => post_type_exists( 'eventful_events' ) && 'standalone' === $out['mode'] ? 'eventful_events' : 'tribe_events', 'posts_per_page' => 5, 'fields' => 'ids', 'tribe_suppress_query_filters' => true, 'eventful_suppress_query_filters' => true ) );
$out['events_found'] = count( $q );
if ( class_exists( '\ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page' ) ) {
	wp_set_current_user( 1 );
	set_current_screen( 'dashboard' );
	ob_start();
	\ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page::notices();
	$out['outdated_notice'] = false !== strpos( (string) ob_get_clean(), 'reads only The Events Calendar' );
}
echo wp_json_encode( $out ) . "\n";
