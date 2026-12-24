<?php
/**
 * Normalization of the APG Backup Suite data reported by each child site.
 *
 * Everything that arrives from a child site is untrusted: this class turns the raw
 * `apg_backup` array (sync or `status` action) into a closed, typed structure, and is the
 * only place that decides what a missing or malformed value becomes.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pure helpers (no WordPress or MainWP calls besides sanitizers) so they can be unit tested.
 */
class APGBMWP_Data {

	/**
	 * Highest protocol schema this extension understands.
	 *
	 * @var int
	 */
	const SCHEMA = 1;

	/**
	 * Maximum length kept for short labels sent by the child.
	 *
	 * @var int
	 */
	const LABEL_MAX = 100;

	/**
	 * Maximum length kept for longer texts (warnings, errors, progress).
	 *
	 * @var int
	 */
	const TEXT_MAX = 300;

	/**
	 * Maximum number of destinations, warnings and backups kept.
	 *
	 * @var int
	 */
	const LIST_MAX = 100;

	/**
	 * Parts a backup can hold.
	 *
	 * @var string[]
	 */
	const PARTS = array( 'database', 'uploads', 'plugins', 'themes', 'rest' );

	/**
	 * States of a finished job.
	 *
	 * @var string[]
	 */
	const JOB_STATES = array( 'done', 'failed', 'cancelled' );

	/**
	 * Jobs that do not protect nor change the website: one that fails leaves its backups as they
	 * were, so the site is not failing (seen with the conversion of an old backup of UpdraftPlus
	 * whose password was missing). A type this version does not know counts as serious.
	 *
	 * @var string[]
	 */
	const SIDE_JOBS = array( 'convert', 'export', 'fetch', 'free', 'staging' );

	/**
	 * Levels of a warning.
	 *
	 * @var string[]
	 */
	const HEALTH_LEVELS = array( 'critical', 'recommended' );

