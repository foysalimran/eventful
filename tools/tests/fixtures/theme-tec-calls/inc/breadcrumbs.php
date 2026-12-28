<?php
// Unguarded: fatal when TEC is absent (Nightingale pattern).
if ( is_post_type_archive( 'tribe_events' ) ) {
	$trail = esc_html( tribe_get_event_label_plural() );
} elseif ( is_singular( 'tribe_events' ) ) {
	$trail = esc_url( \tribe_get_events_link() );
}
