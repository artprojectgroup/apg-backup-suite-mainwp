<?php
/**
 * Bootstrap: registration as a MainWP extension and wiring of every hook.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

// The hooks fired here (mainwp_activated_check, mainwp_extension_enabled_check…) belong to MainWP, not to this plugin.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/**
 * Main plugin class.
 */
class APGBMWP_Plugin {

	/**
	 * Single instance.
	 *
	 * @var APGBMWP_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether the MainWP Dashboard is active (its version, or false).
	 *
	 * @var string|false
	 */
	private $mainwp_activated = false;

	/**
	 * Key MainWP hands to this extension to authorize its calls.
	 *
	 * @var string|false
	 */
	private $child_key = false;

	/**
	 * Whether the runtime hooks are already registered.
	 *
	 * @var bool
	 */
	private $started = false;

	/**
	 * Get the instance.
	 *
	 * @return APGBMWP_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register the extension and wait for MainWP.
	 */
	private function __construct() {
		add_filter( 'mainwp_getextensions', array( $this, 'register_extension' ) );
		add_filter( 'mainwp_header_title', array( $this, 'header_title' ) );
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( $this, 'register_abilities' ), 20 );
		add_action( 'admin_notices', array( $this, 'missing_mainwp_notice' ) );

		$this->mainwp_activated = apply_filters( 'mainwp_activated_check', false );
		if ( false !== $this->mainwp_activated ) {
			$this->activate_this_plugin();
		} else {
			add_action( 'mainwp_activated', array( $this, 'activate_this_plugin' ) );
		}
	}

	/**
	 * Header title of the extension page.
	 *
	 * @param string $title Title MainWP built.
	 * @return string
	 */
	public function header_title( $title ) {
		// MainWP builds the page slug and the header from the folder name, so without this the
		// header reads «Apg Backup Suite Mainwp». Only the page is read, to pick which header to name.
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the header text of the page being shown.
		if ( in_array( $page, array( APGBMWP_Admin::page_slug(), 'ManageBackups' . APGBMWP_Primary::PAGE ), true ) ) {
			return __( 'APG Backup Suite for MainWP', 'apg-backup-suite-mainwp' );
		}
		return $title;
	}

	/**
	 * Add this extension to MainWP (third party: no API manager, no licence).
	 *
	 * @param array $extensions Registered extensions.
	 * @return array
	 */
	public function register_extension( $extensions ) {
		if ( ! is_array( $extensions ) ) {
			$extensions = array();
		}
		$extensions[] = array(
			'plugin'   => APGBMWP_FILE,
			'api'      => APGBMWP_SLUG,
			'mainwp'   => false,
			'callback' => array( 'APGBMWP_Admin', 'render_page' ),
		);
		return $extensions;
	}

	/**
	 * MainWP is ready: read the extension key and start.
	 *
	 * @return void
	 */
	public function activate_this_plugin() {
		$this->mainwp_activated = apply_filters( 'mainwp_activated_check', $this->mainwp_activated );
		$enabled                = apply_filters( 'mainwp_extension_enabled_check', APGBMWP_FILE );
		$this->child_key        = is_array( $enabled ) && isset( $enabled['key'] ) ? $enabled['key'] : false;

		if ( $this->started ) {
			return;
		}
		$this->started = true;

		APGBMWP_Sync::init();
		APGBMWP_Primary::init();
		APGBMWP_Admin::init();
	}

	/**
	 * Register the abilities (WordPress 6.9+ with the MainWP abilities utility).
	 *
	 * @return void
	 */
	public function register_abilities() {
		APGBMWP_Abilities::init();
	}

	/**
	 * Load the bundled translations.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'apg-backup-suite-mainwp', false, dirname( plugin_basename( APGBMWP_FILE ) ) . '/languages' );
	}

	/**
	 * Extension key, or false before MainWP is ready.
	 *
	 * @return string|false
	 */
	public function child_key() {
		return $this->child_key;
	}

	/**
	 * Whether MainWP is active.
	 *
	 * @return bool
	 */
	public function mainwp_active() {
		return false !== $this->mainwp_activated;
	}

	/**
	 * Whether the current user may use the extension (Dashboard admin + Team Control right).
	 *
	 * @return bool
	 */
	public static function user_can() {
		$utility = '\\MainWP\\Dashboard\\MainWP_System_Utility';
		if ( class_exists( $utility ) && method_exists( $utility, 'is_admin' ) ) {
			$base = $utility::is_admin();
			if ( ! $base && method_exists( $utility, 'is_team_control_staff' ) ) {
				$base = $utility::is_team_control_staff();
			}
		} else {
			$base = current_user_can( 'manage_options' );
		}
		if ( ! $base ) {
			return false;
		}
		return ! function_exists( 'mainwp_current_user_can' ) || mainwp_current_user_can( 'extension', APGBMWP_SLUG );
	}

	/**
	 * Whether the current user may act on one site.
	 *
	 * @param int $site_id Site ID.
	 * @return bool
	 */
	public static function user_can_site( $site_id ) {
		if ( ! self::user_can() ) {
			return false;
		}
		return ! function_exists( 'mainwp_current_user_can' ) || mainwp_current_user_can( 'site', (int) $site_id );
	}

	/**
	 * Warn on the plugins screen when the MainWP Dashboard is not active.
	 *
	 * @return void
	 */
	public function missing_mainwp_notice() {
		if ( $this->mainwp_active() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		wp_admin_notice(
			esc_html__( 'APG Backup Suite for MainWP needs the MainWP Dashboard plugin installed and active.', 'apg-backup-suite-mainwp' ),
			array( 'type' => 'error' )
		);
	}
}
