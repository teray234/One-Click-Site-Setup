<?php
/**
 * Admin screen and form handling.
 *
 * @package OneClickSiteSetup
 */

namespace OneClickSiteSetup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tools submenu, assets, and POST handler.
 */
class Admin {

	const PAGE_SLUG  = 'one-click-site-setup';
	const ACTION     = 'ocss_run_setup';
	const NONCE_NAME = 'ocss_nonce';
	const CAPABILITY = 'manage_options';

	/**
	 * Register admin hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_request' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . OCSS_PLUGIN_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Add a Tools submenu page.
	 */
	public function add_menu(): void {
		add_management_page(
			__( 'One-Click Site Setup', 'one-click-site-setup' ),
			__( 'One-Click Site Setup', 'one-click-site-setup' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Add a shortcut on the plugins list.
	 *
	 * @param array<string, string> $links Existing action links.
	 * @return array<string, string>
	 */
	public function action_links( array $links ): array {
		$links['run'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $this->page_url() ),
			esc_html__( 'Run setup', 'one-click-site-setup' )
		);

		return $links;
	}

	/**
	 * Load CSS/JS only on this screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'tools_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'ocss-admin',
			OCSS_PLUGIN_URL . 'assets/admin.css',
			array(),
			OCSS_VERSION
		);

		wp_enqueue_script(
			'ocss-admin',
			OCSS_PLUGIN_URL . 'assets/admin.js',
			array(),
			OCSS_VERSION,
			true
		);
	}

	/**
	 * Process the setup form.
	 */
	public function handle_request(): void {
		if ( ! isset( $_POST['ocss_action'] ) || self::ACTION !== sanitize_text_field( wp_unslash( $_POST['ocss_action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to run site setup.', 'one-click-site-setup' ) );
		}

		check_admin_referer( self::ACTION, self::NONCE_NAME );

		if ( empty( $_POST['ocss_confirm'] ) ) {
			$this->redirect( array( 'ocss_error' => 'confirm' ) );
		}

		$runner = new Runner();
		$result = $runner->run();

		set_transient( $this->result_key(), $result, MINUTE_IN_SECONDS );

		/**
		 * Fires after a one-click setup run completes.
		 *
		 * @since 1.0.0
		 *
		 * @param array $result Summary of deleted items and permalink status.
		 */
		do_action( 'one_click_site_setup_completed', $result );

		$this->redirect( array( 'ocss_done' => '1' ) );
	}

	/**
	 * Render the Tools screen.
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$result = null;
		if ( isset( $_GET['ocss_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$result = get_transient( $this->result_key() );
			delete_transient( $this->result_key() );
		}

		$error = isset( $_GET['ocss_error'] ) ? sanitize_key( wp_unslash( $_GET['ocss_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap ocss-wrap">
			<h1><?php esc_html_e( 'One-Click Site Setup', 'one-click-site-setup' ); ?></h1>

			<?php if ( 'confirm' === $error ) : ?>
				<div class="notice notice-error">
					<p><?php esc_html_e( 'You must confirm that you understand this cannot be undone.', 'one-click-site-setup' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( is_array( $result ) ) : ?>
				<?php $this->render_results( $result ); ?>
			<?php endif; ?>

			<div class="ocss-panel ocss-panel--danger">
				<h2><?php esc_html_e( 'This cannot be undone', 'one-click-site-setup' ); ?></h2>
				<p><?php esc_html_e( 'Use this on a fresh local or staging install. Everything listed below is permanently deleted, then pretty permalinks are enabled.', 'one-click-site-setup' ); ?></p>
				<ul class="ocss-list">
					<li><?php esc_html_e( 'All posts (any status, including drafts and trash)', 'one-click-site-setup' ); ?></li>
					<li><?php esc_html_e( 'All pages (including the sample page and privacy policy page)', 'one-click-site-setup' ); ?></li>
					<li><?php esc_html_e( 'All comments', 'one-click-site-setup' ); ?></li>
					<li><?php esc_html_e( 'All plugins except this one (deactivated, then deleted)', 'one-click-site-setup' ); ?></li>
					<li><?php esc_html_e( 'Permalinks set to Post name: /%postname%/', 'one-click-site-setup' ); ?></li>
				</ul>
			</div>

			<form id="ocss-setup-form" method="post" action="<?php echo esc_url( $this->page_url() ); ?>">
				<?php wp_nonce_field( self::ACTION, self::NONCE_NAME ); ?>
				<input type="hidden" name="ocss_action" value="<?php echo esc_attr( self::ACTION ); ?>" />

				<p>
					<label for="ocss-confirm">
						<input type="checkbox" id="ocss-confirm" name="ocss_confirm" value="1" required />
						<?php esc_html_e( 'I understand this permanently deletes content and plugins, and cannot be undone.', 'one-click-site-setup' ); ?>
					</label>
				</p>

				<?php submit_button( __( 'Run one-click setup', 'one-click-site-setup' ), 'ocss-run-button', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Show a post-run summary.
	 *
	 * @param array<string, mixed> $result Runner report.
	 */
	private function render_results( array $result ): void {
		$result = wp_parse_args(
			$result,
			array(
				'posts'      => 0,
				'pages'      => 0,
				'comments'   => 0,
				'plugins'    => array(
					'deleted' => 0,
					'errors'  => array(),
				),
				'permalinks' => array(
					'success'   => false,
					'structure' => '',
				),
			)
		);

		if ( ! isset( $result['plugins']['deleted'] ) ) {
			$result['plugins']['deleted'] = 0;
		}
		?>
		<div class="notice notice-success ocss-results">
			<p><strong><?php esc_html_e( 'Site setup finished.', 'one-click-site-setup' ); ?></strong></p>
			<ul>
				<li>
					<?php
					printf(
						/* translators: %d: number of posts deleted */
						esc_html( _n( '%d post deleted.', '%d posts deleted.', (int) $result['posts'], 'one-click-site-setup' ) ),
						(int) $result['posts']
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %d: number of pages deleted */
						esc_html( _n( '%d page deleted.', '%d pages deleted.', (int) $result['pages'], 'one-click-site-setup' ) ),
						(int) $result['pages']
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %d: number of comments deleted */
						esc_html( _n( '%d comment deleted.', '%d comments deleted.', (int) $result['comments'], 'one-click-site-setup' ) ),
						(int) $result['comments']
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %d: number of plugins deleted */
						esc_html( _n( '%d plugin deleted.', '%d plugins deleted.', (int) $result['plugins']['deleted'], 'one-click-site-setup' ) ),
						(int) $result['plugins']['deleted']
					);
					?>
					<?php if ( ! empty( $result['plugins']['errors'] ) ) : ?>
						<br />
						<span class="ocss-errors">
							<?php echo esc_html( implode( ' ', (array) $result['plugins']['errors'] ) ); ?>
						</span>
					<?php endif; ?>
				</li>
				<li>
					<?php
					if ( ! empty( $result['permalinks']['success'] ) ) {
						echo wp_kses(
							sprintf(
								/* translators: %s: permalink structure */
								__( 'Permalinks set to %s.', 'one-click-site-setup' ),
								'<code>' . esc_html( (string) $result['permalinks']['structure'] ) . '</code>'
							),
							array(
								'code' => array(),
							)
						);
					} else {
						esc_html_e( 'Permalinks could not be updated. Set them under Settings → Permalinks.', 'one-click-site-setup' );
					}
					?>
				</li>
			</ul>
		</div>
		<?php
	}

	/**
	 * Redirect back to this screen.
	 *
	 * @param array<string, string> $args Query args.
	 */
	private function redirect( array $args ): void {
		wp_safe_redirect( add_query_arg( $args, $this->page_url() ) );
		exit;
	}

	/**
	 * Admin page URL.
	 */
	private function page_url(): string {
		return admin_url( 'tools.php?page=' . self::PAGE_SLUG );
	}

	/**
	 * Transient key for the current user.
	 */
	private function result_key(): string {
		return 'ocss_result_' . get_current_user_id();
	}
}
