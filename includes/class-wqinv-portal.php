<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer portal: [webquick_invoice_portal] shows a logged-in customer their own invoices, quotes and
 * credit notes. A customer is a WordPress user (role "Invoicing Customer") linked to a contact.
 */
class Wqinv_Portal {

	public static function init() {
		add_shortcode( 'webquick_invoice_portal', array( __CLASS__, 'shortcode' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
	}

	/** Address of the portal page, or the home page if none is chosen yet. */
	public static function url() {
		$id  = (int) Wqinv_Settings::get( 'portal_page_id' );
		$url = $id ? get_permalink( $id ) : '';
		return $url ? $url : home_url( '/' );
	}

	/** Customers land on the portal after logging in, not in wp-admin. */
	public static function login_redirect( $to, $requested, $user ) {
		if ( $user instanceof WP_User && in_array( 'wqinv_customer', (array) $user->roles, true ) && 1 === count( (array) $user->roles ) ) {
			return self::url();
		}
		return $to;
	}

	/* --------------------------------------------------------- portal access */

	/**
	 * Give a customer a login. Uses the WordPress user with the contact's email address, or creates one
	 * and emails them a link to choose a password.
	 *
	 * @return int|WP_Error User id.
	 */
	public static function grant( $contact_id ) {
		global $wpdb;
		$contact = Wqinv_Contacts::get( $contact_id );
		if ( ! $contact || 'customer' !== $contact->type ) {
			return new WP_Error( 'wqinv_portal', __( 'Only customers can have portal access.', 'webquick-invoicing' ) );
		}
		if ( ! is_email( $contact->email ) ) {
			return new WP_Error( 'wqinv_portal', __( 'Add an email address to this customer first.', 'webquick-invoicing' ) );
		}
		$user = get_user_by( 'email', $contact->email );
		if ( $user ) {
			$other = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND id <> %d', Wqinv_Settings::table( 'contacts' ), $user->ID, $contact_id ) );
			if ( $other > 0 ) {
				return new WP_Error( 'wqinv_portal', __( 'That login is already linked to another customer.', 'webquick-invoicing' ) );
			}
			$uid = (int) $user->ID;
		} else {
			$base  = sanitize_user( strstr( $contact->email, '@', true ), true );
			$login = '' !== $base ? $base : 'customer';
			$n     = 1;
			while ( username_exists( $login ) ) {
				$login = $base . ++$n;
			}
			$uid = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_email'   => $contact->email,
					'user_pass'    => wp_generate_password( 24 ),
					'display_name' => $contact->name,
					'role'         => 'wqinv_customer',
				)
			);
			if ( is_wp_error( $uid ) ) {
				return $uid;
			}
			wp_new_user_notification( $uid, null, 'user' );
		}
		$wpdb->update( Wqinv_Settings::table( 'contacts' ), array( 'user_id' => $uid ), array( 'id' => (int) $contact_id ) );
		return $uid;
	}

	/** Unlink the login. The WordPress user is kept. */
	public static function revoke( $contact_id ) {
		global $wpdb;
		$wpdb->update( Wqinv_Settings::table( 'contacts' ), array( 'user_id' => 0 ), array( 'id' => (int) $contact_id ) );
	}

	/* ------------------------------------------------------------- shortcode */

	public static function shortcode() {
		wp_enqueue_style( 'wqinv-public', WQINV_URL . 'assets/css/public.css', array(), WQINV_VERSION );
		wp_add_inline_style(
			'wqinv-public',
			':root{--wqinv-accent:' . Wqinv_Settings::clean_color( Wqinv_Settings::get( 'accent_color' ), '#0071e3' ) . ';--wqinv-highlight:' . Wqinv_Settings::clean_color( Wqinv_Settings::get( 'highlight_color' ), '#34c759' ) . '}'
		);
		// This page differs for every visitor, so it must never be cached.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the constant caching plugins look for.
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}

		if ( ! is_user_logged_in() ) {
			return '<div class="wqinv-portal"><h2>' . esc_html__( 'Sign in to see your invoices', 'webquick-invoicing' ) . '</h2>'
				. wp_login_form( array( 'echo' => false, 'redirect' => self::url() ) )
				. '<p><a href="' . esc_url( wp_lostpassword_url( self::url() ) ) . '">' . esc_html__( 'Forgot your password?', 'webquick-invoicing' ) . '</a></p></div>';
		}

