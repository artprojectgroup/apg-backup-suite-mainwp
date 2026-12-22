<?php
/**
 * Remote actions: whitelist, parameter validation, eligibility and response normalization.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pure rules about which action can be sent to which site, and with which parameters.
 */
class APGBMWP_Actions {

	/**
	 * What a backup can hold.
	 *
	 * @var string[]
	 */
	const WHAT = array( 'full', 'files', 'db' );

	/**
	 * Action definitions.
	 *
	 * - params:  parameter name => allowed values.
	 * - pro:     only the full version of APG Backup Suite, with its license, accepts it.
	 * - changes: a successful run changes the child state, so the stored status is refreshed.
	 *
	 * Nothing restores from the Dashboard: there is no such action, on purpose.
	 *
	 * @return array
	 */
	public static function definitions() {
		return array(
			'status'      => array(
				'params'  => array(),
				'pro'     => false,
				'changes' => false,
			),
			'backup_now'  => array(
				'params'  => array( 'what' => self::WHAT ),
				'pro'     => false,
				'changes' => true,
			),
			'cancel'      => array(
				'params'  => array(),
				'pro'     => false,
				'changes' => true,
			),
			'list'        => array(
				'params'  => array(),
				'pro'     => false,
				'changes' => false,
			),
			'test_latest' => array(
				'params'  => array(),
				'pro'     => true,
				'changes' => true,
			),
		);
	}

	/**
	 * Whether an action name is in the whitelist.
	 *
	 * @param mixed $action Action name.
	 * @return bool
	 */
	public static function exists( $action ) {
		return is_string( $action ) && array_key_exists( $action, self::definitions() );
	}

	/**
	 * Whether a successful run of the action changes the child state.
	 *
	 * @param string $action Action name.
	 * @return bool
	 */
	public static function changes_state( $action ) {
		$definitions = self::definitions();
		return isset( $definitions[ $action ] ) && $definitions[ $action ]['changes'];
	}

	/**
	 * Validate an action request against the whitelist.
	 *
	 * Unknown parameters are dropped; every declared parameter is required.
	 *
	 * @param mixed $action Action name.
	 * @param mixed $params Raw parameters.
	 * @return array{ok:bool, code:string, params:array}
	 */
	public static function validate( $action, $params ) {
		if ( ! self::exists( $action ) ) {
			return array(
				'ok'     => false,
				'code'   => 'unknown_action',
				'params' => array(),
			);
		}
		$params      = is_array( $params ) ? $params : array();
		$definitions = self::definitions();
		$clean       = array();

		foreach ( $definitions[ $action ]['params'] as $name => $allowed ) {
			$value = isset( $params[ $name ] ) && is_string( $params[ $name ] ) ? $params[ $name ] : '';
			if ( ! in_array( $value, $allowed, true ) ) {
				return array(
					'ok'     => false,
					'code'   => 'invalid_params',
					'params' => array(),
				);
			}
			$clean[ $name ] = $value;
		}

		return array(
			'ok'     => true,
			'code'   => '',
			'params' => $clean,
		);
	}

	/**
	 * Decide, from the stored data only, whether a site can receive an action.
	 *
	 * Used to skip sites in bulk runs without a network round trip. `status` is always eligible:
	 * it is the way to refresh a stale record. The child repeats every check.
	 *
	 * @param string     $action Validated action name.
	 * @param array      $params Validated parameters.
	 * @param array|null $data   Normalized stored data (null: not installed or never synced).
	 * @return array{eligible:bool, code:string}
	 */
	public static function eligibility( $action, $params, $data ) {
		if ( 'status' === $action ) {
			return self::verdict( true, '' );
		}
		if ( ! is_array( $data ) ) {
			return self::verdict( false, 'not_installed' );
		}
		$definitions = self::definitions();
		if ( ! isset( $definitions[ $action ] ) ) {
			return self::verdict( false, 'unknown_action' );
		}
		if ( $definitions[ $action ]['pro'] && empty( $data['complete'] ) ) {
			return self::verdict( false, 'pro_required' );
		}
		if ( is_array( $data['actions'] ) && ! in_array( $action, $data['actions'], true ) ) {
			return self::verdict( false, $definitions[ $action ]['pro'] ? 'pro_required' : 'unknown_action' );
		}
		if ( in_array( $action, array( 'backup_now', 'test_latest' ), true ) && ! empty( $data['busy'] ) ) {
			return self::verdict( false, 'already_running' );
		}
		if ( 'cancel' === $action && empty( $data['busy'] ) ) {
			return self::verdict( false, 'nothing_running' );
		}
		if ( 'test_latest' === $action && empty( $data['count'] ) ) {
			return self::verdict( false, 'no_backups' );
		}
		return self::verdict( true, '' );
	}

