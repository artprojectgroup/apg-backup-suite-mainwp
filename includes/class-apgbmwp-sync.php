<?php
/**
 * Sync: ask each child for its APG Backup Suite data and store what comes back.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sync hooks.
 */
class APGBMWP_Sync {

	/**
	 * Register the hooks. They run during cron syncs too, so they do not depend on the user.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'mainwp_sync_others_data', array( __CLASS__, 'sync_others_data' ), 10, 2 );
		add_action( 'mainwp_site_synced', array( __CLASS__, 'site_synced' ), 10, 2 );
	}

	/**
	 * Ask the child for the APG Backup Suite block.
	 *
	 * @param mixed  $others_data Data sent with the sync request.
	 * @param object $website     Website.
	 * @return array
	 */
	public static function sync_others_data( $others_data, $website = null ) {
		if ( ! is_array( $others_data ) ) {
			$others_data = array();
		}
		$others_data['apg_backup'] = 1;
		return $others_data;
	}

	/**
	 * Store the block returned by the child.
	 *
	 * The action receives a copy of `$information`, so removing the key here would change
	 * nothing for other listeners (Cache Control's unset() has no effect either); the key is
	 * left alone.
	 *
	 * @param object $website     Website.
	 * @param mixed  $information Child reply.
	 * @return void
	 */
	public static function site_synced( $website, $information = array() ) {
		if ( ! is_object( $website ) || empty( $website->id ) || ! is_array( $information ) ) {
			return;
		}

		if ( ! array_key_exists( 'apg_backup', $information ) ) {
			// The child only answers when "othersData" is part of the sync. If the Dashboard
			// was told not to sync it, a missing key says nothing about APG Backup Suite.
			if ( self::others_data_synced( get_option( 'mainwp_settings_sync_data' ) ) ) {
				APGBMWP_MainWP::save_data( $website, null );
			}
			return;
		}

		$data = APGBMWP_Data::normalize( $information['apg_backup'] );
		if ( null === $data ) {
			// Unreadable block: keep the last good record instead of wiping it.
			return;
		}
		APGBMWP_MainWP::save_data( $website, $data );
	}

	/**
	 * Whether the Dashboard includes "othersData" in its syncs.
	 *
	 * @param mixed $setting Value of the `mainwp_settings_sync_data` option (JSON or false).
	 * @return bool
	 */
	public static function others_data_synced( $setting ) {
		if ( ! is_string( $setting ) || '' === $setting ) {
			return true;
		}
		$list = json_decode( $setting, true );
		if ( ! is_array( $list ) || ! array_key_exists( 'othersData', $list ) ) {
			return true;
		}
		return 1 === (int) $list['othersData'];
	}
}
