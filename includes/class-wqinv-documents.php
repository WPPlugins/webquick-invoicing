<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own tables; dynamic parts are built from fixed fragments and prepared values.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Quotes and invoices share one table and one set of rules. doc_type tells them apart.
 */
class Wqinv_Documents {

	public static function types() {
		return array(
			'invoice'     => __( 'Invoice', 'webquick-invoicing' ),
			'quote'       => __( 'Quote', 'webquick-invoicing' ),
			'credit_note' => __( 'Credit note', 'webquick-invoicing' ),
		);
	}

	public static function statuses( $type = 'invoice' ) {
		if ( 'quote' === $type ) {
			$list = array(
				'draft'    => __( 'Draft', 'webquick-invoicing' ),
				'sent'     => __( 'Sent', 'webquick-invoicing' ),
				'accepted' => __( 'Accepted', 'webquick-invoicing' ),
				'declined' => __( 'Declined', 'webquick-invoicing' ),
				'invoiced' => __( 'Invoiced', 'webquick-invoicing' ),
				'expired'  => __( 'Expired', 'webquick-invoicing' ),
			);
		} elseif ( 'credit_note' === $type ) {
			$list = array(
				'draft'  => __( 'Draft', 'webquick-invoicing' ),
				'open'   => __( 'Open', 'webquick-invoicing' ),
				'closed' => __( 'Closed', 'webquick-invoicing' ),
				'void'   => __( 'Void', 'webquick-invoicing' ),
			);
		} else {
			$list = array(
				'draft'   => __( 'Draft', 'webquick-invoicing' ),
				'sent'    => __( 'Sent', 'webquick-invoicing' ),
				'partial' => __( 'Partly paid', 'webquick-invoicing' ),
				'paid'    => __( 'Paid', 'webquick-invoicing' ),
				'overdue' => __( 'Overdue', 'webquick-invoicing' ),
				'void'    => __( 'Void', 'webquick-invoicing' ),
			);
		}
		return apply_filters( 'wqinv_document_statuses', $list, $type );
	}

