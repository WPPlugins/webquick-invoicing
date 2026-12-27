<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payments received: the list, and the panel on an invoice for recording one.
 */
class Wqinv_Admin_Payments {

	const PER_PAGE = 20;

	public static function render() {
		if ( ! Wqinv_Admin::can( 'view' ) ) {
			return;
		}
		$paged  = max( 1, Wqinv_Admin::query_int( 'paged' ) );
		$result = Wqinv_Payments::query( array( 'limit' => self::PER_PAGE, 'offset' => ( $paged - 1 ) * self::PER_PAGE ) );

		echo '<div class="wrap wqinv-admin">';
		Wqinv_Admin::brand_header();
		Wqinv_Admin::notices();
		echo '<h1>' . esc_html__( 'Payments Received', 'webquick-invoicing' ) . '</h1>';
		Wqinv_Admin::hint( esc_html__( 'Record a payment from the invoice itself. Open an invoice and use "Record payment".', 'webquick-invoicing' ) );
		if ( ! $result['rows'] ) {
			echo '<p>' . esc_html__( 'No payments yet.', 'webquick-invoicing' ) . '</p></div>';
			return;
		}
		$methods = Wqinv_Payments::methods( true );
		echo '<table class="widefat striped wqinv-table"><thead><tr><th>' . esc_html__( 'Date', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Invoice', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Customer', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Method', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Reference', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Amount', 'webquick-invoicing' ) . '</th></tr></thead><tbody>';
		foreach ( $result['rows'] as $p ) {
			echo '<tr><td>' . esc_html( Wqinv_Settings::date( $p->paid_on ) ) . '</td><td><a href="' . esc_url( Wqinv_Admin::url( Wqinv_Admin_Documents::slug( (string) $p->doc_type ), array( 'action' => 'view', 'id' => $p->document_id ) ) ) . '">' . esc_html( (string) $p->doc_number ) . '</a></td><td>' . esc_html( '' !== (string) $p->contact_company ? $p->contact_company : (string) $p->contact_name ) . '</td><td>' . esc_html( isset( $methods[ $p->method ] ) ? $methods[ $p->method ] : $p->method ) . '</td><td>' . esc_html( $p->reference ) . '</td><td>' . esc_html( Wqinv_Settings::money( $p->amount ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		Wqinv_Admin::pagination( 'wqinv-payments', $result['total'], self::PER_PAGE );
		echo '</div>';
	}

	/** Payments on one invoice and the form to add another. */
	public static function document_panel( $doc ) {
		$payments = Wqinv_Payments::for_document( $doc->id );
		$all      = Wqinv_Payments::methods( true );
		$methods  = Wqinv_Payments::methods();
		echo '<h2>' . esc_html__( 'Payments', 'webquick-invoicing' ) . '</h2>';
		if ( $payments ) {
			echo '<table class="widefat striped wqinv-table"><thead><tr><th>' . esc_html__( 'Date', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Method', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Reference', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Amount', 'webquick-invoicing' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $payments as $p ) {
				echo '<tr><td>' . esc_html( Wqinv_Settings::date( $p->paid_on ) ) . '</td><td>' . esc_html( isset( $all[ $p->method ] ) ? $all[ $p->method ] : $p->method ) . '</td><td>' . esc_html( $p->reference ) . '</td><td>' . esc_html( Wqinv_Settings::money( $p->amount ) ) . '</td><td class="wqinv-needs-edit"><a class="button-link-delete" data-wqinv-confirm="' . esc_attr__( 'Delete this payment?', 'webquick-invoicing' ) . '" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_delete_payment', array( 'id' => $p->id, 'back' => 'invoice' ) ) ) . '">' . esc_html__( 'Delete', 'webquick-invoicing' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'No payments recorded yet.', 'webquick-invoicing' ) . '</p>';
		}

		$balance = Wqinv_Documents::balance( $doc );
		if ( in_array( $doc->status, array( 'draft', 'void' ), true ) ) {
			if ( 'draft' === $doc->status ) {
				echo '<p class="description">' . esc_html__( 'Send the invoice, or mark it as sent, to record payments.', 'webquick-invoicing' ) . '</p>';
			}
			return;
		}
		if ( $balance <= 0 ) {
			return;
		}
		echo '<div class="wqinv-pay-form"><h3>' . esc_html__( 'Record payment', 'webquick-invoicing' ) . '</h3>';
		Wqinv_Admin::form_start( 'wqinv_save_payment', array( 'document_id' => $doc->id ) );
		echo '<div class="wqinv-form-grid">';
		echo '<p><label>' . esc_html__( 'Amount', 'webquick-invoicing' ) . '<input type="text" inputmode="decimal" name="amount" value="' . esc_attr( number_format( $balance, 2, '.', '' ) ) . '" required></label></p>';
		echo '<p><label>' . esc_html__( 'Date', 'webquick-invoicing' ) . '<input type="date" name="paid_on" value="' . esc_attr( Wqinv_Settings::today() ) . '" required></label></p>';
		echo '<p><label>' . esc_html__( 'Method', 'webquick-invoicing' ) . '<select name="method">';
		foreach ( $methods as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label>' . esc_html__( 'Reference', 'webquick-invoicing' ) . '<input type="text" name="reference"></label></p></div>';
		echo '<p><label>' . esc_html__( 'Notes', 'webquick-invoicing' ) . '<input type="text" class="large-text" name="notes"></label></p>';
		echo '<p><label><input type="checkbox" name="send_receipt" value="1"> ' . esc_html__( 'Email a receipt to the customer', 'webquick-invoicing' ) . '</label></p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Record payment', 'webquick-invoicing' ) . '</button></p></form></div>';
	}

	public static function handle_save() {
		Wqinv_Admin::check( 'wqinv_save_payment' );
		$doc_id = Wqinv_Admin::posted_int( 'document_id' );
		$view   = array( 'action' => 'view', 'id' => $doc_id );
		$result = Wqinv_Payments::add(
			$doc_id,
			Wqinv_Admin::posted_float( 'amount' ),
			Wqinv_Admin::posted_date( 'paid_on' ),
			Wqinv_Admin::posted_text( 'method' ),
			Wqinv_Admin::posted_text( 'reference' ),
			Wqinv_Admin::posted_text( 'notes' )
		);
		if ( is_wp_error( $result ) ) {
			$view['wqinv_err'] = $result->get_error_message();
		} else {
			$view['wqinv_msg'] = __( 'Payment recorded.', 'webquick-invoicing' );
			if ( Wqinv_Admin::posted_int( 'send_receipt' ) ) {
				$mail = Wqinv_Emails::send_receipt( $result );
				if ( is_wp_error( $mail ) ) {
					$view['wqinv_msg'] = __( 'Payment recorded, but the receipt could not be emailed.', 'webquick-invoicing' );
				}
			}
		}
		Wqinv_Admin::redirect( 'wqinv-invoices', $view );
	}

	public static function handle_delete() {
		Wqinv_Admin::check( 'wqinv_delete_payment' );
		$payment = Wqinv_Payments::get( Wqinv_Admin::requested_int( 'id' ) );
		if ( $payment ) {
			Wqinv_Payments::delete( $payment->id );
			if ( (int) $payment->credit_id && 'invoice' !== Wqinv_Admin::query_text( 'back' ) ) {
				Wqinv_Admin::redirect( 'wqinv-credit-notes', array( 'action' => 'view', 'id' => $payment->credit_id, 'wqinv_msg' => __( 'Removed.', 'webquick-invoicing' ) ) );
			}
			Wqinv_Admin::redirect( 'wqinv-invoices', array( 'action' => 'view', 'id' => $payment->document_id, 'wqinv_msg' => __( 'Payment deleted.', 'webquick-invoicing' ) ) );
		}
		Wqinv_Admin::redirect( 'wqinv-payments' );
	}
}
