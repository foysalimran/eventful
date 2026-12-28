<?php
// File-level check far from the call (heuristic class).
if ( ! class_exists( 'Tribe__Events__Main' ) ) {
	return;
}

function fixture_far() {
	$a = 1;
	$b = 2;
	return tribe_get_cost( 1 );
}
