<?php
/**
 * Event details: start, end, cost, categories, tags and website.
 * Used by the single event page and by the [tribe:event-details] alias.
 * Override: {theme}/eventful/standalone/details.php
 *
 * @var \WP_Post $event
 * @package ThemeAtelier\EventfulCore
 */

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Format;
use ThemeAtelier\EventfulCore\Standalone\Frontend\View;
use ThemeAtelier\EventfulCore\Standalone\Settings;

defined( 'ABSPATH' ) || exit;

$eid     = $event->ID;
$cost    = Format::cost( $eid );
$website = (string) get_post_meta( $eid, Ids::eventful( 'META_URL' ), true );
$cats    = get_the_term_list( $eid, Ids::eventful( 'CATEGORY' ), '', ', ' );
$tags    = '';
// Tags are shared with blog posts: link each one to its calendar page, not the blog tag archive.
$tag_terms = get_the_terms( $eid, Ids::eventful( 'TAG' ) );
if ( $tag_terms && ! is_wp_error( $tag_terms ) ) {
	$tag_links = array();
	foreach ( $tag_terms as $tag_term ) {
		$tag_links[] = '<a href="' . esc_url( View::tag_url( $tag_term ) ) . '" rel="tag">' . esc_html( $tag_term->name ) . '</a>';
	}
	$tags = implode( ', ', $tag_links );
}
?>
<section class="eventful-single__details">
			<h2><?php esc_html_e( 'Details', 'eventful' ); ?></h2>
			<dl>
				<dt><?php esc_html_e( 'Start:', 'eventful' ); ?></dt>
				<dd><?php echo esc_html( Events::start_date( $eid ) ); ?></dd>
				<?php if ( ! in_array( 'single', (array) Settings::get( 'hide_end_time', array() ), true ) ) : ?>
					<dt><?php esc_html_e( 'End:', 'eventful' ); ?></dt>
					<dd><?php echo esc_html( Events::end_date( $eid ) ); ?></dd>
				<?php endif; ?>
				<?php if ( '' !== $cost ) : ?>
					<dt><?php esc_html_e( 'Cost:', 'eventful' ); ?></dt>
					<dd><?php echo wp_kses_post( $cost ); ?></dd>
				<?php endif; ?>
				<?php if ( $cats && ! is_wp_error( $cats ) ) : ?>
					<dt><?php esc_html_e( 'Event Categories:', 'eventful' ); ?></dt>
					<dd><?php echo wp_kses_post( $cats ); ?></dd>
				<?php endif; ?>
				<?php if ( $tags && ! is_wp_error( $tags ) ) : ?>
					<dt><?php esc_html_e( 'Event Tags:', 'eventful' ); ?></dt>
					<dd><?php echo wp_kses_post( $tags ); ?></dd>
				<?php endif; ?>
				<?php if ( '' !== $website ) : ?>
					<dt><?php esc_html_e( 'Website:', 'eventful' ); ?></dt>
					<dd><a href="<?php echo esc_url( $website ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $website ); ?></a></dd>
				<?php endif; ?>
			</dl>
		</section>
