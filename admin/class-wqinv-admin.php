<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu, shared helpers and the dashboard page.
 */
class Wqinv_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'highlight_parent' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'menu_icon_css' ) );
		add_filter( 'plugin_action_links_' . WQINV_BASENAME, array( __CLASS__, 'action_links' ) );

		$handlers = array(
			'wqinv_save_document'   => array( 'Wqinv_Admin_Documents', 'handle_save' ),
			'wqinv_document_action' => array( 'Wqinv_Admin_Documents', 'handle_action' ),
			'wqinv_save_recurring'  => array( 'Wqinv_Admin_Recurring', 'handle_save' ),
			'wqinv_recurring_action' => array( 'Wqinv_Admin_Recurring', 'handle_action' ),
			'wqinv_credit_apply'    => array( 'Wqinv_Admin_Documents', 'handle_credit_apply' ),
			'wqinv_credit_refund'   => array( 'Wqinv_Admin_Documents', 'handle_credit_refund' ),
			'wqinv_save_contact'    => array( 'Wqinv_Admin_Contacts', 'handle_save' ),
			'wqinv_delete_contact'  => array( 'Wqinv_Admin_Contacts', 'handle_delete' ),
			'wqinv_save_item'       => array( 'Wqinv_Admin_Items', 'handle_save' ),
			'wqinv_delete_item'     => array( 'Wqinv_Admin_Items', 'handle_delete' ),
			'wqinv_save_payment'    => array( 'Wqinv_Admin_Payments', 'handle_save' ),
			'wqinv_delete_payment'  => array( 'Wqinv_Admin_Payments', 'handle_delete' ),
			'wqinv_save_expense'    => array( 'Wqinv_Admin_Expenses', 'handle_save' ),
			'wqinv_delete_expense'  => array( 'Wqinv_Admin_Expenses', 'handle_delete' ),
			'wqinv_export_report'   => array( 'Wqinv_Admin_Reports', 'handle_export' ),
			'wqinv_save_settings'   => array( 'Wqinv_Admin_Settings', 'handle_save_settings' ),
			'wqinv_import_upload'  => array( 'Wqinv_Admin_Import', 'handle_upload' ),
			'wqinv_import_start'   => array( 'Wqinv_Admin_Import', 'handle_start' ),
			'wqinv_import_undo'    => array( 'Wqinv_Admin_Import', 'handle_undo' ),
			'wqinv_import_discard' => array( 'Wqinv_Admin_Import', 'handle_discard' ),
			'wqinv_save_tax'        => array( 'Wqinv_Admin_Settings', 'handle_save_tax' ),
			'wqinv_delete_tax'      => array( 'Wqinv_Admin_Settings', 'handle_delete_tax' ),
		);
		foreach ( $handlers as $action => $callback ) {
			add_action( 'admin_post_' . $action, $callback );
		}
	}

	/** Capability name for a level: 'view', 'edit' or 'settings'. See Wqinv_Admin_Caps. */
	public static function cap( $level = 'edit' ) {
		return Wqinv_Admin_Caps::cap( $level );
	}

	public static function can( $level = 'view' ) {
		return Wqinv_Admin_Caps::can( $level );
	}

	/* ------------------------------------------------------------------- menu */

	public static function menu() {
		$view     = self::cap( 'view' );
		$settings = self::cap( 'settings' );

		add_menu_page( __( 'WebQuick Invoicing', 'webquick-invoicing' ), __( 'WQ Invoicing', 'webquick-invoicing' ), $view, 'wqinv', array( __CLASS__, 'page_dashboard' ), 'none', 27 ); // The icon is drawn by menu_icon_css() so it is always white.
		add_submenu_page( 'wqinv', __( 'Dashboard', 'webquick-invoicing' ), __( 'Dashboard', 'webquick-invoicing' ), $view, 'wqinv', array( __CLASS__, 'page_dashboard' ) );
		add_submenu_page( 'wqinv', __( 'Invoices', 'webquick-invoicing' ), __( 'Invoices', 'webquick-invoicing' ), $view, 'wqinv-invoices', array( 'Wqinv_Admin_Documents', 'render_invoices' ) );
		add_submenu_page( 'wqinv', __( 'Recurring Invoices', 'webquick-invoicing' ), __( 'Recurring', 'webquick-invoicing' ), $view, 'wqinv-recurring', array( 'Wqinv_Admin_Recurring', 'render' ) );
		add_submenu_page( 'wqinv', __( 'Quotes', 'webquick-invoicing' ), __( 'Quotes', 'webquick-invoicing' ), $view, 'wqinv-quotes', array( 'Wqinv_Admin_Documents', 'render_quotes' ) );
		add_submenu_page( 'wqinv', __( 'Credit Notes', 'webquick-invoicing' ), __( 'Credit Notes', 'webquick-invoicing' ), $view, 'wqinv-credit-notes', array( 'Wqinv_Admin_Documents', 'render_credit_notes' ) );
		add_submenu_page( 'wqinv', __( 'Payments Received', 'webquick-invoicing' ), __( 'Payments', 'webquick-invoicing' ), $view, 'wqinv-payments', array( 'Wqinv_Admin_Payments', 'render' ) );
		add_submenu_page( 'wqinv', __( 'Expenses', 'webquick-invoicing' ), __( 'Expenses', 'webquick-invoicing' ), $view, 'wqinv-expenses', array( 'Wqinv_Admin_Expenses', 'render' ) );
		add_submenu_page( 'wqinv', __( 'Contacts', 'webquick-invoicing' ), __( 'Contacts', 'webquick-invoicing' ), $view, 'wqinv-contacts', array( 'Wqinv_Admin_Contacts', 'render' ) );
		add_submenu_page( 'wqinv', __( 'Items', 'webquick-invoicing' ), __( 'Items', 'webquick-invoicing' ), $view, 'wqinv-items', array( 'Wqinv_Admin_Items', 'render' ) );
		add_submenu_page( 'wqinv', __( 'Reports', 'webquick-invoicing' ), __( 'Reports', 'webquick-invoicing' ), $view, 'wqinv-reports', array( 'Wqinv_Admin_Reports', 'render' ) );
		add_submenu_page( 'wqinv', __( 'Taxes', 'webquick-invoicing' ), __( 'Taxes', 'webquick-invoicing' ), $settings, 'wqinv-taxes', array( 'Wqinv_Admin_Settings', 'render_taxes' ) );
		add_submenu_page( 'wqinv', __( 'Import', 'webquick-invoicing' ), __( 'Import', 'webquick-invoicing' ), $settings, 'wqinv-import', array( 'Wqinv_Admin_Import', 'render' ) );
		add_submenu_page( 'wqinv', __( 'Settings', 'webquick-invoicing' ), __( 'Settings', 'webquick-invoicing' ), $settings, 'wqinv-settings', array( 'Wqinv_Admin_Settings', 'render_settings' ) );

		Wqinv_Admin_GoPro::register( $view );

		/**
		 * Lets add-ons add their own pages under the Invoicing menu.
		 *
		 * @param string $parent_slug Parent menu slug.
		 * @param string $capability  Capability required to see the invoicing data.
		 */
		do_action( 'wqinv_admin_menu', 'wqinv', $view );
	}

	/** Pages reachable by tab or link but left out of the sidebar: child slug => the sidebar item to highlight. */
	public static function hidden_pages() {
		return (array) apply_filters( 'wqinv_hidden_menu_pages', array( 'wqinv-taxes' => 'wqinv-settings', 'wqinv-import' => 'wqinv-settings' ) );
	}

	private static function hidden_menu_css() {
		$css = '';
		foreach ( array_keys( self::hidden_pages() ) as $slug ) {
			$css .= '#adminmenu .wp-submenu a[href$="page=' . sanitize_key( $slug ) . '"]{display:none}';
		}
		return $css;
	}

	public static function highlight_parent( $submenu_file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, only picks which menu item is highlighted.
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$hidden = self::hidden_pages();
		return isset( $hidden[ $page ] ) ? $hidden[ $page ] : $submenu_file;
	}

	/** Read-only users get a body class that hides the buttons they cannot use. The server still checks every action. */
	public static function body_class( $classes ) {
		return ! self::can( 'edit' ) ? $classes . ' wqinv-readonly' : $classes;
	}

	/** Message shown instead of a form the person is not allowed to use. */
	public static function deny() {
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Your role can view this data but not change it.', 'webquick-invoicing' ) . '</p></div>';
	}

	public static function tabs( $current, array $tabs ) {
		echo '<h2 class="nav-tab-wrapper wqinv-tabs">';
		foreach ( $tabs as $slug => $label ) {
			echo '<a class="nav-tab' . ( $slug === $current ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $slug ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</h2>';
	}

	public static function settings_tabs( $current ) {
		self::tabs(
			$current,
			array(
				'wqinv-settings' => __( 'Settings', 'webquick-invoicing' ),
				'wqinv-taxes'    => __( 'Taxes', 'webquick-invoicing' ),
				'wqinv-import'   => __( 'Import', 'webquick-invoicing' ),
			)
		);
	}

	public static function action_links( $links ) {
		$extra = array( '<a href="' . esc_url( self::url( 'wqinv-settings' ) ) . '">' . esc_html__( 'Settings', 'webquick-invoicing' ) . '</a>' );
		return array_merge( $extra, $links );
	}

	public static function menu_icon_css() {
		$url = esc_url( WQINV_URL . 'assets/img/menu-icon.svg' );
		wp_register_style( 'wqinv-menu-icon', false, array(), WQINV_VERSION );
		wp_enqueue_style( 'wqinv-menu-icon' );
		wp_add_inline_style( 'wqinv-menu-icon', '#adminmenu .wp-submenu a[href$="page=wqinv-gopro"]{color:#5be37d;font-weight:600}#adminmenu .toplevel_page_wqinv .wp-menu-image{background:url("' . $url . '") no-repeat center / 18px 18px;}#adminmenu .toplevel_page_wqinv .wp-menu-image:before{content:"";}' . self::hidden_menu_css() );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'wqinv' ) ) {
			return;
		}
		wp_enqueue_style( 'wqinv-admin', WQINV_URL . 'assets/css/admin.css', array(), WQINV_VERSION );
		if ( false !== strpos( (string) $hook, 'wqinv-settings' ) || false !== strpos( (string) $hook, 'wqinv-expenses' ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( 'wqinv-admin', WQINV_URL . 'assets/js/admin.js', array( 'jquery' ), WQINV_VERSION, true );

		$items = array();
		foreach ( Wqinv_Items::all( true ) as $i ) {
			$items[] = array(
				'id'          => (int) $i->id,
				'name'        => $i->name,
				'description' => '' !== (string) $i->description ? $i->description : $i->name,
				'rate'        => (float) $i->rate,
				'tax_id'      => (int) $i->tax_id,
			);
		}
		$taxes = array();
		foreach ( Wqinv_Taxes::all() as $t ) {
			$taxes[ (int) $t->id ] = (float) $t->rate;
		}
		$s = Wqinv_Settings::all();
		wp_localize_script(
			'wqinv-admin',
			'WQINV_ADMIN',
			array(
				'copy'      => __( 'Copy', 'webquick-invoicing' ),
				'copied'    => __( 'Copied', 'webquick-invoicing' ),
				'chooseImg' => __( 'Choose image', 'webquick-invoicing' ),
				'useImg'    => __( 'Use this image', 'webquick-invoicing' ),
				'items'     => $items,
				'taxes'     => $taxes,
				'money'     => array(
					'symbol'   => $s['currency_symbol'],
					'position' => $s['currency_position'],
					'decimals' => (int) $s['decimals'],
					'thousand' => $s['thousand_sep'],
					'decimal'  => $s['decimal_sep'],
				),
			)
		);
	}

	/* ---------------------------------------------------------------- helpers */

	public static function url( $page, array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) );
	}

	/** Nonce-protected link to an admin-post action (for GET links such as delete). */
	public static function action_url( $action, array $args = array() ) {
		$args['action'] = $action;
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), $action );
	}

	/** Verify capability and nonce for an admin-post handler. Call first in every handler. */
	public static function check( $action, $level = 'edit' ) {
		if ( ! self::can( $level ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'webquick-invoicing' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	public static function posted_array( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified in Wqinv_Admin::check().
		if ( ! isset( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in check(); map_deep sanitises every value.
		return map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_textarea_field' );
	}

	public static function posted_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified in Wqinv_Admin::check().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	public static function posted_textarea( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified in Wqinv_Admin::check().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	public static function posted_int( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified in Wqinv_Admin::check().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : 0;
	}

	/** A decimal number typed by a person. Accepts a comma as the decimal mark. */
	public static function posted_float( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified in Wqinv_Admin::check().
		$raw = isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		return self::to_float( $raw );
	}

	public static function to_float( $raw ) {
		$raw = str_replace( array( ' ', "\xc2\xa0" ), '', (string) $raw );
		if ( false !== strpos( $raw, ',' ) && false === strpos( $raw, '.' ) ) {
			$raw = str_replace( ',', '.', $raw );
		} else {
			$raw = str_replace( ',', '', $raw );
		}
		return is_numeric( $raw ) ? (float) $raw : 0.0;
	}

	public static function posted_date( $key ) {
		$value = self::posted_text( $key );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
	}

	public static function query_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filter.
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	public static function query_int( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filter.
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 0;
	}

	/** Integer from the query string for GET actions that passed check(). */
	public static function requested_int( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce is verified in Wqinv_Admin::check().
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 0;
	}

	public static function redirect( $page, array $args = array() ) {
		wp_safe_redirect( self::url( $page, $args ) );
		exit;
	}

	/** Open a POST form for an admin-post handler (adds action field and nonce). */
	public static function form_start( $action, array $hidden = array(), $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $confirm ? ' data-wqinv-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
		foreach ( $hidden as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
	}

	/** Branded header at the top of every plugin screen. */
	public static function brand_header() {
		echo '<div class="wqinv-brand">';
		echo '<img class="wqinv-brand-icon" src="' . esc_url( WQINV_URL . 'assets/img/icon.svg' ) . '" alt="" width="46" height="46">';
		echo '<div class="wqinv-brand-text"><span class="wqinv-brand-line"><span class="wqinv-brand-name">' . esc_html__( 'WebQuick Invoicing', 'webquick-invoicing' ) . '</span>';
		echo '<span class="wqinv-brand-version">' . esc_html( 'v' . WQINV_VERSION ) . '</span></span>';
		echo '<span class="wqinv-brand-tag">' . esc_html__( 'Invoicing and accounting for your own website', 'webquick-invoicing' ) . '</span></div>';
		echo '<span class="wqinv-brand-actions"><a class="wqinv-brand-site" href="' . esc_url( 'https://webquick.co.za/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'webquick.co.za', 'webquick-invoicing' ) . '</a></span></div>';
	}

	/** A tip line starting with the word "Hint:". $html may contain code, strong, em and links; escape variable text first. */
	public static function hint( $html ) {
		$allowed = array(
			'code'   => array(),
			'strong' => array(),
			'em'     => array(),
			'a'      => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		);
		echo '<p class="description wqinv-hint-line"><strong>' . esc_html__( 'Hint:', 'webquick-invoicing' ) . '</strong> ' . wp_kses( $html, $allowed ) . '</p>';
	}

	public static function notices() {
		$msg = self::query_text( 'wqinv_msg' );
		$err = self::query_text( 'wqinv_err' );
		if ( '' !== $msg ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
		if ( '' !== $err ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $err ) . '</p></div>';
		}
	}

	/** Status badge. Returns markup that is already escaped. */
	public static function badge( $status, $type = 'invoice' ) {
		$labels = Wqinv_Documents::statuses( $type );
		$label  = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
		return '<span class="wqinv-badge wqinv-badge-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}

	/** Previous / next links under a list. */
	public static function pagination( $page_slug, $total, $per_page, array $args = array() ) {
		$pages   = (int) ceil( $total / $per_page );
		$current = max( 1, self::query_int( 'paged' ) );
		if ( $pages <= 1 ) {
			return;
		}
		echo '<div class="tablenav"><div class="tablenav-pages">';
		/* translators: 1: number of items */
		echo '<span class="displaying-num">' . esc_html( sprintf( _n( '%s item', '%s items', $total, 'webquick-invoicing' ), number_format_i18n( $total ) ) ) . '</span> ';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'      => self::url( $page_slug, $args ) . '&paged=%#%',
					'format'    => '',
					'current'   => $current,
					'total'     => $pages,
					'prev_text' => '&lsaquo;',
					'next_text' => '&rsaquo;',
				)
			)
		);
		echo '</div></div>';
	}

	public static function contact_options( $selected = 0, $type = 'customer' ) {
		foreach ( Wqinv_Contacts::all( array( 'type' => $type, 'status' => 'active' ) ) as $c ) {
			echo '<option value="' . esc_attr( $c->id ) . '"' . selected( (int) $selected, (int) $c->id, false ) . '>' . esc_html( Wqinv_Contacts::label( $c ) ) . '</option>';
		}
	}

	public static function tax_options( $selected = 0, $blank = true ) {
		if ( $blank ) {
			echo '<option value="0">' . esc_html__( 'No tax', 'webquick-invoicing' ) . '</option>';
		}
		foreach ( Wqinv_Taxes::all() as $t ) {
			echo '<option value="' . esc_attr( $t->id ) . '"' . selected( (int) $selected, (int) $t->id, false ) . '>' . esc_html( $t->name . ' (' . rtrim( rtrim( number_format( (float) $t->rate, 3, '.', '' ), '0' ), '.' ) . '%)' ) . '</option>';
		}
	}

	/* -------------------------------------------------------------- dashboard */

	public static function page_dashboard() {
		if ( ! self::can( 'view' ) ) {
			return;
		}
		$d = Wqinv_Reports::dashboard();

		echo '<div class="wrap wqinv-admin">';
		self::brand_header();
		self::notices();
		echo '<h1>' . esc_html__( 'Dashboard', 'webquick-invoicing' ) . '</h1>';

		$has_contacts = Wqinv_Contacts::count( array( 'type' => 'customer' ) ) > 0;
		$has_docs     = Wqinv_Documents::query( array( 'limit' => 1 ) )['total'] > 0;
		if ( ! $has_contacts || ! $has_docs ) {
			echo '<div class="wqinv-start"><h2>' . esc_html__( 'Getting started', 'webquick-invoicing' ) . '</h2><ol>';
			$steps = array(
				array( true, __( 'Install WebQuick Invoicing', 'webquick-invoicing' ) ),
				array( '' !== (string) Wqinv_Settings::get( 'bank_details' ) || '' !== (string) Wqinv_Settings::get( 'business_address' ), '<a href="' . esc_url( self::url( 'wqinv-settings' ) ) . '">' . esc_html__( 'Add your business details, logo and bank details', 'webquick-invoicing' ) . '</a>' ),
				array( count( Wqinv_Taxes::all() ) > 1, '<a href="' . esc_url( self::url( 'wqinv-taxes' ) ) . '">' . esc_html__( 'Add your tax rate (for example VAT)', 'webquick-invoicing' ) . '</a>' ),
				array( $has_contacts, '<a href="' . esc_url( self::url( 'wqinv-contacts', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add your first customer', 'webquick-invoicing' ) . '</a>' ),
				array( $has_docs, '<a href="' . esc_url( self::url( 'wqinv-invoices', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Create your first invoice', 'webquick-invoicing' ) . '</a>' ),
			);
			foreach ( $steps as $step ) {
				echo '<li' . ( $step[0] ? ' class="is-done"' : '' ) . '>' . wp_kses_post( $step[1] ) . '</li>';
			}
			echo '</ol></div>';
		}

		echo '<div class="wqinv-stats">';
		$stats = array(
			array( Wqinv_Settings::money( $d['receivables'] ), __( 'Total receivables', 'webquick-invoicing' ) . ' (' . $d['open_count'] . ')' ),
			array( Wqinv_Settings::money( $d['overdue'] ), __( 'Overdue', 'webquick-invoicing' ) . ' (' . $d['overdue_count'] . ')' ),
			array( Wqinv_Settings::money( $d['income'] ), __( 'Received this year', 'webquick-invoicing' ) ),
			array( Wqinv_Settings::money( $d['expenses'] ), __( 'Expenses this year', 'webquick-invoicing' ) ),
			array( Wqinv_Settings::money( $d['profit'] ), __( 'Cash profit this year', 'webquick-invoicing' ) ),
		);
		foreach ( $stats as $st ) {
			echo '<div class="wqinv-stat"><span class="wqinv-stat-num">' . esc_html( $st[0] ) . '</span><span class="wqinv-stat-label">' . esc_html( $st[1] ) . '</span></div>';
		}
		echo '</div>';
		/* translators: %s: start date of the financial year */
		self::hint( sprintf( esc_html__( 'Year to date figures start on %s. Change the first month of your financial year under Settings.', 'webquick-invoicing' ), esc_html( Wqinv_Settings::date( $d['year_start'] ) ) ) );

		// Money in and out, last 12 months. Pure CSS bars, no chart library.
		$series = Wqinv_Reports::monthly( 12 );
		$max    = 0.0;
		foreach ( $series as $m ) {
			$max = max( $max, $m['in'], $m['out'] );
		}
		echo '<h2>' . esc_html__( 'Money in and out, last 12 months', 'webquick-invoicing' ) . '</h2>';
		echo '<div class="wqinv-chart" role="img" aria-label="' . esc_attr__( 'Bar chart of payments received and expenses for each of the last 12 months', 'webquick-invoicing' ) . '">';
		foreach ( $series as $m ) {
			$in  = $max > 0 ? round( $m['in'] / $max * 100, 1 ) : 0;
			$out = $max > 0 ? round( $m['out'] / $max * 100, 1 ) : 0;
			echo '<div class="wqinv-chart-col"><div class="wqinv-chart-bars"><span class="in" style="height:' . esc_attr( $in ) . '%" title="' . esc_attr( Wqinv_Settings::money( $m['in'] ) ) . '"></span><span class="out" style="height:' . esc_attr( $out ) . '%" title="' . esc_attr( Wqinv_Settings::money( $m['out'] ) ) . '"></span></div><small>' . esc_html( $m['label'] ) . '</small></div>';
		}
		echo '</div><p class="wqinv-legend"><span class="in"></span> ' . esc_html__( 'Received', 'webquick-invoicing' ) . ' &nbsp; <span class="out"></span> ' . esc_html__( 'Spent', 'webquick-invoicing' ) . '</p>';

		/** Fires on the dashboard above the "Needs attention" list. */
		do_action( 'wqinv_dashboard_after' );

		echo '<h2>' . esc_html__( 'Needs attention', 'webquick-invoicing' ) . '</h2>';
		$late = Wqinv_Documents::query( array( 'doc_type' => 'invoice', 'status' => 'overdue', 'limit' => 5 ) );
		Wqinv_Admin_Documents::table( $late['rows'], 'invoice', true );
		echo '<p>';
		echo '<a class="button button-primary" href="' . esc_url( self::url( 'wqinv-invoices', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'New invoice', 'webquick-invoicing' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( self::url( 'wqinv-quotes', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'New quote', 'webquick-invoicing' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( self::url( 'wqinv-expenses', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Record expense', 'webquick-invoicing' ) . '</a>';
		echo '</p></div>';
	}
}
