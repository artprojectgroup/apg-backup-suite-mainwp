<?php
/**
 * Display formatting for the sites table, the column and the widget.
 *
 * Every value returned here is plain text: callers escape it where they print it.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pure formatting helpers.
 */
class APGBMWP_Format {

	/**
	 * Placeholder for an unknown value.
	 *
	 * @var string
	 */
	const NONE = '—';

	/**
	 * Human readable size.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function bytes( $bytes ) {
		$bytes = APGBMWP_Data::to_non_negative_int( $bytes );
		if ( 0 === $bytes ) {
			return '0 B';
		}
		$formatted = size_format( $bytes, 1 );
		return is_string( $formatted ) && '' !== $formatted ? $formatted : $bytes . ' B';
	}

	/**
	 * Relative time ("3 hours ago" / "in 2 days").
	 *
	 * @param int|null $timestamp Timestamp.
	 * @param int      $now       Current timestamp.
	 * @return string
	 */
	public static function relative( $timestamp, $now ) {
		if ( null === $timestamp ) {
			return self::NONE;
		}
		$diff = human_time_diff( (int) $timestamp, (int) $now );
		if ( $timestamp > $now ) {
			/* translators: %s: human readable time difference, e.g. "2 days". */
			return sprintf( __( 'in %s', 'apg-backup-suite-mainwp' ), $diff );
		}
		/* translators: %s: human readable time difference, e.g. "2 days". */
		return sprintf( __( '%s ago', 'apg-backup-suite-mainwp' ), $diff );
	}

	/**
	 * Label of a state of APGBMWP_Data::state().
	 *
	 * @param string $state State.
	 * @return string
	 */
	public static function state_label( $state ) {
		switch ( $state ) {
			case 'ok':
				return __( 'Up to date', 'apg-backup-suite-mainwp' );
			case 'warning':
				return __( 'Needs attention', 'apg-backup-suite-mainwp' );
			case 'error':
				return __( 'Failing', 'apg-backup-suite-mainwp' );
			case 'running':
				return __( 'Running', 'apg-backup-suite-mainwp' );
			case 'none':
				return __( 'No backups yet', 'apg-backup-suite-mainwp' );
			default:
				return __( 'Not installed', 'apg-backup-suite-mainwp' );
		}
	}

	/**
	 * Label of the state of the last job.
	 *
	 * @param array|null $job Last job.
	 * @return string
	 */
	public static function job_label( $job ) {
		if ( ! is_array( $job ) ) {
			return self::NONE;
		}
		switch ( $job['status'] ) {
			case 'done':
				$label = __( 'Finished', 'apg-backup-suite-mainwp' );
				break;
			case 'failed':
				$label = '' !== $job['error']
					/* translators: %s: why the job failed. */
					? sprintf( __( 'Failed: %s', 'apg-backup-suite-mainwp' ), $job['error'] )
					: __( 'Failed', 'apg-backup-suite-mainwp' );
				break;
			default:
				$label = __( 'Cancelled', 'apg-backup-suite-mainwp' );
		}
		$side = self::side_job( $job['type'] );
		return '' !== $side ? $side . ' · ' . $label : $label;
	}

	/**
	 * Name of a job that is not a backup nor a restore, so its end is not read as theirs.
	 *
	 * @param string $type Type of job.
	 * @return string Empty for the others.
	 */
	private static function side_job( $type ) {
		switch ( $type ) {
			case 'convert':
				return __( 'Conversion of an old backup', 'apg-backup-suite-mainwp' );
			case 'export':
				return __( 'Backup to download', 'apg-backup-suite-mainwp' );
			case 'fetch':
				return __( 'ZIP to import', 'apg-backup-suite-mainwp' );
			case 'free':
				return __( 'Free up space', 'apg-backup-suite-mainwp' );
			case 'staging':
				return __( 'Copy for a test environment', 'apg-backup-suite-mainwp' );
			default:
				return '';
		}
	}

	/**
	 * Version label.
	 *
	 * @param array|null $data Normalized data.
	 * @return string
	 */
	public static function edition( $data ) {
		if ( ! is_array( $data ) ) {
			return __( 'Not installed', 'apg-backup-suite-mainwp' );
		}
		return $data['complete'] ? __( 'Full', 'apg-backup-suite-mainwp' ) : __( 'Free', 'apg-backup-suite-mainwp' );
	}

