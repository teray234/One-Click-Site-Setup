<?php
/**
 * Uninstall routine for One-Click Site Setup.
 *
 * Called automatically by WordPress when the plugin is deleted via the admin UI.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_transient( 'ocss_setup_results' );
