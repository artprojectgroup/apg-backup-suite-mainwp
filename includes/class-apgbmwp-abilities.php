<?php
/**
 * Abilities (WordPress 6.9+) in the MainWP namespace, usable from the MainWP REST API and MCP.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

// mainwp_currentusercan is MainWP's Team Control filter, not a hook of this plugin.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/**
 * Abilities.
 */
class APGBMWP_Abilities {

	/**
	 * Ability category.
	 *
	 * @var string
	 */
	const CATEGORY = 'mainwp-apg-backup-suite';

	/**
	 * MainWP abilities utility class.
	 *
	 * @var string
	 */
	const UTIL = '\\MainWP\\Dashboard\\MainWP_Abilities_Util';

	/**
	 * Register the lifecycle hooks when the API and MainWP's utility exist.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! self::available() ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Whether the abilities can be registered.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'wp_register_ability' ) && function_exists( 'wp_register_ability_category' ) && class_exists( self::UTIL );
	}

	/**
	 * Register the category.
	 *
	 * @return void
	 */
	public static function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'APG Backup Suite', 'apg-backup-suite-mainwp' ),
				'description' => __( 'APG Backup Suite status and backups on MainWP child sites.', 'apg-backup-suite-mainwp' ),
			)
		);
	}

	/**
	 * Register the abilities.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		self::register(
			'mainwp/list-apg-backup-sites-v1',
			__( 'List APG Backup Suite sites', 'apg-backup-suite-mainwp' ),
			__( 'List the sites you can access with the APG Backup Suite data stored at their last sync: state, last backup, next backup, destinations and warnings. It does not contact the sites.', 'apg-backup-suite-mainwp' ),
			self::list_input_schema(),
			self::list_output_schema(),
			'execute_list',
			'permission_base',
			array( true, false, true )
		);
		self::register(
			'mainwp/get-apg-backup-site-status-v1',
			__( 'Get APG Backup Suite site status', 'apg-backup-suite-mainwp' ),
			__( 'Get the APG Backup Suite status of one site. With refresh, it asks the site for fresh data first.', 'apg-backup-suite-mainwp' ),
			self::site_input_schema( array( 'refresh' => self::boolean( __( 'Ask the site for fresh data instead of using the last sync.', 'apg-backup-suite-mainwp' ), false ) ) ),
			self::site_schema(),
			'execute_status',
			'permission_site',
			array( true, false, true )
		);
		self::register(
			'mainwp/list-apg-backup-backups-v1',
			__( 'List APG Backup Suite backups', 'apg-backup-suite-mainwp' ),
			__( 'List the backups of one site, newest first: date, note, size of the new data and whether it is kept forever.', 'apg-backup-suite-mainwp' ),
			self::site_input_schema(),
			self::backups_output_schema(),
			'execute_backups',
			'permission_site',
			array( true, false, true )
		);
		self::register(
			'mainwp/run-apg-backup-v1',
			__( 'Run APG Backup Suite backup', 'apg-backup-suite-mainwp' ),
			__( 'Start a backup on one site: everything, the files or the database. It runs in the background on the site; nothing is deleted or restored.', 'apg-backup-suite-mainwp' ),
			self::site_input_schema(
				array(
					'what' => array(
						'type'        => 'string',
						'enum'        => APGBMWP_Actions::WHAT,
						'default'     => 'full',
						'description' => __( 'full: everything. files: the files only. db: the database only.', 'apg-backup-suite-mainwp' ),
					),
				)
			),
			self::action_output_schema(),
			'execute_backup',
			'permission_site',
			array( false, false, false )
		);
	}

	/**
	 * Permission: authenticated MainWP user with the extension right.
	 *
	 * @param mixed $input Input.
	 * @return true|WP_Error
	 */
	public static function permission_base( $input = null ) {
		$util = self::UTIL;
		$base = $util::check_rest_api_permission( $input );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		if ( ! self::current_user_can( 'extension', APGBMWP_SLUG ) ) {
			return self::denied();
		}
		return true;
	}

	/**
	 * Permission for one site. A missing site is reported by the execute callback as a 404.
	 *
	 * @param mixed $input Input.
	 * @return true|WP_Error
	 */
	public static function permission_site( $input = null ) {
		$base = self::permission_base( $input );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$site_id = self::authorize_site( $input );
		if ( is_wp_error( $site_id ) && in_array( $site_id->get_error_code(), array( 'mainwp_site_not_found', 'apgbmwp_invalid_input' ), true ) ) {
			return true;
		}
		return is_wp_error( $site_id ) ? $site_id : true;
	}

	/**
	 * List sites.
	 *
	 * @param mixed $input Input.
	 * @return array|WP_Error
	 */
	public static function execute_list( $input = null ) {
		$base = self::permission_base( $input );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$input  = is_array( $input ) ? $input : array();
		$wanted = isset( $input['state'] ) && in_array( $input['state'], APGBMWP_Data::states(), true ) ? $input['state'] : 'any';
		$util   = self::UTIL;
		$sites  = array();

		foreach ( APGBMWP_MainWP::sites() as $site ) {
			if ( ! $util::can_access_site( $site['id'], $input ) ) {
				continue;
			}
			if ( 'any' !== $wanted && APGBMWP_Data::state( $site['data'] ) !== $wanted ) {
				continue;
			}
			$sites[] = self::site_output( $site );
		}
		return array(
			'total' => count( $sites ),
			'sites' => $sites,
		);
	}

	/**
	 * Status of one site.
	 *
	 * @param mixed $input Input.
	 * @return array|WP_Error
	 */
	public static function execute_status( $input = null ) {
		$site_id = self::authorize_execute( $input );
		if ( is_wp_error( $site_id ) ) {
			return $site_id;
		}
		if ( ! empty( $input['refresh'] ) ) {
			$result = APGBMWP_Service::run( $site_id, 'status', array() );
			if ( ! $result['ok'] && 'not_installed' !== $result['code'] ) {
				return new WP_Error( 'apgbmwp_' . $result['code'], $result['message'], array( 'status' => 502 ) );
			}
		}
		$site = APGBMWP_MainWP::site( $site_id );
		if ( null === $site ) {
			return self::not_found();
		}
		return self::site_output( $site );
	}

	/**
	 * Backups of one site.
	 *
	 * @param mixed $input Input.
	 * @return array|WP_Error
	 */
	public static function execute_backups( $input = null ) {
		$site_id = self::authorize_execute( $input );
		if ( is_wp_error( $site_id ) ) {
			return $site_id;
		}
		$result = APGBMWP_Service::run( $site_id, 'list', array() );
		if ( 'site_not_found' === $result['code'] ) {
			return self::not_found();
		}
		if ( ! $result['ok'] ) {
			return new WP_Error( 'apgbmwp_' . $result['code'], $result['message'], array( 'status' => $result['skipped'] ? 409 : 502 ) );
		}
		return array(
			'site_id' => $site_id,
			'total'   => $result['data']['total'],
			'backups' => $result['data']['backups'],
		);
	}

	/**
	 * Start a backup.
	 *
	 * @param mixed $input Input.
	 * @return array|WP_Error
	 */
	public static function execute_backup( $input = null ) {
		$site_id = self::authorize_execute( $input );
		if ( is_wp_error( $site_id ) ) {
			return $site_id;
		}
		$what   = isset( $input['what'] ) && is_string( $input['what'] ) ? $input['what'] : 'full';
		$result = APGBMWP_Service::run( $site_id, 'backup_now', array( 'what' => $what ) );
		if ( 'site_not_found' === $result['code'] ) {
			return self::not_found();
		}
		$site = APGBMWP_MainWP::site( $site_id );
		return array(
			'site_id' => $site_id,
			'ok'      => $result['ok'],
			'code'    => $result['code'],
			'message' => $result['message'],
			'skipped' => $result['skipped'],
			'status'  => null === $site ? null : self::site_output( $site ),
		);
	}

	/**
	 * Full authorization chain inside execute callbacks.
	 *
	 * @param mixed $input Input.
	 * @return int|WP_Error Site ID.
	 */
	private static function authorize_execute( $input ) {
		$base = self::permission_base( $input );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		return self::authorize_site( $input );
	}

	/**
	 * Resolve the site of the input and check access to it.
	 *
	 * @param mixed $input Input.
	 * @return int|WP_Error Site ID.
	 */
	private static function authorize_site( $input ) {
		$identifier = is_array( $input ) && isset( $input['site_id_or_domain'] ) ? $input['site_id_or_domain'] : null;
		if ( null === $identifier || '' === $identifier ) {
			return new WP_Error( 'apgbmwp_invalid_input', __( 'site_id_or_domain is required.', 'apg-backup-suite-mainwp' ), array( 'status' => 400 ) );
		}
		$util = self::UTIL;
		$site = $util::resolve_site( $identifier );
		if ( is_wp_error( $site ) ) {
			return $site;
		}
		$access = $util::check_site_access( $site, $input );
		if ( is_wp_error( $access ) ) {
			return $access;
		}
		$site_id = (int) $site->id;
		if ( ! self::current_user_can( 'site', $site_id ) ) {
			return self::denied();
		}
		return $site_id;
	}

	/**
	 * Team Control check that also applies during REST requests.
	 *
	 * @param string     $type       Capability type.
	 * @param string|int $capability Capability.
	 * @return bool
	 */
	private static function current_user_can( $type, $capability ) {
		if ( has_filter( 'mainwp_currentusercan' ) ) {
			return (bool) apply_filters( 'mainwp_currentusercan', true, $type, $capability );
		}
		return current_user_can( 'manage_options' );
	}

	/**
	 * Site as returned by the abilities.
	 *
	 * @param array $site Site entry.
	 * @return array
	 */
	private static function site_output( $site ) {
		$data = $site['data'];
		$out  = array(
			'site_id'   => (int) $site['id'],
			'name'      => (string) $site['name'],
			'url'       => (string) $site['url'],
			'installed' => is_array( $data ),
			'state'     => APGBMWP_Data::state( $data ),
		);
		if ( ! is_array( $data ) ) {
			return $out;
		}
		return $out + array(
			'version'      => $data['version'],
			'complete'     => $data['complete'],
			'busy'         => $data['busy'],
			'running'      => $data['running'],
			'last_backup'  => $data['last_backup'],
			'last_job'     => $data['last_job'],
			'next'         => $data['next'],
			'count'        => $data['count'],
			'kept'         => $data['kept'],
			'space'        => $data['space'],
			'destinations' => $data['destinations'],
			'health'       => $data['health'],
			'last_test'    => $data['last_test'],
			'synced_at'    => isset( $data['synced_at'] ) ? $data['synced_at'] : null,
		);
	}

	/**
	 * Register one ability.
	 *
	 * @param string $name        Name.
	 * @param string $label       Label.
	 * @param string $description Description.
	 * @param array  $input       Input schema.
	 * @param array  $output      Output schema.
	 * @param string $execute     Execute method.
	 * @param string $permission  Permission method.
	 * @param array  $annotations readonly, destructive, idempotent.
	 * @return void
	 */
	private static function register( $name, $label, $description, $input, $output, $execute, $permission, $annotations ) {
		wp_register_ability(
			$name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'input_schema'        => $input,
				'output_schema'       => $output,
				'execute_callback'    => array( __CLASS__, $execute ),
				'permission_callback' => array( __CLASS__, $permission ),
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'instructions' => '',
						'readonly'     => $annotations[0],
						'destructive'  => $annotations[1],
						'idempotent'   => $annotations[2],
					),
				),
			)
		);
	}

	/**
	 * Boolean property.
	 *
	 * @param string $description   Description.
	 * @param bool   $default_value Default.
	 * @return array
	 */
	private static function boolean( $description, $default_value ) {
		return array(
			'type'        => 'boolean',
			'default'     => $default_value,
			'description' => $description,
		);
	}

	/**
	 * Input schema of the list.
	 *
	 * @return array
	 */
	private static function list_input_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'state' => array(
					'type'        => 'string',
					'enum'        => array_merge( array( 'any' ), APGBMWP_Data::states() ),
					'default'     => 'any',
					'description' => __( 'Only sites in this state. not_installed: sites without APG Backup Suite.', 'apg-backup-suite-mainwp' ),
				),
			),
			'additionalProperties' => false,
			'default'              => array(),
		);
	}

	/**
	 * Input schema for one site.
	 *
	 * @param array $extra Extra properties.
	 * @return array
	 */
	private static function site_input_schema( $extra = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => array_merge(
				array(
					'site_id_or_domain' => array(
						'type'        => array( 'integer', 'string' ),
						'description' => __( 'MainWP site ID, or the site domain or URL.', 'apg-backup-suite-mainwp' ),
					),
				),
				$extra
			),
			'required'             => array( 'site_id_or_domain' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Schema of one site.
	 *
	 * @return array
	 */
	private static function site_schema() {
		$nullable_int    = array( 'type' => array( 'integer', 'null' ) );
		$nullable_object = array( 'type' => array( 'object', 'null' ) );
		return array(
			'type'       => 'object',
			'properties' => array(
				'site_id'      => array( 'type' => 'integer' ),
				'name'         => array( 'type' => 'string' ),
				'url'          => array( 'type' => 'string' ),
				'installed'    => array( 'type' => 'boolean' ),
				'state'        => array(
					'type' => 'string',
					'enum' => APGBMWP_Data::states(),
				),
				'version'      => array( 'type' => 'string' ),
				'complete'     => array( 'type' => 'boolean' ),
				'busy'         => array( 'type' => 'boolean' ),
				'running'      => $nullable_object,
				'last_backup'  => $nullable_object,
				'last_job'     => $nullable_object,
				'next'         => $nullable_int,
				'count'        => array( 'type' => 'integer' ),
				'kept'         => array( 'type' => 'integer' ),
				'space'        => array( 'type' => 'integer' ),
				'destinations' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'name'    => array( 'type' => 'string' ),
							'type'    => array( 'type' => 'string' ),
							'label'   => array( 'type' => 'string' ),
							'enabled' => array( 'type' => 'boolean' ),
						),
					),
				),
				'health'       => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'label'       => array( 'type' => 'string' ),
							'status'      => array( 'type' => 'string' ),
							'description' => array( 'type' => 'string' ),
						),
					),
				),
				'last_test'    => $nullable_object,
				'synced_at'    => $nullable_int,
			),
			'required'   => array( 'site_id', 'name', 'url', 'installed', 'state' ),
		);
	}

	/**
	 * Output schema of the list.
	 *
	 * @return array
	 */
	private static function list_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'total' => array( 'type' => 'integer' ),
				'sites' => array(
					'type'  => 'array',
					'items' => self::site_schema(),
				),
			),
			'required'   => array( 'total', 'sites' ),
		);
	}

	/**
	 * Output schema of the backups of a site.
	 *
	 * @return array
	 */
	private static function backups_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'site_id' => array( 'type' => 'integer' ),
				'total'   => array( 'type' => 'integer' ),
				'backups' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'        => array( 'type' => 'string' ),
							'time'      => array( 'type' => array( 'integer', 'null' ) ),
							'note'      => array( 'type' => 'string' ),
							'bytes_new' => array( 'type' => 'integer' ),
							'kept'      => array( 'type' => 'boolean' ),
							'parts'     => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
			'required'   => array( 'site_id', 'total', 'backups' ),
		);
	}

	/**
	 * Output schema of an action.
	 *
	 * @return array
	 */
	private static function action_output_schema() {
		$status         = self::site_schema();
		$status['type'] = array( 'object', 'null' );
		return array(
			'type'       => 'object',
			'properties' => array(
				'site_id' => array( 'type' => 'integer' ),
				'ok'      => array( 'type' => 'boolean' ),
				'code'    => array( 'type' => 'string' ),
				'message' => array( 'type' => 'string' ),
				'skipped' => array( 'type' => 'boolean' ),
				'status'  => $status,
			),
			'required'   => array( 'site_id', 'ok', 'code', 'message', 'skipped' ),
		);
	}

	/**
	 * Access error.
	 *
	 * @return WP_Error
	 */
	private static function denied() {
		return new WP_Error( 'apgbmwp_access_denied', __( 'You are not allowed to use APG Backup Suite for MainWP.', 'apg-backup-suite-mainwp' ), array( 'status' => 403 ) );
	}

	/**
	 * Missing site error.
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error( 'mainwp_site_not_found', __( 'Site not found.', 'apg-backup-suite-mainwp' ), array( 'status' => 404 ) );
	}
}
