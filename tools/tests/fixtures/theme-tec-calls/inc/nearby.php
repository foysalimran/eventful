<?php
if ( is_archive() ) {
	$t = 1;
} elseif ( function_exists( 'tribe_is_month' ) && ( tribe_is_month() || tribe_is_past() ) ) {
	$title = tribe_get_event_label_plural();
}
