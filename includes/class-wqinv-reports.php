<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own tables; reads only.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report maths. Every report returns the same shape, so one screen and one CSV export can show them all:
 *
 * array(
 *   'title'   => string,
 *   'columns' => string[],            Column headings.
 *   'types'   => string[],            Per column: 'text', 'money' or 'number'.
 *   'rows'    => array[],             Cells in column order. A row may carry 'heading' => true as key 'h'.
 *   'footer'  => array|null,          Totals row.
 *   'note'    => string,
 * )
 */
class Wqinv_Reports {

	/**
	 * Reports on offer. Add-ons can add more through the 'wqinv_reports' filter.
	 *
	 * @return array[] id => title, text, callback, range ('range', 'asof' or 'none').
	 */
	public static function catalog() {
		return apply_filters(
			'wqinv_reports',
			array(
				'pnl'      => array(
					'title'    => __( 'Profit and Loss', 'webquick-invoicing' ),
					'text'     => __( 'Income less expenses for a period.', 'webquick-invoicing' ),
					'callback' => array( __CLASS__, 'pnl' ),
					'range'    => 'range',
					'basis'    => true,
				),
				'aged'     => array(
					'title'    => __( 'Aged Receivables', 'webquick-invoicing' ),
					'text'     => __( 'Who owes you, and for how long.', 'webquick-invoicing' ),
					'callback' => array( __CLASS__, 'aged' ),
					'range'    => 'asof',
					'basis'    => false,
				),
				'sales'    => array(
					'title'    => __( 'Sales by Customer', 'webquick-invoicing' ),
					'text'     => __( 'What each customer has been invoiced and has paid.', 'webquick-invoicing' ),
					'callback' => array( __CLASS__, 'sales_by_customer' ),
					'range'    => 'range',
					'basis'    => false,
				),
				'expenses' => array(
					'title'    => __( 'Expenses by Category', 'webquick-invoicing' ),
					'text'     => __( 'Where your money goes.', 'webquick-invoicing' ),
					'callback' => array( __CLASS__, 'expenses_by_category' ),
					'range'    => 'range',
					'basis'    => false,
				),
				'tax'      => array(
					'title'    => __( 'Tax Summary', 'webquick-invoicing' ),
					'text'     => __( 'Tax charged on invoices, less credit notes, against tax paid on expenses.', 'webquick-invoicing' ),
					'callback' => array( __CLASS__, 'tax_summary' ),
					'range'    => 'range',
					'basis'    => false,
				),
			)
		);
	}


	/* ------------------------------------------------------------- dashboard */

