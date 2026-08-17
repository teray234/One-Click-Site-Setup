<?php
/**
 * Plugin Name:       One-Click Site Setup
 * Plugin URI:        https://github.com/teray234/One-Click-Site-Setup
 * Description:       Configure a new WordPress installation in one click: set site title, tagline, timezone, permalink structure, default page/post cleanup, and sample content creation.
 * Version:           1.0.0
 * Author:            teray234
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       one-click-site-setup
 * Requires at least: 5.8
 * Requires PHP:      7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OCSS_VERSION', '1.0.0' );
define( 'OCSS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OCSS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Main plugin class.
 */
class One_Click_Site_Setup {

	/**
	 * Singleton instance.
	 *
	 * @var One_Click_Site_Setup
	 */
	private static $instance = null;

	/**
	 * Returns the singleton instance.
	 *
	 * @return One_Click_Site_Setup
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_setup' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the admin menu page.
	 */
	public function register_admin_menu() {
		add_management_page(
			__( 'One-Click Site Setup', 'one-click-site-setup' ),
			__( 'Site Setup', 'one-click-site-setup' ),
			'manage_options',
			'one-click-site-setup',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Enqueue plugin styles on the plugin admin page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'tools_page_one-click-site-setup' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'ocss-admin',
			OCSS_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			OCSS_VERSION
		);
	}

