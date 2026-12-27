<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recurring invoices: a profile (customer, lines, schedule) that creates an invoice each time it comes due.
 *
 * WordPress runs the daily job when the site gets a visit, so an invoice may be created some hours after
 * midnight. Invoices are always dated for the day they were due, even if the site was quiet for a while.
 */
class Wqinv_Recurring {

	public static function periods() {
		return array(
			'week'  => __( 'week(s)', 'webquick-invoicing' ),
			'month' => __( 'month(s)', 'webquick-invoicing' ),
			'year'  => __( 'year(s)', 'webquick-invoicing' ),
		);
	}

	public static function statuses() {
		return array(
			'active'    => __( 'Active', 'webquick-invoicing' ),
			'paused'    => __( 'Paused', 'webquick-invoicing' ),
			'completed' => __( 'Completed', 'webquick-invoicing' ),
		);
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Wqinv_Settings::table( 'recurring' ), $id ) );
	}

	public static function all() {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT r.*, c.name AS contact_name, c.company AS contact_company FROM %i r LEFT JOIN %i c ON c.id = r.contact_id ORDER BY FIELD(r.status,%s,%s,%s), r.next_date ASC', Wqinv_Settings::table( 'recurring' ), Wqinv_Settings::table( 'contacts' ), 'active', 'paused', 'completed' ) );
	}

	public static function describe( $p ) {
		$periods = self::periods();
		/* translators: 1: number, 2: week(s), month(s) or year(s) */
		return sprintf( __( 'Every %1$d %2$s', 'webquick-invoicing' ), (int) $p->every, isset( $periods[ $p->period ] ) ? $periods[ $p->period ] : $p->period );
	}

	public static function lines( $p ) {
		$lines = json_decode( (string) $p->items_json, true );
		return is_array( $lines ) ? $lines : array();
	}

	private static function valid_date( $d ) {
		return is_string( $d ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * The date after $date. A schedule that started on the 31st uses the last day of shorter months.
	 */
	public static function next_date( $date, $every, $period, $anchor_day ) {
		$every = max( 1, (int) $every );
		if ( 'week' === $period ) {
			return gmdate( 'Y-m-d', strtotime( $date . ' +' . ( $every * 7 ) . ' days' ) );
		}
		$months = 'year' === $period ? $every * 12 : $every;
		$y      = (int) substr( $date, 0, 4 );
		$m      = (int) substr( $date, 5, 2 ) + $months;
		$y     += intdiv( $m - 1, 12 );
		$m      = ( $m - 1 ) % 12 + 1;
		$dim    = (int) gmdate( 't', gmmktime( 0, 0, 0, $m, 1, $y ) );
		return sprintf( '%04d-%02d-%02d', $y, $m, min( max( 1, (int) $anchor_day ), $dim ) );
	}

	/**
	 * Create or update a profile. Values must already be sanitised.
	 *
	 * @param array $data  name, contact_id, every, period, start_date, end_date, max_runs, send_mode, terms_days, reference, discount_type, discount_value, notes, terms.
	 * @param array $lines item_id, description, qty, rate, tax_id.
	 * @return int|WP_Error
	 */
	public static function save( array $data, array $lines, $id = 0 ) {
		global $wpdb;
		$existing = $id ? self::get( $id ) : null;
		if ( ! Wqinv_Contacts::get( (int) $data['contact_id'] ) ) {
			return new WP_Error( 'wqinv_contact', __( 'Choose a customer first.', 'webquick-invoicing' ) );
		}
		if ( ! self::valid_date( $data['start_date'] ) ) {
			return new WP_Error( 'wqinv_date', __( 'Please enter a valid start date.', 'webquick-invoicing' ) );
		}
		if ( '' !== $data['end_date'] && ( ! self::valid_date( $data['end_date'] ) || $data['end_date'] < $data['start_date'] ) ) {
			return new WP_Error( 'wqinv_date', __( 'The end date must be after the start date.', 'webquick-invoicing' ) );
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
		$row = array(
			'name'           => $data['name'],
			'contact_id'     => (int) $data['contact_id'],
			'every'          => max( 1, min( 99, (int) $data['every'] ) ),
			'period'         => isset( self::periods()[ $data['period'] ] ) ? $data['period'] : 'month',
			'start_date'     => $data['start_date'],
			'anchor_day'     => (int) substr( $data['start_date'], 8, 2 ),
			'max_runs'       => max( 0, min( 999, (int) $data['max_runs'] ) ),
			'send_mode'      => 'send' === $data['send_mode'] ? 'send' : 'draft',
			'terms_days'     => max( 0, min( 365, (int) $data['terms_days'] ) ),
			'reference'      => $data['reference'],
			'discount_type'  => 'fixed' === $data['discount_type'] ? 'fixed' : 'percent',
			'discount_value' => max( 0, round( (float) $data['discount_value'], 2 ) ),
			'items_json'     => wp_json_encode( $lines ),
			'notes'          => $data['notes'],
			'terms'          => $data['terms'],
		);
		if ( '' !== $data['end_date'] ) {
			$row['end_date'] = $data['end_date'];
		}
		$table = Wqinv_Settings::table( 'recurring' );
		if ( $existing ) {
			// Until the first invoice is made the schedule follows the start date.
			if ( 0 === (int) $existing->runs ) {
				$row['next_date'] = $data['start_date'];
			}
			if ( '' === $data['end_date'] ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET end_date = NULL WHERE id = %d', $table, $id ) );
			}
			$wpdb->update( $table, $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$row['next_date']  = $data['start_date'];
		$row['created_at'] = current_time( 'mysql' );
		return $wpdb->insert( $table, $row ) ? (int) $wpdb->insert_id : new WP_Error( 'wqinv_db', __( 'The profile could not be saved.', 'webquick-invoicing' ) );
	}

	public static function set_status( $id, $status ) {
		global $wpdb;
		if ( isset( self::statuses()[ $status ] ) ) {
			$wpdb->update( Wqinv_Settings::table( 'recurring' ), array( 'status' => $status ), array( 'id' => (int) $id ) );
		}
	}

	/** Deleting a profile keeps the invoices it already made. */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Wqinv_Settings::table( 'recurring' ), array( 'id' => (int) $id ) );
		$wpdb->update( Wqinv_Settings::table( 'documents' ), array( 'recurring_id' => 0 ), array( 'recurring_id' => (int) $id ) );
	}

	/** {month} and {year} in a profile's text become the month and year of the invoice. */
	private static function fill( $text, $issue ) {
		$ts = strtotime( $issue . ' 12:00:00' );
		return strtr(
			(string) $text,
			array(
				'{month}' => wp_date( 'F', $ts ),
				'{year}'  => wp_date( 'Y', $ts ),
			)
		);
	}

	/**
	 * Make one invoice from a profile, dated $issue.
	 *
	 * @return int|WP_Error Invoice id.
	 */
	public static function generate( $p, $issue ) {
		$lines = self::lines( $p );
		foreach ( $lines as $i => $l ) {
			$lines[ $i ]['description'] = self::fill( $l['description'], $issue );
		}
		$id = Wqinv_Documents::save(
			array(
				'doc_type'       => 'invoice',
				'contact_id'     => $p->contact_id,
				'issue_date'     => $issue,
				'due_date'       => Wqinv_Settings::add_days( $issue, (int) $p->terms_days ),
				'reference'      => self::fill( $p->reference, $issue ),
				'discount_type'  => $p->discount_type,
				'discount_value' => $p->discount_value,
				'notes'          => self::fill( $p->notes, $issue ),
				'terms'          => $p->terms,
				'recurring_id'   => (int) $p->id,
			),
			$lines
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( 'send' === $p->send_mode ) {
			$sent = Wqinv_Emails::send_document( $id );
			if ( is_wp_error( $sent ) ) {
				// The invoice stays a draft so nothing is lost; the profile shows why.
				return new WP_Error( 'wqinv_mail', $sent->get_error_message(), $id );
			}
		}
		return $id;
	}

	/** Invoice dated today from a profile, without moving its schedule. */
	public static function create_now( $id ) {
		$p = self::get( $id );
		return $p ? self::generate( $p, Wqinv_Settings::today() ) : new WP_Error( 'wqinv_missing', __( 'That profile no longer exists.', 'webquick-invoicing' ) );
	}

	/**
	 * Make every invoice that is due. Called by the daily job and by the "Run due now" button.
	 *
	 * @return int Invoices created.
	 */
	public static function run_due() {
		global $wpdb;
		if ( get_transient( 'wqinv_recurring_lock' ) ) {
			return 0;
		}
		set_transient( 'wqinv_recurring_lock', 1, 5 * MINUTE_IN_SECONDS );

		$today   = Wqinv_Settings::today();
		$table   = Wqinv_Settings::table( 'recurring' );
		$created = 0;
		$due     = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s AND next_date <= %s ORDER BY next_date ASC LIMIT 50', $table, 'active', $today ) );
		foreach ( $due as $p ) {
			$next = $p->next_date;
			$runs = (int) $p->runs;
			$stop = false;
			$err  = '';
			for ( $n = 0; $n < 12 && $next <= $today && ! $stop; $n++ ) {
				if ( ! empty( $p->end_date ) && $next > $p->end_date ) {
					$stop = true;
					break;
				}
				$result = self::generate( $p, $next );
				if ( is_wp_error( $result ) && ! $result->get_error_data() ) {
					$err = $result->get_error_message(); // Nothing was created: try again tomorrow.
					break;
				}
				if ( is_wp_error( $result ) ) {
					$err = $result->get_error_message(); // Created as a draft because email failed.
				}
				++$created;
				++$runs;
				$last = $next;
				$next = self::next_date( $next, $p->every, $p->period, $p->anchor_day );
				if ( (int) $p->max_runs > 0 && $runs >= (int) $p->max_runs ) {
					$stop = true;
				}
				if ( ! empty( $p->end_date ) && $next > $p->end_date ) {
					$stop = true;
				}
			}
			$row = array(
				'next_date'  => $next,
				'runs'       => $runs,
				'last_error' => substr( $err, 0, 250 ),
				'status'     => $stop ? 'completed' : 'active',
			);
			if ( isset( $last ) ) {
				$row['last_run'] = $last;
			}
			$wpdb->update( $table, $row, array( 'id' => (int) $p->id ) );
			unset( $last );
		}
		delete_transient( 'wqinv_recurring_lock' );
		if ( $created ) {
			do_action( 'wqinv_recurring_ran', $created );
		}
		return $created;
	}
}
