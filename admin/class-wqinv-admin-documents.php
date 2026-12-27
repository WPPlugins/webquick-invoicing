<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Quotes, invoices and credit notes: list, editor, detail view and actions.
 */
class Wqinv_Admin_Documents {

	const PER_PAGE = 20;

	public static function render_invoices() {
		self::render( 'invoice' );
	}

	public static function render_quotes() {
		self::render( 'quote' );
	}

	public static function render_credit_notes() {
		self::render( 'credit_note' );
	}

	public static function slug( $type ) {
		$slugs = array(
			'quote'       => 'wqinv-quotes',
			'credit_note' => 'wqinv-credit-notes',
		);
		return isset( $slugs[ $type ] ) ? $slugs[ $type ] : 'wqinv-invoices';
	}

	public static function type_label( $type, $plural = false ) {
		$labels = array(
			'invoice'     => array( __( 'Invoice', 'webquick-invoicing' ), __( 'Invoices', 'webquick-invoicing' ) ),
			'quote'       => array( __( 'Quote', 'webquick-invoicing' ), __( 'Quotes', 'webquick-invoicing' ) ),
			'credit_note' => array( __( 'Credit note', 'webquick-invoicing' ), __( 'Credit notes', 'webquick-invoicing' ) ),
		);
		$l = isset( $labels[ $type ] ) ? $labels[ $type ] : $labels['invoice'];
		return $plural ? $l[1] : $l[0];
	}

