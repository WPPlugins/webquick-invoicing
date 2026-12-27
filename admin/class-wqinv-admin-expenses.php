<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Expenses: list and form.
 */
class Wqinv_Admin_Expenses {

	const PER_PAGE = 20;

	public static function render() {
		if ( ! Wqinv_Admin::can( 'view' ) ) {
			return;
		}
		$action = sanitize_key( Wqinv_Admin::query_text( 'action' ) );
		echo '<div class="wrap wqinv-admin">';
		Wqinv_Admin::brand_header();
		Wqinv_Admin::notices();
		if ( ( 'new' === $action || 'edit' === $action ) && ! Wqinv_Admin::can( 'edit' ) ) {
			Wqinv_Admin::deny();
		} elseif ( 'new' === $action || 'edit' === $action ) {
			self::render_form( 'edit' === $action ? Wqinv_Admin::query_int( 'id' ) : 0 );
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	private static function render_list() {
		$category = Wqinv_Admin::query_text( 'category' );
		$search   = Wqinv_Admin::query_text( 's' );
		$paged    = max( 1, Wqinv_Admin::query_int( 'paged' ) );
		$result   = Wqinv_Expenses::query(
			array(
				'category' => $category,
				'search'   => $search,
				'limit'    => self::PER_PAGE,
				'offset'   => ( $paged - 1 ) * self::PER_PAGE,
			)
		);
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Expenses', 'webquick-invoicing' ) . '</h1> <a class="page-title-action" href="' . esc_url( Wqinv_Admin::url( 'wqinv-expenses', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add New', 'webquick-invoicing' ) . '</a><hr class="wp-header-end">';
		echo '<form method="get" class="wqinv-filters"><input type="hidden" name="page" value="wqinv-expenses"><select name="category"><option value="">' . esc_html__( 'All categories', 'webquick-invoicing' ) . '</option>';
		foreach ( Wqinv_Settings::expense_categories() as $cat ) {
			echo '<option value="' . esc_attr( $cat ) . '"' . selected( $category, $cat, false ) . '>' . esc_html( $cat ) . '</option>';
		}
		echo '</select> <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Description, reference or vendor', 'webquick-invoicing' ) . '"> <button class="button">' . esc_html__( 'Filter', 'webquick-invoicing' ) . '</button></form>';

		if ( ! $result['rows'] ) {
			echo '<p>' . esc_html__( 'No expenses yet.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped wqinv-table"><thead><tr><th>' . esc_html__( 'Date', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Description', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Category', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Vendor', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Tax', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Total', 'webquick-invoicing' ) . '</th></tr></thead><tbody>';
		foreach ( $result['rows'] as $e ) {
			echo '<tr><td>' . esc_html( Wqinv_Settings::date( $e->expense_date ) ) . '</td><td><a href="' . esc_url( Wqinv_Admin::url( 'wqinv-expenses', array( 'action' => 'edit', 'id' => $e->id ) ) ) . '"><strong>' . esc_html( '' !== $e->description ? $e->description : __( '(no description)', 'webquick-invoicing' ) ) . '</strong></a></td><td>' . esc_html( $e->category ) . '</td><td>' . esc_html( (string) $e->vendor_name ) . '</td><td>' . esc_html( Wqinv_Settings::money( $e->tax_amount ) ) . '</td><td>' . esc_html( Wqinv_Settings::money( $e->total ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		Wqinv_Admin::pagination( 'wqinv-expenses', $result['total'], self::PER_PAGE, array( 'category' => $category, 's' => $search ) );
	}

	private static function render_form( $id ) {
		$e = $id ? Wqinv_Expenses::get( $id ) : null;
		if ( $id && ! $e ) {
			echo '<p>' . esc_html__( 'That expense was not found.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		$receipt = $e ? (int) $e->receipt_id : 0;
		echo '<h1>' . esc_html( $e ? __( 'Edit expense', 'webquick-invoicing' ) : __( 'New expense', 'webquick-invoicing' ) ) . '</h1>';
		Wqinv_Admin::form_start( 'wqinv_save_expense', array( 'id' => $id ) );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th><label for="wqinv-date">' . esc_html__( 'Date', 'webquick-invoicing' ) . '</label></th><td><input type="date" id="wqinv-date" name="expense_date" required value="' . esc_attr( $e ? $e->expense_date : Wqinv_Settings::today() ) . '"></td></tr>';
		echo '<tr><th><label for="wqinv-desc">' . esc_html__( 'Description', 'webquick-invoicing' ) . '</label></th><td><input class="regular-text" id="wqinv-desc" name="description" value="' . esc_attr( $e ? $e->description : '' ) . '"></td></tr>';
		echo '<tr><th><label for="wqinv-cat">' . esc_html__( 'Category', 'webquick-invoicing' ) . '</label></th><td><select id="wqinv-cat" name="category"><option value="">' . esc_html__( 'Uncategorised', 'webquick-invoicing' ) . '</option>';
		$cats = Wqinv_Settings::expense_categories();
		if ( $e && '' !== $e->category && ! in_array( $e->category, $cats, true ) ) {
			$cats[] = $e->category;
		}
		foreach ( $cats as $cat ) {
			echo '<option value="' . esc_attr( $cat ) . '"' . selected( $e ? $e->category : '', $cat, false ) . '>' . esc_html( $cat ) . '</option>';
		}
		echo '</select> ';

		/** Fires beside the category field on the expense form. */
		do_action( 'wqinv_expense_form_after_category' );
		echo '<span class="description">' . esc_html__( 'Edit the list under Settings.', 'webquick-invoicing' ) . '</span></td></tr>';
		echo '<tr><th><label for="wqinv-vendor">' . esc_html__( 'Vendor', 'webquick-invoicing' ) . '</label></th><td><select id="wqinv-vendor" name="vendor_id"><option value="0">' . esc_html__( 'None', 'webquick-invoicing' ) . '</option>';
		Wqinv_Admin::contact_options( $e ? $e->vendor_id : 0, 'vendor' );
		echo '</select> <a href="' . esc_url( Wqinv_Admin::url( 'wqinv-contacts', array( 'action' => 'new', 'type' => 'vendor' ) ) ) . '">' . esc_html__( 'Add a vendor', 'webquick-invoicing' ) . '</a></td></tr>';
		echo '<tr><th><label for="wqinv-amount">' . esc_html__( 'Amount (excl. tax)', 'webquick-invoicing' ) . '</label></th><td><input class="small-text" inputmode="decimal" id="wqinv-amount" name="amount" required value="' . esc_attr( $e ? number_format( (float) $e->amount, 2, '.', '' ) : '' ) . '"> <select name="tax_id">';
		Wqinv_Admin::tax_options( $e ? (int) $e->tax_id : 0 );
		echo '</select></td></tr>';
		echo '<tr><th><label for="wqinv-method">' . esc_html__( 'Paid by', 'webquick-invoicing' ) . '</label></th><td><select id="wqinv-method" name="method">';
		foreach ( Wqinv_Payments::methods() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $e ? $e->method : 'bank', $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input name="reference" placeholder="' . esc_attr__( 'Reference', 'webquick-invoicing' ) . '" value="' . esc_attr( $e ? $e->reference : '' ) . '"></td></tr>';
		echo '<tr><th>' . esc_html__( 'Receipt', 'webquick-invoicing' ) . '</th><td><div class="wqinv-media"><input type="hidden" name="receipt_id" value="' . esc_attr( $receipt ) . '"><span class="wqinv-media-name">' . ( $receipt ? esc_html( get_the_title( $receipt ) ) : '' ) . '</span> <button type="button" class="button" data-wqinv-media-pick>' . esc_html__( 'Choose file', 'webquick-invoicing' ) . '</button> <button type="button" class="button-link" data-wqinv-media-clear>' . esc_html__( 'Remove', 'webquick-invoicing' ) . '</button></div></td></tr>';
		echo '<tr><th><label for="wqinv-notes">' . esc_html__( 'Notes', 'webquick-invoicing' ) . '</label></th><td><textarea class="large-text" rows="3" id="wqinv-notes" name="notes">' . esc_textarea( $e ? (string) $e->notes : '' ) . '</textarea></td></tr>';
		echo '</table><p><button class="button button-primary">' . esc_html__( 'Save', 'webquick-invoicing' ) . '</button> <a class="button" href="' . esc_url( Wqinv_Admin::url( 'wqinv-expenses' ) ) . '">' . esc_html__( 'Cancel', 'webquick-invoicing' ) . '</a>';
		if ( $e ) {
			echo ' <a class="button button-link-delete" data-wqinv-confirm="' . esc_attr__( 'Delete this expense?', 'webquick-invoicing' ) . '" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_delete_expense', array( 'id' => $id ) ) ) . '">' . esc_html__( 'Delete', 'webquick-invoicing' ) . '</a>';
		}
		echo '</p></form>';
	}

	public static function handle_save() {
		Wqinv_Admin::check( 'wqinv_save_expense' );
		$id      = Wqinv_Admin::posted_int( 'id' );
		$receipt = Wqinv_Admin::posted_int( 'receipt_id' );
		if ( $receipt && 'attachment' !== get_post_type( $receipt ) ) {
			$receipt = 0;
		}
		$result = Wqinv_Expenses::save(
			array(
				'expense_date' => Wqinv_Admin::posted_date( 'expense_date' ),
				'category'     => Wqinv_Admin::posted_text( 'category' ),
				'vendor_id'    => Wqinv_Admin::posted_int( 'vendor_id' ),
				'description'  => Wqinv_Admin::posted_text( 'description' ),
				'amount'       => Wqinv_Admin::posted_float( 'amount' ),
				'tax_id'       => Wqinv_Admin::posted_int( 'tax_id' ),
				'method'       => Wqinv_Admin::posted_text( 'method' ),
				'reference'    => Wqinv_Admin::posted_text( 'reference' ),
				'receipt_id'   => $receipt,
				'notes'        => Wqinv_Admin::posted_textarea( 'notes' ),
			),
			$id
		);
		if ( is_wp_error( $result ) ) {
			Wqinv_Admin::redirect( 'wqinv-expenses', array( 'action' => $id ? 'edit' : 'new', 'id' => $id, 'wqinv_err' => $result->get_error_message() ) );
		}
		Wqinv_Admin::redirect( 'wqinv-expenses', array( 'wqinv_msg' => __( 'Expense saved.', 'webquick-invoicing' ) ) );
	}

	public static function handle_delete() {
		Wqinv_Admin::check( 'wqinv_delete_expense' );
		Wqinv_Expenses::delete( Wqinv_Admin::requested_int( 'id' ) );
		Wqinv_Admin::redirect( 'wqinv-expenses', array( 'wqinv_msg' => __( 'Expense deleted.', 'webquick-invoicing' ) ) );
	}
}
