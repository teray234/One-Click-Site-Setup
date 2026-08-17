<?php
/**
 * Destructive cleanup and permalink setup.
 *
 * @package OneClickSiteSetup
 */

namespace OneClickSiteSetup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deletes default content/plugins and enables pretty permalinks.
 */
class Runner {

	/**
	 * Default pretty permalink structure.
	 */
	const PERMALINK_STRUCTURE = '/%postname%/';

	/**
	 * Run the full setup sequence.
	 *
	 * @return array<string, mixed>
	 */
	public function run(): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return array();
		}

		return array(
			'comments'   => $this->delete_comments(),
			'posts'      => $this->delete_posts( 'post' ),
			'pages'      => $this->delete_posts( 'page' ),
			'plugins'    => $this->delete_other_plugins(),
			'permalinks' => $this->setup_permalinks(),
		);
	}

	/**
	 * Permanently delete every comment.
	 */
	private function delete_comments(): int {
		$comments = get_comments(
			array(
				'status' => array( 'approve', 'hold', 'spam', 'trash', 'post-trashed' ),
				'fields' => 'ids',
			)
		);

		if ( empty( $comments ) ) {
			return 0;
		}

		$deleted = 0;
		foreach ( $comments as $comment_id ) {
			if ( wp_delete_comment( (int) $comment_id, true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Permanently delete every post of a given type.
	 *
	 * @param string $post_type Post type slug.
	 */
	private function delete_posts( string $post_type ): int {
		$ids = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => array( 'publish', 'pending', 'draft', 'auto-draft', 'future', 'private', 'inherit', 'trash' ),
				'numberposts'            => -1,
				'fields'                 => 'ids',
				'nopaging'               => true,
				'suppress_filters'       => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$deleted = 0;
		foreach ( $ids as $post_id ) {
			if ( wp_delete_post( (int) $post_id, true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Deactivate and delete every plugin except this one.
	 *
	 * @return array{deleted: int, errors: array<int, string>}
	 */
	private function delete_other_plugins(): array {
		$report = array(
			'deleted' => 0,
			'errors'  => array(),
		);

		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			$report['errors'][] = __( 'Plugin files could not be deleted because file modifications are disabled.', 'one-click-site-setup' );
			return $report;
		}

		if ( is_multisite() && ! current_user_can( 'delete_plugins' ) ) {
			$report['errors'][] = __( 'Plugin files were not deleted because network plugin deletion is not allowed.', 'one-click-site-setup' );
			return $report;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! function_exists( 'delete_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$plugins   = get_plugins();
		$protected = $this->protected_plugins();
		$to_delete = array();

		foreach ( array_keys( $plugins ) as $plugin_file ) {
			if ( in_array( $plugin_file, $protected, true ) ) {
				continue;
			}
			$to_delete[] = $plugin_file;
		}

		if ( empty( $to_delete ) ) {
			return $report;
		}

		deactivate_plugins( $to_delete, true );

		$result = delete_plugins( $to_delete );

		if ( is_wp_error( $result ) ) {
			$report['errors'][] = $result->get_error_message();
			return $report;
		}

		if ( false === $result || null === $result ) {
			$report['errors'][] = __( 'WordPress could not delete plugin files. Check directory permissions.', 'one-click-site-setup' );
			return $report;
		}

		$report['deleted'] = count( $to_delete );

		return $report;
	}

	/**
	 * Enable pretty permalinks and flush rewrite rules.
	 *
	 * @return array{success: bool, structure: string}
	 */
	private function setup_permalinks(): array {
		$structure = $this->permalink_structure();

		global $wp_rewrite;

		if ( ! $wp_rewrite instanceof \WP_Rewrite ) {
			return array(
				'success'   => false,
				'structure' => $structure,
			);
		}

		$wp_rewrite->set_permalink_structure( $structure );

		if ( function_exists( 'save_mod_rewrite_rules' ) ) {
			save_mod_rewrite_rules();
		} else {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
			if ( function_exists( 'save_mod_rewrite_rules' ) ) {
				save_mod_rewrite_rules();
			}
		}

		flush_rewrite_rules( true );

		$saved = (string) get_option( 'permalink_structure' );

		return array(
			'success'   => $saved === $structure,
			'structure' => $saved ? $saved : $structure,
		);
	}

	/**
	 * Plugins that must never be deleted.
	 *
	 * @return array<int, string>
	 */
	private function protected_plugins(): array {
		$protected = array( OCSS_PLUGIN_BASENAME );

		/**
		 * Filter the list of plugin basenames that one-click setup will not delete.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int, string> $protected Plugin basenames relative to wp-content/plugins.
		 */
		$filtered = apply_filters( 'one_click_site_setup_protected_plugins', $protected );

		if ( ! is_array( $filtered ) ) {
			return $protected;
		}

		return array_values( array_unique( array_map( 'strval', $filtered ) ) );
	}

	/**
	 * Permalink structure to apply.
	 */
	private function permalink_structure(): string {
		/**
		 * Filter the permalink structure applied during one-click setup.
		 *
		 * @since 1.0.0
		 *
		 * @param string $structure Permalink tag string.
		 */
		$structure = apply_filters( 'one_click_site_setup_permalink_structure', self::PERMALINK_STRUCTURE );

		return is_string( $structure ) && '' !== $structure ? $structure : self::PERMALINK_STRUCTURE;
	}
}
