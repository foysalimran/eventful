<?php
/**
 * Mixed-version tests: load plugins from EVF_PLUGIN_DIR (a throwaway folder
 * built by mixed-versions.sh), never from the site's plugin folder.
 */
if ( getenv( 'EVF_PLUGIN_DIR' ) && ! defined( 'WP_PLUGIN_DIR' ) ) {
	define( 'WP_PLUGIN_DIR', getenv( 'EVF_PLUGIN_DIR' ) );
}