	public static function dashboard() {
		global $wpdb;
		$docs  = Wqinv_Settings::table( 'documents' );
		$today = Wqinv_Settings::today();
		$start = Wqinv_Settings::fiscal_year_start();

		$open    = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(total - amount_paid),0) AS amt, COUNT(*) AS n FROM %i WHERE doc_type = 'invoice' AND status IN ('sent','partial')", $docs ) );
		$overdue = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(total - amount_paid),0) AS amt, COUNT(*) AS n FROM %i WHERE doc_type = 'invoice' AND status IN ('sent','partial') AND due_date < %s", $docs, $today ) );
		$income  = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM %i WHERE method <> 'credit' AND paid_on >= %s AND paid_on <= %s", Wqinv_Settings::table( 'payments' ), $start, $today ) );
		$spent   = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(total),0) FROM %i WHERE expense_date >= %s AND expense_date <= %s', Wqinv_Settings::table( 'expenses' ), $start, $today ) );
		$drafts  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE doc_type = 'invoice' AND status = 'draft'", $docs ) );
		$quotes  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE doc_type = 'quote' AND status IN ('sent','accepted')", $docs ) );

		return array(
			'receivables'   => (float) $open->amt,
			'open_count'    => (int) $open->n,
			'overdue'       => (float) $overdue->amt,
			'overdue_count' => (int) $overdue->n,
			'income'        => $income,
			'expenses'      => $spent,
			'profit'        => $income - $spent,
			'drafts'        => $drafts,
			'open_quotes'   => $quotes,
			'year_start'    => $start,
		);
	}

	/**
	 * Money in and out for the last N months (cash view), oldest first.
	 *
	 * @return array[] Each: label, in, out.
	 */
	public static function monthly( $months = 12 ) {
		global $wpdb;
		$months = max( 1, min( 24, (int) $months ) );
		$first  = gmdate( 'Y-m-01', strtotime( Wqinv_Settings::today() . ' -' . ( $months - 1 ) . ' months' ) );

		$in  = $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(paid_on,'%%Y-%%m') AS m, SUM(amount) AS s FROM %i WHERE method <> 'credit' AND paid_on >= %s GROUP BY m", Wqinv_Settings::table( 'payments' ), $first ), OBJECT_K );
		$out = $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(expense_date,'%%Y-%%m') AS m, SUM(total) AS s FROM %i WHERE expense_date >= %s GROUP BY m", Wqinv_Settings::table( 'expenses' ), $first ), OBJECT_K );

		$series = array();
		for ( $i = 0; $i < $months; $i++ ) {
			$ts       = strtotime( $first . ' +' . $i . ' months' );
			$key      = gmdate( 'Y-m', $ts );
			$series[] = array(
				'label' => wp_date( 'M', $ts, new DateTimeZone( 'UTC' ) ),
				'in'    => isset( $in[ $key ] ) ? (float) $in[ $key ]->s : 0.0,
				'out'   => isset( $out[ $key ] ) ? (float) $out[ $key ]->s : 0.0,
			);
		}
		return $series;
	}

	/* --------------------------------------------------------------- reports */

	public static function pnl( $from, $to, $basis = 'accrual' ) {
		global $wpdb;
		$docs = Wqinv_Settings::table( 'documents' );

		if ( 'cash' === $basis ) {
			// Each payment counts for the part of the invoice that was not tax.
			$income = (float) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(p.amount * (d.subtotal - d.discount_total) / NULLIF(d.total,0)),0) FROM %i p INNER JOIN %i d ON d.id = p.document_id WHERE p.method <> 'credit' AND p.paid_on >= %s AND p.paid_on <= %s",
					Wqinv_Settings::table( 'payments' ),
					$docs,
					$from,
					$to
				)
			);
		} else {
			$income = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(d.subtotal - d.discount_total),0) FROM %i d WHERE d.doc_type = \'invoice\' AND d.status IN (\'sent\',\'partial\',\'paid\') AND d.issue_date >= %s AND d.issue_date <= %s', $docs, $from, $to ) );
		}

		$credits = 0.0;
		if ( 'cash' !== $basis ) {
			$credits = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(d.subtotal - d.discount_total),0) FROM %i d WHERE d.doc_type = \'credit_note\' AND d.status IN (\'open\',\'closed\') AND d.issue_date >= %s AND d.issue_date <= %s', $docs, $from, $to ) );
			$income -= $credits;
		}

		$cats = $wpdb->get_results( $wpdb->prepare( "SELECT IF(category = '', %s, category) AS cat, SUM(amount) AS s FROM %i WHERE expense_date >= %s AND expense_date <= %s GROUP BY cat ORDER BY s DESC", __( 'Uncategorised', 'webquick-invoicing' ), Wqinv_Settings::table( 'expenses' ), $from, $to ) );

		$rows   = array( array( __( 'Income', 'webquick-invoicing' ), null, 'h' => true ) );
		$rows[] = array( __( 'Sales', 'webquick-invoicing' ), round( $income + $credits, 2 ) );
		if ( $credits > 0 ) {
			$rows[] = array( __( 'Less: credit notes', 'webquick-invoicing' ), round( -$credits, 2 ) );
		}
		$rows[] = array( __( 'Total income', 'webquick-invoicing' ), round( $income, 2 ), 'h' => true );
		$rows[] = array( __( 'Expenses', 'webquick-invoicing' ), null, 'h' => true );
		$spent  = 0.0;
		foreach ( $cats as $c ) {
			$rows[] = array( $c->cat, round( (float) $c->s, 2 ) );
			$spent += (float) $c->s;
		}
		$rows[] = array( __( 'Total expenses', 'webquick-invoicing' ), round( $spent, 2 ), 'h' => true );

		return array(
			'title'   => __( 'Profit and Loss', 'webquick-invoicing' ),
			'columns' => array( __( 'Account', 'webquick-invoicing' ), __( 'Amount', 'webquick-invoicing' ) ),
			'types'   => array( 'text', 'money' ),
			'rows'    => $rows,
			'footer'  => array( __( 'Net profit', 'webquick-invoicing' ), round( $income - $spent, 2 ) ),
			'note'    => 'cash' === $basis ? __( 'Cash basis: income counts when payment is received, less refunds. Credit notes applied to invoices are not cash. Amounts exclude tax.', 'webquick-invoicing' ) : __( 'Accrual basis: income counts when an invoice is issued, less credit notes. Amounts exclude tax.', 'webquick-invoicing' ),
		);
	}

	public static function aged( $from, $to ) {
		global $wpdb;
		$asof = $to;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.contact_id, d.due_date, (d.total - d.amount_paid) AS owing, c.name, c.company FROM %i d LEFT JOIN %i c ON c.id = d.contact_id WHERE d.doc_type = 'invoice' AND d.status IN ('sent','partial') AND d.issue_date <= %s",
				Wqinv_Settings::table( 'documents' ),
				Wqinv_Settings::table( 'contacts' ),
				$asof
			)
		);

		$by = array();
		foreach ( $rows as $r ) {
			$key = (int) $r->contact_id;
			if ( ! isset( $by[ $key ] ) ) {
				$by[ $key ] = array( '' !== (string) $r->company ? $r->company : (string) $r->name, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0 );
			}
			$days = (int) floor( ( strtotime( $asof ) - strtotime( $r->due_date ) ) / DAY_IN_SECONDS );
			if ( $days <= 0 ) {
				$b = 1;
			} elseif ( $days <= 15 ) {
				$b = 2;
			} elseif ( $days <= 30 ) {
				$b = 3;
			} elseif ( $days <= 45 ) {
				$b = 4;
			} else {
				$b = 5;
			}
			$by[ $key ][ $b ] += (float) $r->owing;
			$by[ $key ][6]    += (float) $r->owing;
		}
		usort(
			$by,
			static function ( $a, $b ) {
				return $b[6] <=> $a[6];
			}
		);

		$footer = array( __( 'Total', 'webquick-invoicing' ), 0.0, 0.0, 0.0, 0.0, 0.0, 0.0 );
		foreach ( $by as $i => $row ) {
			for ( $c = 1; $c <= 6; $c++ ) {
				$by[ $i ][ $c ] = round( $row[ $c ], 2 );
				$footer[ $c ]  += $row[ $c ];
			}
		}
		for ( $c = 1; $c <= 6; $c++ ) {
			$footer[ $c ] = round( $footer[ $c ], 2 );
		}

		return array(
			'title'   => __( 'Aged Receivables', 'webquick-invoicing' ),
			'columns' => array( __( 'Customer', 'webquick-invoicing' ), __( 'Current', 'webquick-invoicing' ), __( '1-15 days', 'webquick-invoicing' ), __( '16-30 days', 'webquick-invoicing' ), __( '31-45 days', 'webquick-invoicing' ), __( 'Over 45 days', 'webquick-invoicing' ), __( 'Total', 'webquick-invoicing' ) ),
			'types'   => array( 'text', 'money', 'money', 'money', 'money', 'money', 'money' ),
			'rows'    => $by,
			'footer'  => $footer,
			/* translators: %s: date */
			'note'    => sprintf( __( 'Unpaid invoices as at %s, grouped by how many days past the due date they are.', 'webquick-invoicing' ), Wqinv_Settings::date( $asof ) ),
		);
	}

	public static function sales_by_customer( $from, $to ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT d.contact_id, COALESCE(NULLIF(c.company,\'\'), c.name) AS customer, COUNT(*) AS n, SUM(d.subtotal - d.discount_total) AS net, SUM(d.tax_total) AS tax, SUM(d.total) AS total, SUM(d.amount_paid) AS paid FROM %i d LEFT JOIN %i c ON c.id = d.contact_id WHERE d.doc_type = \'invoice\' AND d.status IN (\'sent\',\'partial\',\'paid\') AND d.issue_date >= %s AND d.issue_date <= %s GROUP BY d.contact_id ORDER BY total DESC',
				Wqinv_Settings::table( 'documents' ),
				Wqinv_Settings::table( 'contacts' ),
				$from,
				$to
			)
		);
		$credit_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT d.contact_id, SUM(d.total) AS total FROM %i d WHERE d.doc_type = \'credit_note\' AND d.status IN (\'open\',\'closed\') AND d.issue_date >= %s AND d.issue_date <= %s GROUP BY d.contact_id', Wqinv_Settings::table( 'documents' ), $from, $to ), OBJECT_K );
		$out         = array();
		$footer      = array( __( 'Total', 'webquick-invoicing' ), 0, 0.0, 0.0, 0.0, 0.0, 0.0 );
		foreach ( $rows as $r ) {
			$credit = isset( $credit_rows[ $r->contact_id ] ) ? round( (float) $credit_rows[ $r->contact_id ]->total, 2 ) : 0.0;
			$cells  = array( null === $r->customer ? __( '(deleted contact)', 'webquick-invoicing' ) : $r->customer, (int) $r->n, round( (float) $r->net, 2 ), round( (float) $r->tax, 2 ), round( (float) $r->total, 2 ), $credit, round( (float) $r->paid, 2 ) );
			for ( $c = 1; $c <= 6; $c++ ) {
				$footer[ $c ] += $cells[ $c ];
			}
			$out[] = $cells;
		}
		for ( $c = 2; $c <= 6; $c++ ) {
			$footer[ $c ] = round( $footer[ $c ], 2 );
		}
		return array(
			'title'   => __( 'Sales by Customer', 'webquick-invoicing' ),
			'columns' => array( __( 'Customer', 'webquick-invoicing' ), __( 'Invoices', 'webquick-invoicing' ), __( 'Sales (excl. tax)', 'webquick-invoicing' ), __( 'Tax', 'webquick-invoicing' ), __( 'Invoiced', 'webquick-invoicing' ), __( 'Credit notes', 'webquick-invoicing' ), __( 'Paid or credited', 'webquick-invoicing' ) ),
			'types'   => array( 'text', 'number', 'money', 'money', 'money', 'money', 'money' ),
			'rows'    => $out,
			'footer'  => $footer,
			'note'    => __( 'Drafts and void invoices are not counted.', 'webquick-invoicing' ),
		);
	}

	public static function expenses_by_category( $from, $to ) {
		global $wpdb;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT IF(category = '', %s, category) AS cat, COUNT(*) AS n, SUM(amount) AS net, SUM(tax_amount) AS tax, SUM(total) AS total FROM %i WHERE expense_date >= %s AND expense_date <= %s GROUP BY cat ORDER BY total DESC", __( 'Uncategorised', 'webquick-invoicing' ), Wqinv_Settings::table( 'expenses' ), $from, $to ) );
		$out    = array();
		$footer = array( __( 'Total', 'webquick-invoicing' ), 0, 0.0, 0.0, 0.0 );
		foreach ( $rows as $r ) {
			$cells = array( $r->cat, (int) $r->n, round( (float) $r->net, 2 ), round( (float) $r->tax, 2 ), round( (float) $r->total, 2 ) );
			for ( $c = 1; $c <= 4; $c++ ) {
				$footer[ $c ] += $cells[ $c ];
			}
			$out[] = $cells;
		}
		for ( $c = 2; $c <= 4; $c++ ) {
			$footer[ $c ] = round( $footer[ $c ], 2 );
		}
		return array(
			'title'   => __( 'Expenses by Category', 'webquick-invoicing' ),
			'columns' => array( __( 'Category', 'webquick-invoicing' ), __( 'Expenses', 'webquick-invoicing' ), __( 'Amount (excl. tax)', 'webquick-invoicing' ), __( 'Tax', 'webquick-invoicing' ), __( 'Total', 'webquick-invoicing' ) ),
			'types'   => array( 'text', 'number', 'money', 'money', 'money' ),
			'rows'    => $out,
			'footer'  => $footer,
			'note'    => '',
		);
	}

	public static function tax_summary( $from, $to ) {
		global $wpdb;
		$sales = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.tax_name, SUM(l.net) AS net, SUM(l.tax_amount) AS tax FROM %i l INNER JOIN %i d ON d.id = l.document_id WHERE d.doc_type = \'invoice\' AND d.status IN (\'sent\',\'partial\',\'paid\') AND l.tax_id > 0 AND d.issue_date >= %s AND d.issue_date <= %s GROUP BY l.tax_name ORDER BY l.tax_name',
				Wqinv_Settings::table( 'lines' ),
				Wqinv_Settings::table( 'documents' ),
				$from,
				$to
			)
		);
		$credited = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.tax_name, SUM(l.net) AS net, SUM(l.tax_amount) AS tax FROM %i l INNER JOIN %i d ON d.id = l.document_id WHERE d.doc_type = \'credit_note\' AND d.status IN (\'open\',\'closed\') AND l.tax_id > 0 AND d.issue_date >= %s AND d.issue_date <= %s GROUP BY l.tax_name ORDER BY l.tax_name',
				Wqinv_Settings::table( 'lines' ),
				Wqinv_Settings::table( 'documents' ),
				$from,
				$to
			)
		);
		$buys  = $wpdb->get_results( $wpdb->prepare( 'SELECT tax_name, SUM(amount) AS net, SUM(tax_amount) AS tax FROM %i WHERE tax_id > 0 AND expense_date >= %s AND expense_date <= %s GROUP BY tax_name ORDER BY tax_name', Wqinv_Settings::table( 'expenses' ), $from, $to ) );

		$rows      = array( array( __( 'Tax charged on sales', 'webquick-invoicing' ), null, null, 'h' => true ) );
		$collected = 0.0;
		foreach ( $sales as $r ) {
			$rows[]     = array( $r->tax_name, round( (float) $r->net, 2 ), round( (float) $r->tax, 2 ) );
			$collected += (float) $r->tax;
		}
		foreach ( $credited as $r ) {
			/* translators: %s: tax name */
			$rows[]     = array( sprintf( __( 'Less: credit notes (%s)', 'webquick-invoicing' ), $r->tax_name ), round( -(float) $r->net, 2 ), round( -(float) $r->tax, 2 ) );
			$collected -= (float) $r->tax;
		}
		$rows[]  = array( __( 'Total tax charged', 'webquick-invoicing' ), null, round( $collected, 2 ), 'h' => true );
		$rows[]  = array( __( 'Tax paid on expenses', 'webquick-invoicing' ), null, null, 'h' => true );
		$paid    = 0.0;
		foreach ( $buys as $r ) {
			$rows[] = array( $r->tax_name, round( (float) $r->net, 2 ), round( (float) $r->tax, 2 ) );
			$paid  += (float) $r->tax;
		}
		$rows[] = array( __( 'Total tax paid', 'webquick-invoicing' ), null, round( $paid, 2 ), 'h' => true );

		return array(
			'title'   => __( 'Tax Summary', 'webquick-invoicing' ),
			'columns' => array( __( 'Tax', 'webquick-invoicing' ), __( 'Amount (excl. tax)', 'webquick-invoicing' ), __( 'Tax', 'webquick-invoicing' ) ),
			'types'   => array( 'text', 'money', 'money' ),
			'rows'    => $rows,
			'footer'  => array( __( 'Tax payable (charged less paid)', 'webquick-invoicing' ), null, round( $collected - $paid, 2 ) ),
			'note'    => __( 'Based on invoice issue dates and expense dates. Check with your accountant or tax authority before filing.', 'webquick-invoicing' ),
		);
	}
}
