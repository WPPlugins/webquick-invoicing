<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Products and services.
 */
class Wqinv_Admin_Items {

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
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Items', 'webquick-invoicing' ) . '</h1> <a class="page-title-action" href="' . esc_url( Wqinv_Admin::url( 'wqinv-items', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add New', 'webquick-invoicing' ) . '</a><hr class="wp-header-end">';
		Wqinv_Admin::hint( esc_html__( 'Items are the products and services you sell. Pick one on a quote or invoice and the description, rate and tax fill in for you.', 'webquick-invoicing' ) );
		$rows = Wqinv_Items::all();
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No items yet.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped wqinv-table"><thead><tr><th>' . esc_html__( 'Name', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'SKU', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Rate', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Tax', 'webquick-invoicing' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $i ) {
			$tax = $i->tax_id ? Wqinv_Taxes::get( $i->tax_id ) : null;
			echo '<tr><td><a href="' . esc_url( Wqinv_Admin::url( 'wqinv-items', array( 'action' => 'edit', 'id' => $i->id ) ) ) . '"><strong>' . esc_html( $i->name ) . '</strong></a>' . ( 'archived' === $i->status ? ' <span class="wqinv-badge">' . esc_html__( 'Archived', 'webquick-invoicing' ) . '</span>' : '' ) . '</td><td>' . esc_html( $i->sku ) . '</td><td>' . esc_html( Wqinv_Settings::money( $i->rate ) . ( '' !== $i->unit ? ' / ' . $i->unit : '' ) ) . '</td><td>' . esc_html( $tax ? $tax->name : '-' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function render_form( $id ) {
		$i = $id ? Wqinv_Items::get( $id ) : null;
		if ( $id && ! $i ) {
			echo '<p>' . esc_html__( 'That item was not found.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		echo '<h1>' . esc_html( $i ? __( 'Edit item', 'webquick-invoicing' ) : __( 'New item', 'webquick-invoicing' ) ) . '</h1>';
		Wqinv_Admin::form_start( 'wqinv_save_item', array( 'id' => $id ) );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th><label for="wqinv-name">' . esc_html__( 'Name', 'webquick-invoicing' ) . '</label></th><td><input required class="regular-text" id="wqinv-name" name="name" value="' . esc_attr( $i ? $i->name : '' ) . '"></td></tr>';
		echo '<tr><th><label for="wqinv-sku">' . esc_html__( 'SKU', 'webquick-invoicing' ) . '</label></th><td><input class="regular-text" id="wqinv-sku" name="sku" value="' . esc_attr( $i ? $i->sku : '' ) . '"></td></tr>';
		echo '<tr><th><label for="wqinv-desc">' . esc_html__( 'Description', 'webquick-invoicing' ) . '</label></th><td><textarea class="large-text" rows="3" id="wqinv-desc" name="description">' . esc_textarea( $i ? (string) $i->description : '' ) . '</textarea></td></tr>';
		echo '<tr><th><label for="wqinv-rate">' . esc_html__( 'Rate (excl. tax)', 'webquick-invoicing' ) . '</label></th><td><input class="small-text" inputmode="decimal" id="wqinv-rate" name="rate" value="' . esc_attr( $i ? number_format( (float) $i->rate, 2, '.', '' ) : '0.00' ) . '"> <input class="small-text" name="unit" placeholder="' . esc_attr__( 'unit, e.g. hour', 'webquick-invoicing' ) . '" value="' . esc_attr( $i ? $i->unit : '' ) . '"></td></tr>';
		echo '<tr><th><label for="wqinv-tax">' . esc_html__( 'Tax', 'webquick-invoicing' ) . '</label></th><td><select id="wqinv-tax" name="tax_id">';
		Wqinv_Admin::tax_options( $i ? (int) $i->tax_id : Wqinv_Taxes::default_id() );
		echo '</select></td></tr>';
		echo '<tr><th>' . esc_html__( 'Status', 'webquick-invoicing' ) . '</th><td><label><input type="checkbox" name="archived" value="1"' . checked( $i && 'archived' === $i->status, true, false ) . '> ' . esc_html__( 'Archived (not offered on new documents)', 'webquick-invoicing' ) . '</label></td></tr>';
		echo '</table><p><button class="button button-primary">' . esc_html__( 'Save', 'webquick-invoicing' ) . '</button> <a class="button" href="' . esc_url( Wqinv_Admin::url( 'wqinv-items' ) ) . '">' . esc_html__( 'Cancel', 'webquick-invoicing' ) . '</a>';
		if ( $i ) {
			echo ' <a class="button button-link-delete" data-wqinv-confirm="' . esc_attr__( 'Delete this item? Existing quotes and invoices keep their lines.', 'webquick-invoicing' ) . '" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_delete_item', array( 'id' => $id ) ) ) . '">' . esc_html__( 'Delete', 'webquick-invoicing' ) . '</a>';
		}
		echo '</p></form>';
	}

	public static function handle_save() {
		Wqinv_Admin::check( 'wqinv_save_item' );
		$id   = Wqinv_Admin::posted_int( 'id' );
		$name = Wqinv_Admin::posted_text( 'name' );
		if ( '' === $name ) {
			Wqinv_Admin::redirect( 'wqinv-items', array( 'action' => $id ? 'edit' : 'new', 'id' => $id, 'wqinv_err' => __( 'Please enter a name.', 'webquick-invoicing' ) ) );
		}
		Wqinv_Items::save(
			array(
				'name'        => $name,
				'sku'         => Wqinv_Admin::posted_text( 'sku' ),
				'description' => Wqinv_Admin::posted_textarea( 'description' ),
				'rate'        => Wqinv_Admin::posted_float( 'rate' ),
				'unit'        => Wqinv_Admin::posted_text( 'unit' ),
				'tax_id'      => Wqinv_Admin::posted_int( 'tax_id' ),
				'status'      => Wqinv_Admin::posted_int( 'archived' ) ? 'archived' : 'active',
			),
			$id
		);
		Wqinv_Admin::redirect( 'wqinv-items', array( 'wqinv_msg' => __( 'Item saved.', 'webquick-invoicing' ) ) );
	}

	public static function handle_delete() {
		Wqinv_Admin::check( 'wqinv_delete_item' );
		Wqinv_Items::delete( Wqinv_Admin::requested_int( 'id' ) );
		Wqinv_Admin::redirect( 'wqinv-items', array( 'wqinv_msg' => __( 'Item deleted.', 'webquick-invoicing' ) ) );
	}
}