	/**
	 * Destinations as one line: name (type), the switched off ones marked.
	 *
	 * @param array $destinations Normalized destinations.
	 * @return string
	 */
	public static function destinations( $destinations ) {
		if ( empty( $destinations ) ) {
			return __( 'None', 'apg-backup-suite-mainwp' );
		}
		$out = array();
		foreach ( $destinations as $dest ) {
			$name = '' !== $dest['name'] ? $dest['name'] : $dest['label'];
			if ( '' !== $dest['label'] && $dest['label'] !== $name ) {
				$name .= ' (' . $dest['label'] . ')';
			}
			if ( ! $dest['enabled'] ) {
				/* translators: %s: name of a destination. */
				$name = sprintf( __( '%s, switched off', 'apg-backup-suite-mainwp' ), $name );
			}
			$out[] = $name;
		}
		return implode( ' · ', $out );
	}

	/**
	 * Build one row of the extension table.
	 *
	 * @param int        $site_id Site ID.
	 * @param string     $name    Site name.
	 * @param string     $url     Site URL.
	 * @param array|null $data    Normalized data (null: not installed).
	 * @param int        $now     Current timestamp.
	 * @return array
	 */
	public static function row( $site_id, $name, $url, $data, $now ) {
		$state = APGBMWP_Data::state( $data );
		$row   = array(
			'site_id'      => (int) $site_id,
			'name'         => APGBMWP_Data::label( '' !== (string) $name ? $name : $url, 200 ),
			'url'          => (string) $url,
			'installed'    => is_array( $data ),
			'complete'     => is_array( $data ) && $data['complete'],
			'busy'         => is_array( $data ) && $data['busy'],
			'failed'       => APGBMWP_Data::job_failed( $data ),
			'warned'       => is_array( $data ) && ! empty( $data['health'] ),
			'state'        => $state,
			'state_label'  => self::state_label( $state ),
			'edition'      => self::edition( $data ),
			'version'      => self::NONE,
			'last_backup'  => self::NONE,
			'last_size'    => self::NONE,
			'last_job'     => self::NONE,
			'next'         => self::NONE,
			'count'        => self::NONE,
			'space'        => self::NONE,
			'destinations' => self::NONE,
			'warnings'     => self::NONE,
			'running'      => '',
			'last_test'    => self::NONE,
		);
		if ( ! is_array( $data ) ) {
			return $row;
		}

		$row['version']      = '' !== $data['version'] ? $data['version'] : self::NONE;
		$row['last_backup']  = null === $data['last_backup'] ? __( 'None yet', 'apg-backup-suite-mainwp' ) : self::relative( $data['last_backup']['time'], $now );
		$row['last_size']    = null === $data['last_backup'] ? self::NONE : self::bytes( $data['last_backup']['bytes_new'] );
		$row['last_job']     = self::job_label( $data['last_job'] );
		$row['next']         = null === $data['next'] ? __( 'Not scheduled', 'apg-backup-suite-mainwp' ) : ( $data['next'] <= $now ? __( 'As soon as possible', 'apg-backup-suite-mainwp' ) : self::relative( $data['next'], $now ) );
		$row['count']        = number_format_i18n( $data['count'] );
		$row['space']        = self::bytes( $data['space'] );
		$row['destinations'] = self::destinations( $data['destinations'] );
		$warnings            = array();
		foreach ( $data['health'] as $check ) {
			$warnings[] = '' !== $check['description'] ? $check['label'] . ': ' . $check['description'] : $check['label'];
		}
		$row['warnings'] = $warnings ? implode( ' · ', $warnings ) : __( 'None', 'apg-backup-suite-mainwp' );
		$row['running']  = is_array( $data['running'] ) ? $data['running']['text'] : '';
		if ( $data['complete'] ) {
			$row['last_test'] = null === $data['last_test']
				? __( 'Not tested yet', 'apg-backup-suite-mainwp' )
				: ( $data['last_test']['ok'] ? __( 'Passed', 'apg-backup-suite-mainwp' ) : __( 'Problems found', 'apg-backup-suite-mainwp' ) ) . ', ' . self::relative( $data['last_test']['time'], $now );
		}
		return $row;
	}

	/**
	 * Aggregate figures for the cards of the page.
	 *
	 * @param array $sites List of normalized data (null entries: not installed).
	 * @return array
	 */
	public static function summary( array $sites ) {
		$summary = array(
			'sites'   => 0,
			'backups' => 0,
			'space'   => 0,
		);
		foreach ( APGBMWP_Data::states() as $state ) {
			$summary[ $state ] = 0;
		}
		foreach ( $sites as $data ) {
			++$summary['sites'];
			++$summary[ APGBMWP_Data::state( $data ) ];
			if ( is_array( $data ) ) {
				$summary['backups'] += $data['count'];
				$summary['space']   += $data['space'];
			}
		}
		return $summary;
	}
}