	/* ------------------------------------------------------------------ read */

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Wqinv_Settings::table( 'documents' ), $id ) );
	}

	public static function get_by_token( $token ) {
		global $wpdb;
		if ( ! preg_match( '/^[A-Za-z0-9]{20,64}$/', (string) $token ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token = %s', Wqinv_Settings::table( 'documents' ), $token ) );
	}

	public static function lines( $id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE document_id = %d ORDER BY position ASC, id ASC', Wqinv_Settings::table( 'lines' ), $id ) );
	}

	public static function balance( $doc ) {
		return max( 0, round( (float) $doc->total - (float) $doc->amount_paid, 2 ) );
	}

	/** The status shown to people: sent invoices past their due date read as overdue, old quotes as expired. */
	public static function display_status( $doc ) {
		$today = Wqinv_Settings::today();
		if ( 'invoice' === $doc->doc_type && in_array( $doc->status, array( 'sent', 'partial' ), true ) && $doc->due_date < $today ) {
			return 'overdue';
		}
		if ( 'quote' === $doc->doc_type && 'sent' === $doc->status && $doc->due_date < $today ) {
			return 'expired';
		}
		return $doc->status;
	}

	public static function public_url( $doc ) {
		return add_query_arg( 'wqinv', $doc->token, home_url( '/' ) );
	}

	/**
	 * Placeholder values for the fixed filter SQL used by query(), in the order the placeholders appear.
	 * Every filter is optional: an empty value switches its condition off, so the SQL text never changes.
	 */
	private static function filter_args( array $args ) {
		global $wpdb;
		$status = isset( $args['status'] ) ? (string) $args['status'] : '';
		if ( '' === $status ) {
			$mode = 'any';
		} elseif ( in_array( $status, array( 'overdue', 'expired', 'open', 'sent', 'partial' ), true ) ) {
			$mode = $status;
		} else {
			$mode = 'exact';
		}
		$search = isset( $args['search'] ) ? (string) $args['search'] : '';
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$cid    = isset( $args['contact_id'] ) ? (int) $args['contact_id'] : 0;
		$from   = isset( $args['from'] ) ? (string) $args['from'] : '';
		$to     = isset( $args['to'] ) ? (string) $args['to'] : '';
		$today  = Wqinv_Settings::today();

		return array(
			isset( $args['doc_type'] ) ? (string) $args['doc_type'] : 'invoice',
			$mode,
			$mode, $today,
			$mode, $today,
			$mode,
			$mode, $today,
			$mode, $today,
			$mode, $status,
			$cid, $cid,
			empty( $args['no_draft'] ) ? 0 : 1,
			$from, $from,
			$to, $to,
			$search, $like, $like, $like, $like,
		);
	}

	/**
	 * @param array $args doc_type, status, contact_id, from, to, search, no_draft, limit, offset.
	 * @return array{rows: object[], total: int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$tables = array( Wqinv_Settings::table( 'documents' ), Wqinv_Settings::table( 'contacts' ) );
		$values = self::filter_args( $args );
		$limit  = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 20;
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;

		$total = (int) $wpdb->get_var(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the arguments are built in the same order as the placeholders.
				"SELECT COUNT(*) FROM %i d LEFT JOIN %i c ON c.id = d.contact_id
			WHERE d.doc_type = %s
			AND ( %s = 'any'
				OR ( %s = 'overdue' AND d.doc_type = 'invoice' AND d.status IN ('sent','partial') AND d.due_date < %s )
				OR ( %s = 'expired' AND d.doc_type = 'quote' AND d.status = 'sent' AND d.due_date < %s )
				OR ( %s = 'open' AND d.status IN ('sent','partial') )
				OR ( %s = 'sent' AND d.status = 'sent' AND d.due_date >= %s )
				OR ( %s = 'partial' AND d.status = 'partial' AND d.due_date >= %s )
				OR ( %s = 'exact' AND d.status = %s ) )
			AND ( %d = 0 OR d.contact_id = %d )
			AND ( %d = 0 OR d.status <> 'draft' )
			AND ( %s = '' OR d.issue_date >= %s )
			AND ( %s = '' OR d.issue_date <= %s )
			AND ( %s = '' OR d.number LIKE %s OR d.reference LIKE %s OR c.name LIKE %s OR c.company LIKE %s )",
				...array_merge( $tables, $values )
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the arguments are built in the same order as the placeholders.
				"SELECT d.*, c.name AS contact_name, c.company AS contact_company FROM %i d LEFT JOIN %i c ON c.id = d.contact_id
			WHERE d.doc_type = %s
			AND ( %s = 'any'
				OR ( %s = 'overdue' AND d.doc_type = 'invoice' AND d.status IN ('sent','partial') AND d.due_date < %s )
				OR ( %s = 'expired' AND d.doc_type = 'quote' AND d.status = 'sent' AND d.due_date < %s )
				OR ( %s = 'open' AND d.status IN ('sent','partial') )
				OR ( %s = 'sent' AND d.status = 'sent' AND d.due_date >= %s )
				OR ( %s = 'partial' AND d.status = 'partial' AND d.due_date >= %s )
				OR ( %s = 'exact' AND d.status = %s ) )
			AND ( %d = 0 OR d.contact_id = %d )
			AND ( %d = 0 OR d.status <> 'draft' )
			AND ( %s = '' OR d.issue_date >= %s )
			AND ( %s = '' OR d.issue_date <= %s )
			AND ( %s = '' OR d.number LIKE %s OR d.reference LIKE %s OR c.name LIKE %s OR c.company LIKE %s )
			ORDER BY d.issue_date DESC, d.id DESC LIMIT %d OFFSET %d",
				...array_merge( $tables, $values, array( $limit, $offset ) )
			)
		);
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/* ----------------------------------------------------------------- maths */

	/**
	 * Work out every line and the totals. Rates always come from the tax table, never from the browser.
	 * A document-level discount is shared across lines before tax is worked out.
	 *
	 * @param array  $lines          Each: item_id, description, qty, rate, tax_id.
	 * @param string $discount_type  'percent' or 'fixed'.
	 * @param float  $discount_value Percent (0 to 100) or an amount.
	 * @return array{lines: array, subtotal: float, discount_total: float, tax_total: float, total: float}
	 */
	public static function calculate( array $lines, $discount_type, $discount_value ) {
		$subtotal = 0.0;
		$out      = array();
		foreach ( $lines as $line ) {
			$qty  = max( 0, round( (float) $line['qty'], 3 ) );
			$rate = round( (float) $line['rate'], 2 );
			$net  = round( $qty * $rate, 2 );
			$tax  = ! empty( $line['tax_id'] ) ? Wqinv_Taxes::get( (int) $line['tax_id'] ) : null;

			$out[]     = array(
				'item_id'     => (int) $line['item_id'],
				'description' => $line['description'],
				'qty'         => $qty,
				'rate'        => $rate,
				'tax_id'      => $tax ? (int) $tax->id : 0,
				'tax_name'    => $tax ? $tax->name : '',
				'tax_rate'    => $tax ? (float) $tax->rate : 0.0,
				'net'         => $net,
				'tax_amount'  => 0.0,
			);
			$subtotal += $net;
		}
		$subtotal = round( $subtotal, 2 );

		$discount_value = max( 0, (float) $discount_value );
		if ( 'fixed' === $discount_type ) {
			$discount_total = min( round( $discount_value, 2 ), $subtotal );
		} else {
			$discount_total = round( $subtotal * min( 100, $discount_value ) / 100, 2 );
		}

		$tax_total = 0.0;
		foreach ( $out as $i => $line ) {
			$share                    = $subtotal > 0 ? $line['net'] / $subtotal * $discount_total : 0;
			$out[ $i ]['tax_amount']  = round( ( $line['net'] - $share ) * $line['tax_rate'] / 100, 2 );
			$tax_total               += $out[ $i ]['tax_amount'];
		}
		$tax_total = round( $tax_total, 2 );

		return apply_filters(
			'wqinv_calculate_totals',
			array(
				'lines'          => $out,
				'subtotal'       => $subtotal,
				'discount_total' => $discount_total,
				'tax_total'      => $tax_total,
				'total'          => round( $subtotal - $discount_total + $tax_total, 2 ),
			),
			$discount_type,
			$discount_value
		);
	}

	/* ---------------------------------------------------------------- numbers */

	/** Next free number such as INV-0007. Skips any number that already exists. */
	public static function next_number( $type ) {
		global $wpdb;
		$s       = Wqinv_Settings::all();
		$prefixes = array(
			'quote'       => $s['quote_prefix'],
			'credit_note' => $s['credit_prefix'],
		);
		$prefix  = isset( $prefixes[ $type ] ) ? $prefixes[ $type ] : $s['invoice_prefix'];
		$padding = max( 1, (int) $s['number_padding'] );
		$key     = 'wqinv_counter_' . $type;
		$n       = (int) get_option( $key, 0 );
		do {
			++$n;
			$number = $prefix . str_pad( (string) $n, $padding, '0', STR_PAD_LEFT );
			$exists = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE doc_type = %s AND number = %s', Wqinv_Settings::table( 'documents' ), $type, $number ) );
		} while ( $exists > 0 );
		update_option( $key, $n, false );
		return $number;
	}

	/* ------------------------------------------------------------------ write */

	private static function valid_date( $date ) {
		return is_string( $date ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Create or update a quote or invoice with its lines. All values must already be sanitised.
	 *
	 * @param array $data  doc_type, contact_id, issue_date, due_date, reference, discount_type, discount_value, notes, terms.
	 * @param array $lines Raw lines (see calculate()).
	 * @param int   $id    0 to create.
	 * @return int|WP_Error Document id.
	 */
	public static function save( array $data, array $lines, $id = 0 ) {
		global $wpdb;
		$type = isset( self::types()[ $data['doc_type'] ] ) ? $data['doc_type'] : 'invoice';

		$existing = $id ? self::get( $id ) : null;
		if ( $id && ! $existing ) {
			return new WP_Error( 'wqinv_missing', __( 'That document no longer exists.', 'webquick-invoicing' ) );
		}
		if ( $existing && 'void' === $existing->status ) {
			return new WP_Error( 'wqinv_void', __( 'A void invoice cannot be changed.', 'webquick-invoicing' ) );
		}
		if ( ! Wqinv_Contacts::get( (int) $data['contact_id'] ) ) {
			return new WP_Error( 'wqinv_contact', __( 'Choose a customer first.', 'webquick-invoicing' ) );
		}
		if ( ! self::valid_date( $data['issue_date'] ) || ! self::valid_date( $data['due_date'] ) ) {
			return new WP_Error( 'wqinv_date', __( 'Please enter valid dates.', 'webquick-invoicing' ) );
		}
		if ( $data['due_date'] < $data['issue_date'] ) {
			return new WP_Error( 'wqinv_date', __( 'The due date cannot be before the issue date.', 'webquick-invoicing' ) );
		}

		$lines = array_values(
			array_filter(
				$lines,
				static function ( $l ) {
					return '' !== trim( (string) $l['description'] ) || ! empty( $l['item_id'] );
				}
			)
		);
		if ( ! $lines ) {
			return new WP_Error( 'wqinv_lines', __( 'Add at least one line.', 'webquick-invoicing' ) );
		}

		$calc = self::calculate( $lines, $data['discount_type'], $data['discount_value'] );
		if ( $existing && $calc['total'] + 0.005 < (float) $existing->amount_paid ) {
			return new WP_Error( 'wqinv_paid', __( 'The new total is less than what has already been paid. Delete or reduce the payment first.', 'webquick-invoicing' ) );
		}

		$row = array(
			'contact_id'     => (int) $data['contact_id'],
			'issue_date'     => $data['issue_date'],
			'due_date'       => $data['due_date'],
			'reference'      => $data['reference'],
			'subtotal'       => $calc['subtotal'],
			'discount_type'  => 'fixed' === $data['discount_type'] ? 'fixed' : 'percent',
			'discount_value' => max( 0, round( (float) $data['discount_value'], 2 ) ),
			'discount_total' => $calc['discount_total'],
			'tax_total'      => $calc['tax_total'],
			'total'          => $calc['total'],
			'notes'          => $data['notes'],
			'terms'          => $data['terms'],
			'updated_at'     => current_time( 'mysql' ),
		);

		$table = Wqinv_Settings::table( 'documents' );
		if ( $existing ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $id ) );
		} else {
			$row['doc_type']   = $type;
			$row['number']     = self::next_number( $type );
			$row['status']     = 'draft';
			$row['token']      = wp_generate_password( 32, false, false );
			$row['source_id']    = isset( $data['source_id'] ) ? (int) $data['source_id'] : 0;
			$row['recurring_id'] = isset( $data['recurring_id'] ) ? (int) $data['recurring_id'] : 0;
			$row['created_at'] = current_time( 'mysql' );
			if ( ! $wpdb->insert( $table, $row ) ) {
				return new WP_Error( 'wqinv_db', __( 'The document could not be saved.', 'webquick-invoicing' ) );
			}
			$id = (int) $wpdb->insert_id;
		}

		$wpdb->delete( Wqinv_Settings::table( 'lines' ), array( 'document_id' => (int) $id ) );
		foreach ( $calc['lines'] as $pos => $line ) {
			$line['document_id'] = (int) $id;
			$line['position']    = (int) $pos;
			$wpdb->insert( Wqinv_Settings::table( 'lines' ), $line );
		}

		if ( $existing ) {
			self::refresh_status( $id );
		}

		/**
		 * Fires after a quote or invoice is created or changed.
		 *
		 * @param int  $id      Document id.
		 * @param bool $created True when new.
		 */
		do_action( 'wqinv_document_saved', $id, ! $existing );
		return (int) $id;
	}

	/** Bring an invoice's status in line with its payments. Drafts, voids and quotes are left alone. */
	public static function refresh_status( $id ) {
		global $wpdb;
		$doc = self::get( $id );
		if ( $doc && 'credit_note' === $doc->doc_type && ! in_array( $doc->status, array( 'draft', 'void' ), true ) ) {
			$used   = Wqinv_Payments::credit_used( $id );
			$status = $used + 0.005 >= (float) $doc->total && (float) $doc->total > 0 ? 'closed' : 'open';
			$wpdb->update(
				Wqinv_Settings::table( 'documents' ),
				array(
					'amount_paid' => round( $used, 2 ),
					'status'      => $status,
				),
				array( 'id' => (int) $id )
			);
			if ( $status !== $doc->status ) {
				do_action( 'wqinv_document_status_changed', (int) $id, $status, $doc->status );
			}
			return;
		}
		if ( ! $doc || 'invoice' !== $doc->doc_type || in_array( $doc->status, array( 'draft', 'void' ), true ) ) {
			return;
		}
		$paid = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(amount),0) FROM %i WHERE document_id = %d', Wqinv_Settings::table( 'payments' ), $id ) );
		if ( $paid + 0.005 >= (float) $doc->total ) {
			$status = 'paid';
		} elseif ( $paid > 0 ) {
			$status = 'partial';
		} else {
			$status = 'sent';
		}
		$wpdb->update(
			Wqinv_Settings::table( 'documents' ),
			array(
				'amount_paid' => round( $paid, 2 ),
				'status'      => $status,
			),
			array( 'id' => (int) $id )
		);
		if ( $status !== $doc->status ) {
			do_action( 'wqinv_document_status_changed', (int) $id, $status, $doc->status );
		}
	}

	public static function set_status( $id, $status ) {
		global $wpdb;
		$doc = self::get( $id );
		if ( ! $doc || ! isset( self::statuses( $doc->doc_type )[ $status ] ) || $status === $doc->status ) {
			return false;
		}
		$row = array(
			'status'     => $status,
			'updated_at' => current_time( 'mysql' ),
		);
		if ( 'sent' === $status && empty( $doc->sent_at ) ) {
			$row['sent_at'] = current_time( 'mysql' );
		}
		$wpdb->update( Wqinv_Settings::table( 'documents' ), $row, array( 'id' => (int) $id ) );
		if ( ( 'invoice' === $doc->doc_type && 'sent' === $status ) || ( 'credit_note' === $doc->doc_type && 'open' === $status ) ) {
			self::refresh_status( $id );
		}
		do_action( 'wqinv_document_status_changed', (int) $id, $status, $doc->status );
		return true;
	}

	public static function mark_viewed( $id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET viewed_at = %s WHERE id = %d AND viewed_at IS NULL', Wqinv_Settings::table( 'documents' ), current_time( 'mysql' ), $id ) );
	}

	/** Remove a document. Anything with payments recorded must be voided instead, to protect your records. */
	public static function delete( $id ) {
		global $wpdb;
		$doc = self::get( $id );
		if ( ! $doc ) {
			return false;
		}
		if ( (float) $doc->amount_paid > 0 ) {
			return false;
		}
		$wpdb->delete( Wqinv_Settings::table( 'lines' ), array( 'document_id' => (int) $id ) );
		$wpdb->delete( Wqinv_Settings::table( 'payments' ), array( 'document_id' => (int) $id ) );
		$wpdb->delete( Wqinv_Settings::table( 'documents' ), array( 'id' => (int) $id ) );
		if ( $doc->source_id ) {
			$wpdb->update( Wqinv_Settings::table( 'documents' ), array( 'status' => 'accepted' ), array( 'id' => (int) $doc->source_id, 'status' => 'invoiced' ) );
		}
		do_action( 'wqinv_document_deleted', (int) $id );
		return true;
	}

	/** Copy of lines as raw input for save(). */
	public static function raw_lines( $id ) {
		$out = array();
		foreach ( self::lines( $id ) as $l ) {
			$out[] = array(
				'item_id'     => (int) $l->item_id,
				'description' => (string) $l->description,
				'qty'         => (float) $l->qty,
				'rate'        => (float) $l->rate,
				'tax_id'      => (int) $l->tax_id,
			);
		}
		return $out;
	}

	/** New draft with the same content and fresh dates. */
	public static function duplicate( $id ) {
		$doc = self::get( $id );
		if ( ! $doc ) {
			return new WP_Error( 'wqinv_missing', __( 'That document no longer exists.', 'webquick-invoicing' ) );
		}
		$today = Wqinv_Settings::today();
		$days  = 'quote' === $doc->doc_type ? (int) Wqinv_Settings::get( 'quote_valid_days' ) : ( 'credit_note' === $doc->doc_type ? 0 : (int) Wqinv_Settings::get( 'payment_terms_days' ) );
		return self::save(
			array(
				'doc_type'       => $doc->doc_type,
				'contact_id'     => $doc->contact_id,
				'issue_date'     => $today,
				'due_date'       => Wqinv_Settings::add_days( $today, $days ),
				'reference'      => $doc->reference,
				'discount_type'  => $doc->discount_type,
				'discount_value' => $doc->discount_value,
				'notes'          => $doc->notes,
				'terms'          => $doc->terms,
			),
			self::raw_lines( $id )
		);
	}

	/** New draft credit note with the same lines as an invoice, linked to it. Edit the lines for a partial credit. */
	public static function credit_from_invoice( $id ) {
		$inv = self::get( $id );
		if ( ! $inv || 'invoice' !== $inv->doc_type || 'draft' === $inv->status || 'void' === $inv->status ) {
			return new WP_Error( 'wqinv_missing', __( 'Credit notes can only be made from invoices that have been sent.', 'webquick-invoicing' ) );
		}
		$today = Wqinv_Settings::today();
		return self::save(
			array(
				'doc_type'       => 'credit_note',
				'contact_id'     => $inv->contact_id,
				'issue_date'     => $today,
				'due_date'       => $today,
				'reference'      => $inv->number,
				'discount_type'  => $inv->discount_type,
				'discount_value' => $inv->discount_value,
				'notes'          => '',
				'terms'          => '',
				'source_id'      => (int) $id,
			),
			self::raw_lines( $id )
		);
	}

	/** Turn a quote into a draft invoice and mark the quote invoiced. */
	public static function convert_quote( $id ) {
		global $wpdb;
		$quote = self::get( $id );
		if ( ! $quote || 'quote' !== $quote->doc_type ) {
			return new WP_Error( 'wqinv_missing', __( 'That quote no longer exists.', 'webquick-invoicing' ) );
		}
		if ( 'invoiced' === $quote->status ) {
			return new WP_Error( 'wqinv_done', __( 'That quote has already been turned into an invoice.', 'webquick-invoicing' ) );
		}
		$today  = Wqinv_Settings::today();
		$new_id = self::save(
			array(
				'doc_type'       => 'invoice',
				'contact_id'     => $quote->contact_id,
				'issue_date'     => $today,
				'due_date'       => Wqinv_Settings::add_days( $today, (int) Wqinv_Settings::get( 'payment_terms_days' ) ),
				'reference'      => $quote->number,
				'discount_type'  => $quote->discount_type,
				'discount_value' => $quote->discount_value,
				'notes'          => $quote->notes,
				'terms'          => Wqinv_Settings::get( 'invoice_terms' ),
			),
			self::raw_lines( $id )
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		$wpdb->update( Wqinv_Settings::table( 'documents' ), array( 'source_id' => (int) $id ), array( 'id' => (int) $new_id ) );
		self::set_status( $id, 'invoiced' );
		return $new_id;
	}

	public static function get_by_number( $type, $number ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE doc_type = %s AND number = %s', Wqinv_Settings::table( 'documents' ), $type, $number ) );
	}

	/**
	 * Insert a document that already has a number and dates (used by the importer). Totals are worked
	 * out from the lines in the usual way. The status must be draft, sent or void; payments are added after.
	 *
	 * @return array{id: int, total: float}|WP_Error
	 */
	public static function insert_imported( array $d, array $lines ) {
		global $wpdb;
		if ( self::get_by_number( $d['doc_type'], $d['number'] ) ) {
			return new WP_Error( 'wqinv_exists', __( 'A document with this number already exists.', 'webquick-invoicing' ) );
		}
		$calc = self::calculate( $lines, 'fixed', $d['discount_value'] );
		$now  = current_time( 'mysql' );
		$row  = array(
			'doc_type'       => $d['doc_type'],
			'number'         => $d['number'],
			'contact_id'     => (int) $d['contact_id'],
			'status'         => $d['status'],
			'issue_date'     => $d['issue_date'],
			'due_date'       => $d['due_date'],
			'reference'      => $d['reference'],
			'subtotal'       => $calc['subtotal'],
			'discount_type'  => 'fixed',
			'discount_value' => round( (float) $d['discount_value'], 2 ),
			'discount_total' => $calc['discount_total'],
			'tax_total'      => $calc['tax_total'],
			'total'          => $calc['total'],
			'notes'          => $d['notes'],
			'terms'          => $d['terms'],
			'token'          => wp_generate_password( 32, false, false ),
			'created_at'     => $now,
			'updated_at'     => $now,
		);
		if ( 'draft' !== $d['status'] ) {
			$row['sent_at'] = $now;
		}
		if ( ! $wpdb->insert( Wqinv_Settings::table( 'documents' ), $row ) ) {
			return new WP_Error( 'wqinv_db', __( 'The document could not be saved.', 'webquick-invoicing' ) );
		}
		$id = (int) $wpdb->insert_id;
		foreach ( $calc['lines'] as $pos => $line ) {
			$line['document_id'] = $id;
			$line['position']    = (int) $pos;
			$wpdb->insert( Wqinv_Settings::table( 'lines' ), $line );
		}
		do_action( 'wqinv_document_imported', $id );
		return array(
			'id'    => $id,
			'total' => $calc['total'],
		);
	}

	/** Remove a document and everything attached to it, whatever its payments (used to undo an import). */
	public static function force_delete( $id ) {
		global $wpdb;
		$wpdb->delete( Wqinv_Settings::table( 'lines' ), array( 'document_id' => (int) $id ) );
		$wpdb->delete( Wqinv_Settings::table( 'payments' ), array( 'document_id' => (int) $id ) );
		$wpdb->delete( Wqinv_Settings::table( 'documents' ), array( 'id' => (int) $id ) );
	}

	/** Daily job: make any recurring invoices that are due. Pro adds reminders via 'wqinv_daily_tasks'. */
	public static function daily() {
		Wqinv_Recurring::run_due();
		do_action( 'wqinv_daily_tasks' );
	}
}
