<?php
/**
 * Unit test for Eventful Core's Tec_Call_Analyzer (no WordPress needed).
 *   php tools/tests/analyzer-test.php
 */
define( 'EVENTFUL_CORE_TESTING', true );
require __DIR__ . '/../../core/src/Compat/Tec_Call_Analyzer.php';
use ThemeAtelier\EventfulCore\Compat\Tec_Call_Analyzer as A;

$fail = 0;
function check( $label, $cond ) {
	global $fail;
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $cond ) {
		$fail++;
	}
}

$r = A::analyze_dir( __DIR__ . '/fixtures/theme-tec-calls' );
$by = array();
foreach ( $r['findings'] as $f ) {
	$by[ $f['file'] ][] = $f;
}
$status = static function ( $file, $symbol ) use ( $by ) {
	foreach ( isset( $by[ $file ] ) ? $by[ $file ] : array() as $f ) {
		if ( $f['symbol'] === $symbol ) {
			return $f['status'];
		}
	}
	return null;
};

check( 'scans all fixture files', 12 === $r['files_scanned'] );
check( 'breadcrumbs: tribe_get_event_label_plural unguarded', 'unguarded' === $status( 'inc/breadcrumbs.php', 'tribe_get_event_label_plural' ) );
check( 'breadcrumbs: \\tribe_get_events_link (FQN) unguarded', 'unguarded' === $status( 'inc/breadcrumbs.php', 'tribe_get_events_link' ) );
check( 'breadcrumbs: line number reported', 4 === $by['inc/breadcrumbs.php'][0]['line'] );
check( 'events-calendar.php: conditional include', 'conditional_include' === $status( 'inc/events-calendar.php', 'tribe_get_start_date' ) );
check( 'guarded.php: function_exists guard', 'guarded_function_exists' === $status( 'inc/guarded.php', 'tribe_get_venue' ) );
check( 'class-check.php: class_exists on the same line → nearby', 'guarded_nearby' === $status( 'inc/class-check.php', 'tribe_is_event' ) );
check( 'far-check.php: file-level TEC check', 'file_tec_check' === $status( 'inc/far-check.php', 'tribe_get_cost' ) );
check( 'class-check.php: Tribe__ static use detected', 'guarded_nearby' === $status( 'inc/class-check.php', 'Tribe__Events__Main' ) );
check( 'comments, strings, hooks, methods, static methods, declarations ignored', ! isset( $by['inc/mentions-only.php'] ) );
check( 'nearby guard on the same line (Kadence pattern)', 'guarded_nearby' === $status( 'inc/nearby.php', 'tribe_is_past' ) );
check( 'nearby guard one line above', 'guarded_nearby' === $status( 'inc/nearby.php', 'tribe_get_event_label_plural' ) );
check( 'Event Tickets override under tribe/ classified', 'tec_template' === $status( 'tribe/tickets-plus/field.php', 'tribe_classes' ) );
check( 'dynamic template part (no static include) → review', 'template_part_review' === $status( 'template-parts/title/back-link.php', 'tribe_get_events_link' ) );
check( 'is_template_part paths', A::is_template_part( 'template-parts/x.php' ) && A::is_template_part( 'parts/a/b.php' ) && ! A::is_template_part( 'inc/parts.php' ) );
check( 'TEC template override classified', 'tec_template' === $status( 'tribe-events/single-event.php', 'tribe_get_start_date' ) );
check( 'Eventful override: direct TEC call found', 'unguarded' === $status( 'eventful/templates/item/title.php', 'tribe_get_cost' ) );
check( 'is_tec_template paths', A::is_tec_template( 'tribe/events/v2/list.php' ) && ! A::is_tec_template( 'inc/tribe.php' ) );
check( 'missing folder → empty result', 0 === A::analyze_dir( __DIR__ . '/fixtures/does-not-exist' )['files_scanned'] );

echo $fail ? "\n{$fail} FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
