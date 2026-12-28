<?php
/**
 * After the WP-CLI run + rollback in migration.sh: no copies, no mapping
 * rows, TEC mode, Eventful's own event kept.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$fx = evfm_fx();
$s  = Engine::state();
evft_ok(
	'cli rollback left no copies, no mapping rows, TEC mode, own event kept',
	'rolled_back' === $s['status'] && 0 === evfm_copy_count() && 0 === evfm_eventful_terms() && 0 === Map::total() && Mode::TEC === Mode::provider() && Ids::eventful( 'EVENT' ) === get_post_type( (int) $fx['own_conflict'] ) && 'evfm-conflict' === get_post_field( 'post_name', (int) $fx['own_conflict'] ),
	wp_json_encode( array( $s['status'], evfm_copy_count(), evfm_eventful_terms(), Map::total(), Mode::provider() ) )
);
evfm_reset();
evft_done( 'after the cli (' . getenv( 'EVF_FIXTURE' ) . ')' );
