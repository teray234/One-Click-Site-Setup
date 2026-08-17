<?php
/**
 * Uninstall cleanup.
 *
 * @package OneClickSiteSetup
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$users = get_users(
	array(
		'fields' => 'ids',
	)
);

foreach ( $users as $user_id ) {
	delete_transient( 'ocss_result_' . (int) $user_id );
}
