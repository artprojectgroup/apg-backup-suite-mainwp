<?php
/**
 * Plugin Name:       APG Backup Suite for MainWP
 * Plugin URI:        https://artprojectgroup.es/plugins-para-wordpress/apg-backup-suite-for-mainwp
 * Description:       See and run APG Backup Suite on all your MainWP child sites from the Dashboard: last backup and its state, next scheduled backup, destinations, warnings, and backups on demand, site by site or in bulk.
 * Version:           0.1.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Requires Plugins:  mainwp
 * Author:            Art Project Group
 * Author URI:        https://artprojectgroup.es
 * License:           GNU General Public License v3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       apg-backup-suite-mainwp
 * Domain Path:       /languages
 *
 * @package APG_Backup_Suite_MainWP
 */

defined( 'ABSPATH' ) || exit;

define( 'APGBMWP_VERSION', '0.1.1' );
define( 'APGBMWP_FILE', __FILE__ );
define( 'APGBMWP_DIR', __DIR__ . '/' );
define( 'APGBMWP_URL', plugin_dir_url( __FILE__ ) );
define( 'APGBMWP_SLUG', 'apg-backup-suite-mainwp' );
// Name of the MainWP website option that holds what each child reports.
define( 'APGBMWP_OPTION', 'apg_backup_data' );

require_once APGBMWP_DIR . 'includes/class-apgbmwp-data.php';
require_once APGBMWP_DIR . 'includes/class-apgbmwp-actions.php';
require_once APGBMWP_DIR . 'includes/class-apgbmwp-format.php';
require_once APGBMWP_DIR . 'includes/class-apgbmwp-mainwp.php';
require_once APGBMWP_DIR . 'includes/class-apgbmwp-primary.php';
require_once APGBMWP_DIR . 'includes/class-apgbmwp-service.php';
require_once APGBMWP_DIR . 'includes/class-apgbmwp-sync.php';
require_once APGBMWP_DIR . 'includes/class-apgbmwp-admin.php';
require_once APGBMWP_DIR . 'includes/class-apgbmwp-abilities.php';
require_once APGBMWP_DIR . 'includes/class-apgbmwp-plugin.php';

APGBMWP_Plugin::instance();
