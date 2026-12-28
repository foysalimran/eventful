<?php
/**
 * Print The Events Calendar's data checksum and the number of Eventful
 * copies, as one JSON line. Used by ci-tec-checksum.sh.
 *
 * One option is left out of the checksum and reported apart:
 * tribe_last_generate_rewrite_rules, a timestamp The Events Calendar writes
 * itself every time WordPress regenerates rewrite rules (a plain
 * `wp rewrite flush` changes it). Eventful's mode switch flushes rewrite
 * rules, so TEC updates it; it holds no event data.
 */
require __DIR__ . '/_lib.php';
$parts = evfm_tec_parts();
$ts    = 'option tribe_last_generate_rewrite_rules';
$rest  = $parts;
unset( $rest[ $ts ] );
echo wp_json_encode(
	array(
		'tec'        => md5( serialize( $rest ) ),
		'rewrite_ts' => isset( $parts[ $ts ] ) ? md5( serialize( $parts[ $ts ] ) ) : '',
		'parts'      => array_map( 'md5', array_map( 'serialize', $rest ) ),
		'copies'     => evfm_copy_count(),
		'mode'       => \ThemeAtelier\EventfulCore\Mode::provider(),
	)
) . "\n";
