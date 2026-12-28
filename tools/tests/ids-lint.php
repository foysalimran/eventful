<?php
/**
 * Identifier lint (D-15): fails when an event post type / taxonomy / meta key
 * name appears in plugin code outside core/src/Ids.php.
 *
 *   php tools/tests/ids-lint.php <plugin_dir> [<plugin_dir> …]
 *
 * Checks every PHP string (plain, interpolated) and inline HTML. Allowed:
 * stored setting keys that merely contain a name (see ALLOW).
 */
define( 'EVENTFUL_CORE_TESTING', true );
require __DIR__ . '/../../core/src/Ids.php';

const ALLOW = array(
	'post_type-tribe_events', // Replace Layout page key (saved configuration).
	'tax-tribe_events_cat',   // Replace Layout page key (saved configuration).
	'efp_post_type-tribe_events',
	'efp_tax-tribe_events_cat',
);

$values = array_keys( ThemeAtelier\EventfulCore\Ids::literal_map() );
usort( $values, static function ( $a, $b ) {
	return strlen( $b ) - strlen( $a );
} );
$re = '/(?<![A-Za-z0-9_])(' . implode( '|', array_map( static function ( $v ) {
	return preg_quote( $v, '/' );
}, $values ) ) . ')(?![A-Za-z0-9_])/';

$bad = 0;
foreach ( array_slice( $argv, 1 ) as $root ) {
	$root  = rtrim( $root, '/' );
	$files = array();
	foreach ( array( "src", "core/src", "core/templates" ) as $sub ) {
		if ( ! is_dir( "$root/$sub" ) ) {
			continue;
		}
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/$sub", FilesystemIterator::SKIP_DOTS ) ) as $f ) {
			if ( 'php' === $f->getExtension() ) {
				$files[] = $f->getPathname();
			}
		}
	}
	$files = array_merge( $files, glob( "$root/*.php" ) );
	foreach ( $files as $file ) {
		if ( '/core/src/Ids.php' === substr( $file, -17 ) ) {
			continue;
		}
		foreach ( token_get_all( file_get_contents( $file ) ) as $t ) {
			if ( ! is_array( $t ) || ! in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) {
				continue;
			}
			$text = str_replace( ALLOW, '', $t[1] );
			if ( preg_match_all( $re, $text, $m ) ) {
				foreach ( array_unique( $m[1] ) as $hit ) {
					printf( "%s:%d  %s\n", substr( $file, strlen( $root ) + 1 ), $t[2], $hit );
					$bad++;
				}
			}
		}
	}
}
echo $bad ? "\n{$bad} hard-coded identifier(s); use ThemeAtelier\\EventfulCore\\Ids.\n" : "ids-lint: no hard-coded identifiers.\n";
exit( $bad ? 1 : 0 );
