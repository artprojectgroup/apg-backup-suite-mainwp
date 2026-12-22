<?php
/**
 * Every call into MainWP lives here: sites, website options and child requests.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

// All filters applied in this file are the public API of the MainWP Dashboard, so their names carry MainWP's prefix.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/**
 * Thin adapter over the MainWP Dashboard extension API.
 */
class APGBMWP_MainWP {

	/**
	 * Sites visible to the current user, with their stored APG Backup Suite data.
	 *
	 * @return array<int,array{id:int, name:string, url:string, data:array|null}>
	 */
	public static function sites() {
		$key = APGBMWP_Plugin::instance()->child_key();
		if ( ! $key ) {
			return array();
		}
		$sql = apply_filters(
			'mainwp_getsqlwebsites_for_current_user',
			false,
			APGBMWP_FILE,
			$key,
			array(
				'extra_view' => array( 'favi_icon', APGBMWP_OPTION ),
				'order_by'   => 'wp.name',
			)
		);
		if ( empty( $sql ) || ! is_string( $sql ) ) {
			return array();
		}
		$result = apply_filters( 'mainwp_db_query', false, $sql );
		$sites  = array();
		while ( $result ) {
			$website = apply_filters( 'mainwp_db_fetch_object', false, $result );
			if ( ! is_object( $website ) || empty( $website->id ) ) {
				break;
			}
			$sites[] = self::site_entry( $website );
		}
		if ( $result ) {
			apply_filters( 'mainwp_db_free_result', false, $result );
		}
		return $sites;
	}

	/**
	 * One site the current user can see.
	 *
	 * @param int $site_id Site ID.
	 * @return array{id:int, name:string, url:string, data:array|null}|null
	 */
	public static function site( $site_id ) {
		$key     = APGBMWP_Plugin::instance()->child_key();
		$site_id = absint( $site_id );
		if ( ! $key || ! $site_id ) {
			return null;
		}
		$websites = apply_filters( 'mainwp_getdbsites', APGBMWP_FILE, $key, array( $site_id ), array() );
		if ( ! is_array( $websites ) || empty( $websites ) ) {
			return null;
		}
		$website = current( $websites );
		if ( ! is_object( $website ) || (int) $website->id !== $site_id ) {
			return null;
		}
		return self::site_entry( $website );
	}

	/**
	 * Read the stored data of a website.
	 *
	 * @param object|array|int $website Website row or ID.
	 * @return array|null
	 */
	public static function get_data( $website ) {
		return APGBMWP_Data::from_stored( self::get_stored( $website ) );
	}

	/**
	 * What is stored for a website, as stored: null or '' when it never synced since the extension
	 * was installed, which «not installed» (stored too) must not be mistaken for.
	 *
	 * @param object|array|int $website Website row or ID.
	 * @return mixed
	 */
	public static function get_stored( $website ) {
		$stored = null;
		if ( is_object( $website ) && property_exists( $website, APGBMWP_OPTION ) ) {
			$stored = $website->{APGBMWP_OPTION};
		} elseif ( is_array( $website ) && array_key_exists( APGBMWP_OPTION, $website ) ) {
			$stored = $website[ APGBMWP_OPTION ];
		} else {
			$stored = apply_filters( 'mainwp_getwebsiteoptions', false, $website, APGBMWP_OPTION );
		}
		return $stored;
	}

	/**
	 * Store the data of a website (null: APG Backup Suite not reported).
	 *
	 * @param object|int $website Website row or ID.
	 * @param array|null $data    Normalized data.
	 * @return void
	 */
	public static function save_data( $website, $data ) {
		APGBMWP_Primary::store_last_backup( is_object( $website ) ? $website->id : $website, $data );
		$json = wp_json_encode( APGBMWP_Data::to_stored( $data, time() ) );
		if ( false === $json ) {
			return;
		}
		$db = '\\MainWP\\Dashboard\\MainWP_DB';
		if ( class_exists( $db ) && method_exists( $db, 'instance' ) ) {
			$target = is_object( $website ) ? $website : absint( $website );
			$db::instance()->update_website_option( $target, APGBMWP_OPTION, $json );
			return;
		}
		apply_filters( 'mainwp_updatewebsiteoptions', false, $website, APGBMWP_OPTION, $json );
	}

	/**
	 * Send an action to the child site.
	 *
	 * @param int    $site_id Site ID.
	 * @param string $action  Validated action.
	 * @param array  $params  Validated parameters.
	 * @return array Normalized result.
	 */
	public static function call( $site_id, $action, $params ) {
		$key = APGBMWP_Plugin::instance()->child_key();
		if ( ! $key ) {
			return APGBMWP_Actions::result( false, 'connection_error', null, '' );
		}
		$post = array_merge( array( 'apg_backup_action' => $action ), $params );
		try {
			$information = apply_filters( 'mainwp_fetchurlauthed', APGBMWP_FILE, $key, absint( $site_id ), 'extra_execution', $post );
		} catch ( Exception $e ) {
			return APGBMWP_Actions::result( false, 'connection_error', null, APGBMWP_Data::label( $e->getMessage(), 300 ) );
		}
		return APGBMWP_Actions::normalize_response( $information );
	}

	/**
	 * Admin URL of the site page in the Dashboard.
	 *
	 * @param int $site_id Site ID.
	 * @return string
	 */
	public static function site_dashboard_url( $site_id ) {
		return add_query_arg(
			array(
				'page'      => 'managesites',
				'dashboard' => absint( $site_id ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Build the site entry used across the extension.
	 *
	 * @param object $website Website row.
	 * @return array
	 */
	private static function site_entry( $website ) {
		return array(
			'id'     => (int) $website->id,
			'name'   => isset( $website->name ) ? (string) $website->name : '',
			'url'    => isset( $website->url ) ? (string) $website->url : '',
			'data'   => self::get_data( $website ),
			'synced' => ! empty( self::get_stored( $website ) ),
		);
	}
}
