<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own tables; dynamic parts are built from fixed fragments and prepared values.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customers and vendors.
 */
class Wqinv_Contacts {

	public static function types() {
		return array(
			'customer' => __( 'Customer', 'webquick-invoicing' ),
			'vendor'   => __( 'Vendor', 'webquick-invoicing' ),
		);
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Wqinv_Settings::table( 'contacts' ), $id ) );
	}

	/**
	 * @param array $args type, search, status, limit, offset.
	 * @return object[]
	 */
	public static function all( array $args = array() ) {
		global $wpdb;
		$v      = self::filter_args( $args );
		$limit  = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 1000;
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		return $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the arguments are built in the same order as the placeholders.
				"SELECT * FROM %i
			WHERE ( %s = '' OR type = %s )
			AND ( %s = '' OR status = %s )
			AND ( %s = '' OR name LIKE %s OR company LIKE %s OR email LIKE %s )
			ORDER BY name ASC LIMIT %d OFFSET %d",
				...array_merge( array( Wqinv_Settings::table( 'contacts' ) ), $v, array( $limit, $offset ) )
			)
		);
	}

	/** Placeholder values for the fixed filter SQL used by all() and count(). Empty values switch a filter off. */
	private static function filter_args( array $args ) {
		global $wpdb;
		$type   = isset( $args['type'] ) ? (string) $args['type'] : '';
		$status = isset( $args['status'] ) ? (string) $args['status'] : '';
		$search = isset( $args['search'] ) ? (string) $args['search'] : '';
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		return array( $type, $type, $status, $status, $search, $like, $like, $like );
	}

	public static function count( array $args = array() ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the arguments are built in the same order as the placeholders.
				"SELECT COUNT(*) FROM %i
			WHERE ( %s = '' OR type = %s )
			AND ( %s = '' OR status = %s )
			AND ( %s = '' OR name LIKE %s OR company LIKE %s OR email LIKE %s )",
				...array_merge( array( Wqinv_Settings::table( 'contacts' ) ), self::filter_args( $args ) )
			)
		);
	}

	/** Every contact (customer or vendor) saved with this email address. */
	public static function by_email( $email ) {
		global $wpdb;
		if ( ! is_email( $email ) ) {
			return array();
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC', Wqinv_Settings::table( 'contacts' ), $email ) );
	}

	/**
	 * Remove personal details from a contact but keep the record, so quotes, invoices and reports that
	 * refer to it still add up. Used by WordPress's "Erase personal data" tool.
	 */
	public static function anonymise( $id ) {
		global $wpdb;
		$wpdb->update(
			Wqinv_Settings::table( 'contacts' ),
			array(
				/* translators: %d: contact number */
				'name'       => sprintf( __( 'Erased contact %d', 'webquick-invoicing' ), (int) $id ),
				'company'    => '',
				'email'      => '',
				'phone'      => '',
				'address'    => '',
				'tax_number' => '',
				'notes'      => '',
				'user_id'    => 0,
				'status'     => 'archived',
			),
			array( 'id' => (int) $id )
		);
	}

	/** The customer record linked to a portal login. */
	public static function for_user( $user_id ) {
		global $wpdb;
		if ( ! $user_id ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE user_id = %d AND type = 'customer' AND status = 'active' ORDER BY id ASC LIMIT 1", Wqinv_Settings::table( 'contacts' ), $user_id ) );
	}

	/** Display name: company if set, with the contact's name. */
	public static function label( $contact ) {
		if ( ! $contact ) {
			return __( '(deleted contact)', 'webquick-invoicing' );
		}
		return '' !== $contact->company && $contact->company !== $contact->name ? $contact->name . ' (' . $contact->company . ')' : $contact->name;
	}

	/**
	 * Insert or update. Values must already be sanitised.
	 *
	 * @return int|false Contact id.
	 */
	public static function save( array $data, $id = 0 ) {
		global $wpdb;
		$table = Wqinv_Settings::table( 'contacts' );
		$row   = array(
			'type'       => isset( self::types()[ $data['type'] ] ) ? $data['type'] : 'customer',
			'name'       => $data['name'],
			'company'    => $data['company'],
			'email'      => $data['email'],
			'phone'      => $data['phone'],
			'address'    => $data['address'],
			'tax_number' => $data['tax_number'],
			'notes'      => $data['notes'],
			'status'     => 'archived' === $data['status'] ? 'archived' : 'active',
		);
		if ( isset( $data['user_id'] ) ) {
			$row['user_id'] = (int) $data['user_id'];
		}
		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$row['created_at'] = current_time( 'mysql' );
		return $wpdb->insert( $table, $row ) ? (int) $wpdb->insert_id : false;
	}

	/** A contact with documents or expenses is archived instead of deleted so history stays intact. */
	public static function delete( $id ) {
		global $wpdb;
		$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE contact_id = %d', Wqinv_Settings::table( 'documents' ), $id ) )
			+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE vendor_id = %d', Wqinv_Settings::table( 'expenses' ), $id ) );
		if ( $used > 0 ) {
			$wpdb->update( Wqinv_Settings::table( 'contacts' ), array( 'status' => 'archived' ), array( 'id' => (int) $id ) );
			return 'archived';
		}
		$wpdb->delete( Wqinv_Settings::table( 'contacts' ), array( 'id' => (int) $id ) );
		return 'deleted';
	}

	/** Outstanding balance across a customer's open invoices. */
	public static function balance( $id ) {
		global $wpdb;
		return (float) $wpdb->get_var(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the arguments are built in the same order as the placeholders.
				"SELECT COALESCE(SUM(total - amount_paid),0) FROM %i WHERE contact_id = %d AND doc_type = 'invoice' AND status IN ('sent','partial')",
				Wqinv_Settings::table( 'documents' ),
				$id
			)
		);
	}
}
