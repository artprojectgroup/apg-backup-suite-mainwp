<?php
/**
 * APG Backup Suite as the primary backup system of MainWP.
 *
 * MainWP lets an extension offer itself in «Select primary backup system» (Settings and each
 * site). When it is the one in use, MainWP asks it for the content of the Backup column and for
 * the Backups page, and reads the date of the last backup of each site from the website option
 * `primary_lasttime_backup` to decide whether to warn before updating.
 *
 * MainWP Child only fills that date for the backup plugins it knows, and says nothing about any
 * other one, so it is written here from what APG Backup Suite reports.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

// All filters applied in this file are the public API of the MainWP Dashboard, so their names carry MainWP's prefix.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/**
 * Primary backup system.
 */
class APGBMWP_Primary {

	/**
	 * Value MainWP stores for this backup system.
	 *
	 * @var string
	 */
	const METHOD = 'apg-backup-suite';

	/**
	 * MainWP option with the system chosen for every site.
	 *
	 * @var string
	 */
	const OPTION = 'mainwp_primaryBackup';

	/**
	 * Slug of the Backups page; MainWP puts «ManageBackups» in front.
	 *
	 * @var string
	 */
	const PAGE = 'ApgBackupSuite';

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'mainwp_getprimarybackup_methods', array( __CLASS__, 'methods' ), 10, 1 );
		add_filter( 'mainwp_getprimarybackup_activated', array( __CLASS__, 'activated' ), 10, 1 );
		add_filter( 'mainwp_getcustompage_backups', array( __CLASS__, 'backups_page' ), 10, 1 );
		add_filter( 'mainwp_managesites_getbackuplink', array( __CLASS__, 'backup_column' ), 10, 4 );

		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'option_added' ), 10, 2 );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'option_updated' ), 10, 2 );
		add_action( 'mainwp_update_site', array( __CLASS__, 'site_updated' ), 10, 1 );
	}

	/**
	 * Whether it is the system chosen for every site.
	 *
	 * @return bool
	 */
	public static function is_global() {
		return self::METHOD === get_option( self::OPTION );
	}

	/**
	 * Whether it is the system one site uses: its own choice or, without one, the global one.
	 *
	 * @param int $site_id Site ID.
	 * @return bool
	 */
	public static function is_primary( $site_id ) {
		return self::METHOD === apply_filters( 'mainwp_get_primary_backup_method', '', absint( $site_id ) );
	}

	/**
	 * Offer it in the selector.
	 *
	 * @param mixed $methods Systems other extensions offer.
	 * @return array
	 */
	public static function methods( $methods ) {
		$methods   = is_array( $methods ) ? $methods : array();
		$methods[] = array(
			'value' => self::METHOD,
			'title' => 'APG Backup Suite',
		);
		return $methods;
	}

	/**
	 * Tell MainWP that an extension takes care of the backups, so it hides its own screens.
	 *
	 * @param mixed $active System another extension reported.
	 * @return mixed
	 */
	public static function activated( $active ) {
		return self::is_global() ? self::METHOD : $active;
	}

	/**
	 * The Backups page of the MainWP menu: the table of every site.
	 *
	 * @param mixed $page Page another extension set.
	 * @return mixed
	 */
	public static function backups_page( $page ) {
		if ( ! self::is_global() || ! APGBMWP_Plugin::user_can() ) {
			return $page;
		}
		return array(
			'title'    => __( 'Backups', 'apg-backup-suite-mainwp' ),
			'slug'     => self::PAGE,
			'callback' => array( 'APGBMWP_Admin', 'render_page' ),
		);
	}

	/**
	 * MainWP's own Backup column in Manage Sites (escaped here, printed raw by MainWP).
	 *
	 * @param string $output  HTML other extensions set.
	 * @param int    $site_id Site ID.
	 * @param mixed  $last    Date of the last backup MainWP keeps; the row below has it too.
	 * @param mixed  $method  System the site uses.
	 * @return string
	 */
	public static function backup_column( $output, $site_id = 0, $last = 0, $method = '' ) {
		if ( self::METHOD !== $method || ! APGBMWP_Plugin::user_can() ) {
			return $output;
		}
		$row = APGBMWP_Format::row( $site_id, '', '', APGBMWP_MainWP::get_data( absint( $site_id ) ), time() );
		return '<a href="' . esc_url( APGBMWP_MainWP::site_dashboard_url( $site_id ) ) . '">' . APGBMWP_Admin::column_html( $row ) . '</a>';
	}

	/**
	 * Keep the date of the last backup where MainWP looks for it before updating a site.
	 *
	 * Without APG Backup Suite, or without backups, the date is 0: MainWP then warns that the site
	 * has no recent backup, which is the truth, and the update can still go on.
	 *
	 * @param int        $site_id Site ID.
	 * @param array|null $data    Normalized data (null: not installed).
	 * @return void
	 */
	public static function store_last_backup( $site_id, $data ) {
		$db = '\\MainWP\\Dashboard\\MainWP_DB';
		if ( ! self::is_primary( $site_id ) || ! class_exists( $db ) || ! method_exists( $db, 'instance' ) ) {
			return;
		}
		$db::instance()->update_website_option( absint( $site_id ), 'primary_lasttime_backup', self::last_backup_time( $data ) );
	}

	/**
	 * Date of the last backup, 0 when there is none.
	 *
	 * @param array|null $data Normalized data.
	 * @return int
	 */
	public static function last_backup_time( $data ) {
		return is_array( $data ) && is_array( $data['last_backup'] ) ? (int) $data['last_backup']['time'] : 0;
	}

	/**
	 * The global system was chosen for the first time.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  System chosen.
	 * @return void
	 */
	public static function option_added( $option, $value ) {
		self::option_updated( '', $value );
	}

	/**
	 * The global system changed: replace the dates of the previous one without waiting for a sync.
	 *
	 * @param mixed $previous Previous system.
	 * @param mixed $value    System chosen.
	 * @return void
	 */
	public static function option_updated( $previous, $value ) {
		if ( self::METHOD !== $value ) {
			return;
		}
		foreach ( APGBMWP_MainWP::sites() as $site ) {
			self::store_last_backup( $site['id'], $site['data'] );
		}
	}

	/**
	 * A site was edited, and its own system may be another now.
	 *
	 * @param int $site_id Site ID.
	 * @return void
	 */
	public static function site_updated( $site_id ) {
		self::store_last_backup( $site_id, APGBMWP_MainWP::get_data( absint( $site_id ) ) );
	}
}