	/**
	 * Handle the one-click setup form submission.
	 */
	public function handle_setup() {
		if ( ! isset( $_POST['ocss_run_setup'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'one-click-site-setup' ) );
		}

		check_admin_referer( 'ocss_run_setup_action', 'ocss_nonce' );

		$results = array();

		// 1. Site title & tagline.
		$site_title = isset( $_POST['ocss_site_title'] ) ? sanitize_text_field( wp_unslash( $_POST['ocss_site_title'] ) ) : '';
		$tagline    = isset( $_POST['ocss_tagline'] ) ? sanitize_text_field( wp_unslash( $_POST['ocss_tagline'] ) ) : '';
		if ( $site_title ) {
			update_option( 'blogname', $site_title );
			$results[] = sprintf(
				/* translators: %s: site title */
				__( 'Site title set to "%s".', 'one-click-site-setup' ),
				esc_html( $site_title )
			);
		}
		if ( '' !== $tagline ) {
			update_option( 'blogdescription', $tagline );
			$results[] = sprintf(
				/* translators: %s: tagline */
				__( 'Tagline set to "%s".', 'one-click-site-setup' ),
				esc_html( $tagline )
			);
		}

		// 2. Timezone.
		$timezone = isset( $_POST['ocss_timezone'] ) ? sanitize_text_field( wp_unslash( $_POST['ocss_timezone'] ) ) : '';
		if ( $timezone && in_array( $timezone, timezone_identifiers_list(), true ) ) {
			update_option( 'timezone_string', $timezone );
			update_option( 'gmt_offset', 0 );
			$results[] = sprintf(
				/* translators: %s: timezone */
				__( 'Timezone set to "%s".', 'one-click-site-setup' ),
				esc_html( $timezone )
			);
		}

		// 3. Permalink structure.
		$permalink = isset( $_POST['ocss_permalink'] ) ? sanitize_text_field( wp_unslash( $_POST['ocss_permalink'] ) ) : '';
		$allowed_permalinks = array(
			'/%postname%/'                => __( 'Post name', 'one-click-site-setup' ),
			'/%year%/%monthnum%/%day%/%postname%/' => __( 'Day and name', 'one-click-site-setup' ),
			'/%year%/%monthnum%/%postname%/'      => __( 'Month and name', 'one-click-site-setup' ),
			''                            => __( 'Plain', 'one-click-site-setup' ),
			'/%category%/%postname%/'     => __( 'Category and name', 'one-click-site-setup' ),
		);
		if ( array_key_exists( $permalink, $allowed_permalinks ) ) {
			global $wp_rewrite;
			$wp_rewrite->set_permalink_structure( $permalink );
			$wp_rewrite->flush_rules();
			$results[] = sprintf(
				/* translators: %s: permalink label */
				__( 'Permalink structure set to "%s".', 'one-click-site-setup' ),
				esc_html( $allowed_permalinks[ $permalink ] )
			);
		}

		// 4. Delete default content.
		if ( ! empty( $_POST['ocss_delete_default_content'] ) ) {
			$deleted = $this->delete_default_content();
			if ( $deleted > 0 ) {
				$results[] = sprintf(
					/* translators: %d: number of items deleted */
					_n(
						'Deleted %d default WordPress item (post/page/comment).',
						'Deleted %d default WordPress items (posts/pages/comments).',
						$deleted,
						'one-click-site-setup'
					),
					$deleted
				);
			} else {
				$results[] = __( 'No default WordPress content found to delete.', 'one-click-site-setup' );
			}
		}

		// 5. Create sample pages.
		if ( ! empty( $_POST['ocss_create_sample_pages'] ) ) {
			$created = $this->create_sample_pages();
			$results[] = sprintf(
				/* translators: %d: number of pages created */
				_n(
					'Created %d sample page.',
					'Created %d sample pages.',
					$created,
					'one-click-site-setup'
				),
				$created
			);
		}

		// 6. Discourage search engines (useful while setting up).
		if ( ! empty( $_POST['ocss_discourage_search_engines'] ) ) {
			update_option( 'blog_public', '0' );
			$results[] = __( 'Search engine visibility turned off (site is private).', 'one-click-site-setup' );
		}

		// Store results for display.
		set_transient( 'ocss_setup_results', $results, 60 );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'one-click-site-setup',
					'ocss_done' => '1',
				),
				admin_url( 'tools.php' )
			)
		);
		exit;
	}

	/**
	 * Delete the default WordPress "Hello World" post, "Sample Page", and the
	 * default comment so new installations start clean.
	 *
	 * @return int Number of items deleted.
	 */
	private function delete_default_content() {
		$deleted = 0;

		// Default post (ID 1 – "Hello world!").
		$default_post = get_post( 1 );
		if ( $default_post && 'Hello world!' === $default_post->post_title ) {
			wp_delete_post( 1, true );
			++$deleted;
		}

		// Default page (ID 2 – "Sample Page").
		$default_page = get_post( 2 );
		if ( $default_page && 'Sample Page' === $default_page->post_title ) {
			wp_delete_post( 2, true );
			++$deleted;
		}

		// Default comment (ID 1).
		$default_comment = get_comment( 1 );
		if ( $default_comment ) {
			wp_delete_comment( 1, true );
			++$deleted;
		}

		return $deleted;
	}

	/**
	 * Create a standard set of starter pages (Home, About, Contact, Blog).
	 *
	 * @return int Number of pages created.
	 */
	private function create_sample_pages() {
		$pages = array(
			array(
				'title'   => __( 'Home', 'one-click-site-setup' ),
				'content' => __( 'Welcome to your new website! Edit this page to get started.', 'one-click-site-setup' ),
			),
			array(
				'title'   => __( 'About', 'one-click-site-setup' ),
				'content' => __( 'Tell visitors about yourself or your organisation.', 'one-click-site-setup' ),
			),
			array(
				'title'   => __( 'Contact', 'one-click-site-setup' ),
				'content' => __( 'Get in touch with us.', 'one-click-site-setup' ),
			),
			array(
				'title'   => __( 'Blog', 'one-click-site-setup' ),
				'content' => '',
			),
		);

		$created = 0;
		foreach ( $pages as $page_data ) {
			// Skip if a page with the same title already exists.
			$existing_query = new WP_Query(
				array(
					'post_type'              => 'page',
					'title'                  => $page_data['title'],
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			if ( $existing_query->have_posts() ) {
				continue;
			}
			$page_id = wp_insert_post(
				array(
					'post_title'   => $page_data['title'],
					'post_content' => $page_data['content'],
					'post_status'  => 'publish',
					'post_type'    => 'page',
					'post_author'  => get_current_user_id(),
				)
			);
			if ( $page_id && ! is_wp_error( $page_id ) ) {
				++$created;

				// Set "Home" as the static front page.
				if ( __( 'Home', 'one-click-site-setup' ) === $page_data['title'] ) {
					update_option( 'show_on_front', 'page' );
					update_option( 'page_on_front', $page_id );
				}

				// Set "Blog" as the posts page.
				if ( __( 'Blog', 'one-click-site-setup' ) === $page_data['title'] ) {
					update_option( 'page_for_posts', $page_id );
				}
			}
		}

		return $created;
	}

	/**
	 * Render the admin settings/setup page.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$results = array();
		if ( isset( $_GET['ocss_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$results = get_transient( 'ocss_setup_results' );
			delete_transient( 'ocss_setup_results' );
		}

		$timezones          = timezone_identifiers_list();
		$current_timezone   = get_option( 'timezone_string', 'UTC' );
		$current_title      = get_option( 'blogname', '' );
		$current_tagline    = get_option( 'blogdescription', '' );
		$allowed_permalinks = array(
			'/%postname%/'                => __( 'Post name (recommended)', 'one-click-site-setup' ),
			'/%year%/%monthnum%/%day%/%postname%/' => __( 'Day and name', 'one-click-site-setup' ),
			'/%year%/%monthnum%/%postname%/'      => __( 'Month and name', 'one-click-site-setup' ),
			''                            => __( 'Plain', 'one-click-site-setup' ),
			'/%category%/%postname%/'     => __( 'Category and name', 'one-click-site-setup' ),
		);
		?>
		<div class="wrap ocss-wrap">
			<h1><?php esc_html_e( 'One-Click Site Setup', 'one-click-site-setup' ); ?></h1>
			<p class="ocss-intro">
				<?php esc_html_e( 'Configure your new WordPress installation quickly. Fill in the options below and click "Run Setup" to apply them all at once.', 'one-click-site-setup' ); ?>
			</p>

			<?php if ( ! empty( $results ) ) : ?>
				<div class="notice notice-success ocss-results">
					<p><strong><?php esc_html_e( 'Setup complete! Here is what was done:', 'one-click-site-setup' ); ?></strong></p>
					<ul>
						<?php foreach ( $results as $result ) : ?>
							<li><?php echo esc_html( $result ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<form method="post" action="">
				<?php wp_nonce_field( 'ocss_run_setup_action', 'ocss_nonce' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="ocss_site_title"><?php esc_html_e( 'Site Title', 'one-click-site-setup' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="ocss_site_title"
								name="ocss_site_title"
								value="<?php echo esc_attr( $current_title ); ?>"
								class="regular-text"
							/>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="ocss_tagline"><?php esc_html_e( 'Tagline', 'one-click-site-setup' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="ocss_tagline"
								name="ocss_tagline"
								value="<?php echo esc_attr( $current_tagline ); ?>"
								class="regular-text"
							/>
							<p class="description"><?php esc_html_e( 'In a few words, explain what this site is about.', 'one-click-site-setup' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="ocss_timezone"><?php esc_html_e( 'Timezone', 'one-click-site-setup' ); ?></label>
						</th>
						<td>
							<select id="ocss_timezone" name="ocss_timezone">
								<?php foreach ( $timezones as $tz ) : ?>
									<option value="<?php echo esc_attr( $tz ); ?>" <?php selected( $tz, $current_timezone ); ?>>
										<?php echo esc_html( $tz ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="ocss_permalink"><?php esc_html_e( 'Permalink Structure', 'one-click-site-setup' ); ?></label>
						</th>
						<td>
							<select id="ocss_permalink" name="ocss_permalink">
								<?php foreach ( $allowed_permalinks as $structure => $label ) : ?>
									<option value="<?php echo esc_attr( $structure ); ?>">
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Default Content', 'one-click-site-setup' ); ?></th>
						<td>
							<fieldset>
								<label>
									<input type="checkbox" name="ocss_delete_default_content" value="1" checked />
									<?php esc_html_e( 'Delete default "Hello World" post, "Sample Page", and default comment', 'one-click-site-setup' ); ?>
								</label>
								<br />
								<label>
									<input type="checkbox" name="ocss_create_sample_pages" value="1" checked />
									<?php esc_html_e( 'Create starter pages: Home, About, Contact, Blog', 'one-click-site-setup' ); ?>
								</label>
							</fieldset>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Search Engine Visibility', 'one-click-site-setup' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="ocss_discourage_search_engines" value="1" />
								<?php esc_html_e( 'Discourage search engines while site is under construction', 'one-click-site-setup' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<p class="submit">
					<button type="submit" name="ocss_run_setup" value="1" class="button button-primary button-hero">
						<?php esc_html_e( 'Run Setup', 'one-click-site-setup' ); ?>
					</button>
				</p>
			</form>
		</div>
		<?php
	}
}

One_Click_Site_Setup::get_instance();
