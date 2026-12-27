<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings and Taxes screens.
 */
class Wqinv_Admin_Settings {

	private static function text_row( $key, $label, $s, $type = 'text', $desc = '' ) {
		echo '<tr><th><label for="wqinv-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input class="regular-text" type="' . esc_attr( $type ) . '" id="wqinv-' . esc_attr( $key ) . '" name="s[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $s[ $key ] ) . '">';
		if ( '' !== $desc ) {
			echo '<p class="description">' . esc_html( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function area_row( $key, $label, $s, $rows = 3, $desc = '' ) {
		echo '<tr><th><label for="wqinv-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><textarea class="large-text" rows="' . esc_attr( $rows ) . '" id="wqinv-' . esc_attr( $key ) . '" name="s[' . esc_attr( $key ) . ']">' . esc_textarea( (string) $s[ $key ] ) . '</textarea>';
		if ( '' !== $desc ) {
			echo '<p class="description">' . esc_html( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}

	public static function render_settings() {
		if ( ! Wqinv_Admin::can( 'settings' ) ) {
			return;
		}
		$s = Wqinv_Settings::all();

		echo '<div class="wrap wqinv-admin">';
		Wqinv_Admin::brand_header();
		Wqinv_Admin::notices();
		echo '<h1>' . esc_html__( 'Settings', 'webquick-invoicing' ) . '</h1>';
		Wqinv_Admin::settings_tabs( 'wqinv-settings' );
		Wqinv_Admin::form_start( 'wqinv_save_settings' );

		echo '<h2>' . esc_html__( 'Your business', 'webquick-invoicing' ) . '</h2><p class="description">' . esc_html__( 'Shown at the top of every quote, invoice and email.', 'webquick-invoicing' ) . '</p><table class="form-table" role="presentation">';
		self::text_row( 'business_name', __( 'Business name', 'webquick-invoicing' ), $s );
		self::area_row( 'business_address', __( 'Address', 'webquick-invoicing' ), $s );
		self::text_row( 'business_email', __( 'Email', 'webquick-invoicing' ), $s, 'email', __( 'Replies go here, and you get a copy of every invoice you email.', 'webquick-invoicing' ) );
		self::text_row( 'business_phone', __( 'Phone', 'webquick-invoicing' ), $s );
		self::text_row( 'tax_number', __( 'Tax / VAT number', 'webquick-invoicing' ), $s );
		self::text_row( 'registration_no', __( 'Company registration number', 'webquick-invoicing' ), $s );
		$logo = (int) $s['logo_id'];
		echo '<tr><th>' . esc_html__( 'Logo', 'webquick-invoicing' ) . '</th><td><div class="wqinv-media"><input type="hidden" name="s[logo_id]" value="' . esc_attr( $logo ) . '"><span class="wqinv-media-preview">' . ( $logo ? wp_kses_post( wp_get_attachment_image( $logo, 'medium' ) ) : '' ) . '</span><button type="button" class="button" data-wqinv-media-pick data-wqinv-image="1">' . esc_html__( 'Choose image', 'webquick-invoicing' ) . '</button> <button type="button" class="button-link" data-wqinv-media-clear>' . esc_html__( 'Remove', 'webquick-invoicing' ) . '</button></div></td></tr>';
		echo '</table>';

		echo '<h2>' . esc_html__( 'Currency', 'webquick-invoicing' ) . '</h2><table class="form-table" role="presentation">';
		self::text_row( 'currency_code', __( 'Currency code', 'webquick-invoicing' ), $s, 'text', __( 'For example ZAR, USD, EUR.', 'webquick-invoicing' ) );
		self::text_row( 'currency_symbol', __( 'Currency symbol', 'webquick-invoicing' ), $s );
		echo '<tr><th><label for="wqinv-pos">' . esc_html__( 'Symbol position', 'webquick-invoicing' ) . '</label></th><td><select id="wqinv-pos" name="s[currency_position]"><option value="before"' . selected( $s['currency_position'], 'before', false ) . '>' . esc_html__( 'Before the amount (R 100.00)', 'webquick-invoicing' ) . '</option><option value="after"' . selected( $s['currency_position'], 'after', false ) . '>' . esc_html__( 'After the amount (100.00 R)', 'webquick-invoicing' ) . '</option></select></td></tr>';
		$thousand = array(
			'space' => array( ' ', __( 'space (1 234.50)', 'webquick-invoicing' ) ),
			','     => array( ',', __( 'comma (1,234.50)', 'webquick-invoicing' ) ),
			'.'     => array( '.', __( 'dot (1.234,50)', 'webquick-invoicing' ) ),
			'none'  => array( '', __( 'none (1234.50)', 'webquick-invoicing' ) ),
		);
		echo '<tr><th>' . esc_html__( 'Number format', 'webquick-invoicing' ) . '</th><td><input class="small-text" type="number" min="0" max="4" name="s[decimals]" value="' . esc_attr( $s['decimals'] ) . '" aria-label="' . esc_attr__( 'Decimals', 'webquick-invoicing' ) . '"> ' . esc_html__( 'decimals', 'webquick-invoicing' ) . ' &nbsp; <select name="s[thousand_sep]" aria-label="' . esc_attr__( 'Thousands separator', 'webquick-invoicing' ) . '">';
		foreach ( $thousand as $key => $opt ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( (string) $s['thousand_sep'], $opt[0], false ) . '>' . esc_html( $opt[1] ) . '</option>';
		}
		echo '</select> &nbsp; <select name="s[decimal_sep]" aria-label="' . esc_attr__( 'Decimal mark', 'webquick-invoicing' ) . '"><option value="."' . selected( $s['decimal_sep'], '.', false ) . '>' . esc_html__( 'decimal dot', 'webquick-invoicing' ) . '</option><option value=","' . selected( $s['decimal_sep'], ',', false ) . '>' . esc_html__( 'decimal comma', 'webquick-invoicing' ) . '</option></select></td></tr>';
		echo '</table>';

		echo '<h2>' . esc_html__( 'Quotes and invoices', 'webquick-invoicing' ) . '</h2><table class="form-table" role="presentation">';
		self::text_row( 'invoice_prefix', __( 'Invoice number prefix', 'webquick-invoicing' ), $s );
		self::text_row( 'quote_prefix', __( 'Quote number prefix', 'webquick-invoicing' ), $s );
		self::text_row( 'credit_prefix', __( 'Credit note number prefix', 'webquick-invoicing' ), $s );
		self::text_row( 'number_padding', __( 'Number length', 'webquick-invoicing' ), $s, 'number', __( 'Digits in the number, so 4 gives INV-0001.', 'webquick-invoicing' ) );
		self::text_row( 'payment_terms_days', __( 'Payment terms (days)', 'webquick-invoicing' ), $s, 'number', __( 'New invoices are due this many days after they are issued.', 'webquick-invoicing' ) );
		self::text_row( 'quote_valid_days', __( 'Quote validity (days)', 'webquick-invoicing' ), $s, 'number' );
		self::area_row( 'bank_details', __( 'Bank details', 'webquick-invoicing' ), $s, 4, __( 'Shown on unpaid invoices under "How to pay".', 'webquick-invoicing' ) );
		self::area_row( 'invoice_notes', __( 'Default invoice notes', 'webquick-invoicing' ), $s );
		self::area_row( 'invoice_terms', __( 'Default invoice terms', 'webquick-invoicing' ), $s );
		self::area_row( 'quote_terms', __( 'Default quote terms', 'webquick-invoicing' ), $s );
		echo '</table>';

		echo '<h2>' . esc_html__( 'Accounting', 'webquick-invoicing' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th><label for="wqinv-fy">' . esc_html__( 'Financial year starts in', 'webquick-invoicing' ) . '</label></th><td><select id="wqinv-fy" name="s[fiscal_year_start]">';
		for ( $m = 1; $m <= 12; $m++ ) {
			echo '<option value="' . esc_attr( $m ) . '"' . selected( (int) $s['fiscal_year_start'], $m, false ) . '>' . esc_html( wp_date( 'F', gmmktime( 0, 0, 0, $m, 1, 2000 ), new DateTimeZone( 'UTC' ) ) ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th><label for="wqinv-basis">' . esc_html__( 'Default report basis', 'webquick-invoicing' ) . '</label></th><td><select id="wqinv-basis" name="s[report_basis]"><option value="accrual"' . selected( $s['report_basis'], 'accrual', false ) . '>' . esc_html__( 'Accrual (income when invoiced)', 'webquick-invoicing' ) . '</option><option value="cash"' . selected( $s['report_basis'], 'cash', false ) . '>' . esc_html__( 'Cash (income when paid)', 'webquick-invoicing' ) . '</option></select></td></tr>';
		self::area_row( 'expense_categories', __( 'Expense categories', 'webquick-invoicing' ), $s, 8, __( 'One per line.', 'webquick-invoicing' ) );
		echo '</table>';

		echo '<h2>' . esc_html__( 'Colours', 'webquick-invoicing' ) . '</h2><table class="form-table" role="presentation">';
		self::text_row( 'accent_color', __( 'Accent colour', 'webquick-invoicing' ), $s, 'color' );
		self::text_row( 'highlight_color', __( 'Highlight colour', 'webquick-invoicing' ), $s, 'color' );
		echo '</table>';

		echo '<h2>' . esc_html__( 'Customer portal', 'webquick-invoicing' ) . '</h2><table class="form-table" role="presentation"><tr><th><label for="wqinv-portal">' . esc_html__( 'Portal page', 'webquick-invoicing' ) . '</label></th><td>';
		wp_dropdown_pages(
			array(
				'name'              => 's[portal_page_id]',
				'id'                => 'wqinv-portal',
				'selected'          => (int) $s['portal_page_id'],
				'show_option_none'  => esc_html__( '- none -', 'webquick-invoicing' ),
				'option_none_value' => '0',
			)
		);
		echo '<p class="description">' . wp_kses( __( 'Create a page containing the shortcode <code>[webquick_invoice_portal]</code> and choose it here. Customers you give portal access to (edit a contact) log in there to see their invoices, quotes and credit notes.', 'webquick-invoicing' ), array( 'code' => array() ) ) . '</p></td></tr></table>';

		echo '<h2>' . esc_html__( 'Emails', 'webquick-invoicing' ) . '</h2>';
		Wqinv_Admin::hint( esc_html__( 'You can use these placeholders:', 'webquick-invoicing' ) . ' <code>{customer_name}</code> <code>{number}</code> <code>{total}</code> <code>{balance}</code> <code>{amount}</code> <code>{due_date}</code> <code>{issue_date}</code> <code>{link}</code> <code>{business_name}</code>' );
		echo '<table class="form-table" role="presentation">';
		self::text_row( 'email_from_name', __( 'Reply-to name', 'webquick-invoicing' ), $s, 'text', __( 'Leave empty to use your business name.', 'webquick-invoicing' ) );
		echo '<tr><th>' . esc_html__( 'Copy to me', 'webquick-invoicing' ) . '</th><td><label><input type="checkbox" name="s[email_copy_admin]" value="1"' . checked( ! empty( $s['email_copy_admin'] ), true, false ) . '> ' . esc_html__( 'Send me a copy of every quote and invoice I email', 'webquick-invoicing' ) . '</label></td></tr>';
		foreach ( array( 'invoice' => __( 'Invoice email', 'webquick-invoicing' ), 'quote' => __( 'Quote email', 'webquick-invoicing' ), 'credit_note' => __( 'Credit note email', 'webquick-invoicing' ), 'receipt' => __( 'Payment receipt email', 'webquick-invoicing' ) ) as $kind => $label ) {
			self::text_row( 'tpl_' . $kind . '_subject', $label . ': ' . __( 'subject', 'webquick-invoicing' ), $s );
			self::area_row( 'tpl_' . $kind . '_body', $label . ': ' . __( 'message', 'webquick-invoicing' ), $s, 6 );
		}
		echo '</table>';

		echo '<h2>' . esc_html__( 'Uninstall', 'webquick-invoicing' ) . '</h2><table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Delete data', 'webquick-invoicing' ) . '</th><td><label><input type="checkbox" name="s[delete_data]" value="1"' . checked( ! empty( $s['delete_data'] ), true, false ) . '> ' . esc_html__( 'Delete all customers, invoices, expenses and settings when the plugin is deleted', 'webquick-invoicing' ) . '</label><p class="description">' . esc_html__( 'Leave this off unless you really want everything gone. Take a CSV export of your reports first.', 'webquick-invoicing' ) . '</p></td></tr></table>';

		do_action( 'wqinv_settings_form', $s );
		echo '<p><button class="button button-primary">' . esc_html__( 'Save settings', 'webquick-invoicing' ) . '</button></p></form>';
		Wqinv_Optin::settings_section();
		echo '</div>';
	}

	public static function handle_save_settings() {
		Wqinv_Admin::check( 'wqinv_save_settings', 'settings' );
		$in  = Wqinv_Admin::posted_array( 's' );
		$get = static function ( $key ) use ( $in ) {
			return isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? (string) $in[ $key ] : '';
		};
		$d = Wqinv_Settings::defaults();

		$logo = absint( $get( 'logo_id' ) );
		if ( $logo && 'attachment' !== get_post_type( $logo ) ) {
			$logo = 0;
		}
		$clean = array(
			'business_name'      => sanitize_text_field( $get( 'business_name' ) ),
			'business_address'   => sanitize_textarea_field( $get( 'business_address' ) ),
			'business_email'     => sanitize_email( $get( 'business_email' ) ),
			'business_phone'     => sanitize_text_field( $get( 'business_phone' ) ),
			'tax_number'         => sanitize_text_field( $get( 'tax_number' ) ),
			'registration_no'    => sanitize_text_field( $get( 'registration_no' ) ),
			'logo_id'            => $logo,
			'currency_code'      => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $get( 'currency_code' ) ), 0, 5 ) ),
			'currency_symbol'    => sanitize_text_field( $get( 'currency_symbol' ) ),
			'currency_position'  => 'after' === $get( 'currency_position' ) ? 'after' : 'before',
			'decimals'           => max( 0, min( 4, absint( $get( 'decimals' ) ) ) ),
			'thousand_sep'       => array( 'space' => ' ', ',' => ',', '.' => '.', 'none' => '' )[ $get( 'thousand_sep' ) ] ?? ' ',
			'decimal_sep'        => ',' === $get( 'decimal_sep' ) ? ',' : '.',
			'invoice_prefix'     => sanitize_text_field( $get( 'invoice_prefix' ) ),
			'quote_prefix'       => sanitize_text_field( $get( 'quote_prefix' ) ),
			'credit_prefix'      => sanitize_text_field( $get( 'credit_prefix' ) ),
			'portal_page_id'     => absint( $get( 'portal_page_id' ) ),
			'number_padding'     => max( 1, min( 10, absint( $get( 'number_padding' ) ) ) ),
			'payment_terms_days' => min( 365, absint( $get( 'payment_terms_days' ) ) ),
			'quote_valid_days'   => min( 365, absint( $get( 'quote_valid_days' ) ) ),
			'bank_details'       => sanitize_textarea_field( $get( 'bank_details' ) ),
			'invoice_notes'      => sanitize_textarea_field( $get( 'invoice_notes' ) ),
			'invoice_terms'      => sanitize_textarea_field( $get( 'invoice_terms' ) ),
			'quote_terms'        => sanitize_textarea_field( $get( 'quote_terms' ) ),
			'fiscal_year_start'  => max( 1, min( 12, absint( $get( 'fiscal_year_start' ) ) ) ),
			'report_basis'       => 'cash' === $get( 'report_basis' ) ? 'cash' : 'accrual',
			'expense_categories' => sanitize_textarea_field( $get( 'expense_categories' ) ),
			'accent_color'       => Wqinv_Settings::clean_color( $get( 'accent_color' ), $d['accent_color'] ),
			'highlight_color'    => Wqinv_Settings::clean_color( $get( 'highlight_color' ), $d['highlight_color'] ),
			'email_from_name'    => sanitize_text_field( $get( 'email_from_name' ) ),
			'email_copy_admin'   => isset( $in['email_copy_admin'] ) ? 1 : 0,
			'delete_data'        => isset( $in['delete_data'] ) ? 1 : 0,
		);
		foreach ( array( 'invoice', 'quote', 'credit_note', 'receipt' ) as $kind ) {
			$subject = sanitize_text_field( $get( 'tpl_' . $kind . '_subject' ) );
			$body    = sanitize_textarea_field( $get( 'tpl_' . $kind . '_body' ) );
			$clean[ 'tpl_' . $kind . '_subject' ] = '' !== $subject ? $subject : $d[ 'tpl_' . $kind . '_subject' ];
			$clean[ 'tpl_' . $kind . '_body' ]    = '' !== $body ? $body : $d[ 'tpl_' . $kind . '_body' ];
		}
		if ( '' === $clean['business_name'] ) {
			$clean['business_name'] = $d['business_name'];
		}
		$clean = apply_filters( 'wqinv_sanitize_settings', $clean, $in );
		Wqinv_Settings::update( $clean );
		Wqinv_Admin::redirect( 'wqinv-settings', array( 'wqinv_msg' => __( 'Settings saved.', 'webquick-invoicing' ) ) );
	}

	/* ------------------------------------------------------------------ taxes */

	public static function render_taxes() {
		if ( ! Wqinv_Admin::can( 'settings' ) ) {
			return;
		}
		$edit = Wqinv_Admin::query_int( 'id' ) ? Wqinv_Taxes::get( Wqinv_Admin::query_int( 'id' ) ) : null;

		echo '<div class="wrap wqinv-admin">';
		Wqinv_Admin::brand_header();
		Wqinv_Admin::notices();
		echo '<h1>' . esc_html__( 'Taxes', 'webquick-invoicing' ) . '</h1>';
		Wqinv_Admin::settings_tabs( 'wqinv-taxes' );
		Wqinv_Admin::hint( esc_html__( 'Add the tax rates you charge, for example VAT 15%. Prices are entered excluding tax and the tax is added on top. The default rate is preselected on new lines.', 'webquick-invoicing' ) );

		echo '<table class="widefat striped wqinv-table wqinv-narrow"><thead><tr><th>' . esc_html__( 'Name', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Rate', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Default', 'webquick-invoicing' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( Wqinv_Taxes::all() as $t ) {
			echo '<tr><td>' . esc_html( $t->name ) . '</td><td>' . esc_html( rtrim( rtrim( number_format( (float) $t->rate, 3, '.', '' ), '0' ), '.' ) . '%' ) . '</td><td>' . ( $t->is_default ? '<span class="wqinv-yes">&#10003;</span>' : '' ) . '</td><td><a href="' . esc_url( Wqinv_Admin::url( 'wqinv-taxes', array( 'id' => $t->id ) ) ) . '">' . esc_html__( 'Edit', 'webquick-invoicing' ) . '</a> &middot; <a class="button-link-delete" data-wqinv-confirm="' . esc_attr__( 'Delete this tax? Existing documents keep the tax they were created with.', 'webquick-invoicing' ) . '" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_delete_tax', array( 'id' => $t->id ) ) ) . '">' . esc_html__( 'Delete', 'webquick-invoicing' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html( $edit ? __( 'Edit tax', 'webquick-invoicing' ) : __( 'Add a tax', 'webquick-invoicing' ) ) . '</h2>';
		Wqinv_Admin::form_start( 'wqinv_save_tax', array( 'id' => $edit ? $edit->id : 0 ) );
		echo '<p><label>' . esc_html__( 'Name', 'webquick-invoicing' ) . ' <input name="name" required value="' . esc_attr( $edit ? $edit->name : '' ) . '" placeholder="VAT"></label> <label>' . esc_html__( 'Rate %', 'webquick-invoicing' ) . ' <input name="rate" class="small-text" inputmode="decimal" required value="' . esc_attr( $edit ? rtrim( rtrim( number_format( (float) $edit->rate, 3, '.', '' ), '0' ), '.' ) : '' ) . '"></label> <label><input type="checkbox" name="is_default" value="1"' . checked( $edit && $edit->is_default, true, false ) . '> ' . esc_html__( 'Default', 'webquick-invoicing' ) . '</label></p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save tax', 'webquick-invoicing' ) . '</button></p></form></div>';
	}

	public static function handle_save_tax() {
		Wqinv_Admin::check( 'wqinv_save_tax', 'settings' );
		$name = Wqinv_Admin::posted_text( 'name' );
		if ( '' === $name ) {
			Wqinv_Admin::redirect( 'wqinv-taxes', array( 'wqinv_err' => __( 'Please enter a name.', 'webquick-invoicing' ) ) );
		}
		Wqinv_Taxes::save( $name, Wqinv_Admin::posted_float( 'rate' ), Wqinv_Admin::posted_int( 'is_default' ), Wqinv_Admin::posted_int( 'id' ) );
		Wqinv_Admin::redirect( 'wqinv-taxes', array( 'wqinv_msg' => __( 'Tax saved.', 'webquick-invoicing' ) ) );
	}

	public static function handle_delete_tax() {
		Wqinv_Admin::check( 'wqinv_delete_tax', 'settings' );
		Wqinv_Taxes::delete( Wqinv_Admin::requested_int( 'id' ) );
		Wqinv_Admin::redirect( 'wqinv-taxes', array( 'wqinv_msg' => __( 'Tax deleted.', 'webquick-invoicing' ) ) );
	}
}
