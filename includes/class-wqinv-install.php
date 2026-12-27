<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates database tables and schedules background jobs.
 */
class Wqinv_Install {

	public static function activate() {
		self::create_tables();
		self::seed();
		self::add_roles();
		if ( ! wp_next_scheduled( 'wqinv_daily' ) ) {
			wp_schedule_event( time() + 600, 'daily', 'wqinv_daily' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'wqinv_daily' );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'wqinv_db_version' ) !== WQINV_DB_VERSION ) {
			self::create_tables();
			self::add_roles();
		}
		if ( ! wp_next_scheduled( 'wqinv_daily' ) ) {
			wp_schedule_event( time() + 600, 'daily', 'wqinv_daily' );
		}
	}

	/**
	 * Three permission levels, each a capability: wqinv_view (see everything), wqinv_edit (create and change
	 * records) and wqinv_settings (settings, taxes, import). Administrators always have all three
	 * (see Wqinv_Admin::grant_admins()). Roles are removed on uninstall only.
	 */
	public static function add_roles() {
		add_role(
			'wqinv_manager',
			__( 'Invoicing Manager', 'webquick-invoicing' ),
			array(
				'read'          => true,
				'wqinv_view'     => true,
				'wqinv_edit'     => true,
				'wqinv_settings' => true,
			)
		);
		add_role(
			'wqinv_accountant',
			__( 'Invoicing Accountant', 'webquick-invoicing' ),
			array(
				'read'      => true,
				'wqinv_view' => true,
				'wqinv_edit' => true,
			)
		);
		add_role(
			'wqinv_viewer',
			__( 'Invoicing Viewer', 'webquick-invoicing' ),
			array(
				'read'      => true,
				'wqinv_view' => true,
			)
		);
		add_role(
			'wqinv_customer',
			__( 'Invoicing Customer', 'webquick-invoicing' ),
			array( 'read' => true )
		);
	}

	/** One default tax row so the first invoice can be created straight away. */
	private static function seed() {
		global $wpdb;
		$table = Wqinv_Settings::table( 'taxes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		if ( 0 === $count ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert(
				$table,
				array(
					'name'       => __( 'No tax', 'webquick-invoicing' ),
					'rate'       => 0,
					'is_default' => 1,
				)
			);
		}
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;
		$sql     = array();

		$sql[] = "CREATE TABLE {$p}wqinv_contacts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(20) NOT NULL DEFAULT 'customer',
  name varchar(190) NOT NULL,
  company varchar(190) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  phone varchar(60) NOT NULL DEFAULT '',
  address text NULL,
  tax_number varchar(60) NOT NULL DEFAULT '',
  notes text NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY type_status (type,status),
  KEY user_id (user_id)
) $charset;";

		$sql[] = "CREATE TABLE {$p}wqinv_items (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  sku varchar(60) NOT NULL DEFAULT '',
  description text NULL,
  rate decimal(14,2) NOT NULL DEFAULT 0.00,
  unit varchar(30) NOT NULL DEFAULT '',
  tax_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status (status)
) $charset;";

		$sql[] = "CREATE TABLE {$p}wqinv_taxes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  rate decimal(7,3) NOT NULL DEFAULT 0.000,
  is_default tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id)
) $charset;";

		$sql[] = "CREATE TABLE {$p}wqinv_documents (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  doc_type varchar(20) NOT NULL DEFAULT 'invoice',
  number varchar(40) NOT NULL,
  contact_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'draft',
  issue_date date NOT NULL,
  due_date date NOT NULL,
  reference varchar(120) NOT NULL DEFAULT '',
  subtotal decimal(14,2) NOT NULL DEFAULT 0.00,
  discount_type varchar(10) NOT NULL DEFAULT 'percent',
  discount_value decimal(14,2) NOT NULL DEFAULT 0.00,
  discount_total decimal(14,2) NOT NULL DEFAULT 0.00,
  tax_total decimal(14,2) NOT NULL DEFAULT 0.00,
  total decimal(14,2) NOT NULL DEFAULT 0.00,
  amount_paid decimal(14,2) NOT NULL DEFAULT 0.00,
  notes text NULL,
  terms text NULL,
  token varchar(64) NOT NULL DEFAULT '',
  source_id bigint(20) unsigned NOT NULL DEFAULT 0,
  recurring_id bigint(20) unsigned NOT NULL DEFAULT 0,
  sent_at datetime NULL,
  viewed_at datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY type_number (doc_type,number),
  KEY token (token),
  KEY contact_id (contact_id),
  KEY status_due (status,due_date)
) $charset;";

		$sql[] = "CREATE TABLE {$p}wqinv_lines (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  document_id bigint(20) unsigned NOT NULL,
  position int(11) NOT NULL DEFAULT 0,
  item_id bigint(20) unsigned NOT NULL DEFAULT 0,
  description text NULL,
  qty decimal(12,3) NOT NULL DEFAULT 1.000,
  rate decimal(14,2) NOT NULL DEFAULT 0.00,
  tax_id bigint(20) unsigned NOT NULL DEFAULT 0,
  tax_name varchar(100) NOT NULL DEFAULT '',
  tax_rate decimal(7,3) NOT NULL DEFAULT 0.000,
  net decimal(14,2) NOT NULL DEFAULT 0.00,
  tax_amount decimal(14,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY  (id),
  KEY document_id (document_id)
) $charset;";

		$sql[] = "CREATE TABLE {$p}wqinv_payments (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  document_id bigint(20) unsigned NOT NULL,
  contact_id bigint(20) unsigned NOT NULL DEFAULT 0,
  credit_id bigint(20) unsigned NOT NULL DEFAULT 0,
  amount decimal(14,2) NOT NULL DEFAULT 0.00,
  paid_on date NOT NULL,
  method varchar(40) NOT NULL DEFAULT 'bank',
  reference varchar(120) NOT NULL DEFAULT '',
  notes text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY document_id (document_id),
  KEY credit_id (credit_id),
  KEY paid_on (paid_on)
) $charset;";

		$sql[] = "CREATE TABLE {$p}wqinv_expenses (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  expense_date date NOT NULL,
  category varchar(120) NOT NULL DEFAULT '',
  vendor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  description varchar(255) NOT NULL DEFAULT '',
  amount decimal(14,2) NOT NULL DEFAULT 0.00,
  tax_id bigint(20) unsigned NOT NULL DEFAULT 0,
  tax_name varchar(100) NOT NULL DEFAULT '',
  tax_amount decimal(14,2) NOT NULL DEFAULT 0.00,
  total decimal(14,2) NOT NULL DEFAULT 0.00,
  method varchar(40) NOT NULL DEFAULT 'bank',
  reference varchar(120) NOT NULL DEFAULT '',
  receipt_id bigint(20) unsigned NOT NULL DEFAULT 0,
  notes text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY expense_date (expense_date),
  KEY category (category)
) $charset;";

		$sql[] = "CREATE TABLE {$p}wqinv_recurring (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  contact_id bigint(20) unsigned NOT NULL DEFAULT 0,
  every int(11) NOT NULL DEFAULT 1,
  period varchar(10) NOT NULL DEFAULT 'month',
  start_date date NOT NULL,
  end_date date NULL,
  next_date date NOT NULL,
  anchor_day tinyint(2) NOT NULL DEFAULT 1,
  max_runs int(11) NOT NULL DEFAULT 0,
  runs int(11) NOT NULL DEFAULT 0,
  send_mode varchar(10) NOT NULL DEFAULT 'draft',
  terms_days int(11) NOT NULL DEFAULT 14,
  reference varchar(120) NOT NULL DEFAULT '',
  discount_type varchar(10) NOT NULL DEFAULT 'percent',
  discount_value decimal(14,2) NOT NULL DEFAULT 0.00,
  items_json longtext NULL,
  notes text NULL,
  terms text NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  last_run date NULL,
  last_error varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY due (status,next_date)
) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
		update_option( 'wqinv_db_version', WQINV_DB_VERSION );
	}
}
