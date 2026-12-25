=== APG Backup Suite for MainWP ===
Contributors: artprojectgroup
Donate link: https://artprojectgroup.com/shop/donation
Tags: mainwp, backup, backups, incremental backup, management
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: mainwp
Stable tag: 0.1.2
License: GNU General Public License v3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

See and run APG Backup Suite on your MainWP child sites from the Dashboard: last and next backup, destinations, warnings and backups on demand.

== Description ==
**APG Backup Suite for MainWP** is an extension for the [MainWP Dashboard](https://wordpress.org/plugins/mainwp/). It reads what **APG Backup Suite** reports on each child site at every sync and lets you start backups on those sites without logging into them one by one.

= Features =
* One page with every site: state of its backups, version, last backup, new data in it, last job, next scheduled backup, number of backups and space used.
* Filter the sites by state: up to date, needing attention, failing, running, without backups or without APG Backup Suite.
* Bulk actions on the selected sites: refresh status, back up now (everything, the files or the database), cancel what is running, and test the newest backup (needs the full version with an active license on the site).
* The browser processes the sites three at a time, with progress and a result on every row. Sites that cannot take an action are skipped with the reason.
* Primary backup system of MainWP: choose APG Backup Suite in the backup settings, for every site or only for some, and MainWP uses the real date of its last backup to warn you before updating.
* A widget on the MainWP Overview: sites up to date, sites needing attention with the reason, sites with a backup running and sites without APG Backup Suite.
* A Backups column in *Sites -> Manage Sites* with the state and the last backup of each site, plus "refresh status" and "back up now" in the bulk actions of that table.
* A widget on each site page: last and next backup, destinations, warnings, last restore test, the list of backups, and buttons to back up now, test the newest backup or cancel.
* Abilities for the MainWP REST API and the MainWP MCP server (WordPress 6.9 or later): list sites, get one site status, list the backups of a site and start a backup.
* Nothing is restored from the Dashboard, and no password, key or passphrase of the sites ever reaches it.
* Works with MainWP Team Control permissions.
* Multilingual: English and Spanish.

= Requirements =
* MainWP Dashboard on the Dashboard site.
* MainWP Child and APG Backup Suite (free or full) on every child site you want to manage, in a version that answers MainWP. The restore test needs the full version with an active license on the site.

= Privacy =
This extension does not call any external service. It only talks to your own child sites through the MainWP connection, and stores the reported figures in the MainWP Dashboard database.

= Translations =
* English: by [Art Project Group](https://artprojectgroup.com/) (default language).
* Spanish: by [Art Project Group](https://artprojectgroup.com/).

= More plugins =
You can find more [WordPress plugins](https://artprojectgroup.com/wordpress-plugins) at [Art Project Group](https://artprojectgroup.com) and on our [WordPress profile](https://profiles.wordpress.org/artprojectgroup/).

== Installation ==
1. Install the plugin on the site where the MainWP Dashboard runs, in one of the following ways:
 * Upload the `apg-backup-suite-mainwp` folder to the `/wp-content/plugins/` directory via FTP.
 * Download the ZIP of the [latest release](https://github.com/artprojectgroup/apg-backup-suite-mainwp/releases/latest) and upload it via *Plugins -> Add New -> Upload* in the WordPress administration panel.
2. Activate the plugin through the *Plugins* menu.
3. Sync your sites in MainWP. The extension page is under *Extensions -> APG Backup Suite for MainWP*.

== Frequently Asked Questions ==
= A site shows "Not installed" but APG Backup Suite is active there =
The table shows what the site reported at its last sync. Sync the site, or select it and run *Refresh status*. The child site also needs a version of APG Backup Suite that answers MainWP.

= Can I restore a backup from the Dashboard? =
No. Restoring is done on each site, in APG Backup Suite, where you can choose what to bring back.

= The backup started but the row still shows the old one =
Backups run in the background on each site. Run *Refresh status* after a while to see it running or finished.

= I do not see the Backups column in Manage Sites =
MainWP hides new columns by default. Open *Page Settings* (the gear icon) in *Sites -> Manage Sites* and turn it on in *Show columns*.

= How do I make MainWP use APG Backup Suite as its backup system? =
In the backup settings of MainWP, choose *APG Backup Suite* as the primary backup system and save. A site that uses another plugin can keep it in the settings of that site. MainWP only checks the date of the backup in the updates you start yourself, not in the automatic ones.

= Does it work if I do not sync "Others Data" in MainWP? =
The figures arrive with that part of the sync. If it is disabled in the MainWP sync settings, use *Refresh status* to read each site on demand.

== Changelog ==
= 0.1.2 =
* A site no longer shows as «Not installed» after updating something on it from MainWP: its data stays until the next sync.

= 0.1.1 =
* A site is no longer shown as failing when what failed was not a backup, such as the conversion of an old one; the last job says what it was.

= 0.1.0 =
* Initial release.