	public static function render( $type ) {
		if ( ! Wqinv_Admin::can( 'view' ) ) {
			return;
		}
		$action = sanitize_key( Wqinv_Admin::query_text( 'action' ) );
		echo '<div class="wrap wqinv-admin">';
		Wqinv_Admin::brand_header();
		Wqinv_Admin::notices();
		if ( ( 'new' === $action || 'edit' === $action ) && ! Wqinv_Admin::can( 'edit' ) ) {
			Wqinv_Admin::deny();
		} elseif ( 'view' === $action && Wqinv_Admin::query_int( 'id' ) ) {
			self::render_view( $type, Wqinv_Admin::query_int( 'id' ) );
		} elseif ( 'new' === $action || 'edit' === $action ) {
			self::render_form( $type, 'edit' === $action ? Wqinv_Admin::query_int( 'id' ) : 0 );
		} else {
			self::render_list( $type );
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------ list */

	public static function table( array $rows, $type, $compact = false ) {
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing to show.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		$heads = array( __( 'Date', 'webquick-invoicing' ), __( 'Number', 'webquick-invoicing' ), __( 'Customer', 'webquick-invoicing' ) );
		if ( 'invoice' === $type ) {
			$heads[] = __( 'Due', 'webquick-invoicing' );
		} elseif ( 'quote' === $type ) {
			$heads[] = __( 'Valid until', 'webquick-invoicing' );
		}
		$heads[] = __( 'Status', 'webquick-invoicing' );
		$heads[] = __( 'Total', 'webquick-invoicing' );
		if ( 'invoice' === $type ) {
			$heads[] = __( 'Balance', 'webquick-invoicing' );
		} elseif ( 'credit_note' === $type ) {
			$heads[] = __( 'Credit left', 'webquick-invoicing' );
		}

		echo '<table class="widefat striped wqinv-table"><thead><tr>';
		foreach ( $heads as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $d ) {
			$link = Wqinv_Admin::url( self::slug( $type ), array( 'action' => 'view', 'id' => $d->id ) );
			$name = isset( $d->contact_name ) ? ( '' !== (string) $d->contact_company ? $d->contact_company : $d->contact_name ) : '';
			echo '<tr><td>' . esc_html( Wqinv_Settings::date( $d->issue_date ) ) . '</td>';
			echo '<td><a href="' . esc_url( $link ) . '"><strong>' . esc_html( $d->number ) . '</strong></a></td>';
			echo '<td>' . esc_html( '' !== $name ? $name : __( '(deleted contact)', 'webquick-invoicing' ) ) . '</td>';
			if ( 'credit_note' !== $type ) {
				echo '<td>' . esc_html( Wqinv_Settings::date( $d->due_date ) ) . '</td>';
			}
			echo '<td>' . wp_kses_post( Wqinv_Admin::badge( Wqinv_Documents::display_status( $d ), $type ) ) . '</td>';
			echo '<td>' . esc_html( Wqinv_Settings::money( $d->total ) ) . '</td>';
			if ( 'invoice' === $type ) {
				echo '<td>' . esc_html( Wqinv_Settings::money( in_array( $d->status, array( 'sent', 'partial' ), true ) ? Wqinv_Documents::balance( $d ) : 0 ) ) . '</td>';
			} elseif ( 'credit_note' === $type ) {
				echo '<td>' . esc_html( Wqinv_Settings::money( 'open' === $d->status ? Wqinv_Documents::balance( $d ) : 0 ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private static function render_list( $type ) {
		$slug   = self::slug( $type );
		$status = Wqinv_Admin::query_text( 'status' );
		$search = Wqinv_Admin::query_text( 's' );
		$paged  = max( 1, Wqinv_Admin::query_int( 'paged' ) );
		$result = Wqinv_Documents::query(
			array(
				'doc_type' => $type,
				'status'   => $status,
				'search'   => $search,
				'limit'    => self::PER_PAGE,
				'offset'   => ( $paged - 1 ) * self::PER_PAGE,
			)
		);

		echo '<h1 class="wp-heading-inline">' . esc_html( self::type_label( $type, true ) ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( Wqinv_Admin::url( $slug, array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add New', 'webquick-invoicing' ) . '</a><hr class="wp-header-end">';

		echo '<form method="get" class="wqinv-filters"><input type="hidden" name="page" value="' . esc_attr( $slug ) . '">';
		echo '<select name="status"><option value="">' . esc_html__( 'All statuses', 'webquick-invoicing' ) . '</option>';
		foreach ( Wqinv_Documents::statuses( $type ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Number, reference or customer', 'webquick-invoicing' ) . '"> ';
		echo '<button class="button">' . esc_html__( 'Filter', 'webquick-invoicing' ) . '</button></form>';

		self::table( $result['rows'], $type );
		Wqinv_Admin::pagination( $slug, $result['total'], self::PER_PAGE, array( 'status' => $status, 's' => $search ) );
	}

	/* ----------------------------------------------------- shared line editor */

	/** One editable line. $l is an object or array-like row, or null for the blank template row. */
	private static function line_row( $i, $l ) {
		$l    = is_array( $l ) ? (object) $l : $l;
		$item = $l ? (int) $l->item_id : 0;
		$net  = $l ? ( isset( $l->net ) ? (float) $l->net : round( (float) $l->qty * (float) $l->rate, 2 ) ) : 0;
		echo '<tr class="wqinv-line">';
		echo '<td><select name="lines[' . esc_attr( $i ) . '][item_id]" class="wqinv-pick"><option value="0">' . esc_html__( 'Custom line', 'webquick-invoicing' ) . '</option>';
		foreach ( Wqinv_Items::all( true ) as $it ) {
			echo '<option value="' . esc_attr( $it->id ) . '"' . selected( $item, (int) $it->id, false ) . '>' . esc_html( $it->name ) . '</option>';
		}
		echo '</select><textarea name="lines[' . esc_attr( $i ) . '][description]" rows="2" placeholder="' . esc_attr__( 'Description', 'webquick-invoicing' ) . '">' . esc_textarea( $l ? (string) $l->description : '' ) . '</textarea></td>';
		echo '<td><input type="text" inputmode="decimal" class="wqinv-qty" name="lines[' . esc_attr( $i ) . '][qty]" value="' . esc_attr( $l ? rtrim( rtrim( number_format( (float) $l->qty, 3, '.', '' ), '0' ), '.' ) : '1' ) . '"></td>';
		echo '<td><input type="text" inputmode="decimal" class="wqinv-rate" name="lines[' . esc_attr( $i ) . '][rate]" value="' . esc_attr( $l ? number_format( (float) $l->rate, 2, '.', '' ) : '0.00' ) . '"></td>';
		echo '<td><select class="wqinv-tax" name="lines[' . esc_attr( $i ) . '][tax_id]">';
		Wqinv_Admin::tax_options( $l ? (int) $l->tax_id : Wqinv_Taxes::default_id() );
		echo '</select></td>';
		echo '<td class="wqinv-line-total">' . esc_html( Wqinv_Settings::money( $net ) ) . '</td>';
		echo '<td><button type="button" class="button-link wqinv-remove" aria-label="' . esc_attr__( 'Remove line', 'webquick-invoicing' ) . '">&times;</button></td>';
		echo '</tr>';
	}

	/** The lines table with its "Add a line" button. Used by documents and recurring profiles. */
	public static function lines_editor( array $lines ) {
		echo '<table class="widefat wqinv-lines" id="wqinv-lines"><thead><tr><th>' . esc_html__( 'Item and description', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Qty', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Rate (excl. tax)', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Tax', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Amount', 'webquick-invoicing' ) . '</th><th></th></tr></thead><tbody>';
		if ( $lines ) {
			foreach ( $lines as $i => $l ) {
				self::line_row( $i, $l );
			}
		} else {
			self::line_row( 0, null );
		}
		echo '</tbody></table>';
		echo '<template id="wqinv-line-template"><table><tbody>';
		self::line_row( '__i__', null );
		echo '</tbody></table></template>';
		echo '<p><button type="button" class="button" id="wqinv-add-line">' . esc_html__( 'Add a line', 'webquick-invoicing' ) . '</button></p>';
	}

	/** Discount field and live totals box. */
	public static function totals_box( $discount_type, $discount_value ) {
		echo '<div class="wqinv-sum">';
		echo '<p class="wqinv-discount"><label>' . esc_html__( 'Discount', 'webquick-invoicing' ) . '</label> <input type="text" inputmode="decimal" name="discount_value" id="wqinv-discount-value" value="' . esc_attr( number_format( (float) $discount_value, 2, '.', '' ) ) . '" class="small-text"> ';
		echo '<select name="discount_type" id="wqinv-discount-type"><option value="percent"' . selected( $discount_type, 'percent', false ) . '>%</option><option value="fixed"' . selected( $discount_type, 'fixed', false ) . '>' . esc_html( Wqinv_Settings::get( 'currency_symbol' ) ) . '</option></select></p>';
		echo '<table class="wqinv-sum-table"><tr><td>' . esc_html__( 'Subtotal', 'webquick-invoicing' ) . '</td><td id="wqinv-sum-subtotal">-</td></tr><tr><td>' . esc_html__( 'Discount', 'webquick-invoicing' ) . '</td><td id="wqinv-sum-discount">-</td></tr><tr><td>' . esc_html__( 'Tax', 'webquick-invoicing' ) . '</td><td id="wqinv-sum-tax">-</td></tr><tr class="grand"><td>' . esc_html__( 'Total', 'webquick-invoicing' ) . '</td><td id="wqinv-sum-total">-</td></tr></table>';
		echo '<p class="description">' . esc_html__( 'Totals are worked out again when you save.', 'webquick-invoicing' ) . '</p></div>';
	}

	/** Lines from the posted form, as numbers and clean text. */
	public static function parse_lines() {
		$lines = array();
		foreach ( Wqinv_Admin::posted_array( 'lines' ) as $l ) {
			if ( ! is_array( $l ) ) {
				continue;
			}
			$line = array(
				'item_id'     => isset( $l['item_id'] ) ? absint( $l['item_id'] ) : 0,
				'description' => isset( $l['description'] ) ? (string) $l['description'] : '',
				'qty'         => isset( $l['qty'] ) ? Wqinv_Admin::to_float( $l['qty'] ) : 1,
				'rate'        => isset( $l['rate'] ) ? Wqinv_Admin::to_float( $l['rate'] ) : 0,
				'tax_id'      => isset( $l['tax_id'] ) ? absint( $l['tax_id'] ) : 0,
			);
			// An item picked without a typed description uses the item's own name.
			if ( '' === trim( $line['description'] ) && $line['item_id'] ) {
				$item = Wqinv_Items::get( $line['item_id'] );
				$line['description'] = $item ? $item->name : '';
			}
			$lines[] = $line;
		}
		return $lines;
	}

	/* ------------------------------------------------------------------ form */

	private static function render_form( $type, $id ) {
		$slug = self::slug( $type );
		$doc  = $id ? Wqinv_Documents::get( $id ) : null;
		if ( $id && ( ! $doc || $doc->doc_type !== $type ) ) {
			echo '<p>' . esc_html__( 'That document was not found.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		if ( $doc && 'void' === $doc->status ) {
			echo '<p>' . esc_html__( 'A void document cannot be changed.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		$today = Wqinv_Settings::today();
		$days  = 'quote' === $type ? (int) Wqinv_Settings::get( 'quote_valid_days' ) : (int) Wqinv_Settings::get( 'payment_terms_days' );
		$v     = array(
			'contact_id'     => $doc ? (int) $doc->contact_id : Wqinv_Admin::query_int( 'contact_id' ),
			'issue_date'     => $doc ? $doc->issue_date : $today,
			'due_date'       => $doc ? $doc->due_date : Wqinv_Settings::add_days( $today, $days ),
			'reference'      => $doc ? $doc->reference : '',
			'discount_type'  => $doc ? $doc->discount_type : 'percent',
			'discount_value' => $doc ? $doc->discount_value : 0,
			'notes'          => $doc ? $doc->notes : ( 'invoice' === $type ? Wqinv_Settings::get( 'invoice_notes' ) : '' ),
			'terms'          => $doc ? $doc->terms : ( 'credit_note' === $type ? '' : Wqinv_Settings::get( 'quote' === $type ? 'quote_terms' : 'invoice_terms' ) ),
		);
		$lines = $doc ? Wqinv_Documents::lines( $id ) : array();

		if ( $doc ) {
			/* translators: 1: Quote, Invoice or Credit note, 2: document number */
			echo '<h1>' . esc_html( sprintf( __( 'Edit %1$s %2$s', 'webquick-invoicing' ), self::type_label( $type ), $doc->number ) ) . '</h1>';
		} else {
			/* translators: %s: Quote, Invoice or Credit note */
			echo '<h1>' . esc_html( sprintf( __( 'New %s', 'webquick-invoicing' ), self::type_label( $type ) ) ) . '</h1>';
		}

		if ( ! Wqinv_Contacts::count( array( 'type' => 'customer' ) ) ) {
			echo '<div class="notice notice-warning inline"><p>' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'You need a customer first. %s', 'webquick-invoicing' ), '<a href="' . esc_url( Wqinv_Admin::url( 'wqinv-contacts', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add a customer', 'webquick-invoicing' ) . '</a>' ) ) . '</p></div>';
		}

		Wqinv_Admin::form_start( 'wqinv_save_document', array( 'doc_type' => $type, 'id' => $id ) );
		echo '<div class="wqinv-form-grid">';
		echo '<p><label>' . esc_html__( 'Customer', 'webquick-invoicing' ) . '<select name="contact_id" required><option value="">' . esc_html__( 'Choose a customer', 'webquick-invoicing' ) . '</option>';
		Wqinv_Admin::contact_options( $v['contact_id'] );
		echo '</select></label></p>';
		echo '<p><label>' . esc_html__( 'Issue date', 'webquick-invoicing' ) . '<input type="date" name="issue_date" value="' . esc_attr( $v['issue_date'] ) . '" required></label></p>';
		if ( 'credit_note' !== $type ) {
			echo '<p><label>' . esc_html( 'quote' === $type ? __( 'Valid until', 'webquick-invoicing' ) : __( 'Due date', 'webquick-invoicing' ) ) . '<input type="date" name="due_date" value="' . esc_attr( $v['due_date'] ) . '" required></label></p>';
		}
		echo '<p><label>' . esc_html__( 'Reference / PO number', 'webquick-invoicing' ) . '<input type="text" name="reference" value="' . esc_attr( $v['reference'] ) . '"></label></p>';
		echo '</div>';

		/**
		 * Fires above the line items on the quote, invoice and credit note form.
		 *
		 * @param string      $type Document type: invoice, quote or credit_note.
		 * @param object|null $doc  The document being edited, or null for a new one.
		 */
		do_action( 'wqinv_document_form_top', $type, $doc );

		self::lines_editor( $lines );

		echo '<div class="wqinv-form-grid wqinv-form-bottom"><div>';
		echo '<p><label>' . esc_html__( 'Notes (shown to the customer)', 'webquick-invoicing' ) . '<textarea name="notes" rows="3" class="large-text">' . esc_textarea( (string) $v['notes'] ) . '</textarea></label></p>';
		echo '<p><label>' . esc_html__( 'Terms and conditions', 'webquick-invoicing' ) . '<textarea name="terms" rows="3" class="large-text">' . esc_textarea( (string) $v['terms'] ) . '</textarea></label></p>';
		echo '</div>';
		self::totals_box( $v['discount_type'], $v['discount_value'] );
		echo '</div>';

		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'webquick-invoicing' ) . '</button> <a class="button" href="' . esc_url( Wqinv_Admin::url( $slug ) ) . '">' . esc_html__( 'Cancel', 'webquick-invoicing' ) . '</a></p></form>';
	}

	public static function handle_save() {
		Wqinv_Admin::check( 'wqinv_save_document' );
		$type = Wqinv_Admin::posted_text( 'doc_type' );
		$type = isset( Wqinv_Documents::types()[ $type ] ) ? $type : 'invoice';
		$id   = Wqinv_Admin::posted_int( 'id' );
		$slug = self::slug( $type );

		$issue  = Wqinv_Admin::posted_date( 'issue_date' );
		$due    = 'credit_note' === $type ? $issue : Wqinv_Admin::posted_date( 'due_date' );
		$result = Wqinv_Documents::save(
			array(
				'doc_type'       => $type,
				'contact_id'     => Wqinv_Admin::posted_int( 'contact_id' ),
				'issue_date'     => $issue,
				'due_date'       => $due,
				'reference'      => Wqinv_Admin::posted_text( 'reference' ),
				'discount_type'  => 'fixed' === Wqinv_Admin::posted_text( 'discount_type' ) ? 'fixed' : 'percent',
				'discount_value' => Wqinv_Admin::posted_float( 'discount_value' ),
				'notes'          => Wqinv_Admin::posted_textarea( 'notes' ),
				'terms'          => Wqinv_Admin::posted_textarea( 'terms' ),
			),
			self::parse_lines(),
			$id
		);
		if ( is_wp_error( $result ) ) {
			Wqinv_Admin::redirect( $slug, array( 'action' => $id ? 'edit' : 'new', 'id' => $id, 'wqinv_err' => $result->get_error_message() ) );
		}
		Wqinv_Admin::redirect( $slug, array( 'action' => 'view', 'id' => $result, 'wqinv_msg' => __( 'Saved.', 'webquick-invoicing' ) ) );
	}

	/* ------------------------------------------------------------------ view */

	private static function render_view( $type, $id ) {
		$doc  = Wqinv_Documents::get( $id );
		$slug = self::slug( $type );
		if ( ! $doc || $doc->doc_type !== $type ) {
			echo '<p>' . esc_html__( 'That document was not found.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		$status = Wqinv_Documents::display_status( $doc );
		$btn    = static function ( $do, $label, $class = 'button', $confirm = '' ) use ( $id ) {
			return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_document_action', array( 'id' => $id, 'do' => $do ) ) ) . '"' . ( '' !== $confirm ? ' data-wqinv-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>' . esc_html( $label ) . '</a> ';
		};
		$live = 'void' !== $doc->status;

		echo '<h1 class="wp-heading-inline">' . esc_html( $doc->number ) . '</h1> ' . wp_kses_post( Wqinv_Admin::badge( $status, $type ) );
		/* translators: %s: Quotes, Invoices or Credit notes */
		echo ' <a class="page-title-action" href="' . esc_url( Wqinv_Admin::url( $slug ) ) . '">' . esc_html( sprintf( __( 'All %s', 'webquick-invoicing' ), self::type_label( $type, true ) ) ) . '</a><hr class="wp-header-end">';

		echo '<div class="wqinv-actions-row">';
		if ( $live ) {
			echo '<a class="button" href="' . esc_url( Wqinv_Admin::url( $slug, array( 'action' => 'edit', 'id' => $id ) ) ) . '">' . esc_html__( 'Edit', 'webquick-invoicing' ) . '</a> ';
			echo wp_kses_post( $btn( 'send', 'draft' === $doc->status ? __( 'Email to customer', 'webquick-invoicing' ) : __( 'Email again', 'webquick-invoicing' ), 'button button-primary' ) );
			if ( 'draft' === $doc->status ) {
				echo wp_kses_post( $btn( 'credit_note' === $type ? 'open' : 'mark_sent', 'credit_note' === $type ? __( 'Mark as open', 'webquick-invoicing' ) : __( 'Mark as sent', 'webquick-invoicing' ) ) );
			}
		}
		if ( 'quote' === $type ) {
			if ( 'invoiced' !== $doc->status ) {
				echo wp_kses_post( $btn( 'convert', __( 'Convert to invoice', 'webquick-invoicing' ) ) );
			}
			if ( 'sent' === $doc->status ) {
				echo wp_kses_post( $btn( 'accept', __( 'Mark accepted', 'webquick-invoicing' ) ) . $btn( 'decline', __( 'Mark declined', 'webquick-invoicing' ) ) );
			}
		}
		if ( 'invoice' === $type && in_array( $doc->status, array( 'sent', 'partial', 'paid' ), true ) ) {
			echo wp_kses_post( $btn( 'credit', __( 'Create credit note', 'webquick-invoicing' ) ) );
		}
		echo wp_kses_post( $btn( 'duplicate', __( 'Clone', 'webquick-invoicing' ) ) );
		if ( $live && in_array( $type, array( 'invoice', 'credit_note' ), true ) && (float) $doc->amount_paid <= 0 && 'draft' !== $doc->status ) {
			echo wp_kses_post( $btn( 'void', __( 'Void', 'webquick-invoicing' ), 'button', __( 'Void this document? It will no longer count in your reports.', 'webquick-invoicing' ) ) );
		} elseif ( $live && 'invoice' === $type && 'draft' !== $doc->status ) {
			echo wp_kses_post( $btn( 'void', __( 'Void', 'webquick-invoicing' ), 'button', __( 'Void this invoice? It will no longer count as a sale.', 'webquick-invoicing' ) ) );
		}
		if ( (float) $doc->amount_paid <= 0 ) {
			echo wp_kses_post( $btn( 'delete', __( 'Delete', 'webquick-invoicing' ), 'button button-link-delete', __( 'Delete this document for good?', 'webquick-invoicing' ) ) );
		}
		echo '</div>';

		if ( 'draft' !== $doc->status ) {
			echo '<p class="wqinv-share"><strong>' . esc_html__( 'Customer link:', 'webquick-invoicing' ) . '</strong> <code>' . esc_html( Wqinv_Documents::public_url( $doc ) ) . '</code> <button type="button" class="button button-small" data-wqinv-copy="' . esc_attr( Wqinv_Documents::public_url( $doc ) ) . '">' . esc_html__( 'Copy', 'webquick-invoicing' ) . '</button> <a class="button button-small" target="_blank" rel="noopener" href="' . esc_url( Wqinv_Documents::public_url( $doc ) ) . '">' . esc_html__( 'Open', 'webquick-invoicing' ) . '</a>';
			if ( $doc->viewed_at ) {
				/* translators: %s: date and time */
				echo ' <span class="description">' . esc_html( sprintf( __( 'First viewed %s', 'webquick-invoicing' ), mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $doc->viewed_at ) ) ) . '</span>';
			}
			echo '</p>';
		}
		self::related_notes( $doc );

		/**
		 * Fires under the action buttons on a quote, invoice or credit note.
		 *
		 * @param object $doc The document.
		 */
		do_action( 'wqinv_document_view_after_actions', $doc );

		echo '<div class="wqinv-preview">' . Wqinv_Public::document_html( $doc, false ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

		if ( 'invoice' === $type ) {
			Wqinv_Admin_Payments::document_panel( $doc );
		} elseif ( 'credit_note' === $type ) {
			self::credit_panel( $doc );
		}
	}

	/** Links between related documents: quote, source invoice, recurring profile, credit notes. */
	private static function related_notes( $doc ) {
		$bits = array();
		if ( $doc->source_id ) {
			$src = Wqinv_Documents::get( $doc->source_id );
			if ( $src ) {
				$label = 'credit_note' === $doc->doc_type ? __( 'Credit for invoice', 'webquick-invoicing' ) : __( 'Created from quote', 'webquick-invoicing' );
				$bits[] = esc_html( $label ) . ' <a href="' . esc_url( Wqinv_Admin::url( self::slug( $src->doc_type ), array( 'action' => 'view', 'id' => $src->id ) ) ) . '">' . esc_html( $src->number ) . '</a>';
			}
		}
		if ( $doc->recurring_id ) {
			$bits[] = '<a href="' . esc_url( Wqinv_Admin::url( 'wqinv-recurring', array( 'action' => 'edit', 'id' => $doc->recurring_id ) ) ) . '">' . esc_html__( 'Made by a recurring profile', 'webquick-invoicing' ) . '</a>';
		}
		if ( $bits ) {
			echo '<p class="description">' . wp_kses_post( implode( ' &middot; ', $bits ) ) . '</p>';
		}
	}

	/** Where a credit note has gone, and forms to apply the rest to an invoice or refund it. */
	private static function credit_panel( $doc ) {
		$rows    = Wqinv_Payments::for_credit( $doc->id );
		$methods = Wqinv_Payments::methods();
		$balance = Wqinv_Documents::balance( $doc );

		echo '<h2>' . esc_html__( 'Credit used', 'webquick-invoicing' ) . '</h2>';
		if ( $rows ) {
			echo '<table class="widefat striped wqinv-table"><thead><tr><th>' . esc_html__( 'Date', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Used for', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Amount', 'webquick-invoicing' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$refund = (int) $r->document_id === (int) $doc->id;
				echo '<tr><td>' . esc_html( Wqinv_Settings::date( $r->paid_on ) ) . '</td><td>';
				if ( $refund ) {
					echo esc_html( sprintf( /* translators: %s: payment method */ __( 'Refund (%s)', 'webquick-invoicing' ), isset( $methods[ $r->method ] ) ? $methods[ $r->method ] : $r->method ) );
				} else {
					echo esc_html__( 'Applied to invoice', 'webquick-invoicing' ) . ' <a href="' . esc_url( Wqinv_Admin::url( 'wqinv-invoices', array( 'action' => 'view', 'id' => $r->document_id ) ) ) . '">' . esc_html( (string) $r->doc_number ) . '</a>';
				}
				echo '</td><td>' . esc_html( Wqinv_Settings::money( abs( (float) $r->amount ) ) ) . '</td><td class="wqinv-needs-edit"><a class="button-link-delete" data-wqinv-confirm="' . esc_attr__( 'Remove this? The credit becomes available again.', 'webquick-invoicing' ) . '" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_delete_payment', array( 'id' => $r->id ) ) ) . '">' . esc_html__( 'Remove', 'webquick-invoicing' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'None of this credit has been used yet.', 'webquick-invoicing' ) . '</p>';
		}
		if ( 'open' !== $doc->status || $balance <= 0 ) {
			if ( 'draft' === $doc->status ) {
				echo '<p class="description">' . esc_html__( 'Mark the credit note as open to apply or refund it.', 'webquick-invoicing' ) . '</p>';
			}
			return;
		}

		/* translators: %s: amount of credit left */
		echo '<p><strong>' . esc_html( sprintf( __( 'Credit remaining: %s', 'webquick-invoicing' ), Wqinv_Settings::money( $balance ) ) ) . '</strong></p>';
		echo '<div class="wqinv-pay-form"><h3>' . esc_html__( 'Apply to an invoice', 'webquick-invoicing' ) . '</h3>';
		$open = Wqinv_Documents::query( array( 'doc_type' => 'invoice', 'contact_id' => $doc->contact_id, 'status' => 'open', 'limit' => 100 ) );
		if ( $open['rows'] ) {
			Wqinv_Admin::form_start( 'wqinv_credit_apply', array( 'credit_id' => $doc->id ) );
			echo '<div class="wqinv-form-grid"><p><label>' . esc_html__( 'Invoice', 'webquick-invoicing' ) . '<select name="document_id">';
			foreach ( $open['rows'] as $inv ) {
				echo '<option value="' . esc_attr( $inv->id ) . '">' . esc_html( $inv->number . ' - ' . Wqinv_Settings::money( Wqinv_Documents::balance( $inv ) ) . ' ' . __( 'owing', 'webquick-invoicing' ) ) . '</option>';
			}
			echo '</select></label></p><p><label>' . esc_html__( 'Amount', 'webquick-invoicing' ) . '<input type="text" inputmode="decimal" name="amount" value="' . esc_attr( number_format( $balance, 2, '.', '' ) ) . '" required></label></p>';
			echo '<p><label>' . esc_html__( 'Date', 'webquick-invoicing' ) . '<input type="date" name="paid_on" value="' . esc_attr( Wqinv_Settings::today() ) . '" required></label></p></div>';
			echo '<p><button class="button button-primary">' . esc_html__( 'Apply credit', 'webquick-invoicing' ) . '</button></p></form>';
		} else {
			echo '<p class="description">' . esc_html__( 'This customer has no unpaid invoices to apply it to.', 'webquick-invoicing' ) . '</p>';
		}
		echo '<h3>' . esc_html__( 'Refund to the customer', 'webquick-invoicing' ) . '</h3>';
		Wqinv_Admin::form_start( 'wqinv_credit_refund', array( 'credit_id' => $doc->id ) );
		echo '<div class="wqinv-form-grid"><p><label>' . esc_html__( 'Amount', 'webquick-invoicing' ) . '<input type="text" inputmode="decimal" name="amount" value="' . esc_attr( number_format( $balance, 2, '.', '' ) ) . '" required></label></p>';
		echo '<p><label>' . esc_html__( 'Date', 'webquick-invoicing' ) . '<input type="date" name="paid_on" value="' . esc_attr( Wqinv_Settings::today() ) . '" required></label></p><p><label>' . esc_html__( 'Method', 'webquick-invoicing' ) . '<select name="method">';
		foreach ( $methods as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p><p><label>' . esc_html__( 'Reference', 'webquick-invoicing' ) . '<input type="text" name="reference"></label></p></div>';
		echo '<p><button class="button">' . esc_html__( 'Record refund', 'webquick-invoicing' ) . '</button></p></form></div>';
	}

	public static function handle_credit_apply() {
		Wqinv_Admin::check( 'wqinv_credit_apply' );
		$credit_id = Wqinv_Admin::posted_int( 'credit_id' );
		$result    = Wqinv_Payments::add( Wqinv_Admin::posted_int( 'document_id' ), Wqinv_Admin::posted_float( 'amount' ), Wqinv_Admin::posted_date( 'paid_on' ), 'credit', '', '', $credit_id );
		$args      = array( 'action' => 'view', 'id' => $credit_id );
		$args     += is_wp_error( $result ) ? array( 'wqinv_err' => $result->get_error_message() ) : array( 'wqinv_msg' => __( 'Credit applied.', 'webquick-invoicing' ) );
		Wqinv_Admin::redirect( 'wqinv-credit-notes', $args );
	}

	public static function handle_credit_refund() {
		Wqinv_Admin::check( 'wqinv_credit_refund' );
		$credit_id = Wqinv_Admin::posted_int( 'credit_id' );
		$result    = Wqinv_Payments::refund( $credit_id, Wqinv_Admin::posted_float( 'amount' ), Wqinv_Admin::posted_date( 'paid_on' ), Wqinv_Admin::posted_text( 'method' ), Wqinv_Admin::posted_text( 'reference' ), '' );
		$args      = array( 'action' => 'view', 'id' => $credit_id );
		$args     += is_wp_error( $result ) ? array( 'wqinv_err' => $result->get_error_message() ) : array( 'wqinv_msg' => __( 'Refund recorded.', 'webquick-invoicing' ) );
		Wqinv_Admin::redirect( 'wqinv-credit-notes', $args );
	}

	public static function handle_action() {
		Wqinv_Admin::check( 'wqinv_document_action' );
		$id   = Wqinv_Admin::requested_int( 'id' );
		$doc  = Wqinv_Documents::get( $id );
		$do   = sanitize_key( Wqinv_Admin::query_text( 'do' ) );
		$slug = $doc ? self::slug( $doc->doc_type ) : 'wqinv-invoices';
		$view = array( 'action' => 'view', 'id' => $id );
		if ( ! $doc ) {
			Wqinv_Admin::redirect( $slug, array( 'wqinv_err' => __( 'That document no longer exists.', 'webquick-invoicing' ) ) );
		}

		switch ( $do ) {
			case 'send':
				$sent = Wqinv_Emails::send_document( $id );
				$view += is_wp_error( $sent ) ? array( 'wqinv_err' => $sent->get_error_message() ) : array( 'wqinv_msg' => __( 'Email sent to the customer.', 'webquick-invoicing' ) );
				break;
			case 'mark_sent':
				Wqinv_Documents::set_status( $id, 'sent' );
				$view['wqinv_msg'] = __( 'Marked as sent.', 'webquick-invoicing' );
				break;
			case 'open':
				if ( 'credit_note' === $doc->doc_type ) {
					Wqinv_Documents::set_status( $id, 'open' );
					$view['wqinv_msg'] = __( 'The credit note is now open.', 'webquick-invoicing' );
				}
				break;
			case 'accept':
				Wqinv_Documents::set_status( $id, 'accepted' );
				$view['wqinv_msg'] = __( 'Marked as accepted.', 'webquick-invoicing' );
				break;
			case 'decline':
				Wqinv_Documents::set_status( $id, 'declined' );
				$view['wqinv_msg'] = __( 'Marked as declined.', 'webquick-invoicing' );
				break;
			case 'void':
				if ( in_array( $doc->doc_type, array( 'invoice', 'credit_note' ), true ) ) {
					Wqinv_Documents::set_status( $id, 'void' );
					$view['wqinv_msg'] = __( 'The document is now void.', 'webquick-invoicing' );
				}
				break;
			case 'credit':
				$new = Wqinv_Documents::credit_from_invoice( $id );
				if ( is_wp_error( $new ) ) {
					$view['wqinv_err'] = $new->get_error_message();
				} else {
					Wqinv_Admin::redirect( 'wqinv-credit-notes', array( 'action' => 'edit', 'id' => $new, 'wqinv_msg' => __( 'Credit note created. Change the lines for a partial credit, then save.', 'webquick-invoicing' ) ) );
				}
				break;
			case 'duplicate':
				$new = Wqinv_Documents::duplicate( $id );
				if ( is_wp_error( $new ) ) {
					$view['wqinv_err'] = $new->get_error_message();
				} else {
					$view = array( 'action' => 'view', 'id' => $new, 'wqinv_msg' => __( 'Cloned as a new draft.', 'webquick-invoicing' ) );
				}
				break;
			case 'convert':
				$new = Wqinv_Documents::convert_quote( $id );
				if ( is_wp_error( $new ) ) {
					$view['wqinv_err'] = $new->get_error_message();
				} else {
					Wqinv_Admin::redirect( 'wqinv-invoices', array( 'action' => 'view', 'id' => $new, 'wqinv_msg' => __( 'Quote converted to a draft invoice.', 'webquick-invoicing' ) ) );
				}
				break;
			case 'delete':
				if ( Wqinv_Documents::delete( $id ) ) {
					Wqinv_Admin::redirect( $slug, array( 'wqinv_msg' => __( 'Deleted.', 'webquick-invoicing' ) ) );
				}
				$view['wqinv_err'] = __( 'Documents with payments or credit used cannot be deleted. Void the invoice instead.', 'webquick-invoicing' );
				break;
		}
		Wqinv_Admin::redirect( $slug, $view );
	}
}
