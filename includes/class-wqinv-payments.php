<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own tables.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Money received against invoices.
 */
class Wqinv_Payments {

	/**
	 * Payment methods. 'credit' (a credit note applied to an invoice) is only included when $all is true,
	 * so it never shows in forms where money is received.
	 */
	public static function methods( $all = false ) {
		$list = apply_filters(
			'wqinv_payment_methods',
			array(
				'bank'   => __( 'Bank transfer', 'webquick-invoicing' ),
				'cash'   => __( 'Cash', 'webquick-invoicing' ),
				'card'   => __( 'Card', 'webquick-invoicing' ),
				'cheque' => __( 'Cheque', 'webquick-invoicing' ),
				'other'  => __( 'Other', 'webquick-invoicing' ),
			)
		);
		if ( $all ) {
			$list['credit'] = __( 'Credit note', 'webquick-invoicing' );
		}
		return $list;
	}

	/** How much of a credit note has been used: applied to invoices plus refunded. */
	public static function credit_used( $credit_id ) {
		global $wpdb;
		return (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(CASE WHEN document_id = %d THEN -amount ELSE amount END),0) FROM %i WHERE credit_id = %d', $credit_id, Wqinv_Settings::table( 'payments' ), $credit_id ) );
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Wqinv_Settings::table( 'payments' ), $id ) );
	}

	public static function for_document( $document_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE document_id = %d ORDER BY paid_on DESC, id DESC', Wqinv_Settings::table( 'payments' ), $document_id ) );
	}

	/** Applications to invoices and refunds for one credit note, newest first. */
	public static function for_credit( $credit_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT p.*, d.number AS doc_number, d.doc_type AS doc_type FROM %i p LEFT JOIN %i d ON d.id = p.document_id WHERE p.credit_id = %d ORDER BY p.paid_on DESC, p.id DESC', Wqinv_Settings::table( 'payments' ), Wqinv_Settings::table( 'documents' ), $credit_id ) );
	}

	/** @return array{rows: object[], total: int} */
	public static function query( array $args = array() ) {
		global $wpdb;
		$limit  = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 20;
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$total  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Wqinv_Settings::table( 'payments' ) ) );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.*, d.number AS doc_number, d.doc_type AS doc_type, c.name AS contact_name, c.company AS contact_company FROM %i p LEFT JOIN %i d ON d.id = p.document_id LEFT JOIN %i c ON c.id = p.contact_id ORDER BY p.paid_on DESC, p.id DESC LIMIT %d OFFSET %d',
				Wqinv_Settings::table( 'payments' ),
				Wqinv_Settings::table( 'documents' ),
				Wqinv_Settings::table( 'contacts' ),
				$limit,
				$offset
			)
		);
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Record a payment against an invoice. Cannot exceed the balance.
	 *
	 * @return int|WP_Error Payment id.
	 */
	public static function add( $document_id, $amount, $paid_on, $method, $reference, $notes, $credit_id = 0 ) {
		global $wpdb;
		$doc = Wqinv_Documents::get( $document_id );
		if ( ! $doc || 'invoice' !== $doc->doc_type ) {
			return new WP_Error( 'wqinv_missing', __( 'That invoice no longer exists.', 'webquick-invoicing' ) );
		}
		if ( in_array( $doc->status, array( 'draft', 'void' ), true ) ) {
			return new WP_Error( 'wqinv_status', __( 'Payments can only be recorded on invoices that have been sent.', 'webquick-invoicing' ) );
		}
		$amount = round( (float) $amount, 2 );
		if ( $amount <= 0 ) {
			return new WP_Error( 'wqinv_amount', __( 'Enter an amount greater than zero.', 'webquick-invoicing' ) );
		}
		if ( $amount > Wqinv_Documents::balance( $doc ) + 0.005 ) {
			return new WP_Error( 'wqinv_amount', __( 'That is more than the balance still owing.', 'webquick-invoicing' ) );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $paid_on ) ) {
			return new WP_Error( 'wqinv_date', __( 'Please enter a valid date.', 'webquick-invoicing' ) );
		}
		$credit_id = (int) $credit_id;
		if ( $credit_id ) {
			$credit = Wqinv_Documents::get( $credit_id );
			if ( ! $credit || 'credit_note' !== $credit->doc_type || 'open' !== $credit->status || (int) $credit->contact_id !== (int) $doc->contact_id ) {
				return new WP_Error( 'wqinv_credit', __( 'That credit note cannot be applied to this invoice.', 'webquick-invoicing' ) );
			}
			if ( $amount > Wqinv_Documents::balance( $credit ) + 0.005 ) {
				return new WP_Error( 'wqinv_amount', __( 'That is more than the credit remaining.', 'webquick-invoicing' ) );
			}
			$method    = 'credit';
			$reference = '' !== (string) $reference ? $reference : $credit->number;
		} else {
			$method = isset( self::methods()[ $method ] ) ? $method : 'other';
		}
		if ( ! $wpdb->insert(
			Wqinv_Settings::table( 'payments' ),
			array(
				'document_id' => (int) $document_id,
				'contact_id'  => (int) $doc->contact_id,
				'credit_id'   => $credit_id,
				'amount'      => $amount,
				'paid_on'     => $paid_on,
				'method'      => $method,
				'reference'   => $reference,
				'notes'       => $notes,
				'created_at'  => current_time( 'mysql' ),
			)
		) ) {
			return new WP_Error( 'wqinv_db', __( 'The payment could not be saved.', 'webquick-invoicing' ) );
		}
		$id = (int) $wpdb->insert_id;
		Wqinv_Documents::refresh_status( $document_id );
		if ( $credit_id ) {
			Wqinv_Documents::refresh_status( $credit_id );
		}

		/**
		 * Fires after a payment is recorded.
		 *
		 * @param int $id          Payment id.
		 * @param int $document_id Invoice id.
		 */
		do_action( 'wqinv_payment_recorded', $id, (int) $document_id );
		return $id;
	}

	public static function delete( $id ) {
		global $wpdb;
		$payment = self::get( $id );
		if ( ! $payment ) {
			return false;
		}
		$wpdb->delete( Wqinv_Settings::table( 'payments' ), array( 'id' => (int) $id ) );
		Wqinv_Documents::refresh_status( $payment->document_id );
		if ( (int) $payment->credit_id && (int) $payment->credit_id !== (int) $payment->document_id ) {
			Wqinv_Documents::refresh_status( $payment->credit_id );
		}
		do_action( 'wqinv_payment_deleted', (int) $id, (int) $payment->document_id );
		return true;
	}

	/**
	 * Pay money back to the customer against an open credit note. Stored as a negative payment so cash
	 * reports come out right.
	 *
	 * @return int|WP_Error
	 */
	public static function refund( $credit_id, $amount, $paid_on, $method, $reference, $notes ) {
		global $wpdb;
		$credit = Wqinv_Documents::get( $credit_id );
		if ( ! $credit || 'credit_note' !== $credit->doc_type || 'open' !== $credit->status ) {
			return new WP_Error( 'wqinv_credit', __( 'Only open credit notes can be refunded.', 'webquick-invoicing' ) );
		}
		$amount = round( (float) $amount, 2 );
		if ( $amount <= 0 || $amount > Wqinv_Documents::balance( $credit ) + 0.005 ) {
			return new WP_Error( 'wqinv_amount', __( 'Enter an amount up to the credit remaining.', 'webquick-invoicing' ) );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $paid_on ) ) {
			return new WP_Error( 'wqinv_date', __( 'Please enter a valid date.', 'webquick-invoicing' ) );
		}
		$wpdb->insert(
			Wqinv_Settings::table( 'payments' ),
			array(
				'document_id' => (int) $credit_id,
				'contact_id'  => (int) $credit->contact_id,
				'credit_id'   => (int) $credit_id,
				'amount'      => -$amount,
				'paid_on'     => $paid_on,
				'method'      => isset( self::methods()[ $method ] ) ? $method : 'other',
				'reference'   => $reference,
				'notes'       => $notes,
				'created_at'  => current_time( 'mysql' ),
			)
		);
		$id = (int) $wpdb->insert_id;
		Wqinv_Documents::refresh_status( $credit_id );
		do_action( 'wqinv_credit_refunded', $id, (int) $credit_id );
		return $id;
	}
}