	/**
	 * Default (empty) normalized structure.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'schema'       => self::SCHEMA,
			'version'      => '',
			'complete'     => false,
			'busy'         => false,
			'running'      => null,
			'last_backup'  => null,
			'last_job'     => null,
			'next'         => null,
			'every'        => array(
				'files' => 0,
				'db'    => 0,
			),
			'count'        => 0,
			'kept'         => 0,
			'destinations' => array(),
			'health'       => array(),
			'space'        => 0,
			'last_test'    => null,
			'actions'      => null,
		);
	}

	/**
	 * Normalize the raw array sent by a child site.
	 *
	 * Returns null when the payload cannot be trusted at all (not an array, or a schema that is
	 * not a positive integer). A missing schema is read as schema 1. A newer schema is accepted:
	 * later schemas only add keys, so the known ones are still read and the unknown ones dropped.
	 *
	 * @param mixed $raw Raw value.
	 * @return array|null
	 */
	public static function normalize( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$schema = self::SCHEMA;
		if ( array_key_exists( 'schema', $raw ) ) {
			$schema = self::to_int( $raw['schema'] );
			if ( null === $schema || $schema < 1 ) {
				return null;
			}
		}

		$data             = self::defaults();
		$data['schema']   = $schema;
		$data['version']  = isset( $raw['version'] ) ? self::label( $raw['version'], 30 ) : '';
		$data['complete'] = true === self::to_bool_or_null( isset( $raw['complete'] ) ? $raw['complete'] : false );
		$data['busy']     = true === self::to_bool_or_null( isset( $raw['busy'] ) ? $raw['busy'] : false );
		$data['next']     = self::to_timestamp( isset( $raw['next'] ) ? $raw['next'] : null );
		$data['count']    = self::to_non_negative_int( isset( $raw['count'] ) ? $raw['count'] : 0 );
		$data['kept']     = self::to_non_negative_int( isset( $raw['kept'] ) ? $raw['kept'] : 0 );
		$data['space']    = self::to_non_negative_int( isset( $raw['space'] ) ? $raw['space'] : 0 );

		if ( $data['busy'] && isset( $raw['running'] ) && is_array( $raw['running'] ) ) {
			$data['running'] = array(
				'type'    => self::key( isset( $raw['running']['type'] ) ? $raw['running']['type'] : '' ),
				'phase'   => self::key( isset( $raw['running']['phase'] ) ? $raw['running']['phase'] : '' ),
				'started' => self::to_timestamp( isset( $raw['running']['started'] ) ? $raw['running']['started'] : null ),
				'text'    => self::label( isset( $raw['running']['text'] ) ? $raw['running']['text'] : '', self::TEXT_MAX ),
			);
		}

		if ( isset( $raw['last_backup'] ) && is_array( $raw['last_backup'] ) ) {
			$time = self::to_timestamp( isset( $raw['last_backup']['time'] ) ? $raw['last_backup']['time'] : null );
			if ( null !== $time ) {
				$data['last_backup'] = array(
					'id'        => self::backup_id( isset( $raw['last_backup']['id'] ) ? $raw['last_backup']['id'] : '' ),
					'time'      => $time,
					'parts'     => self::parts( isset( $raw['last_backup']['parts'] ) ? $raw['last_backup']['parts'] : array() ),
					'bytes_new' => self::to_non_negative_int( isset( $raw['last_backup']['bytes_new'] ) ? $raw['last_backup']['bytes_new'] : 0 ),
					'note'      => self::label( isset( $raw['last_backup']['note'] ) ? $raw['last_backup']['note'] : '', 200 ),
				);
			}
		}

		if ( isset( $raw['last_job'] ) && is_array( $raw['last_job'] ) ) {
			$status = isset( $raw['last_job']['status'] ) && is_string( $raw['last_job']['status'] ) ? $raw['last_job']['status'] : '';
			if ( in_array( $status, self::JOB_STATES, true ) ) {
				$data['last_job'] = array(
					'type'     => self::key( isset( $raw['last_job']['type'] ) ? $raw['last_job']['type'] : '' ),
					'status'   => $status,
					'finished' => self::to_timestamp( isset( $raw['last_job']['finished'] ) ? $raw['last_job']['finished'] : null ),
					'error'    => self::label( isset( $raw['last_job']['error'] ) ? $raw['last_job']['error'] : '', self::TEXT_MAX ),
				);
			}
		}

		if ( isset( $raw['every'] ) && is_array( $raw['every'] ) ) {
			foreach ( array( 'files', 'db' ) as $part ) {
				$data['every'][ $part ] = self::to_non_negative_int( isset( $raw['every'][ $part ] ) ? $raw['every'][ $part ] : 0 );
			}
		}

		if ( isset( $raw['destinations'] ) && is_array( $raw['destinations'] ) ) {
			foreach ( $raw['destinations'] as $dest ) {
				if ( count( $data['destinations'] ) >= self::LIST_MAX ) {
					break;
				}
				if ( ! is_array( $dest ) ) {
					continue;
				}
				// Only these four keys are kept: a child that sent more (a configuration, a
				// secret) never gets it stored in the Dashboard.
				$data['destinations'][] = array(
					'name'    => self::label( isset( $dest['name'] ) ? $dest['name'] : '' ),
					'type'    => self::key( isset( $dest['type'] ) ? $dest['type'] : '' ),
					'label'   => self::label( isset( $dest['label'] ) ? $dest['label'] : '' ),
					'enabled' => true === self::to_bool_or_null( isset( $dest['enabled'] ) ? $dest['enabled'] : false ),
				);
			}
		}

		if ( isset( $raw['health'] ) && is_array( $raw['health'] ) ) {
			foreach ( $raw['health'] as $check ) {
				if ( count( $data['health'] ) >= self::LIST_MAX ) {
					break;
				}
				if ( ! is_array( $check ) || ! isset( $check['status'] ) || ! in_array( $check['status'], self::HEALTH_LEVELS, true ) ) {
					continue;
				}
				$data['health'][] = array(
					'label'       => self::label( isset( $check['label'] ) ? $check['label'] : '' ),
					'status'      => $check['status'],
					'description' => self::label( isset( $check['description'] ) ? $check['description'] : '', self::TEXT_MAX ),
				);
			}
		}

		if ( isset( $raw['last_test'] ) && is_array( $raw['last_test'] ) ) {
			$time = self::to_timestamp( isset( $raw['last_test']['time'] ) ? $raw['last_test']['time'] : null );
			if ( null !== $time ) {
				$data['last_test'] = array(
					'time' => $time,
					'ok'   => true === self::to_bool_or_null( isset( $raw['last_test']['ok'] ) ? $raw['last_test']['ok'] : false ),
				);
			}
		}

		if ( isset( $raw['actions'] ) && is_array( $raw['actions'] ) ) {
			$actions = array();
			foreach ( $raw['actions'] as $action ) {
				if ( is_string( $action ) && APGBMWP_Actions::exists( $action ) ) {
					$actions[] = $action;
				}
			}
			$data['actions'] = array_values( array_unique( $actions ) );
		}

		return $data;
	}

