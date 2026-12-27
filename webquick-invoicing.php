<?php
/**
 * Plugin Name:       WebQuick Invoicing
 * Plugin URI:        https://webquick.co.za/webquick-invoicing-plugin/
 * Description:       Quotes, invoices, credit notes, recurring billing, payments, expenses and reports on your own WordPress site. A private page for every customer document, and a customer portal.
 * Version:           1.0.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Rankify SA
 * Author URI:        https://rankify.co.za/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       webquick-invoicing
 *
 * @package WebQuickInvoicing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WQINV_VERSION', '1.0.1' );
define( 'WQINV_DB_VERSION', '1' );

/** Add-ons check this to know which hooks and helpers exist. Bumped only on breaking changes. */
define( 'WQINV_API_VERSION', '1' );
define( 'WQINV_FILE', __FILE__ );
define( 'WQINV_DIR', plugin_dir_path( __FILE__ ) );
define( 'WQINV_URL', plugin_dir_url( __FILE__ ) );
define( 'WQINV_BASENAME', plugin_basename( __FILE__ ) );

require_once WQINV_DIR . 'includes/class-wqinv-settings.php';
require_once WQINV_DIR . 'includes/class-wqinv-caps.php';
require_once WQINV_DIR . 'includes/class-wqinv-install.php';
require_once WQINV_DIR . 'includes/class-wqinv-contacts.php';
require_once WQINV_DIR . 'includes/class-wqinv-items.php';
require_once WQINV_DIR . 'includes/class-wqinv-taxes.php';
require_once WQINV_DIR . 'includes/class-wqinv-documents.php';
require_once WQINV_DIR . 'includes/class-wqinv-payments.php';
require_once WQINV_DIR . 'includes/class-wqinv-expenses.php';
require_once WQINV_DIR . 'includes/class-wqinv-recurring.php';
require_once WQINV_DIR . 'includes/class-wqinv-reports.php';
require_once WQINV_DIR . 'includes/class-wqinv-emails.php';
require_once WQINV_DIR . 'includes/class-wqinv-public.php';
require_once WQINV_DIR . 'includes/class-wqinv-portal.php';
require_once WQINV_DIR . 'includes/class-wqinv-privacy.php';
require_once WQINV_DIR . 'includes/class-wqinv-optin.php';

register_activation_hook( __FILE__, array( 'Wqinv_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Wqinv_Install', 'deactivate' ) );

/**
 * Boot the plugin.
 *
 * Add-ons (for example a Pro plugin) should hook into 'wqinv_loaded', which fires
 * once everything above is ready.
 */
function wqinv_init() {
	Wqinv_Install::maybe_upgrade();
	Wqinv_Public::init();
	Wqinv_Portal::init();
	Wqinv_Admin_Caps::init();
	Wqinv_Emails::init();
	Wqinv_Privacy::init();
	Wqinv_Optin::init();

	add_action( 'wqinv_daily', array( 'Wqinv_Documents', 'daily' ) );

	if ( is_admin() ) {
		require_once WQINV_DIR . 'admin/class-wqinv-admin.php';
		require_once WQINV_DIR . 'admin/class-wqinv-admin-documents.php';
		require_once WQINV_DIR . 'admin/class-wqinv-admin-recurring.php';
		require_once WQINV_DIR . 'admin/class-wqinv-admin-contacts.php';
		require_once WQINV_DIR . 'admin/class-wqinv-admin-items.php';
		require_once WQINV_DIR . 'admin/class-wqinv-admin-payments.php';
		require_once WQINV_DIR . 'admin/class-wqinv-admin-expenses.php';
		require_once WQINV_DIR . 'admin/class-wqinv-admin-reports.php';
		require_once WQINV_DIR . 'includes/class-wqinv-import.php';
		require_once WQINV_DIR . 'admin/class-wqinv-admin-import.php';
		require_once WQINV_DIR . 'admin/class-wqinv-admin-settings.php';
		require_once WQINV_DIR . 'admin/class-wqinv-admin-gopro.php';
		Wqinv_Admin::init();
		require_once WQINV_DIR . 'includes/class-wqinv-plugin-info.php';
		Wqinv_Plugin_Info::init();
	}

	/**
	 * Fires when WebQuick Invoicing has finished loading.
	 */
	do_action( 'wqinv_loaded' );
}
add_action( 'plugins_loaded', 'wqinv_init' );
