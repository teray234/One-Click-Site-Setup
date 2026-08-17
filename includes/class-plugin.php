<?php
/**
 * Plugin bootstrap.
 *
 * @package OneClickSiteSetup
 */

namespace OneClickSiteSetup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers plugin hooks.
 */
class Plugin {

	/**
	 * Wire admin UI and public extension points.
	 */
	public function register(): void {
		if ( is_admin() ) {
			( new Admin() )->register();
		}

		/**
		 * Fires after One-Click Site Setup has registered its hooks.
		 *
		 * @since 1.0.0
		 */
		do_action( 'one_click_site_setup_loaded' );
	}
}
