<?php
/**
 * Dashboard interface: extension page, Manage Sites column and bulk actions, site widget and AJAX.
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

// The actions fired here (mainwp_pageheader_extensions…) belong to MainWP, not to this plugin.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/**
 * Admin interface.
 */
class APGBMWP_Admin {

	/**
	 * Nonce action of the AJAX endpoints.
	 *
	 * @var string
	 */
	const NONCE = 'apgbmwp_site_action';

	/**
	 * Concurrent requests from the browser.
	 *
	 * @var int
	 */
	const CONCURRENCY = 3;

	/**
	 * Key of the column in Manage Sites.
	 *
	 * @var string
	 */
	const COLUMN = 'apg_backup';

	/**
	 * Slug MainWP gives to the extension page.
	 *
	 * MainWP builds it from the plugin folder name («apg-backup-suite-mainwp» →
	 * «Extensions-Apg-Backup-Suite-Mainwp»), so it is worked out the same way: the folder can be
	 * named otherwise when the plugin is installed from a ZIP.
	 *
	 * @return string
	 */
	public static function page_slug() {
		return 'Extensions-' . str_replace( ' ', '-', ucwords( str_replace( '-', ' ', dirname( plugin_basename( APGBMWP_FILE ) ) ) ) );
	}

	/**
	 * Address of the extension page, showing only some sites when a filter is given.
	 *
	 * @param string $show State, or «attention»; empty for every site.
	 * @return string
	 */
	public static function page_url( $show = '' ) {
		$args = array( 'page' => self::page_slug() );
		if ( '' !== $show ) {
			$args['show'] = $show;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_apgbmwp_site_action', array( __CLASS__, 'ajax_site_action' ) );
		add_action( 'wp_ajax_apgbmwp_summary', array( __CLASS__, 'ajax_summary' ) );

		add_filter( 'mainwp_sitestable_getcolumns', array( __CLASS__, 'sites_table_columns' ), 10, 1 );
		add_filter( 'mainwp_sitestable_item', array( __CLASS__, 'sites_table_item' ), 10, 1 );
		add_filter( 'mainwp_sitestable_prepare_extra_view', array( __CLASS__, 'sites_table_extra_view' ), 10, 1 );
		add_filter( 'mainwp_managesites_bulk_actions', array( __CLASS__, 'sites_bulk_actions' ), 10, 1 );

		add_filter( 'mainwp_getmetaboxes', array( __CLASS__, 'metaboxes' ), 10, 2 );
		add_filter( 'mainwp_widgets_screen_options', array( __CLASS__, 'widgets_screen_options' ), 10, 1 );
	}

	/**
	 * Load the assets on the screens where the extension shows something.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$page  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides which assets to load.
		$pages = array( strtolower( self::page_slug() ), strtolower( 'ManageBackups' . APGBMWP_Primary::PAGE ), 'managesites', 'mainwp_tab', 'updatesmanage', 'pluginsmanage', 'themesmanage' );
		if ( ! in_array( $page, $pages, true ) || ! APGBMWP_Plugin::user_can() ) {
			return;
		}

		wp_enqueue_style( 'apgbmwp-admin', APGBMWP_URL . 'assets/css/apgbmwp-admin.css', array(), APGBMWP_VERSION );
		wp_enqueue_script( 'apgbmwp-admin', APGBMWP_URL . 'assets/js/apgbmwp-admin.js', array( 'jquery' ), APGBMWP_VERSION, true );
		wp_localize_script(
			'apgbmwp-admin',
			'apgbmwpAdmin',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( self::NONCE ),
				'concurrency' => self::CONCURRENCY,
				'primary'     => APGBMWP_Primary::METHOD,
				'pageUrl'     => self::page_url(),
				'attention'   => APGBMWP_Data::attention_states(),
				'strings'     => array(
					'queued'        => __( 'Queued', 'apg-backup-suite-mainwp' ),
					'running'       => __( 'Running…', 'apg-backup-suite-mainwp' ),
					'requestFailed' => __( 'The request to the Dashboard failed.', 'apg-backup-suite-mainwp' ),
					'noSelection'   => __( 'Select at least one site.', 'apg-backup-suite-mainwp' ),
					'noAction'      => __( 'Choose an action.', 'apg-backup-suite-mainwp' ),
					/* translators: 1: finished sites, 2: total sites. */
					'progress'      => __( '%1$d of %2$d sites processed', 'apg-backup-suite-mainwp' ),
					/* translators: 1: sites done, 2: sites skipped, 3: sites with errors. */
					'finished'      => __( 'Finished: %1$d done, %2$d skipped, %3$d with errors.', 'apg-backup-suite-mainwp' ),
					'confirmCancel' => __( 'The job running on the selected sites stops and what it did is not kept. Continue?', 'apg-backup-suite-mainwp' ),
					'busy'          => __( 'Another task of this extension is still running.', 'apg-backup-suite-mainwp' ),
					'noBackups'     => __( 'The site has no backups yet.', 'apg-backup-suite-mainwp' ),
					'kept'          => __( 'kept forever', 'apg-backup-suite-mainwp' ),
					/* translators: %d: number of backups not shown. */
					'more'          => __( 'And %d older ones.', 'apg-backup-suite-mainwp' ),
				),
			)
		);
	}

	/**
	 * Extension page.
	 *
	 * @return void
	 */
	public static function render_page() {
		do_action( 'mainwp_pageheader_extensions', APGBMWP_FILE );
		if ( ! APGBMWP_Plugin::user_can() ) {
			echo '<div class="ui segment"><div class="ui red message">' . esc_html__( 'You do not have permission to use APG Backup Suite for MainWP.', 'apg-backup-suite-mainwp' ) . '</div></div>';
			do_action( 'mainwp_pagefooter_extensions', APGBMWP_FILE );
			return;
		}

		$sites    = APGBMWP_MainWP::sites();
		$now      = time();
		$rows     = array();
		$data     = array();
		$unsynced = array();
		foreach ( $sites as $site ) {
			if ( empty( $site['synced'] ) ) {
				$unsynced[] = (int) $site['id'];
			}
			$rows[] = APGBMWP_Format::row( $site['id'], $site['name'], $site['url'], $site['data'], $now );
			$data[] = $site['data'];
		}
		$summary = APGBMWP_Format::summary( $data );
		$show    = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: picks the option selected in the filter.
		?>
		<div class="ui segment" id="apgbmwp-page">
			<div class="ui info message">
				<?php esc_html_e( 'Data comes from the last sync of each site. Select sites and run an action; each site is processed on its own and its row is refreshed when it finishes. Backups run in the background on each site: refresh the status to follow them.', 'apg-backup-suite-mainwp' ); ?>
			</div>

			<?php if ( $unsynced ) : ?>
				<div class="ui warning message" id="apgbmwp-unsynced">
					<p>
						<?php
						echo esc_html(
							count( $unsynced ) === count( $sites )
								? __( 'No site has been synced since the extension was installed, so none can show APG Backup Suite yet. Sync your sites in MainWP, or detect them now.', 'apg-backup-suite-mainwp' )
								/* translators: %d: number of sites. */
								: sprintf( _n( '%d site has not been synced since the extension was installed: it shows as «Not installed» until it is.', '%d sites have not been synced since the extension was installed: they show as «Not installed» until they are.', count( $unsynced ), 'apg-backup-suite-mainwp' ), count( $unsynced ) )
						);
						?>
					</p>
					<button type="button" class="ui mini green button" id="apgbmwp-detect" data-sites="<?php echo esc_attr( implode( ',', $unsynced ) ); ?>"><?php esc_html_e( 'Detect APG Backup Suite now', 'apg-backup-suite-mainwp' ); ?></button>
				</div>
			<?php endif; ?>

			<?php self::render_summary( $summary ); ?>

			<div class="ui form" id="apgbmwp-bulk">
				<div class="fields">
					<div class="field">
						<label for="apgbmwp-filter"><?php esc_html_e( 'Show', 'apg-backup-suite-mainwp' ); ?></label>
						<select id="apgbmwp-filter" class="ui dropdown not-auto-init">
							<option value=""><?php esc_html_e( 'Every site', 'apg-backup-suite-mainwp' ); ?></option>
							<option value="attention"<?php selected( $show, 'attention' ); ?>><?php esc_html_e( 'Failing, with warnings or without backups', 'apg-backup-suite-mainwp' ); ?></option>
							<?php foreach ( APGBMWP_Data::states() as $state ) : ?>
								<option value="<?php echo esc_attr( $state ); ?>"<?php selected( $show, $state ); ?>><?php echo esc_html( APGBMWP_Format::state_label( $state ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="field">
						<label for="apgbmwp-bulk-action"><?php esc_html_e( 'Action', 'apg-backup-suite-mainwp' ); ?></label>
						<select id="apgbmwp-bulk-action" class="ui dropdown not-auto-init">
							<option value=""><?php esc_html_e( 'Choose an action', 'apg-backup-suite-mainwp' ); ?></option>
							<option value="status"><?php esc_html_e( 'Refresh status', 'apg-backup-suite-mainwp' ); ?></option>
							<option value="backup_full"><?php esc_html_e( 'Back up now: everything', 'apg-backup-suite-mainwp' ); ?></option>
							<option value="backup_files"><?php esc_html_e( 'Back up now: files', 'apg-backup-suite-mainwp' ); ?></option>
							<option value="backup_db"><?php esc_html_e( 'Back up now: database', 'apg-backup-suite-mainwp' ); ?></option>
							<option value="cancel"><?php esc_html_e( 'Cancel what is running', 'apg-backup-suite-mainwp' ); ?></option>
							<option value="test_latest"><?php esc_html_e( 'Test the newest backup (full version)', 'apg-backup-suite-mainwp' ); ?></option>
						</select>
					</div>
					<div class="field">
						<label class="screen-reader-text" for="apgbmwp-bulk-apply"><?php esc_html_e( 'Apply', 'apg-backup-suite-mainwp' ); ?></label>
						<button type="button" class="ui green button" id="apgbmwp-bulk-apply"><?php esc_html_e( 'Apply to selected sites', 'apg-backup-suite-mainwp' ); ?></button>
					</div>
				</div>
				<p id="apgbmwp-progress" aria-live="polite"></p>
			</div>

			<?php if ( empty( $rows ) ) : ?>
				<div class="ui message"><?php esc_html_e( 'There are no sites in this Dashboard yet.', 'apg-backup-suite-mainwp' ); ?></div>
			<?php else : ?>
				<div class="apgbmwp-table-wrap">
				<table class="ui single line unstackable compact table" id="apgbmwp-sites-table">
					<thead>
						<tr>
							<th class="collapsing"><input type="checkbox" id="apgbmwp-select-all" aria-label="<?php esc_attr_e( 'Select all the sites shown', 'apg-backup-suite-mainwp' ); ?>"></th>
							<th scope="col"><?php esc_html_e( 'Site', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col"><?php esc_html_e( 'State', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Version', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last backup', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col"><?php esc_html_e( 'New data', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last job', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Next backup', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Backups', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Space used', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Result', 'apg-backup-suite-mainwp' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<?php self::render_row( $row ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
		do_action( 'mainwp_pagefooter_extensions', APGBMWP_FILE );
	}

	/**
	 * One row of the extension table.
	 *
	 * @param array $row Row from APGBMWP_Format::row().
	 * @return void
	 */
	private static function render_row( $row ) {
		?>
		<tr class="<?php echo esc_attr( $row['installed'] ? '' : 'apgbmwp-not-installed' ); ?>" data-site-id="<?php echo esc_attr( (string) $row['site_id'] ); ?>" data-state="<?php echo esc_attr( $row['state'] ); ?>">
			<td><input type="checkbox" class="apgbmwp-select" value="<?php echo esc_attr( (string) $row['site_id'] ); ?>" aria-label="<?php echo esc_attr( $row['name'] ); ?>"></td>
			<td><a href="<?php echo esc_url( APGBMWP_MainWP::site_dashboard_url( $row['site_id'] ) ); ?>"><?php echo esc_html( $row['name'] ); ?></a></td>
			<td data-col="state_label"><span class="apgbmwp-state apgbmwp-state-<?php echo esc_attr( $row['state'] ); ?>" title="<?php echo esc_attr( '' !== $row['running'] ? $row['running'] : $row['warnings'] ); ?>"><?php echo esc_html( $row['state_label'] ); ?></span></td>
			<td data-col="edition"><?php echo esc_html( $row['edition'] ); ?></td>
			<td data-col="last_backup"><?php echo esc_html( $row['last_backup'] ); ?></td>
			<td data-col="last_size"><?php echo esc_html( $row['last_size'] ); ?></td>
			<td data-col="last_job"><?php echo esc_html( $row['last_job'] ); ?></td>
			<td data-col="next"><?php echo esc_html( $row['next'] ); ?></td>
			<td data-col="count"><?php echo esc_html( $row['count'] ); ?></td>
			<td data-col="space"><?php echo esc_html( $row['space'] ); ?></td>
			<td data-col="result" class="apgbmwp-result"></td>
		</tr>
		<?php
	}

	/**
	 * Aggregate figures, already formatted, keyed as the cards and the AJAX refresh use them.
	 *
	 * @param array $summary Output of APGBMWP_Format::summary().
	 * @return array<string,array{icon:string,label:string,value:string}>
	 */
	public static function summary_items( $summary ) {
		return array(
			'ok'            => array(
				'icon'  => 'check circle',
				'label' => __( 'Sites up to date', 'apg-backup-suite-mainwp' ),
				'value' => number_format_i18n( $summary['ok'] ),
			),
			'attention'     => array(
				'icon'  => 'exclamation triangle',
				'label' => __( 'Sites needing attention', 'apg-backup-suite-mainwp' ),
				'value' => number_format_i18n( $summary['warning'] + $summary['error'] + $summary['none'] ),
			),
			'running'       => array(
				'icon'  => 'sync alternate',
				'label' => __( 'Running now', 'apg-backup-suite-mainwp' ),
				'value' => number_format_i18n( $summary['running'] ),
			),
			'backups'       => array(
				'icon'  => 'archive',
				'label' => __( 'Backups kept', 'apg-backup-suite-mainwp' ),
				'value' => number_format_i18n( $summary['backups'] ),
			),
			'not_installed' => array(
				'icon'  => 'ban',
				'label' => __( 'Without APG Backup Suite', 'apg-backup-suite-mainwp' ),
				'value' => number_format_i18n( $summary['not_installed'] ),
			),
		);
	}

	/**
	 * Aggregate figures as MainWP's own widget cards: icon and big number, bold label below.
	 *
	 * @param array $summary Output of APGBMWP_Format::summary().
	 * @return void
	 */
	private static function render_summary( $summary ) {
		echo '<div class="ui mainwp-cards small cards apgbmwp-summary">';
		foreach ( self::summary_items( $summary ) as $key => $item ) {
			echo '<div class="ui card"><div class="content"><div class="header"><span class="ui large text"><i class="' . esc_attr( $item['icon'] ) . ' icon"></i> <span data-stat="' . esc_attr( $key ) . '">' . esc_html( $item['value'] ) . '</span></span></div>';
			echo '<div class="description"><strong>' . esc_html( $item['label'] ) . '</strong></div></div></div>';
		}
		echo '</div>';
	}

	/**
	 * Aggregate figures again, once a queue of actions has finished.
	 *
	 * @return void
	 */
	public static function ajax_summary() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! APGBMWP_Plugin::user_can() ) {
			wp_send_json_error( array( 'message' => APGBMWP_Actions::message( 'forbidden' ) ), 403 );
		}
		$data = array();
		foreach ( APGBMWP_MainWP::sites() as $site ) {
			$data[] = $site['data'];
		}
		$values = array();
		foreach ( self::summary_items( APGBMWP_Format::summary( $data ) ) as $key => $item ) {
			$values[ $key ] = $item['value'];
		}
		wp_send_json_success( $values );
	}

	/**
	 * One site, one action, from the browser.
	 *
	 * @return void
	 */
	public static function ajax_site_action() {
		check_ajax_referer( self::NONCE, 'nonce' );

		$site_id = isset( $_POST['site_id'] ) ? absint( wp_unslash( $_POST['site_id'] ) ) : 0;
		if ( ! $site_id || ! APGBMWP_Plugin::user_can_site( $site_id ) ) {
			wp_send_json_error(
				array(
					'code'    => 'forbidden',
					'message' => APGBMWP_Actions::message( 'forbidden' ),
				),
				403
			);
		}

		$action = isset( $_POST['apgbmwp_action'] ) ? sanitize_key( wp_unslash( $_POST['apgbmwp_action'] ) ) : '';
		$params = array();
		if ( isset( $_POST['params'] ) && is_array( $_POST['params'] ) ) {
			$raw = map_deep( wp_unslash( $_POST['params'] ), 'sanitize_text_field' );
			foreach ( $raw as $name => $value ) {
				if ( is_string( $name ) && is_string( $value ) ) {
					$params[ sanitize_key( $name ) ] = $value;
				}
			}
		}

		$result = APGBMWP_Service::run( $site_id, $action, $params );
		wp_send_json_success(
			array(
				'ok'      => $result['ok'],
				'code'    => $result['code'],
				'message' => $result['message'],
				'skipped' => $result['skipped'],
				'row'     => $result['row'],
				'list'    => 'list' === $action && is_array( $result['data'] ) ? self::list_for_js( $result['data'] ) : null,
				'column'  => is_array( $result['row'] ) ? self::column_text( $result['row'] ) : '',
			)
		);
	}

	/**
	 * The backups of a `list` reply, formatted for the widget.
	 *
	 * @param array $listing Output of APGBMWP_Data::normalize_list().
	 * @return array
	 */
	private static function list_for_js( $listing ) {
		$items = array();
		$now   = time();
		foreach ( $listing['backups'] as $backup ) {
			$items[] = array(
				'when' => null === $backup['time'] ? APGBMWP_Format::NONE : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $backup['time'] ) . ' (' . APGBMWP_Format::relative( $backup['time'], $now ) . ')',
				'size' => APGBMWP_Format::bytes( $backup['bytes_new'] ),
				'note' => $backup['note'],
				'kept' => $backup['kept'],
			);
		}
		return array(
			'total' => $listing['total'],
			'items' => $items,
		);
	}

	/**
	 * Add the column to Manage Sites.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function sites_table_columns( $columns ) {
		if ( is_array( $columns ) && APGBMWP_Plugin::user_can() ) {
			$columns[ self::COLUMN ] = __( 'Backups', 'apg-backup-suite-mainwp' );
		}
		return $columns;
	}

	/**
	 * Read the stored data in the same query as the rest of the table.
	 *
	 * @param array $extra_view Website options loaded with the table.
	 * @return array
	 */
	public static function sites_table_extra_view( $extra_view ) {
		if ( is_array( $extra_view ) ) {
			$extra_view[] = APGBMWP_OPTION;
		}
		return $extra_view;
	}

	/**
	 * Fill the column of one site.
	 *
	 * @param array $item Site row.
	 * @return array
	 */
	public static function sites_table_item( $item ) {
		if ( ! is_array( $item ) || empty( $item['id'] ) || ! APGBMWP_Plugin::user_can() ) {
			return $item;
		}
		$row                  = APGBMWP_Format::row( $item['id'], isset( $item['name'] ) ? $item['name'] : '', isset( $item['url'] ) ? $item['url'] : '', APGBMWP_MainWP::get_data( $item ), time() );
		$item[ self::COLUMN ] = self::column_html( $row );
		return $item;
	}

	/**
	 * HTML of the Manage Sites cell (escaped here, printed raw by MainWP).
	 *
	 * @param array $row Row.
	 * @return string
	 */
	public static function column_html( $row ) {
		if ( ! $row['installed'] ) {
			$inner = '<span class="apgbmwp-muted">' . esc_html( $row['state_label'] ) . '</span>';
		} else {
			$inner = '<span class="apgbmwp-state apgbmwp-state-' . esc_attr( $row['state'] ) . '">' . esc_html( $row['state_label'] ) . '</span> <span class="apgbmwp-muted">' . esc_html( $row['last_backup'] ) . '</span>';
		}
		return '<span class="apgbmwp-col" data-site-id="' . esc_attr( (string) $row['site_id'] ) . '">' . $inner . '</span>';
	}

	/**
	 * Plain text of the Manage Sites cell, for live updates from JavaScript.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	private static function column_text( $row ) {
		return $row['installed'] ? $row['state_label'] . ' · ' . $row['last_backup'] : $row['state_label'];
	}

	/**
	 * Bulk actions of the native Manage Sites table.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function sites_bulk_actions( $actions ) {
		if ( ! is_array( $actions ) || ! APGBMWP_Plugin::user_can() ) {
			return $actions;
		}
		$actions['apgbmwp_status']      = __( 'APG Backup Suite: refresh status', 'apg-backup-suite-mainwp' );
		$actions['apgbmwp_backup_full'] = __( 'APG Backup Suite: back up now', 'apg-backup-suite-mainwp' );
		return $actions;
	}

	/**
	 * Widget on each site page, and the one of every site on the Overview.
	 *
	 * @param array    $metaboxes Widgets.
	 * @param int|null $site_id   Site ID on a site page, empty on the Overview.
	 * @return array
	 */
	public static function metaboxes( $metaboxes, $site_id = null ) {
		if ( ! is_array( $metaboxes ) || ! APGBMWP_Plugin::user_can() ) {
			return $metaboxes;
		}
		$metabox = array(
			'plugin'        => APGBMWP_FILE,
			'key'           => APGBMWP_Plugin::instance()->child_key(),
			'metabox_title' => 'APG Backup Suite',
			'id'            => 'apgbmwp-site',
			'callback'      => array( __CLASS__, 'render_site_widget' ),
		);
		if ( empty( $site_id ) ) {
			$metabox['id']       = 'apgbmwp-overview';
			$metabox['callback'] = array( __CLASS__, 'render_overview_widget' );
			// Position and size of MainWP's own widgets on this page: next free gap, half the width.
			$metabox['layout'] = array( -1, -1, 6, 40 );
		}
		$metaboxes[] = $metabox;
		return $metaboxes;
	}

	/**
	 * Let the user hide the widget from the screen options.
	 *
	 * @param array $options Widget options.
	 * @return array
	 */
	public static function widgets_screen_options( $options ) {
		if ( is_array( $options ) ) {
			$options[ APGBMWP_SLUG ] = 'APG Backup Suite';
		}
		return $options;
	}

	/**
	 * Overview widget: how many sites are in each state, and which ones need someone to look.
	 *
	 * @return void
	 */
	public static function render_overview_widget() {
		if ( ! APGBMWP_Plugin::user_can() ) {
			return;
		}
		$data  = array();
		$rows  = array();
		$now   = time();
		$order = array_flip( APGBMWP_Data::attention_states() );
		foreach ( APGBMWP_MainWP::sites() as $site ) {
			$data[] = $site['data'];
			$row    = APGBMWP_Format::row( $site['id'], $site['name'], $site['url'], $site['data'], $now );
			if ( isset( $order[ $row['state'] ] ) ) {
				$rows[ $order[ $row['state'] ] ][] = $row;
			}
		}
		ksort( $rows );
		$rows    = $rows ? array_merge( ...$rows ) : array();
		$summary = APGBMWP_Format::summary( $data );
		$items   = self::summary_items( $summary );
		$cards   = array(
			'ok'            => 'green',
			'attention'     => 'red',
			'running'       => 'blue',
			'not_installed' => 'grey',
		);
		?>
		<div class="mainwp-widget-header">
			<h2 class="ui header handle-drag">
				APG Backup Suite
				<div class="sub header"><?php esc_html_e( 'Backups of every site, from the last sync.', 'apg-backup-suite-mainwp' ); ?></div>
			</h2>
		</div>
		<div class="mainwp-scrolly-overflow apgbmwp-overview">
			<div class="ui small cards">
				<?php foreach ( $cards as $key => $color ) : ?>
					<a class="ui card" href="<?php echo esc_url( self::page_url( $key ) ); ?>">
						<div class="content">
							<div class="header"><span class="ui large text"><i class="<?php echo esc_attr( $items[ $key ]['icon'] . ' ' . $color ); ?> icon"></i> <?php echo esc_html( $items[ $key ]['value'] ); ?></span></div>
							<div class="description"><strong><?php echo esc_html( $items[ $key ]['label'] ); ?></strong></div>
						</div>
					</a>
				<?php endforeach; ?>
			</div>
			<?php if ( $rows ) : ?>
				<table class="ui very compact unstackable table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Site', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col"><?php esc_html_e( 'State', 'apg-backup-suite-mainwp' ); ?></th>
							<th scope="col" class="right aligned"><?php esc_html_e( 'Last backup', 'apg-backup-suite-mainwp' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( APGBMWP_MainWP::site_dashboard_url( $row['site_id'] ) ); ?>"><?php echo esc_html( $row['name'] ); ?></a></td>
								<td><span class="apgbmwp-state apgbmwp-state-<?php echo esc_attr( $row['state'] ); ?>" title="<?php echo esc_attr( self::reason( $row ) ); ?>"><?php echo esc_html( $row['state_label'] ); ?></span></td>
								<td class="right aligned"><?php echo esc_html( $row['last_backup'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php elseif ( $summary['sites'] === $summary['not_installed'] ) : ?>
				<div class="ui message"><?php esc_html_e( 'No site reports APG Backup Suite yet. Sync your sites to see their backups here.', 'apg-backup-suite-mainwp' ); ?></div>
			<?php else : ?>
				<div class="ui green message"><?php esc_html_e( 'No site needs attention.', 'apg-backup-suite-mainwp' ); ?></div>
			<?php endif; ?>
		</div>
		<div class="ui one column grid mainwp-widget-footer">
			<div class="left aligned middle aligned column"><a href="<?php echo esc_url( self::page_url() ); ?>" class="ui mini basic button"><?php esc_html_e( 'Backups of every site', 'apg-backup-suite-mainwp' ); ?></a></div>
		</div>
		<?php
	}

	/**
	 * Why a site needs attention: the failed job when that is the cause, else its warnings.
	 *
	 * @param array $row Row from APGBMWP_Format::row().
	 * @return string
	 */
	private static function reason( $row ) {
		$reasons = array();
		if ( $row['failed'] ) {
			$reasons[] = $row['last_job'];
		}
		if ( $row['warned'] ) {
			$reasons[] = $row['warnings'];
		}
		return implode( ' · ', $reasons );
	}

	/**
	 * Widget of one site.
	 *
	 * @return void
	 */
	public static function render_site_widget() {
		$site_id = isset( $_GET['dashboard'] ) ? absint( wp_unslash( $_GET['dashboard'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: selects the site shown.
		if ( ! $site_id || ! APGBMWP_Plugin::user_can_site( $site_id ) ) {
			return;
		}
		$site = APGBMWP_MainWP::site( $site_id );
		if ( null === $site ) {
			return;
		}
		$row = APGBMWP_Format::row( $site['id'], $site['name'], $site['url'], $site['data'], time() );

		echo '<div class="apgbmwp-widget" data-site-id="' . esc_attr( (string) $row['site_id'] ) . '">';
		echo '<div class="mainwp-widget-header">';
		echo '<h2 class="ui header handle-drag">APG Backup Suite<div class="sub header">' . esc_html__( 'Backups of this site, from the last sync.', 'apg-backup-suite-mainwp' ) . '</div></h2>';
		echo '<div class="ui mainwp-cards small cards">';
		echo '<div class="ui card"><div class="content"><div class="header"><span class="ui large text"><i class="archive icon"></i> <span data-col="last_backup">' . esc_html( $row['last_backup'] ) . '</span></span></div><div class="description"><strong>' . esc_html__( 'Last backup', 'apg-backup-suite-mainwp' ) . '</strong></div></div></div>';
		echo '<div class="ui card"><div class="content"><div class="header"><span class="ui large text"><i class="calendar alternate outline icon"></i> <span data-col="next">' . esc_html( $row['next'] ) . '</span></span></div><div class="description"><strong>' . esc_html__( 'Next backup', 'apg-backup-suite-mainwp' ) . '</strong></div></div></div>';
		echo '</div></div>';

		echo '<div class="mainwp-scrolly-overflow">';
		echo '<div class="ui message" data-needs="missing"' . ( $row['installed'] ? ' hidden' : '' ) . '>' . esc_html__( 'APG Backup Suite is not installed or active on this site, or the site has not been synced since it was.', 'apg-backup-suite-mainwp' ) . '</div>';
		echo '<p class="apgbmwp-running" data-col="running"' . ( '' === $row['running'] ? ' hidden' : '' ) . '>' . esc_html( $row['running'] ) . '</p>';

		// Every button is printed; those a site does not allow stay hidden until it reports that it
		// does, so a «Refresh status» that finds APG Backup Suite shows them without a reload.
		echo '<div class="apgbmwp-widget-actions">';
		echo '<button type="button" class="ui mini basic button apgbmwp-site-action" data-action="status">' . esc_html__( 'Refresh status', 'apg-backup-suite-mainwp' ) . '</button>';
		echo '<button type="button" class="ui mini green button apgbmwp-site-action" data-action="backup_now" data-what="full" data-needs="idle"' . ( $row['installed'] && ! $row['busy'] ? '' : ' hidden' ) . '>' . esc_html__( 'Back up now', 'apg-backup-suite-mainwp' ) . '</button>';
		echo '<button type="button" class="ui mini basic button apgbmwp-site-action" data-action="list" data-needs="installed"' . ( $row['installed'] ? '' : ' hidden' ) . '>' . esc_html__( 'Show backups', 'apg-backup-suite-mainwp' ) . '</button>';
		echo '<button type="button" class="ui mini basic button apgbmwp-site-action" data-action="test_latest" data-needs="test"' . ( $row['complete'] && ! $row['busy'] ? '' : ' hidden' ) . '>' . esc_html__( 'Test the newest backup', 'apg-backup-suite-mainwp' ) . '</button>';
		echo '<button type="button" class="ui mini red basic button apgbmwp-site-action" data-action="cancel" data-needs="busy"' . ( $row['busy'] ? '' : ' hidden' ) . '>' . esc_html__( 'Cancel', 'apg-backup-suite-mainwp' ) . '</button>';
		echo '</div>';
		echo '<p class="apgbmwp-widget-result" aria-live="polite"></p>';
		echo '<div class="apgbmwp-list" hidden></div>';

		$lines = array(
			'state_label'  => __( 'State', 'apg-backup-suite-mainwp' ),
			'edition'      => __( 'Version', 'apg-backup-suite-mainwp' ),
			'last_job'     => __( 'Last job', 'apg-backup-suite-mainwp' ),
			'last_size'    => __( 'New data in the last backup', 'apg-backup-suite-mainwp' ),
			'count'        => __( 'Backups', 'apg-backup-suite-mainwp' ),
			'space'        => __( 'Space used', 'apg-backup-suite-mainwp' ),
			'destinations' => __( 'Destinations', 'apg-backup-suite-mainwp' ),
			'warnings'     => __( 'Warnings', 'apg-backup-suite-mainwp' ),
			'last_test'    => __( 'Restore test', 'apg-backup-suite-mainwp' ),
		);
		echo '<table class="ui mini very compact table"><tbody>';
		foreach ( $lines as $col => $label ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td class="right aligned" data-col="' . esc_attr( $col ) . '">' . esc_html( $row[ $col ] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '</div>';

		echo '<div class="ui two column grid mainwp-widget-footer"><div class="left aligned middle aligned column"><a href="' . esc_url( self::page_url() ) . '" class="ui mini basic button">' . esc_html__( 'Backups of every site', 'apg-backup-suite-mainwp' ) . '</a></div><div class="right aligned middle aligned column"></div></div>';
		echo '</div>';
	}
}
