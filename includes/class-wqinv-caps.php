<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who can do what.
 *
 * Three levels, each a WordPress capability:
 *  - view:     see everything (lists, reports) but change nothing.
 *  - edit:     create and change quotes, invoices, payments, expenses, contacts and items.
 *  - settings: settings, taxes and import.
 *
 * Administrators have all three. The roles Invoicing Manager, Invoicing Accountant and Invoicing Viewer are added on
 * activation. Invoicing Customer is for people who log in to the customer portal and cannot enter wp-admin.
 */
class Wqinv_Admin_Caps {

	const LEVELS = array( 'view', 'edit', 'settings' );

	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_admins' ) );
		add_action( 'admin_init', array( __CLASS__, 'keep_customers_out' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_bar_for_customers' ) );
	}

	/** The capability name for a level, filterable so sites can map it to their own roles. */
	public static function cap( $level = 'edit' ) {
		$level = in_array( $level, self::LEVELS, true ) ? $level : 'edit';
		return apply_filters( 'wqinv_capability', 'wqinv_' . $level, $level );
	}

	public static function can( $level = 'edit' ) {
		return current_user_can( self::cap( $level ) );
	}

	/** Anyone who can manage the site can manage invoicing. */
	public static function grant_admins( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			foreach ( self::LEVELS as $level ) {
				$allcaps[ 'wqinv_' . $level ] = true;
			}
		}
		return $allcaps;
	}

	private static function is_customer_only( $user = null ) {
		$user = $user ? $user : wp_get_current_user();
		return $user && $user->exists() && in_array( 'wqinv_customer', (array) $user->roles, true ) && 1 === count( (array) $user->roles );
	}

	/** Customers use the portal page, not wp-admin. */
	public static function keep_customers_out() {
		if ( wp_doing_ajax() || ! self::is_customer_only() ) {
			return;
		}
		wp_safe_redirect( Wqinv_Portal::url() );
		exit;
	}

	public static function hide_bar_for_customers( $show ) {
		return self::is_customer_only() ? false : $show;
	}
}
