<?php
/**
 * Plan v2 G2: the migration's switch step copies The Events Calendar's saved calendar settings
 * into the Standalone settings (slugs, views, formats, display), reads TEC's
 * option only, records what it replaced, and keeps separator spaces.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Settings;
use ThemeAtelier\EventfulCore\Standalone\Settings_Import;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;

$orig_settings = get_option( Settings::OPTION, false );
$orig_tec      = get_option( Settings_Import::TEC_OPTION, false );
$orig_state    = get_option( Mode::OPTION, false );

// ── map(): pure mapping ───────────────────────────────────────────────────
$tec = array(
	'eventsSlug'                       => 'calendar',
	'singleEventSlug'                  => 'gig',
	'postsPerPage'                     => '7',
	'posts_per_page'                   => '9',
	'monthEventAmount'                 => '5',
	'showComments'                     => '1',
	'tribeDisableTribeBar'             => false,
	'tribeEnableViews'                 => array( 'list', 'month', 'week', 'photo' ),
	'viewOption'                       => 'month',
	'defaultCurrencySymbol'            => '€',
	'defaultCurrencyCode'              => 'EUR',
	'reverseCurrencyPosition'          => '1',
	'dateWithYearFormat'               => 'j F Y',
	'datepickerFormat'                 => '4',
	'dateTimeSeparator'                => ' @ ',
	'timeRangeSeparator'               => ' – ',
	'multiDayCutoff'                   => '04:00',
	'remove_event_end_time'            => array( 'single-event', 'list' ),
	'stylesheet_mode'                  => 'skeleton',
	'embedGoogleMaps'                  => false,
	'embedGoogleMapsZoom'              => '14',
	'tribe_events_timezone_mode'       => 'site',
	'tribe_events_timezones_show_zone' => true,
	'disable_metabox_custom_fields'    => true,
	'tribeEventsBeforeHTML'            => '<p>Before</p><script>x</script>',
	'google_maps_js_api_key'           => 'OWN-KEY',
	'some_tec_only_setting'            => 'x',
);
$m = Settings_Import::map( $tec, 'TEC-DEFAULT-KEY' );
$v = $m['values'];
evft_ok( 'slugs copied (URLs kept)', 'calendar' === $v['events_slug'] && 'gig' === $v['single_slug'] );
evft_ok( 'per page: posts_per_page wins, as in TEC', 9 === $v['events_per_page'] );
evft_ok( 'month per day, comments, events bar', 5 === $v['month_events_per_day'] && true === $v['show_comments'] && false === $v['disable_events_bar'] );
$pro_views = class_exists( '\\ThemeAtelier\\EventfulPro\\Calendar\\Views' );
if ( $pro_views ) {
	evft_ok( 'views (Pro): all kept, none reported', array( 'list', 'month', 'week', 'photo' ) === $v['enabled_views'] && ! isset( $m['skipped']['tribeEnableViews'] ), wp_json_encode( $v['enabled_views'] ) );
} else {
	evft_ok( 'views: supported kept, others reported', array( 'list', 'month' ) === $v['enabled_views'] && isset( $m['skipped']['tribeEnableViews'] ) && false !== strpos( $m['skipped']['tribeEnableViews'], 'week' ) );
}
evft_ok( 'default view copied', 'month' === $v['default_view'] );
evft_ok( 'currency: symbol, code, symbol after value', '€' === $v['currency_symbol'] && 'EUR' === $v['currency_code'] && 'postfix' === $v['currency_position'] );
evft_ok( 'date format copied', 'j F Y' === $v['date_with_year'] );
evft_ok( 'compact date format: TEC index 4 → d/m/Y', 'd/m/Y' === $v['datepicker'] );
evft_ok( 'separators keep their spaces', ' @ ' === $v['datetime_separator'] && ' – ' === $v['time_range_separator'], wp_json_encode( array( $v['datetime_separator'], $v['time_range_separator'] ) ) );
evft_ok( 'end-of-day cutoff', '04:00' === $v['multiday_cutoff'] );
evft_ok( 'remove end time: single-event → single', array( 'single', 'list' ) === $v['hide_end_time'] );
evft_ok( 'skeleton stylesheet → minimal', 'minimal' === $v['stylesheet'] );
evft_ok( 'maps: embed off, zoom 14', false === $v['embed_maps'] && 14 === $v['maps_zoom'] );
evft_ok( 'time zone mode and show zone', 'site' === $v['timezone_mode'] && true === $v['show_timezone'] );
evft_ok( 'custom fields box on', true === $v['custom_fields_box'] );
// wp_kses_post() drops the <script> tags; WordPress 7.2 also drops the text inside them (7.1.5 keeps "x").
evft_ok( 'before HTML sanitized', in_array( $v['before_html'], array( '<p>Before</p>', '<p>Before</p>x' ), true ) && false === stripos( $v['before_html'], '<script' ), $v['before_html'] );
evft_ok( 'own maps key copied', 'OWN-KEY' === $v['maps_api_key'] );
evft_ok( 'unset TEC settings are not copied (defaults stay)', ! isset( $v['after_html'] ) && ! isset( $v['date_without_year'] ) && ! isset( $v['show_in_main_loop'] ) );

$m = Settings_Import::map( array( 'google_maps_js_api_key' => 'TEC-DEFAULT-KEY' ), 'TEC-DEFAULT-KEY' );
evft_ok( "TEC's built-in maps key is not copied", ! isset( $m['values']['maps_api_key'] ) && isset( $m['skipped']['google_maps_js_api_key'] ) );
$m = Settings_Import::map( array( 'google_maps_js_api_key' => 'OWN-KEY' ), '' );
evft_ok( 'maps key not copied when it cannot be checked', ! isset( $m['values']['maps_api_key'] ) && isset( $m['skipped']['google_maps_js_api_key'] ) );
$m = Settings_Import::map( array( 'viewOption' => 'photo', 'tribeEnableViews' => array( 'week' ), 'datepickerFormat' => 'm3' ) );
if ( $pro_views ) {
	evft_ok( 'Pro views copied (default photo, enabled week)', 'photo' === $m['values']['default_view'] && array( 'week' ) === $m['values']['enabled_views'] );
} else {
	evft_ok( 'unsupported default view reported, not copied', ! isset( $m['values']['default_view'] ) && isset( $m['skipped']['viewOption'] ) );
	evft_ok( 'only unsupported views → none copied', ! isset( $m['values']['enabled_views'] ) );
}
evft_ok( 'unknown compact date format reported', ! isset( $m['values']['datepicker'] ) && isset( $m['skipped']['datepickerFormat'] ) );
$m = Settings_Import::map( array( 'stylesheetOption' => 'full' ) );
evft_ok( 'old stylesheetOption: full → full', 'full' === $m['values']['stylesheet'] );
evft_ok( 'empty TEC option → nothing to copy', array() === Settings_Import::map( array() )['values'] );

// ── Settings::sanitize: separators (also the settings screen) ───────────
$s = Settings::sanitize( array( 'datetime_separator' => ' @ ', 'time_range_separator' => '<b>-</b>' ) );
evft_ok( 'sanitize keeps separator spaces', ' @ ' === $s['datetime_separator'], wp_json_encode( $s['datetime_separator'] ) );
evft_ok( 'sanitize strips tags from separators', '-' === $s['time_range_separator'] );
evft_ok( 'empty separator → default', ' @ ' === Settings::sanitize( array( 'datetime_separator' => '' ) )['datetime_separator'] );

// ── run(): writes ev_* keys only, TEC option byte-identical ─────────────
update_option( Settings_Import::TEC_OPTION, array( 'eventsSlug' => 'calendar', 'postsPerPage' => '7', 'dateTimeSeparator' => ' @ ' ) );
update_option( Settings::OPTION, array( 'ev_events_slug' => 'old-standalone', 'ev_currency_symbol' => '£', 'unrelated' => 'keep' ) );
Settings::flush();
$tec_before = maybe_serialize( get_option( Settings_Import::TEC_OPTION ) );
$plan       = Settings_Import::plan();
$s             = Mode::state();
$s['provider'] = Mode::TEC; // The switch steps render only before the switch.
update_option( Mode::OPTION, $s );
ob_start();
Migration::render_step( 'preview' );
$html = ob_get_clean();
evft_ok( 'preview: addresses use the TEC slug', false !== strpos( $html, '/calendar/, /calendar/month/' ) && false === strpos( $html, '/old-standalone/' ) );
evft_ok( 'preview: lists the copied settings', false !== strpos( $html, 'Calendar settings copied from The Events Calendar' ) && false !== strpos( $html, '<code>events_per_page</code>' ) );
evft_ok( 'plan: lists the slug change', isset( $plan['changes']['events_slug'] ) && array( 'old-standalone', 'calendar' ) === $plan['changes']['events_slug'] );
delete_option( 'eventful_rewrite_flush' );
$res   = Settings_Import::run();
$saved = get_option( Settings::OPTION );
evft_ok( 'run: TEC values written', 'calendar' === $saved['ev_events_slug'] && 7 === $saved['ev_events_per_page'] && ' @ ' === $saved['ev_datetime_separator'] );
evft_ok( 'run: other settings untouched', '£' === $saved['ev_currency_symbol'] && 'keep' === $saved['unrelated'] );
evft_ok( 'run: previous values returned (reversible)', 'old-standalone' === $res['previous']['events_slug'] && null === $res['previous']['events_per_page'] );
evft_ok( 'run: Settings::get sees the import', 'calendar' === Settings::get( 'events_slug' ) );
evft_ok( 'run: rewrite flush scheduled', (bool) get_option( 'eventful_rewrite_flush' ) );
evft_ok( "run: TEC's option byte-identical", $tec_before === maybe_serialize( get_option( Settings_Import::TEC_OPTION ) ) );

// ── The migration's switch step imports and records it ───────────────────
update_option( Settings::OPTION, array() );
Settings::flush();
$s             = Mode::state();
$s['provider'] = Mode::TEC;
unset( $s['migration'] );
update_option( Mode::OPTION, $s );
$te = wp_insert_post( array( 'post_type' => Ids::tec( 'EVENT' ), 'post_title' => 'Import test', 'post_status' => 'publish' ) );
foreach ( array( 'META_START' => '2030-04-01 10:00:00', 'META_END' => '2030-04-01 11:00:00', 'META_START_UTC' => '2030-04-01 10:00:00', 'META_END_UTC' => '2030-04-01 11:00:00' ) as $k => $v ) {
	add_post_meta( $te, Ids::tec( $k ), $v );
}
Engine::start( array( 'backup', 'theme' ) );
$run = Engine::run();
$mig = Mode::state()['migration'];
evft_ok( 'switch: migration done, provider standalone', 'done' === $run['status'] && Mode::STANDALONE === Mode::provider(), wp_json_encode( $run['status'] ) );
evft_ok( 'switch: slug imported', 'calendar' === Settings::get( 'events_slug' ) );
evft_ok( 'switch: import recorded', in_array( 'events_slug', $mig['settings_imported'], true ) && array_key_exists( 'events_slug', $mig['settings_previous'] ) );
evft_ok( "switch: TEC's option byte-identical", $tec_before === maybe_serialize( get_option( Settings_Import::TEC_OPTION ) ) );
Engine::rollback();
Engine::clear();
wp_delete_post( $te, true );
Ids::reset();

// Restore for the files that run after this one.
foreach ( array( Settings::OPTION => $orig_settings, Settings_Import::TEC_OPTION => $orig_tec, Mode::OPTION => $orig_state ) as $opt => $val ) {
	if ( false === $val ) {
		delete_option( $opt );
	} else {
		update_option( $opt, $val );
	}
}
Settings::flush();
evft_done( 'settings import' );