		$contact = Wqinv_Contacts::for_user( get_current_user_id() );
		// Staff can preview a customer's portal with ?wqinv_contact=ID.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview for staff.
		if ( ! $contact && Wqinv_Admin_Caps::can( 'view' ) && isset( $_GET['wqinv_contact'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview for staff.
			$contact = Wqinv_Contacts::get( absint( wp_unslash( $_GET['wqinv_contact'] ) ) );
		}
		if ( ! $contact ) {
			return '<div class="wqinv-portal"><p>' . esc_html__( 'Your login is not linked to a customer account yet. Please contact us.', 'webquick-invoicing' ) . '</p></div>';
		}
		return self::render( $contact );
	}

	private static function section( $title, array $rows, $type ) {
		if ( ! $rows ) {
			return '';
		}
		$is_invoice = 'invoice' === $type;
		$labels     = Wqinv_Documents::statuses( $type );
		$h          = '<h3>' . esc_html( $title ) . '</h3><div class="wqinv-scroll"><table class="wqinv-lines"><thead><tr><th>' . esc_html__( 'Number', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Date', 'webquick-invoicing' ) . '</th>';
		if ( 'credit_note' !== $type ) {
			$h .= '<th>' . esc_html( $is_invoice ? __( 'Due', 'webquick-invoicing' ) : __( 'Valid until', 'webquick-invoicing' ) ) . '</th>';
		}
		$h .= '<th>' . esc_html__( 'Status', 'webquick-invoicing' ) . '</th><th class="r">' . esc_html__( 'Total', 'webquick-invoicing' ) . '</th>';
		if ( 'quote' !== $type ) {
			$h .= '<th class="r">' . esc_html( $is_invoice ? __( 'Balance', 'webquick-invoicing' ) : __( 'Credit left', 'webquick-invoicing' ) ) . '</th>';
		}
		$h .= '</tr></thead><tbody>';
		foreach ( $rows as $d ) {
			$status = Wqinv_Documents::display_status( $d );
			$h     .= '<tr><td><a href="' . esc_url( Wqinv_Documents::public_url( $d ) ) . '"><strong>' . esc_html( $d->number ) . '</strong></a></td><td>' . esc_html( Wqinv_Settings::date( $d->issue_date ) ) . '</td>';
			if ( 'credit_note' !== $type ) {
				$h .= '<td>' . esc_html( Wqinv_Settings::date( $d->due_date ) ) . '</td>';
			}
			$h .= '<td><span class="wqinv-status wqinv-status-' . esc_attr( $status ) . '">' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</span></td><td class="r">' . esc_html( Wqinv_Settings::money( $d->total ) ) . '</td>';
			if ( 'quote' !== $type ) {
				$left = $is_invoice ? in_array( $d->status, array( 'sent', 'partial' ), true ) : 'open' === $d->status;
				$h   .= '<td class="r">' . esc_html( Wqinv_Settings::money( $left ? Wqinv_Documents::balance( $d ) : 0 ) ) . '</td>';
			}
			$h .= '</tr>';
		}
		return $h . '</tbody></table></div>';
	}

	private static function render( $contact ) {
		$list = static function ( $type ) use ( $contact ) {
			$r = Wqinv_Documents::query( array( 'doc_type' => $type, 'contact_id' => $contact->id, 'no_draft' => 1, 'limit' => 50 ) );
			return $r['rows'];
		};
		$invoices = $list( 'invoice' );
		$quotes   = $list( 'quote' );
		$credits  = $list( 'credit_note' );

		$owing = 0.0;
		$late  = 0.0;
		foreach ( $invoices as $i ) {
			if ( in_array( $i->status, array( 'sent', 'partial' ), true ) ) {
				$owing += Wqinv_Documents::balance( $i );
				if ( 'overdue' === Wqinv_Documents::display_status( $i ) ) {
					$late += Wqinv_Documents::balance( $i );
				}
			}
		}
		$credit = 0.0;
		foreach ( $credits as $c ) {
			if ( 'open' === $c->status ) {
				$credit += Wqinv_Documents::balance( $c );
			}
		}

		$h  = '<div class="wqinv-portal"><div class="wqinv-portal-head"><div><h2>' . esc_html( Wqinv_Contacts::label( $contact ) ) . '</h2><span class="wqinv-muted">' . esc_html( Wqinv_Settings::get( 'business_name' ) ) . '</span></div>';
		$h .= '<a class="wqinv-btn" href="' . esc_url( wp_logout_url( self::url() ) ) . '">' . esc_html__( 'Sign out', 'webquick-invoicing' ) . '</a></div>';
		$h .= '<div class="wqinv-cards"><div class="wqinv-card"><span>' . esc_html__( 'Balance due', 'webquick-invoicing' ) . '</span><strong>' . esc_html( Wqinv_Settings::money( $owing ) ) . '</strong></div>';
		$h .= '<div class="wqinv-card' . ( $late > 0 ? ' is-late' : '' ) . '"><span>' . esc_html__( 'Overdue', 'webquick-invoicing' ) . '</span><strong>' . esc_html( Wqinv_Settings::money( $late ) ) . '</strong></div>';
		if ( $credit > 0 ) {
			$h .= '<div class="wqinv-card"><span>' . esc_html__( 'Credit available', 'webquick-invoicing' ) . '</span><strong>' . esc_html( Wqinv_Settings::money( $credit ) ) . '</strong></div>';
		}
		$h .= '</div>';

		$body  = self::section( __( 'Invoices', 'webquick-invoicing' ), $invoices, 'invoice' );
		$body .= self::section( __( 'Quotes', 'webquick-invoicing' ), $quotes, 'quote' );
		$body .= self::section( __( 'Credit notes', 'webquick-invoicing' ), $credits, 'credit_note' );
		$h    .= '' !== $body ? $body : '<p>' . esc_html__( 'Nothing to show yet.', 'webquick-invoicing' ) . '</p>';
		return $h . '</div>';
	}
}