	/**
	 * Normalize what `mainwp_fetchurlauthed` returned for an action.
	 *
	 * @param mixed $information Raw return value.
	 * @return array{ok:bool, code:string, data:mixed, message:string}
	 */
	public static function normalize_response( $information ) {
		if ( ! is_array( $information ) ) {
			return self::result( false, 'connection_error', null, '' );
		}
		if ( isset( $information['error'] ) ) {
			$message = is_scalar( $information['error'] ) ? APGBMWP_Data::label( $information['error'], 300 ) : '';
			return self::result( false, 'connection_error', null, $message );
		}
		if ( ! array_key_exists( 'apg_backup', $information ) ) {
			return self::result( false, 'not_installed', null, '' );
		}
		$reply = $information['apg_backup'];
		if ( ! is_array( $reply ) ) {
			return self::result( false, 'failed', null, '' );
		}

		$ok      = isset( $reply['ok'] ) && true === APGBMWP_Data::to_bool_or_null( $reply['ok'] );
		$code    = isset( $reply['code'] ) && is_string( $reply['code'] ) ? APGBMWP_Data::key( $reply['code'] ) : '';
		$message = isset( $reply['message'] ) && is_scalar( $reply['message'] ) ? APGBMWP_Data::label( $reply['message'], 300 ) : '';
		$data    = array_key_exists( 'data', $reply ) ? $reply['data'] : null;

		if ( ! $ok && '' === $code ) {
			$code = 'failed';
		}
		if ( $ok && '' === $code ) {
			$code = 'ok';
		}
		return self::result( $ok, $code, $data, $message );
	}

	/**
	 * Human message for a result code.
	 *
	 * @param string $code Result code.
	 * @return string
	 */
	public static function message( $code ) {
		switch ( $code ) {
			case 'ok':
				return __( 'Done.', 'apg-backup-suite-mainwp' );
			case 'not_installed':
				return __( 'APG Backup Suite is not installed or active on this site, or it does not answer MainWP yet.', 'apg-backup-suite-mainwp' );
			case 'unknown_action':
				return __( 'The site does not recognize this action. Update APG Backup Suite on the site.', 'apg-backup-suite-mainwp' );
			case 'pro_required':
				return __( 'This action needs the full version of APG Backup Suite with an active license on the site.', 'apg-backup-suite-mainwp' );
			case 'not_allowed':
				return __( 'The site does not allow this action right now.', 'apg-backup-suite-mainwp' );
			case 'already_running':
				return __( 'A backup or a restore is already running on the site.', 'apg-backup-suite-mainwp' );
			case 'nothing_running':
				return __( 'Nothing is running on the site.', 'apg-backup-suite-mainwp' );
			case 'no_destination':
				return __( 'The site has no destination for its backups yet.', 'apg-backup-suite-mainwp' );
			case 'no_backups':
				return __( 'The site has no backups yet.', 'apg-backup-suite-mainwp' );
			case 'invalid_params':
				return __( 'Invalid parameters.', 'apg-backup-suite-mainwp' );
			case 'connection_error':
				return __( 'The site could not be reached.', 'apg-backup-suite-mainwp' );
			case 'forbidden':
				return __( 'You are not allowed to do this.', 'apg-backup-suite-mainwp' );
			case 'site_not_found':
				return __( 'Site not found.', 'apg-backup-suite-mainwp' );
			default:
				return __( 'The action failed on the site.', 'apg-backup-suite-mainwp' );
		}
	}

	/**
	 * Build an eligibility verdict.
	 *
	 * @param bool   $eligible Eligible.
	 * @param string $code     Reason code.
	 * @return array
	 */
	private static function verdict( $eligible, $code ) {
		return array(
			'eligible' => $eligible,
			'code'     => $code,
		);
	}

	/**
	 * Build a normalized result.
	 *
	 * @param bool   $ok      Success.
	 * @param string $code    Code.
	 * @param mixed  $data    Data.
	 * @param string $message Message.
	 * @return array
	 */
	public static function result( $ok, $code, $data, $message ) {
		return array(
			'ok'      => (bool) $ok,
			'code'    => (string) $code,
			'data'    => $data,
			'message' => (string) $message,
		);
	}
}
