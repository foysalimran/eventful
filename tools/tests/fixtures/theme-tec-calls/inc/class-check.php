<?php
// Blocksy pattern: class check in the same file.
if ( class_exists( 'Tribe__Events__Main' ) && tribe_is_event() ) {
	$x = Tribe__Events__Main::instance();
}
