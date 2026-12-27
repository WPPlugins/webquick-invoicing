<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tax rates (VAT, GST, sales tax). Prices are entered excluding tax.
 */
class Wqinv_Taxes {

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Wqinv_Settings::table( 'taxes' ), $id ) );
	}

	public static function all() {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY rate ASC, name ASC', Wqinv_Settings::table( 'taxes' ) ) );
	}

	public static function default_id() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE is_default = 1 ORDER BY id ASC LIMIT 1', Wqinv_Settings::table( 'taxes' ) ) );
	}

	public static function save( $name, $rate, $is_default, $id = 0 ) {
		global $wpdb;
		$table = Wqinv_Settings::table( 'taxes' );
		$row   = array(
			'name'       => $name,
			'rate'       => max( 0, min( 100, round( (float) $rate, 3 ) ) ),
			'is_default' => $is_default ? 1 : 0,
		);
		if ( $row['is_default'] ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET is_default = 0', $table ) );
		}
		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		return $wpdb->insert( $table, $row ) ? (int) $wpdb->insert_id : false;
	}

	/** Lines store the tax name and rate they were created with, so deleting a tax never changes history. */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Wqinv_Settings::table( 'taxes' ), array( 'id' => (int) $id ) );
	}
}
