<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own tables.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Money you spend.
 */
class Wqinv_Expenses {

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Wqinv_Settings::table( 'expenses' ), $id ) );
	}

	/** @return array{rows: object[], total: int} */
	public static function query( array $args = array() ) {
		global $wpdb;
		$category = isset( $args['category'] ) ? (string) $args['category'] : '';
		$from     = isset( $args['from'] ) ? (string) $args['from'] : '';
		$to       = isset( $args['to'] ) ? (string) $args['to'] : '';
		$search   = isset( $args['search'] ) ? (string) $args['search'] : '';
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$limit    = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 20;
		$offset   = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$tables   = array( Wqinv_Settings::table( 'expenses' ), Wqinv_Settings::table( 'contacts' ) );
		$values   = array( $category, $category, $from, $from, $to, $to, $search, $like, $like, $like );

		$total = (int) $wpdb->get_var(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the arguments are built in the same order as the placeholders.
				"SELECT COUNT(*) FROM %i e LEFT JOIN %i c ON c.id = e.vendor_id
			WHERE ( %s = '' OR e.category = %s )
			AND ( %s = '' OR e.expense_date >= %s )
			AND ( %s = '' OR e.expense_date <= %s )
			AND ( %s = '' OR e.description LIKE %s OR e.reference LIKE %s OR c.name LIKE %s )",
				...array_merge( $tables, $values )
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the arguments are built in the same order as the placeholders.
				"SELECT e.*, c.name AS vendor_name FROM %i e LEFT JOIN %i c ON c.id = e.vendor_id
			WHERE ( %s = '' OR e.category = %s )
			AND ( %s = '' OR e.expense_date >= %s )
			AND ( %s = '' OR e.expense_date <= %s )
			AND ( %s = '' OR e.description LIKE %s OR e.reference LIKE %s OR c.name LIKE %s )
			ORDER BY e.expense_date DESC, e.id DESC LIMIT %d OFFSET %d",
				...array_merge( $tables, $values, array( $limit, $offset ) )
			)
		);
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Amounts are entered excluding tax; tax is added using the chosen rate.
	 *
	 * @return int|WP_Error
	 */
	public static function save( array $data, $id = 0 ) {
		global $wpdb;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['expense_date'] ) ) {
			return new WP_Error( 'wqinv_date', __( 'Please enter a valid date.', 'webquick-invoicing' ) );
		}
		$amount = round( (float) $data['amount'], 2 );
		if ( $amount <= 0 ) {
			return new WP_Error( 'wqinv_amount', __( 'Enter an amount greater than zero.', 'webquick-invoicing' ) );
		}
		$tax        = ! empty( $data['tax_id'] ) ? Wqinv_Taxes::get( (int) $data['tax_id'] ) : null;
		$tax_amount = $tax ? round( $amount * (float) $tax->rate / 100, 2 ) : 0.0;
		$row        = array(
			'expense_date' => $data['expense_date'],
			'category'     => $data['category'],
			'vendor_id'    => (int) $data['vendor_id'],
			'description'  => $data['description'],
			'amount'       => $amount,
			'tax_id'       => $tax ? (int) $tax->id : 0,
			'tax_name'     => $tax ? $tax->name : '',
			'tax_amount'   => $tax_amount,
			'total'        => round( $amount + $tax_amount, 2 ),
			'method'       => isset( Wqinv_Payments::methods()[ $data['method'] ] ) ? $data['method'] : 'other',
			'reference'    => $data['reference'],
			'receipt_id'   => (int) $data['receipt_id'],
			'notes'        => $data['notes'],
		);
		$table      = Wqinv_Settings::table( 'expenses' );
		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$row['created_at'] = current_time( 'mysql' );
		return $wpdb->insert( $table, $row ) ? (int) $wpdb->insert_id : new WP_Error( 'wqinv_db', __( 'The expense could not be saved.', 'webquick-invoicing' ) );
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Wqinv_Settings::table( 'expenses' ), array( 'id' => (int) $id ) );
	}
}