	/**
	 * Normalize the `list` payload.
	 *
	 * @param mixed $raw Raw data.
	 * @return array{total:int, backups:array}
	 */
	public static function normalize_list( $raw ) {
		$out = array(
			'total'   => 0,
			'backups' => array(),
		);
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		$out['total'] = self::to_non_negative_int( isset( $raw['total'] ) ? $raw['total'] : 0 );
		if ( isset( $raw['backups'] ) && is_array( $raw['backups'] ) ) {
			foreach ( $raw['backups'] as $item ) {
				if ( count( $out['backups'] ) >= self::LIST_MAX ) {
					break;
				}
				if ( ! is_array( $item ) ) {
					continue;
				}
				$id = self::backup_id( isset( $item['id'] ) ? $item['id'] : '' );
				if ( '' === $id ) {
					continue;
				}
				$out['backups'][] = array(
					'id'        => $id,
					'time'      => self::to_timestamp( isset( $item['time'] ) ? $item['time'] : null ),
					'note'      => self::label( isset( $item['note'] ) ? $item['note'] : '', 200 ),
					'bytes_new' => self::to_non_negative_int( isset( $item['bytes_new'] ) ? $item['bytes_new'] : 0 ),
					'kept'      => true === self::to_bool_or_null( isset( $item['kept'] ) ? $item['kept'] : false ),
					'parts'     => self::parts( isset( $item['parts'] ) ? $item['parts'] : array() ),
				);
			}
		}
		$out['total'] = max( $out['total'], count( $out['backups'] ) );
		return $out;
	}

	/**
	 * Whether the last job failed and that is a problem of the site.
	 *
	 * @param array|null $data Normalized data (null: not installed).
	 * @return bool
	 */
	public static function job_failed( $data ) {
		return is_array( $data ) && is_array( $data['last_job'] ) && 'failed' === $data['last_job']['status'] && ! in_array( $data['last_job']['type'], self::SIDE_JOBS, true );
	}

	/**
	 * State of a site, for the column, the filter and the colour.
	 *
	 * @param array|null $data Normalized data (null: not installed).
	 * @return string running|error|none|warning|ok|not_installed
	 */
	public static function state( $data ) {
		if ( ! is_array( $data ) ) {
			return 'not_installed';
		}
		if ( $data['busy'] ) {
			return 'running';
		}
		$critical = false;
		foreach ( $data['health'] as $check ) {
			if ( 'critical' === $check['status'] ) {
				$critical = true;
			}
		}
		if ( $critical || self::job_failed( $data ) ) {
			return 'error';
		}
		if ( null === $data['last_backup'] ) {
			return 'none';
		}
		return $data['health'] ? 'warning' : 'ok';
	}

	/**
	 * Every state, in the order the filter lists them.
	 *
	 * @return string[]
	 */
	public static function states() {
		return array( 'ok', 'warning', 'error', 'running', 'none', 'not_installed' );
	}

	/**
	 * States that ask for someone to look at the site, the most serious first.
	 *
	 * @return string[]
	 */
	public static function attention_states() {
		return array( 'error', 'none', 'warning' );
	}

