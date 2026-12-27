<?php
/**
 * "Go Pro" screen: the four plans at a glance, linking to the plugin's page on webquick.co.za.
 *
 * Shown only while Pro is not active. Pro is a separate plugin that defines wqinv_pro_active().
 * Nothing in the free plugin is locked or limited: Pro only adds features that are not in this plugin.
 *
 * @package WebQuickInvoicing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wqinv_Admin_GoPro {

	const URL = 'https://webquick.co.za/webquick-invoicing-plugin/';

	public static function pro_active() {
		return function_exists( 'wqinv_pro_active' ) && wqinv_pro_active();
	}

	public static function register( $cap ) {
		if ( self::pro_active() ) {
			return;
		}
		add_submenu_page( 'wqinv', __( 'Go Pro', 'webquick-invoicing' ), __( '★ Go Pro', 'webquick-invoicing' ), $cap, 'wqinv-gopro', array( __CLASS__, 'render' ) );
	}

	/**
	 * The four plans. Edit prices and features here.
	 *
	 * @return array[] Each: name, price, note, features, featured, current.
	 */
	public static function plans() {
		$pro = array(
			__( 'Everything in the free plugin', 'webquick-invoicing' ),
			__( 'Online payment links on invoices', 'webquick-invoicing' ),
			__( 'Automatic payment reminders and late fees', 'webquick-invoicing' ),
			__( 'Recurring expenses and bills', 'webquick-invoicing' ),
			__( 'Multi-currency', 'webquick-invoicing' ),
			__( 'Bank statement import and reconciliation', 'webquick-invoicing' ),
			__( 'PDF attachments on emails', 'webquick-invoicing' ),
			__( 'Balance sheet and cash flow reports', 'webquick-invoicing' ),
			__( 'Updates and email support', 'webquick-invoicing' ),
		);
		return array(
			array(
				'name'     => __( 'Free', 'webquick-invoicing' ),
				'price'    => '$0',
				'note'     => __( 'Everything you have now. No limits, no trial.', 'webquick-invoicing' ),
				'features' => array(
					__( 'Customers, items and taxes', 'webquick-invoicing' ),
					__( 'Quotes, invoices and credit notes', 'webquick-invoicing' ),
					__( 'Recurring invoices', 'webquick-invoicing' ),
					__( 'Payments and expenses', 'webquick-invoicing' ),
					__( 'Reports with CSV download', 'webquick-invoicing' ),
					__( 'Customer portal and user roles', 'webquick-invoicing' ),
					__( 'Import from Zoho Books', 'webquick-invoicing' ),
					__( 'Support in the WordPress.org forum', 'webquick-invoicing' ),
				),
				'featured' => false,
				'current'  => true,
			),
			array(
				'name'     => __( 'Pro: 1 site', 'webquick-invoicing' ),
				'price'    => '$49',
				'note'     => __( 'For a single website.', 'webquick-invoicing' ),
				'features' => $pro,
				'featured' => true,
				'current'  => false,
			),
			array(
				'name'     => __( 'Pro: up to 5 sites', 'webquick-invoicing' ),
				'price'    => '$99',
				'note'     => __( 'For small portfolios.', 'webquick-invoicing' ),
				'features' => array( __( 'Everything in Pro', 'webquick-invoicing' ), __( 'Up to 5 sites', 'webquick-invoicing' ), __( 'Priority email support', 'webquick-invoicing' ) ),
				'featured' => false,
				'current'  => false,
			),
			array(
				'name'     => __( 'Agency: 50 sites', 'webquick-invoicing' ),
				'price'    => '$249',
				'note'     => __( 'For agencies and freelancers.', 'webquick-invoicing' ),
				'features' => array( __( 'Everything in Pro', 'webquick-invoicing' ), __( 'Up to 50 sites', 'webquick-invoicing' ), __( 'Priority email support', 'webquick-invoicing' ) ),
				'featured' => false,
				'current'  => false,
			),
		);
	}

	public static function render() {
		if ( ! Wqinv_Admin::can( 'view' ) ) {
			return;
		}
		$url = self::URL . '#pricing';

		echo '<div class="wrap wqinv-admin">';
		Wqinv_Admin::brand_header();
		echo '<h1>' . esc_html__( 'Go Pro', 'webquick-invoicing' ) . '</h1>';
		echo '<p class="wqinv-lead">' . esc_html__( 'The free plugin is complete: nothing is locked and there are no limits. Pro is a separate plugin with extra tools that help you get paid faster and see more. Prices are in US dollars per year.', 'webquick-invoicing' ) . '</p>';
		echo '<div class="wqinv-plans wqinv-plans-four">';
		foreach ( self::plans() as $p ) {
			echo '<div class="wqinv-plan' . ( $p['featured'] ? ' feat' : '' ) . '">';
			if ( $p['featured'] ) {
				echo '<span class="wqinv-plan-flag">' . esc_html__( 'Most popular', 'webquick-invoicing' ) . '</span>';
			}
			echo '<h3>' . esc_html( $p['name'] ) . '</h3><div class="amt">' . esc_html( $p['price'] ) . ' <small>' . esc_html( $p['current'] ? __( 'always', 'webquick-invoicing' ) : __( 'per year', 'webquick-invoicing' ) ) . '</small></div><p>' . esc_html( $p['note'] ) . '</p><ul>';
			foreach ( $p['features'] as $f ) {
				echo '<li>' . esc_html( $f ) . '</li>';
			}
			echo '</ul>';
			if ( $p['current'] ) {
				echo '<span class="button button-hero wqinv-plan-current" aria-disabled="true">' . esc_html__( 'Your plan', 'webquick-invoicing' ) . '</span>';
			} else {
				echo '<a class="button button-primary button-hero" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'See plans and buy', 'webquick-invoicing' ) . '</a>';
			}
			echo '</div>';
		}
		echo '</div>';
		echo '<p class="description wqinv-lead">' . esc_html__( 'Questions before you buy, or stuck on setup? Pro comes with email support from the people who build the plugin.', 'webquick-invoicing' ) . '</p>';
		echo '<p><a href="' . esc_url( self::URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read more about WebQuick Invoicing on webquick.co.za', 'webquick-invoicing' ) . '</a></p></div>';
	}
}
