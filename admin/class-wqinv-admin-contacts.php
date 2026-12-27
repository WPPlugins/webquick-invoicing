<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customers and vendors.
 */
class Wqinv_Admin_Contacts {

	const PER_PAGE = 20;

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
		$type   = Wqinv_Admin::query_text( 'type' );
		$type   = isset( Wqinv_Contacts::types()[ $type ] ) ? $type : '';
		$search = Wqinv_Admin::query_text( 's' );
		$paged  = max( 1, Wqinv_Admin::query_int( 'paged' ) );
		$args   = array(
			'type'   => $type,
			'search' => $search,
		);
		$rows   = Wqinv_Contacts::all( $args + array( 'limit' => self::PER_PAGE, 'offset' => ( $paged - 1 ) * self::PER_PAGE ) );
		$total  = Wqinv_Contacts::count( $args );

		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Contacts', 'webquick-invoicing' ) . '</h1> <a class="page-title-action" href="' . esc_url( Wqinv_Admin::url( 'wqinv-contacts', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add New', 'webquick-invoicing' ) . '</a><hr class="wp-header-end">';
		echo '<form method="get" class="wqinv-filters"><input type="hidden" name="page" value="wqinv-contacts"><select name="type"><option value="">' . esc_html__( 'Customers and vendors', 'webquick-invoicing' ) . '</option>';
		foreach ( Wqinv_Contacts::types() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $type, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Name, company or email', 'webquick-invoicing' ) . '"> <button class="button">' . esc_html__( 'Filter', 'webquick-invoicing' ) . '</button></form>';

		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No contacts yet.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped wqinv-table"><thead><tr>';
		foreach ( array( __( 'Name', 'webquick-invoicing' ), __( 'Type', 'webquick-invoicing' ), __( 'Email', 'webquick-invoicing' ), __( 'Phone', 'webquick-invoicing' ), __( 'Outstanding', 'webquick-invoicing' ), '' ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $c ) {
			echo '<tr><td><a href="' . esc_url( Wqinv_Admin::url( 'wqinv-contacts', array( 'action' => 'edit', 'id' => $c->id ) ) ) . '"><strong>' . esc_html( Wqinv_Contacts::label( $c ) ) . '</strong></a>' . ( 'archived' === $c->status ? ' <span class="wqinv-badge">' . esc_html__( 'Archived', 'webquick-invoicing' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( Wqinv_Contacts::types()[ $c->type ] ) . '</td><td>' . esc_html( $c->email ) . '</td><td>' . esc_html( $c->phone ) . '</td>';
			echo '<td>' . ( 'customer' === $c->type ? esc_html( Wqinv_Settings::money( Wqinv_Contacts::balance( $c->id ) ) ) : '' ) . '</td><td>';
			if ( 'customer' === $c->type && 'active' === $c->status ) {
				echo '<a href="' . esc_url( Wqinv_Admin::url( 'wqinv-invoices', array( 'action' => 'new', 'contact_id' => $c->id ) ) ) . '">' . esc_html__( 'New invoice', 'webquick-invoicing' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		Wqinv_Admin::pagination( 'wqinv-contacts', $total, self::PER_PAGE, array( 'type' => $type, 's' => $search ) );
	}

	private static function render_form( $id ) {
		$c = $id ? Wqinv_Contacts::get( $id ) : null;
		if ( $id && ! $c ) {
			echo '<p>' . esc_html__( 'That contact was not found.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		$v = array(
			'type'       => $c ? $c->type : ( 'vendor' === Wqinv_Admin::query_text( 'type' ) ? 'vendor' : 'customer' ),
			'name'       => $c ? $c->name : '',
			'company'    => $c ? $c->company : '',
			'email'      => $c ? $c->email : '',
			'phone'      => $c ? $c->phone : '',
			'address'    => $c ? $c->address : '',
			'tax_number' => $c ? $c->tax_number : '',
			'notes'      => $c ? $c->notes : '',
			'status'     => $c ? $c->status : 'active',
		);
		echo '<h1>' . esc_html( $c ? __( 'Edit contact', 'webquick-invoicing' ) : __( 'New contact', 'webquick-invoicing' ) ) . '</h1>';
		Wqinv_Admin::form_start( 'wqinv_save_contact', array( 'id' => $id ) );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th><label for="wqinv-type">' . esc_html__( 'Type', 'webquick-invoicing' ) . '</label></th><td><select id="wqinv-type" name="type">';
		foreach ( Wqinv_Contacts::types() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $v['type'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		$fields = array(
			'name'       => array( __( 'Contact name', 'webquick-invoicing' ), 'text', true ),
			'company'    => array( __( 'Company', 'webquick-invoicing' ), 'text', false ),
			'email'      => array( __( 'Email', 'webquick-invoicing' ), 'email', false ),
			'phone'      => array( __( 'Phone', 'webquick-invoicing' ), 'text', false ),
			'tax_number' => array( __( 'Tax / VAT number', 'webquick-invoicing' ), 'text', false ),
		);
		foreach ( $fields as $key => $f ) {
			echo '<tr><th><label for="wqinv-' . esc_attr( $key ) . '">' . esc_html( $f[0] ) . '</label></th><td><input class="regular-text" id="wqinv-' . esc_attr( $key ) . '" type="' . esc_attr( $f[1] ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $v[ $key ] ) . '"' . ( $f[2] ? ' required' : '' ) . '></td></tr>';
		}
		echo '<tr><th><label for="wqinv-address">' . esc_html__( 'Address', 'webquick-invoicing' ) . '</label></th><td><textarea class="large-text" rows="3" id="wqinv-address" name="address">' . esc_textarea( (string) $v['address'] ) . '</textarea></td></tr>';
		echo '<tr><th><label for="wqinv-notes">' . esc_html__( 'Private notes', 'webquick-invoicing' ) . '</label></th><td><textarea class="large-text" rows="3" id="wqinv-notes" name="notes">' . esc_textarea( (string) $v['notes'] ) . '</textarea><p class="description">' . esc_html__( 'Only you can see these.', 'webquick-invoicing' ) . '</p></td></tr>';
		if ( $c && 'customer' === $c->type ) {
			echo '<tr><th>' . esc_html__( 'Portal login', 'webquick-invoicing' ) . '</th><td>';
			$linked = $c->user_id ? get_userdata( (int) $c->user_id ) : null;
			if ( $linked ) {
				/* translators: %s: email address */
				echo '<p>' . esc_html( sprintf( __( 'This customer can sign in as %s.', 'webquick-invoicing' ), $linked->user_email ) ) . '</p><label><input type="checkbox" name="portal_revoke" value="1"> ' . esc_html__( 'Remove portal access (the WordPress user is kept)', 'webquick-invoicing' ) . '</label>';
			} else {
				echo '<label><input type="checkbox" name="portal_grant" value="1"> ' . esc_html__( 'Give this customer a login to the customer portal', 'webquick-invoicing' ) . '</label><p class="description">' . esc_html__( 'Uses the email address above. If there is no WordPress user with that email, one is created and the customer is emailed a link to choose a password.', 'webquick-invoicing' ) . '</p>';
				if ( ! (int) Wqinv_Settings::get( 'portal_page_id' ) ) {
					echo '<p class="description wqinv-warn">' . esc_html__( 'Choose a portal page under Settings first so customers know where to sign in.', 'webquick-invoicing' ) . '</p>';
				}
			}
			echo '</td></tr>';
		}
		echo '<tr><th>' . esc_html__( 'Status', 'webquick-invoicing' ) . '</th><td><label><input type="checkbox" name="archived" value="1"' . checked( 'archived', $v['status'], false ) . '> ' . esc_html__( 'Archived (hidden from the customer lists)', 'webquick-invoicing' ) . '</label></td></tr>';
		echo '</table><p><button class="button button-primary">' . esc_html__( 'Save', 'webquick-invoicing' ) . '</button> <a class="button" href="' . esc_url( Wqinv_Admin::url( 'wqinv-contacts' ) ) . '">' . esc_html__( 'Cancel', 'webquick-invoicing' ) . '</a>';
		if ( $c ) {
			echo ' <a class="button button-link-delete" data-wqinv-confirm="' . esc_attr__( 'Delete this contact? If it has invoices or expenses it will be archived instead.', 'webquick-invoicing' ) . '" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_delete_contact', array( 'id' => $id ) ) ) . '">' . esc_html__( 'Delete', 'webquick-invoicing' ) . '</a>';
		}
		echo '</p></form>';
	}

	public static function handle_save() {
		Wqinv_Admin::check( 'wqinv_save_contact' );
		$id   = Wqinv_Admin::posted_int( 'id' );
		$name = Wqinv_Admin::posted_text( 'name' );
		if ( '' === $name ) {
			Wqinv_Admin::redirect( 'wqinv-contacts', array( 'action' => $id ? 'edit' : 'new', 'id' => $id, 'wqinv_err' => __( 'Please enter a name.', 'webquick-invoicing' ) ) );
		}
		$email = sanitize_email( Wqinv_Admin::posted_text( 'email' ) );
		$saved = Wqinv_Contacts::save(
			array(
				'type'       => Wqinv_Admin::posted_text( 'type' ),
				'name'       => $name,
				'company'    => Wqinv_Admin::posted_text( 'company' ),
				'email'      => $email,
				'phone'      => Wqinv_Admin::posted_text( 'phone' ),
				'address'    => Wqinv_Admin::posted_textarea( 'address' ),
				'tax_number' => Wqinv_Admin::posted_text( 'tax_number' ),
				'notes'      => Wqinv_Admin::posted_textarea( 'notes' ),
				'status'     => Wqinv_Admin::posted_int( 'archived' ) ? 'archived' : 'active',
			),
			$id
		);
		if ( ! $saved ) {
			Wqinv_Admin::redirect( 'wqinv-contacts', array( 'wqinv_err' => __( 'The contact could not be saved.', 'webquick-invoicing' ) ) );
		}
		$args = array( 'wqinv_msg' => __( 'Contact saved.', 'webquick-invoicing' ) );
		if ( Wqinv_Admin::posted_int( 'portal_revoke' ) ) {
			Wqinv_Portal::revoke( $saved );
			$args['wqinv_msg'] = __( 'Contact saved. Portal access removed.', 'webquick-invoicing' );
		} elseif ( Wqinv_Admin::posted_int( 'portal_grant' ) ) {
			$uid = Wqinv_Portal::grant( $saved );
			if ( is_wp_error( $uid ) ) {
				$args = array( 'wqinv_err' => __( 'Contact saved, but portal access failed: ', 'webquick-invoicing' ) . $uid->get_error_message() );
			} else {
				$args['wqinv_msg'] = __( 'Contact saved. Portal access is on.', 'webquick-invoicing' );
			}
		}
		Wqinv_Admin::redirect( 'wqinv-contacts', $args );
	}

	public static function handle_delete() {
		Wqinv_Admin::check( 'wqinv_delete_contact' );
		$result = Wqinv_Contacts::delete( Wqinv_Admin::requested_int( 'id' ) );
		Wqinv_Admin::redirect( 'wqinv-contacts', array( 'wqinv_msg' => 'archived' === $result ? __( 'This contact has history, so it was archived instead of deleted.', 'webquick-invoicing' ) : __( 'Contact deleted.', 'webquick-invoicing' ) ) );
	}
}
