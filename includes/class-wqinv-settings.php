<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central place for plugin settings, money and date formatting, and table names.
 */
class Wqinv_Settings {

	const OPTION = 'wqinv_settings';

	/** Full table name for a short name such as 'documents'. */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'wqinv_' . $name;
	}

	public static function defaults() {
		return array(
			// Your business, shown on every quote and invoice.
			'business_name'      => get_bloginfo( 'name' ),
			'business_address'   => '',
			'business_email'     => get_option( 'admin_email' ),
			'business_phone'     => '',
			'tax_number'         => '',
			'registration_no'    => '',
			'logo_id'            => 0,

			// Money.
			'currency_code'      => 'ZAR',
			'currency_symbol'    => 'R',
			'currency_position'  => 'before', // 'before' or 'after'.
			'decimals'           => 2,
			'thousand_sep'       => ' ',
			'decimal_sep'        => '.',

			// Numbering and terms.
			'invoice_prefix'     => 'INV-',
			'quote_prefix'       => 'QT-',
			'credit_prefix'      => 'CN-',
			'number_padding'     => 4,
			'payment_terms_days' => 14,
			'quote_valid_days'   => 30,
			'invoice_notes'      => '',
			'invoice_terms'      => '',
			'quote_terms'        => '',
			'bank_details'       => '',
			'pay_note'           => '',

			// Accounting.
			'fiscal_year_start'  => 1, // Month number.
			'report_basis'       => 'accrual', // 'accrual' or 'cash'.
			'expense_categories' => "Advertising\nBank charges\nInsurance\nOffice supplies\nProfessional fees\nRent\nSoftware and subscriptions\nTravel\nUtilities\nOther",

			// Look.
			'accent_color'       => '#0071e3',
			'highlight_color'    => '#34c759',

			// Email.
			'email_from_name'    => '',
			'email_copy_admin'   => 1,
			'tpl_invoice_subject' => __( 'Invoice {number} from {business_name}', 'webquick-invoicing' ),
			'tpl_invoice_body'    => __( "Hi {customer_name},\n\nPlease find your invoice {number} for {total}, due on {due_date}.\n\nView and print it here: {link}\n\nThank you,\n{business_name}", 'webquick-invoicing' ),
			'tpl_quote_subject'   => __( 'Quote {number} from {business_name}', 'webquick-invoicing' ),
			'tpl_quote_body'      => __( "Hi {customer_name},\n\nHere is your quote {number} for {total}, valid until {due_date}.\n\nView, accept or decline it here: {link}\n\nThank you,\n{business_name}", 'webquick-invoicing' ),
			'tpl_credit_note_subject' => __( 'Credit note {number} from {business_name}', 'webquick-invoicing' ),
			'tpl_credit_note_body'    => __( "Hi {customer_name},\n\nWe have issued credit note {number} for {total}.\n\nView it here: {link}\n\nThank you,\n{business_name}", 'webquick-invoicing' ),
			'tpl_receipt_subject' => __( 'Payment received for invoice {number}', 'webquick-invoicing' ),
			'tpl_receipt_body'    => __( "Hi {customer_name},\n\nThank you. We received your payment of {amount} for invoice {number}. Balance remaining: {balance}.\n\n{business_name}", 'webquick-invoicing' ),

			// General.
			'portal_page_id'     => 0,
			'delete_data'        => 0,
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key, $fallback = '' ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : $fallback;
	}

	public static function update( array $values ) {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		update_option( self::OPTION, array_merge( $saved, $values ) );
	}

	/** Format an amount with the currency symbol, e.g. R 1 234.50. */
	public static function money( $amount, $symbol = null ) {
		$s      = self::all();
		$symbol = null === $symbol ? $s['currency_symbol'] : $symbol;
		$num    = number_format( (float) $amount, (int) $s['decimals'], (string) $s['decimal_sep'], (string) $s['thousand_sep'] );
		$neg    = '-' === substr( $num, 0, 1 );
		$num    = ltrim( $num, '-' );
		$out    = 'after' === $s['currency_position'] ? $num . ' ' . $symbol : $symbol . ' ' . $num;
		return ( $neg ? '-' : '' ) . $out;
	}

	/** Plain number in the site's format (no symbol). */
	public static function number( $amount ) {
		$s = self::all();
		return number_format( (float) $amount, (int) $s['decimals'], (string) $s['decimal_sep'], (string) $s['thousand_sep'] );
	}

	/** Date (Y-m-d) in the site's date format. No timezone shifting. */
	public static function date( $ymd ) {
		if ( ! $ymd || '0000-00-00' === $ymd ) {
			return '';
		}
		return mysql2date( get_option( 'date_format' ), $ymd . ' 00:00:00' );
	}

	public static function today() {
		return current_time( 'Y-m-d' );
	}

	public static function add_days( $ymd, $days ) {
		return gmdate( 'Y-m-d', strtotime( $ymd . ' +' . (int) $days . ' days' ) );
	}

	public static function logo_url() {
		$id = (int) self::get( 'logo_id' );
		return $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
	}

	/** Expense categories as a clean array. */
	public static function expense_categories() {
		$lines = preg_split( '/\r\n|\r|\n/', (string) self::get( 'expense_categories' ) );
		return array_values( array_filter( array_map( 'trim', $lines ) ) );
	}

	/** Start of the current fiscal year as Y-m-d. */
	public static function fiscal_year_start() {
		$m     = max( 1, min( 12, (int) self::get( 'fiscal_year_start', 1 ) ) );
		$year  = (int) current_time( 'Y' );
		$start = sprintf( '%04d-%02d-01', $year, $m );
		return $start > self::today() ? sprintf( '%04d-%02d-01', $year - 1, $m ) : $start;
	}

	/** Safe hex colour from a posted value. */
	public static function clean_color( $value, $fallback ) {
		$value = sanitize_hex_color( $value );
		return $value ? $value : $fallback;
	}
}
