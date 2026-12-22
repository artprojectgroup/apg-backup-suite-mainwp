<?php
/**
 * Uninstall: remove the data this extension stored for every child site.
 *
 * MainWP may already be inactive here, so its API is not used: the rows are deleted
 * straight from MainWP's per-site options table, if that table exists. If APG Backup Suite was
 * the primary backup system, MainWP goes back to having none instead of pointing at one that is gone.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete the stored website options of one blog.
 *
 * @return void
 */
function apgbmwp_uninstall_site() {
	global $wpdb;
	$table = $wpdb->prefix . 'mainwp_wp_options';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of a table owned by MainWP; nothing to cache.
	if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Same as above.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE name = %s', $table, 'apg_backup_data' ) );

	if ( 'apg-backup-suite' === get_option( 'mainwp_primaryBackup' ) ) {
		update_option( 'mainwp_primaryBackup', '' );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Same as above.
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET primary_backup_method = %s WHERE primary_backup_method = %s', $wpdb->prefix . 'mainwp_wp', 'global', 'apg-backup-suite' ) );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0, // Every site, not WordPress's first 100.
		)
	) as $apgbmwp_blog_id ) {
		switch_to_blog( $apgbmwp_blog_id );
		apgbmwp_uninstall_site();
		restore_current_blog();
	}
} else {
	apgbmwp_uninstall_site();
}
