<?php
/**
 * Snapshot harness — early bootstrap, loaded with `wp --require=…/bootstrap.php`.
 *
 * Pins everything that changes the rendered HTML but isn't the code under
 * test, **in memory only**. Nothing here writes to the database.
 *
 *  - Active plugins: exactly The Events Calendar + one Eventful edition
 *    (EVF_EDITION=free|pro). The stored `active_plugins` option is untouched.
 *  - Site options that change dates, times and URLs.
 *  - TEC display options, merged over the stored value so TEC's internal
 *    bookkeeping keys stay intact (an empty TEC option would trigger its
 *    updater, which writes outside the harness transaction).
 *
 * Eventful's own `eventful_settings` is pinned later, in render.php, because
 * its defaults come from the plugin's schema (available only after load).
 *
 * @package Eventful\Tools\Snapshots
 */

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

$evf_edition = getenv( 'EVF_EDITION' ) ?: 'free';

WP_CLI::add_wp_hook(
	'option_active_plugins',
	static function () use ( $evf_edition ) {
		$plugin = 'pro' === $evf_edition ? 'eventful-pro/eventful-pro.php' : 'eventful/eventful.php';
		// Standalone editions: The Events Calendar is not active at all.
		return 'standalone' === getenv( 'EVF_MODE' ) ? array( $plugin ) : array( 'the-events-calendar/the-events-calendar.php', $plugin );
	},
	PHP_INT_MAX
);
// Offline: no licence checks, tracking or remote fetches can change output.
WP_CLI::add_wp_hook( 'pre_http_request', static function () {
	return new WP_Error( 'evfsnap_offline', 'Snapshot harness: HTTP disabled.' );
}, PHP_INT_MAX );

// Never let a network-activated plugin sneak in on multisite test sites.
WP_CLI::add_wp_hook( 'site_option_active_sitewide_plugins', static function () {
	return array();
}, PHP_INT_MAX );

$evf_pinned_options = array(
	'timezone_string'     => 'America/Chicago',
	'gmt_offset'          => '',
	'date_format'         => 'F j, Y',
	'time_format'         => 'g:i a',
	'start_of_week'       => '1',
	'permalink_structure' => '/%postname%/',
	'WPLANG'              => '',
	'posts_per_page'      => '10',
);
foreach ( $evf_pinned_options as $evf_option => $evf_value ) {
	WP_CLI::add_wp_hook(
		'pre_option_' . $evf_option,
		static function () use ( $evf_value ) {
			return $evf_value;
		},
		PHP_INT_MAX
	);
}

WP_CLI::add_wp_hook(
	'option_tribe_events_calendar_options',
	static function ( $value ) {
		$value = is_array( $value ) ? $value : array();
		return array_merge(
			$value,
			array(
				'eventsSlug'                       => 'events',
				'singleEventSlug'                  => 'event',
				'dateWithYearFormat'               => 'F j, Y',
				'dateWithoutYearFormat'            => 'F j',
				'monthAndYearFormat'               => 'F Y',
				'dateTimeSeparator'                => ' @ ',
				'timeRangeSeparator'               => ' - ',
				'multiDayCutoff'                   => '00:00',
				'defaultCurrencySymbol'            => '$',
				'defaultCurrencyCode'              => 'USD',
				'reverseCurrencyPosition'          => false,
				'tribe_events_timezone_mode'       => 'event',
				'tribe_events_timezones_show_zone' => false,
				'hideSubsequentRecurrencesDefault' => false,
				'embedGoogleMaps'                  => true,
			)
		);
	},
	PHP_INT_MAX
);
