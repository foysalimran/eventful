<?php
/**
 * BUG-022: the verification's sample check stripped the tags from the
 * source's first line ("Lorem Ipsum is simply…") and then looked for it in
 * the page HTML, where inline formatting is still there ("<strong>Lorem
 * Ipsum</strong> is simply…"). Any event whose first paragraph had bold,
 * italic or a link, or an "&", looked missing and the move never switched
 * (found by the owner on a test site, 2026-12-15). Both sides are now
 * compared as plain text.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Single;
use ThemeAtelier\EventfulCore\Standalone\Migration\Verifier;

global $wpdb;
$lorem = "<strong>Lorem Ipsum</strong> is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry's standard dummy text ever since the 1500s, when an unknown printer took a galley of type -- \"Letraset's\" sheets & <strong>PageMaker</strong>... 2x2 (c)";

$plain = new ReflectionMethod( Verifier::class, 'plain' );
$plain->setAccessible( true );
$first = new ReflectionMethod( Verifier::class, 'first_line' );
$first->setAccessible( true );

// 1. A real Standalone page with that content.
$id = wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_status' => 'publish', 'post_title' => 'Content check', 'post_content' => "<!-- wp:paragraph -->\n<p>{$lorem}</p>\n<!-- /wp:paragraph -->\n\n<p>Second paragraph.</p>" ) );
Event_Writer::save( $id, array( 'start' => '2031-05-28 09:00:00', 'end' => '2031-05-28 17:00:00', 'timezone' => 'UTC' ) );
$post = get_post( $id );
$html = Events::with_source( new Standalone_Event_Source(), static function () use ( $post ) {
	return Single::render( $post, (string) $post->post_content );
} );
$line = $first->invoke( null, (string) $post->post_content );
evft_ok( 'the page keeps the inline formatting (precondition)', false !== strpos( $html, '<strong>Lorem Ipsum</strong> is simply' ) );
evft_ok( 'first line: tags, block comments and empty lines skipped', 0 === strpos( $line, 'Lorem Ipsum is simply' ) && false === strpos( $line, '<' ), $line );
evft_ok( 'old comparison (raw text in HTML) misses it', false === strpos( $html, $line ) );
evft_ok( 'plain-text comparison finds it', false !== strpos( $plain->invoke( null, $html ), $plain->invoke( null, $line ) ) );
evft_ok( 'negative control: other text is still not found', false === strpos( $plain->invoke( null, $html ), $plain->invoke( null, 'Lorem Ipsum is not simply dummy text' ) ) );
wp_delete_post( $id, true );

// 2. A whole migration whose first sampled event has that content.
evfm_reset();
$src = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' ORDER BY ID ASC LIMIT 1", Ids::tec( 'EVENT' ) ) );
$wpdb->update( $wpdb->posts, array( 'post_content' => $lorem ), array( 'ID' => $src ) );
clean_post_cache( $src );
$s = evfm_migrate();
$checks = is_wp_error( $s ) ? array() : (array) $s['verify']['checks'];
$render = null;
foreach ( $checks as $c ) {
	if ( isset( $c['id'] ) && 'render' === $c['id'] ) {
		$render = $c;
	}
}
evft_ok( 'migration with that content: verified and switched', ! is_wp_error( $s ) && 'done' === $s['status'] && ! empty( $s['verify']['ok'] ), is_wp_error( $s ) ? $s->get_error_message() : wp_json_encode( $render ) );

evfm_reset();
evft_done( 'migration/49-verify-content (' . getenv( 'EVF_FIXTURE' ) . ')' );