	/**
	 * Decode a stored website option back into normalized data.
	 *
	 * The stored JSON is re-normalized on read: it was written by this extension, but the row
	 * lives in a shared table, so it is not trusted blindly.
	 *
	 * @param mixed $stored Stored option value (JSON string).
	 * @return array|null Normalized data, or null when APG Backup Suite is not reported.
	 */
	public static function from_stored( $stored ) {
		if ( ! is_string( $stored ) || '' === $stored ) {
			return null;
		}
		$decoded = json_decode( $stored, true );
		if ( ! is_array( $decoded ) || empty( $decoded['installed'] ) ) {
			return null;
		}
		$data = self::normalize( $decoded );
		if ( null === $data ) {
			return null;
		}
		$data['synced_at'] = self::to_timestamp( isset( $decoded['synced_at'] ) ? $decoded['synced_at'] : null );
		return $data;
	}

	/**
	 * Build the value stored in the website option.
	 *
	 * @param array|null $data Normalized data, or null for "not installed".
	 * @param int        $now  Current timestamp.
	 * @return array
	 */
	public static function to_stored( $data, $now ) {
		if ( ! is_array( $data ) ) {
			return array(
				'installed' => false,
				'synced_at' => (int) $now,
			);
		}
		$data['installed'] = true;
		$data['synced_at'] = (int) $now;
		return $data;
	}

	/**
	 * Parts of a backup, only the known ones.
	 *
	 * @param mixed $raw Raw list.
	 * @return string[]
	 */
	public static function parts( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$parts = array();
		foreach ( $raw as $part ) {
			if ( is_string( $part ) && in_array( $part, self::PARTS, true ) ) {
				$parts[] = $part;
			}
		}
		return array_values( array_unique( $parts ) );
	}

	/**
	 * ID of a backup: letters, digits, dashes and underscores.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function backup_id( $value ) {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Integer from int, integral float or digit string; null otherwise.
	 *
	 * @param mixed $value Value.
	 * @return int|null
	 */
	public static function to_int( $value ) {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_float( $value ) && is_finite( $value ) && floor( $value ) === $value && abs( $value ) < PHP_INT_MAX ) {
			return (int) $value;
		}
		if ( is_string( $value ) && 1 === preg_match( '/^-?[0-9]{1,18}$/D', $value ) ) {
			return (int) $value;
		}
		return null;
	}

	/**
	 * Non-negative integer, 0 for anything else.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public static function to_non_negative_int( $value ) {
		$int = self::to_int( $value );
		return null === $int || $int < 0 ? 0 : $int;
	}

	/**
	 * Positive unix timestamp or null.
	 *
	 * @param mixed $value Value.
	 * @return int|null
	 */
	public static function to_timestamp( $value ) {
		$int = self::to_int( $value );
		if ( null === $int || $int < 1 || $int > 4102444800 ) {
			return null;
		}
		return $int;
	}

	/**
	 * Boolean from bool, 0/1 or their string forms; null otherwise.
	 *
	 * @param mixed $value Value.
	 * @return bool|null
	 */
	public static function to_bool_or_null( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( 1 === $value || '1' === $value || 'true' === $value ) {
			return true;
		}
		if ( 0 === $value || '0' === $value || 'false' === $value || '' === $value ) {
			return false;
		}
		return null;
	}

	/**
	 * Plain-text label: no tags, no control characters, bounded length.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Maximum length.
	 * @return string
	 */
	public static function label( $value, $max = self::LABEL_MAX ) {
		if ( ! is_scalar( $value ) || is_bool( $value ) ) {
			return '';
		}
		$text = wp_strip_all_tags( (string) $value );
		$text = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
		return rtrim( $text );
	}

	/**
	 * Machine key: lowercase letters, digits, dashes and underscores.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function key( $value ) {
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return '';
		}
		$key = strtolower( (string) $value );
		if ( 1 !== preg_match( '/^[a-z0-9_-]{1,64}$/D', $key ) ) {
			return '';
		}
		return $key;
	}
}
