<?php
/**
 * Runs one action on one site: validation, eligibility, request and refresh of the stored data.
 *
 * Shared by the AJAX endpoint (page, widget, Manage Sites bulk actions) and the abilities.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Action runner.
 */
class APGBMWP_Service {

	/**
	 * Run an action on a site the caller is already allowed to act on.
	 *
	 * @param int    $site_id    Site ID.
	 * @param string $action     Requested action.
	 * @param array  $raw_params Raw parameters.
	 * @return array Normalized result plus `skipped` (bool) and `row` (array|null).
	 */
	public static function run( $site_id, $action, $raw_params ) {
		$site = APGBMWP_MainWP::site( $site_id );
		if ( null === $site ) {
			return self::finish( APGBMWP_Actions::result( false, 'site_not_found', null, '' ), null, false );
		}

		$valid = APGBMWP_Actions::validate( $action, $raw_params );
		if ( ! $valid['ok'] ) {
			return self::finish( APGBMWP_Actions::result( false, $valid['code'], null, '' ), $site, true );
		}
		$params = $valid['params'];

		$verdict = APGBMWP_Actions::eligibility( $action, $params, $site['data'] );
		if ( ! $verdict['eligible'] ) {
			return self::finish( APGBMWP_Actions::result( false, $verdict['code'], null, '' ), $site, true );
		}

		$result = APGBMWP_MainWP::call( $site['id'], $action, $params );

		if ( 'not_installed' === $result['code'] ) {
			APGBMWP_MainWP::save_data( $site['id'], null );
			$site['data'] = null;
		} elseif ( 'status' === $action && $result['ok'] ) {
			$fresh = self::store_status( $site['id'], $result['data'] );
			if ( null === $fresh ) {
				// A reply the extension cannot read never overwrites the last good record.
				$result = APGBMWP_Actions::result( false, 'failed', null, '' );
			} else {
				$site['data'] = $fresh;
			}
		} elseif ( APGBMWP_Actions::changes_state( $action ) || in_array( $result['code'], array( 'already_running', 'nothing_running' ), true ) ) {
			// After a change, or when the stored record was wrong about a running job, read the
			// site again so the row shows what it is doing now.
			$refresh = APGBMWP_MainWP::call( $site['id'], 'status', array() );
			if ( $refresh['ok'] ) {
				$fresh = self::store_status( $site['id'], $refresh['data'] );
				if ( null !== $fresh ) {
					$site['data'] = $fresh;
				}
			}
		}

		if ( 'list' === $action && $result['ok'] ) {
			$result['data'] = APGBMWP_Data::normalize_list( $result['data'] );
		} elseif ( 'status' === $action && $result['ok'] ) {
			$result['data'] = $site['data'];
		} else {
			// Only `status` and `list` carry data the Dashboard uses.
			$result['data'] = null;
		}

		return self::finish( $result, $site, false );
	}

	/**
	 * Normalize and store the data of a `status` reply.
	 *
	 * @param int   $site_id Site ID.
	 * @param mixed $raw     Raw data.
	 * @return array|null
	 */
	private static function store_status( $site_id, $raw ) {
		$data = APGBMWP_Data::normalize( $raw );
		if ( null !== $data ) {
			APGBMWP_MainWP::save_data( $site_id, $data );
			$data['synced_at'] = time();
		}
		return $data;
	}

	/**
	 * Complete the result with the message, the skip flag and the refreshed row.
	 *
	 * @param array      $result  Normalized result.
	 * @param array|null $site    Site entry.
	 * @param bool       $skipped Whether the site was skipped without contacting it.
	 * @return array
	 */
	private static function finish( $result, $site, $skipped ) {
		if ( '' === $result['message'] ) {
			$result['message'] = APGBMWP_Actions::message( $result['ok'] ? 'ok' : $result['code'] );
		}
		$result['skipped'] = $skipped;
		$result['row']     = is_array( $site ) ? APGBMWP_Format::row( $site['id'], $site['name'], $site['url'], $site['data'], time() ) : null;
		return $result;
	}
}
