<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Products and services you can pick when writing a quote or invoice.
 */
class Wqinv_Items {

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Wqinv_Settings::table( 'items' ), $id ) );
	}

	public static function all( $only_active = false ) {
		global $wpdb;
		$table = Wqinv_Settings::table( 'items' );
		if ( $only_active ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY name ASC', $table, 'active' ) );
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY name ASC', $table ) );
	}

	public static function save( array $data, $id = 0 ) {
		global $wpdb;
		$table = Wqinv_Settings::table( 'items' );
		$row   = array(
			'name'        => $data['name'],
			'sku'         => $data['sku'],
			'description' => $data['description'],
			'rate'        => round( (float) $data['rate'], 2 ),
			'unit'        => $data['unit'],
			'tax_id'      => (int) $data['tax_id'],
			'status'      => 'archived' === $data['status'] ? 'archived' : 'active',
		);
		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$row['created_at'] = current_time( 'mysql' );
		return $wpdb->insert( $table, $row ) ? (int) $wpdb->insert_id : false;
	}

	/** Lines keep their own copy of the description and rate, so deleting an item never changes old documents. */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Wqinv_Settings::table( 'items' ), array( 'id' => (int) $id ) );
	}
}
