<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fseek, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reading the uploaded CSV in small chunks; the plugin's own tables.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Imports customers, vendors, invoices and payments from a CSV file, built around Zoho Books exports.
 *
 * Zoho lets people pick which columns an export contains, so nothing here relies on fixed headers:
 * columns are guessed from their names and the person confirms or corrects them on the mapping screen.
 *
 * The file is indexed once (where each record starts), then imported a few hundred records per request so
 * big files do not time out. Everything created is remembered so the import can be undone.
 */
class Wqinv_Import {

	const OPTION = 'wqinv_import_job';
	const CHUNK  = 100;

	public static function types() {
		return array(
			'customers' => __( 'Customers', 'webquick-invoicing' ),
			'vendors'   => __( 'Vendors', 'webquick-invoicing' ),
			'invoices'  => __( 'Invoices (with their line items)', 'webquick-invoicing' ),
			'payments'  => __( 'Payments received', 'webquick-invoicing' ),
		);
	}

	/**
	 * Importable fields per file type. 'alias' lists header names (lower case, letters and digits only) that
	 * are picked automatically, in order of preference.
	 *
	 * @return array[] field => label, req, alias.
	 */
	public static function fields( $type ) {
		if ( 'invoices' === $type ) {
			return array(
				'number'      => array( __( 'Invoice number', 'webquick-invoicing' ), true, array( 'invoicenumber', 'invoiceno', 'invoice', 'number' ) ),
				'customer'    => array( __( 'Customer name', 'webquick-invoicing' ), true, array( 'customername', 'customer', 'displayname', 'contactname' ) ),
				'date'        => array( __( 'Invoice date', 'webquick-invoicing' ), true, array( 'invoicedate', 'date' ) ),
				'due_date'    => array( __( 'Due date', 'webquick-invoicing' ), false, array( 'duedate' ) ),
				'status'      => array( __( 'Status', 'webquick-invoicing' ), false, array( 'invoicestatus', 'status' ) ),
				'item_name'   => array( __( 'Item name', 'webquick-invoicing' ), false, array( 'itemname', 'item', 'productname' ) ),
				'item_desc'   => array( __( 'Item description', 'webquick-invoicing' ), false, array( 'itemdesc', 'itemdescription', 'description' ) ),
				'qty'         => array( __( 'Quantity', 'webquick-invoicing' ), false, array( 'quantity', 'qty' ) ),
				'rate'        => array( __( 'Item price (rate)', 'webquick-invoicing' ), false, array( 'itemprice', 'rate', 'price' ) ),
				'tax_name'    => array( __( 'Tax name', 'webquick-invoicing' ), false, array( 'itemtax', 'taxname', 'itemtaxname' ) ),
				'tax_pct'     => array( __( 'Tax rate %', 'webquick-invoicing' ), false, array( 'itemtaxpct', 'itemtaxpercentage', 'taxpct', 'taxpercentage', 'taxrate' ) ),
				'discount'    => array( __( 'Discount amount (whole invoice)', 'webquick-invoicing' ), false, array( 'entitydiscountamount', 'discountamount' ) ),
				'reference'   => array( __( 'Reference / PO number', 'webquick-invoicing' ), false, array( 'referencenumber', 'reference', 'ponumber' ) ),
				'notes'       => array( __( 'Notes', 'webquick-invoicing' ), false, array( 'customernotes', 'notes' ) ),
				'terms'       => array( __( 'Terms and conditions', 'webquick-invoicing' ), false, array( 'termsconditions', 'termsandconditions', 'terms' ) ),
				'total'       => array( __( 'Invoice total (used to check the import)', 'webquick-invoicing' ), false, array( 'total', 'invoicetotal' ) ),
				'balance'     => array( __( 'Balance (to work out what was paid)', 'webquick-invoicing' ), false, array( 'balance', 'balancedue' ) ),
				'currency'    => array( __( 'Currency code', 'webquick-invoicing' ), false, array( 'currencycode', 'currency' ) ),
			);
		}
		if ( 'payments' === $type ) {
			return array(
				'invoice_number' => array( __( 'Invoice number', 'webquick-invoicing' ), true, array( 'invoicenumber', 'invoiceno', 'invoice' ) ),
				'date'           => array( __( 'Payment date', 'webquick-invoicing' ), true, array( 'paymentdate', 'date' ) ),
				'amount'         => array( __( 'Amount', 'webquick-invoicing' ), true, array( 'amount', 'paymentamount', 'amountapplied' ) ),
				'mode'           => array( __( 'Payment mode', 'webquick-invoicing' ), false, array( 'paymentmode', 'mode', 'paymentmethod' ) ),
				'reference'      => array( __( 'Reference', 'webquick-invoicing' ), false, array( 'referencenumber', 'reference' ) ),
			);
		}
		// Customers and vendors share the same columns.
		return array(
			'display_name' => array( __( 'Name (display name)', 'webquick-invoicing' ), false, array( 'displayname', 'contactname', 'customername', 'vendorname', 'name' ) ),
			'company'      => array( __( 'Company', 'webquick-invoicing' ), false, array( 'companyname', 'company' ) ),
			'first_name'   => array( __( 'First name', 'webquick-invoicing' ), false, array( 'firstname' ) ),
			'last_name'    => array( __( 'Last name', 'webquick-invoicing' ), false, array( 'lastname' ) ),
			'email'        => array( __( 'Email', 'webquick-invoicing' ), false, array( 'emailid', 'email', 'emailaddress' ) ),
			'phone'        => array( __( 'Phone', 'webquick-invoicing' ), false, array( 'phone', 'workphone', 'phonenumber' ) ),
			'mobile'       => array( __( 'Mobile (used if there is no phone)', 'webquick-invoicing' ), false, array( 'mobilephone', 'mobile' ) ),
			'address1'     => array( __( 'Address line 1', 'webquick-invoicing' ), false, array( 'billingaddress', 'billingstreet', 'address' ) ),
			'address2'     => array( __( 'Address line 2', 'webquick-invoicing' ), false, array( 'billingstreet2', 'billingaddress2' ) ),
			'city'         => array( __( 'City', 'webquick-invoicing' ), false, array( 'billingcity', 'city' ) ),
			'state'        => array( __( 'State / province', 'webquick-invoicing' ), false, array( 'billingstate', 'state' ) ),
			'postcode'     => array( __( 'Postal code', 'webquick-invoicing' ), false, array( 'billingcode', 'billingzip', 'postalcode' ) ),
			'country'      => array( __( 'Country', 'webquick-invoicing' ), false, array( 'billingcountry', 'country' ) ),
			'tax_number'   => array( __( 'Tax / VAT number', 'webquick-invoicing' ), false, array( 'taxid', 'taxnumber', 'vatnumber', 'taxregistrationnumber', 'vatregistrationnumber' ) ),
			'notes'        => array( __( 'Notes', 'webquick-invoicing' ), false, array( 'notes' ) ),
			'status'       => array( __( 'Status (inactive becomes archived)', 'webquick-invoicing' ), false, array( 'status' ) ),
		);
	}

	/* ------------------------------------------------------------- job state */

	public static function job() {
		$job = get_option( self::OPTION, array() );
		return is_array( $job ) && ! empty( $job['id'] ) ? $job : array();
	}

	public static function save_job( array $job ) {
		update_option( self::OPTION, $job, false );
	}

	/** Remove the uploaded file and index. The result summary and undo list stay. */
	public static function remove_files( array $job ) {
		foreach ( array( 'file', 'idx_file' ) as $k ) {
			if ( ! empty( $job[ $k ] ) && file_exists( $job[ $k ] ) ) {
				wp_delete_file( $job[ $k ] );
			}
		}
	}

	/* --------------------------------------------------------------- parsing */

	/** Lower case, letters and digits only. A percent sign is kept as "pct" so "Item Tax %" differs from "Item Tax". */
	public static function norm( $header ) {
		$h = strtolower( str_replace( '%', 'pct', (string) $header ) );
		$h = str_replace( '&', 'and', $h );
		return preg_replace( '/[^a-z0-9]/', '', $h );
	}

	/** Text from a CSV cell: UTF-8, no stray spaces. */
	public static function clean( $v ) {
		$v = (string) $v;
		$valid = function_exists( 'wp_is_valid_utf8' ) ? wp_is_valid_utf8( $v ) : (bool) preg_match( '//u', $v ); // wp_is_valid_utf8() needs WordPress 6.9.
		if ( ! $valid ) {
			$c = function_exists( 'iconv' ) ? @iconv( 'Windows-1252', 'UTF-8//IGNORE', $v ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- bad bytes in a user's file.
			$v = false !== $c ? $c : wp_check_invalid_utf8( $v );
		}
		return trim( $v );
	}

	public static function delimiter( $path ) {
		$h = fopen( $path, 'r' );
		if ( ! $h ) {
			return ',';
		}
		$line = (string) fgets( $h );
		fclose( $h );
		$best  = ',';
		$count = -1;
		foreach ( array( ',', ';', "\t" ) as $d ) {
			$n = substr_count( $line, $d );
			if ( $n > $count ) {
				$count = $n;
				$best  = $d;
			}
		}
		return $best;
	}

	/** Header row and the first few data rows. */
	public static function sample( $path, $delim, $rows = 3 ) {
		$h = fopen( $path, 'r' );
		if ( ! $h ) {
			return array( array(), array() );
		}
		$head = fgetcsv( $h, 0, $delim, '"', '' );
		$head = is_array( $head ) ? array_map( array( __CLASS__, 'clean' ), $head ) : array();
		if ( $head ) {
			$head[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $head[0] );
		}
		$data = array();
		while ( count( $data ) < $rows && ( $r = fgetcsv( $h, 0, $delim, '"', '' ) ) !== false ) {
			if ( array( null ) === $r ) {
				continue;
			}
			$data[] = array_map( array( __CLASS__, 'clean' ), $r );
		}
		fclose( $h );
		return array( $head, $data );
	}

	/** Pick a column for every field by header name. Unmatched fields stay empty. */
	public static function guess_mapping( $type, array $headers ) {
		$norm = array_map( array( __CLASS__, 'norm' ), $headers );
		$map  = array();
		foreach ( self::fields( $type ) as $field => $def ) {
			$map[ $field ] = '';
			foreach ( $def[2] as $alias ) {
				$i = array_search( $alias, $norm, true );
				if ( false !== $i ) {
					$map[ $field ] = (int) $i;
					break;
				}
			}
		}
		return $map;
	}

	public static function date_formats() {
		return array(
			'auto'   => __( 'Detect automatically', 'webquick-invoicing' ),
			'Y-m-d'  => '2026-03-31',
			'd/m/Y'  => '31/03/2026',
			'm/d/Y'  => '03/31/2026',
			'd-m-Y'  => '31-03-2026',
			'd M Y'  => '31 Mar 2026',
			'M d, Y' => 'Mar 31, 2026',
		);
	}

	/** Suggest a date format from sample values. */
	public static function guess_date_format( array $values ) {
		$dmy = false;
		$mdy = false;
		foreach ( $values as $v ) {
			$v = trim( (string) $v );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}/', $v ) ) {
				return 'Y-m-d';
			}
			if ( preg_match( '/^(\d{1,2})\/(\d{1,2})\/\d{4}$/', $v, $m ) ) {
				$dmy = $dmy || (int) $m[1] > 12;
				$mdy = $mdy || (int) $m[2] > 12;
			} elseif ( preg_match( '/^\d{1,2}-\d{1,2}-\d{4}$/', $v ) ) {
				return 'd-m-Y';
			} elseif ( preg_match( '/^\d{1,2} [A-Za-z]{3,9} \d{4}$/', $v ) ) {
				return 'd M Y';
			} elseif ( preg_match( '/^[A-Za-z]{3,9} \d{1,2}, \d{4}$/', $v ) ) {
				return 'M d, Y';
			}
		}
		return $mdy && ! $dmy ? 'm/d/Y' : 'd/m/Y';
	}

	/** Date as Y-m-d, or an empty string when it cannot be read. */
	public static function date( $value, $format = 'auto' ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})[ T]/', $value, $m ) ) {
			$value = $m[1];
		}
		$formats = 'auto' === $format ? array( 'Y-m-d', 'Y/m/d', 'd M Y', 'd F Y', 'M d, Y', 'F d, Y', 'd/m/Y', 'd-m-Y', 'd.m.Y' ) : array( $format );
		foreach ( $formats as $f ) {
			$d = DateTime::createFromFormat( '!' . $f, $value );
			if ( $d ) {
				$err = DateTime::getLastErrors();
				if ( ! $err || ( 0 === $err['warning_count'] && 0 === $err['error_count'] ) ) {
					return $d->format( 'Y-m-d' );
				}
			}
		}
		return '';
	}

	/** Number from text such as "1,234.50", "1 234,50" or "15%". */
	public static function num( $v ) {
		$v = preg_replace( '/[^\d,.\-]/', '', (string) $v );
		if ( '' === $v ) {
			return 0.0;
		}
		$comma = strrpos( $v, ',' );
		$dot   = strrpos( $v, '.' );
		if ( false !== $comma && false !== $dot ) {
			$v = $comma > $dot ? str_replace( ',', '.', str_replace( '.', '', $v ) ) : str_replace( ',', '', $v );
		} elseif ( false !== $comma ) {
			$v = 1 === substr_count( $v, ',' ) && strlen( $v ) - $comma - 1 <= 2 ? str_replace( ',', '.', $v ) : str_replace( ',', '', $v );
		}
		return is_numeric( $v ) ? (float) $v : 0.0;
	}

	/** Zoho status text to draft, sent, paid, partial or void. */
	public static function status( $text ) {
		$t = strtolower( preg_replace( '/[^a-z]/i', '', (string) $text ) );
		if ( false !== strpos( $t, 'void' ) || false !== strpos( $t, 'writtenoff' ) || false !== strpos( $t, 'cancel' ) ) {
			return 'void';
		}
		if ( false !== strpos( $t, 'draft' ) ) {
			return 'draft';
		}
		if ( false !== strpos( $t, 'partial' ) ) {
			return 'partial';
		}
		if ( 'paid' === $t ) {
			return 'paid';
		}
		return 'sent';
	}

	public static function method( $text ) {
		$t = strtolower( (string) $text );
		if ( false !== strpos( $t, 'cash' ) ) {
			return 'cash';
		}
		if ( preg_match( '/card|credit|debit/', $t ) ) {
			return 'card';
		}
		if ( preg_match( '/cheque|check/', $t ) ) {
			return 'cheque';
		}
		if ( preg_match( '/bank|eft|transfer|wire|deposit/', $t ) ) {
			return 'bank';
		}
		return 'other';
	}

	/* ----------------------------------------------------------------- index */

	/**
	 * Walk the file once and note where each record starts. Invoice rows that share a number (one row per
	 * line item) are grouped, wherever they sit in the file. Returns the number of records.
	 */
	public static function build_index( array &$job ) {
		$h = fopen( $job['file'], 'r' );
		if ( ! $h ) {
			return 0;
		}
		fgetcsv( $h, 0, $job['delim'], '"', '' ); // Header row.
		$keys = array();
		$n    = 0;
		$col  = 'invoices' === $job['type'] ? $job['mapping']['number'] : null;
		while ( true ) {
			$pos = ftell( $h );
			$row = fgetcsv( $h, 0, $job['delim'], '"', '' );
			if ( false === $row ) {
				break;
			}
			if ( array( null ) === $row || ! array_filter( $row, 'strlen' ) ) {
				continue; // Blank row.
			}
			if ( 'invoices' === $job['type'] ) {
				$key = isset( $row[ $col ] ) ? self::clean( $row[ $col ] ) : '';
				if ( '' === $key ) {
					self::issue( $job, 'fail', __( 'A row has no invoice number and was skipped.', 'webquick-invoicing' ) );
					continue;
				}
				$key = 'k' . $key;
			} else {
				$key = 'r' . $n;
			}
			++$n;
			$keys[ $key ][] = $pos;
		}
		fclose( $h );

		$list = array();
		foreach ( $keys as $k => $offsets ) {
			$list[] = array( $k, $offsets );
		}
		file_put_contents( $job['idx_file'], wp_json_encode( $list ) );
		return count( $list );
	}

	/** Remember a problem for the summary (the first 200 are kept) and count it. */
	public static function issue( array &$job, $kind, $message ) {
		if ( ! isset( $job['stats'][ $kind ] ) ) {
			$job['stats'][ $kind ] = 0;
		}
		++$job['stats'][ $kind ];
		if ( count( $job['issues'] ) < 200 ) {
			$job['issues'][] = array( $kind, $message );
		}
	}

	/* --------------------------------------------------------------- running */

	/** Import the next batch. Returns true when the whole file is done. */
	public static function run_chunk( array &$job ) {
		$list = json_decode( (string) file_get_contents( $job['idx_file'] ), true );
		$list = is_array( $list ) ? $list : array();
		$h    = fopen( $job['file'], 'r' );
		if ( ! $h ) {
			return true;
		}
		$ctx = array(
			'contacts' => self::contact_map(),
			'taxes'    => Wqinv_Taxes::all(),
		);
		foreach ( array_slice( $list, (int) $job['cursor'], self::CHUNK ) as $entry ) {
			$rows = array();
			foreach ( $entry[1] as $pos ) {
				fseek( $h, $pos );
				$r = fgetcsv( $h, 0, $job['delim'], '"', '' );
				if ( is_array( $r ) ) {
					$rows[] = $r;
				}
			}
			if ( ! $rows ) {
				continue;
			}
			if ( 'invoices' === $job['type'] ) {
				self::do_invoice( $job, $rows, $ctx );
			} elseif ( 'payments' === $job['type'] ) {
				self::do_payment( $job, $rows[0] );
			} else {
				self::do_contact( $job, $rows[0], $ctx );
			}
		}
		fclose( $h );
		$job['cursor'] = (int) $job['cursor'] + self::CHUNK;
		return $job['cursor'] >= (int) $job['total'];
	}

	private static function val( array $job, array $row, $field ) {
		$i = isset( $job['mapping'][ $field ] ) ? $job['mapping'][ $field ] : '';
		return '' === $i || ! isset( $row[ $i ] ) ? '' : self::clean( $row[ $i ] );
	}

	/** Lower case name or company => contact id, so invoices find their customer. */
	private static function contact_map() {
		$map = array();
		foreach ( Wqinv_Contacts::all( array( 'limit' => 100000 ) ) as $c ) {
			foreach ( array( $c->name, $c->company ) as $label ) {
				$k = strtolower( trim( (string) $label ) );
				if ( '' !== $k && ! isset( $map[ $k ] ) ) {
					$map[ $k ] = (int) $c->id;
				}
			}
		}
		return $map;
	}

	private static function do_contact( array &$job, array $row, array &$ctx ) {
		$g       = function ( $f ) use ( $job, $row ) {
			return self::val( $job, $row, $f );
		};
		$name    = $g( 'display_name' );
		$name    = '' !== $name ? $name : trim( $g( 'first_name' ) . ' ' . $g( 'last_name' ) );
		$name    = '' !== $name ? $name : $g( 'company' );
		if ( '' === $name ) {
			self::issue( $job, 'fail', __( 'A row has no name and was skipped.', 'webquick-invoicing' ) );
			return;
		}
		if ( isset( $ctx['contacts'][ strtolower( $name ) ] ) ) {
			++$job['stats']['skipped'];
			return;
		}
		$email = sanitize_email( $g( 'email' ) );
		$city  = trim( $g( 'city' ) . ' ' . $g( 'state' ) . ' ' . $g( 'postcode' ) );
		$addr  = implode( "\n", array_filter( array( $g( 'address1' ), $g( 'address2' ), $city, $g( 'country' ) ) ) );
		$inactive = (bool) preg_match( '/inactive|archived|disabled/i', $g( 'status' ) );
		$id    = Wqinv_Contacts::save(
			array(
				'type'       => 'vendors' === $job['type'] ? 'vendor' : 'customer',
				'name'       => sanitize_text_field( $name ),
				'company'    => sanitize_text_field( $g( 'company' ) ),
				'email'      => $email,
				'phone'      => sanitize_text_field( '' !== $g( 'phone' ) ? $g( 'phone' ) : $g( 'mobile' ) ),
				'address'    => sanitize_textarea_field( $addr ),
				'tax_number' => sanitize_text_field( $g( 'tax_number' ) ),
				'notes'      => sanitize_textarea_field( $g( 'notes' ) ),
				'status'     => $inactive ? 'archived' : 'active',
			)
		);
		if ( ! $id ) {
			/* translators: %s: contact name */
			self::issue( $job, 'fail', sprintf( __( '"%s" could not be saved.', 'webquick-invoicing' ), $name ) );
			return;
		}
		$ctx['contacts'][ strtolower( $name ) ] = $id;
		$job['created']['contacts'][]            = $id;
		++$job['stats']['created'];
	}

	/** Find the tax with this rate (preferring the same name), or create it. */
	private static function tax_id( $name, $pct, array &$ctx ) {
		$found = 0;
		foreach ( $ctx['taxes'] as $t ) {
			if ( abs( (float) $t->rate - $pct ) < 0.0005 ) {
				if ( '' !== $name && strtolower( $t->name ) === strtolower( $name ) ) {
					return (int) $t->id;
				}
				$found = $found ? $found : (int) $t->id;
			}
		}
		if ( $found ) {
			return $found;
		}
		$label = '' !== $name ? $name : sprintf( /* translators: %s: tax rate */ __( 'Tax %s%%', 'webquick-invoicing' ), rtrim( rtrim( number_format( $pct, 3, '.', '' ), '0' ), '.' ) );
		$id    = Wqinv_Taxes::save( sanitize_text_field( $label ), $pct, false );
		$ctx['taxes'] = Wqinv_Taxes::all();
		return (int) $id;
	}

	private static function do_invoice( array &$job, array $rows, array &$ctx ) {
		$opt    = $job['options'];
		$first  = $rows[0];
		$g      = function ( $f, $r = null ) use ( $job, $first ) {
			return self::val( $job, null === $r ? $first : $r, $f );
		};
		$number = $g( 'number' );

		$currency = strtoupper( $g( 'currency' ) );
		if ( '' !== $currency && 'skip' === $opt['currency_mode'] && $currency !== strtoupper( (string) Wqinv_Settings::get( 'currency_code' ) ) ) {
			/* translators: 1: invoice number, 2: currency code */
			self::issue( $job, 'skipped_info', sprintf( __( '%1$s skipped: it is in %2$s, and multi-currency is not in the free version.', 'webquick-invoicing' ), $number, $currency ) );
			++$job['stats']['skipped'];
			return;
		}

		$issue = self::date( $g( 'date' ), $opt['date_format'] );
		if ( '' === $issue ) {
			/* translators: %s: invoice number */
			self::issue( $job, 'fail', sprintf( __( '%s skipped: the invoice date could not be read. Check the date format.', 'webquick-invoicing' ), $number ) );
			return;
		}
		$due = self::date( $g( 'due_date' ), $opt['date_format'] );
		$due = '' !== $due && $due >= $issue ? $due : ( '' !== $due ? $issue : Wqinv_Settings::add_days( $issue, (int) Wqinv_Settings::get( 'payment_terms_days' ) ) );

		// Customer.
		$cust = $g( 'customer' );
		$key  = strtolower( $cust );
		if ( '' === $cust ) {
			/* translators: %s: invoice number */
			self::issue( $job, 'fail', sprintf( __( '%s skipped: no customer name.', 'webquick-invoicing' ), $number ) );
			return;
		}
		if ( ! isset( $ctx['contacts'][ $key ] ) ) {
			$new = ! empty( $opt['create_customers'] ) ? Wqinv_Contacts::save(
				array(
					'type'       => 'customer',
					'name'       => sanitize_text_field( $cust ),
					'company'    => '',
					'email'      => '',
					'phone'      => '',
					'address'    => '',
					'tax_number' => '',
					'notes'      => '',
					'status'     => 'active',
				)
			) : 0;
			if ( ! $new ) {
				/* translators: 1: invoice number, 2: customer name */
				self::issue( $job, 'fail', sprintf( __( '%1$s skipped: customer "%2$s" was not found. Import customers first, or allow missing customers to be created.', 'webquick-invoicing' ), $number, $cust ) );
				return;
			}
			$ctx['contacts'][ $key ]      = $new;
			$job['created']['contacts'][] = $new;
		}

		// Lines.
		$lines = array();
		foreach ( $rows as $r ) {
			$name = $g( 'item_name', $r );
			$desc = $g( 'item_desc', $r );
			$text = '' !== $name && '' !== $desc && strtolower( $name ) !== strtolower( $desc ) ? $name . "\n" . $desc : ( '' !== $name ? $name : $desc );
			$rate = self::num( $g( 'rate', $r ) );
			$qty  = '' === $g( 'qty', $r ) ? 1.0 : self::num( $g( 'qty', $r ) );
			if ( '' === $text && 0.0 === $rate ) {
				continue;
			}
			$pct   = self::num( $g( 'tax_pct', $r ) );
			$lines[] = array(
				'item_id'     => 0,
				'description' => sanitize_textarea_field( $text ),
				'qty'         => $qty,
				'rate'        => $rate,
				'tax_id'      => $pct > 0 ? self::tax_id( sanitize_text_field( $g( 'tax_name', $r ) ), $pct, $ctx ) : 0,
			);
		}
		if ( ! $lines ) {
			/* translators: %s: invoice number */
			self::issue( $job, 'fail', sprintf( __( '%s skipped: it has no line items.', 'webquick-invoicing' ), $number ) );
			return;
		}

		$status = self::status( $g( 'status' ) );
		$result = Wqinv_Documents::insert_imported(
			array(
				'doc_type'       => 'invoice',
				'number'         => sanitize_text_field( $number ),
				'contact_id'     => $ctx['contacts'][ $key ],
				'status'         => in_array( $status, array( 'draft', 'void' ), true ) ? $status : 'sent',
				'issue_date'     => $issue,
				'due_date'       => $due,
				'reference'      => sanitize_text_field( $g( 'reference' ) ),
				'discount_value' => self::num( $g( 'discount' ) ),
				'notes'          => sanitize_textarea_field( $g( 'notes' ) ),
				'terms'          => sanitize_textarea_field( $g( 'terms' ) ),
			),
			$lines
		);
		if ( is_wp_error( $result ) ) {
			if ( 'wqinv_exists' === $result->get_error_code() ) {
				++$job['stats']['skipped'];
			} else {
				self::issue( $job, 'fail', $number . ': ' . $result->get_error_message() );
			}
			return;
		}
		$job['created']['documents'][] = $result['id'];
		++$job['stats']['created'];
		self::track_number( $job, $number );

		// Check against Zoho's own total.
		$zoho_total = '' !== $g( 'total' ) ? self::num( $g( 'total' ) ) : null;
		if ( null !== $zoho_total && abs( $zoho_total - $result['total'] ) > 0.02 ) {
			/* translators: 1: invoice number, 2: total in the file, 3: total imported */
			self::issue( $job, 'warn', sprintf( __( '%1$s: the file says %2$s but the imported total is %3$s. Check discounts and whether prices include tax.', 'webquick-invoicing' ), $number, Wqinv_Settings::money( $zoho_total ), Wqinv_Settings::money( $result['total'] ) ) );
		}

		// What was already paid.
		if ( in_array( $status, array( 'paid', 'partial' ), true ) && 'now' === $opt['paid_mode'] ) {
			$paid = null;
			if ( null !== $zoho_total && '' !== $g( 'balance' ) ) {
				$paid = max( 0.0, $zoho_total - self::num( $g( 'balance' ) ) );
			} elseif ( 'paid' === $status ) {
				$paid = $result['total'];
			}
			if ( null === $paid ) {
				/* translators: %s: invoice number */
				self::issue( $job, 'warn', sprintf( __( '%s is partly paid but the file has no balance column, so it was imported as unpaid.', 'webquick-invoicing' ), $number ) );
			} elseif ( $paid > 0 ) {
				$pay = Wqinv_Payments::add( $result['id'], min( $paid, $result['total'] ), $issue, 'other', __( 'Imported', 'webquick-invoicing' ), __( 'Created by the import from the invoice\'s paid amount.', 'webquick-invoicing' ) );
				if ( is_wp_error( $pay ) ) {
					self::issue( $job, 'warn', $number . ': ' . $pay->get_error_message() );
				} else {
					$job['created']['payments'][] = $pay;
				}
			}
		}
	}

	private static function do_payment( array &$job, array $row ) {
		$g      = function ( $f ) use ( $job, $row ) {
			return self::val( $job, $row, $f );
		};
		$number = $g( 'invoice_number' );
		$doc    = Wqinv_Documents::get_by_number( 'invoice', $number );
		if ( ! $doc ) {
			/* translators: %s: invoice number */
			self::issue( $job, 'fail', sprintf( __( 'Payment skipped: invoice %s was not found. Import invoices first.', 'webquick-invoicing' ), $number ) );
			return;
		}
		$paid_on = self::date( $g( 'date' ), $job['options']['date_format'] );
		$amount  = self::num( $g( 'amount' ) );
		foreach ( Wqinv_Payments::for_document( $doc->id ) as $p ) {
			if ( $p->paid_on === $paid_on && abs( (float) $p->amount - $amount ) < 0.005 ) {
				++$job['stats']['skipped'];
				return;
			}
		}
		$id = Wqinv_Payments::add( $doc->id, $amount, $paid_on, self::method( $g( 'mode' ) ), sanitize_text_field( $g( 'reference' ) ), '' );
		if ( is_wp_error( $id ) ) {
			self::issue( $job, 'fail', $number . ': ' . $id->get_error_message() );
			return;
		}
		$job['created']['payments'][] = $id;
		++$job['stats']['created'];
	}

	/** Remember the number pattern so numbering can carry on after the import. */
	private static function track_number( array &$job, $number ) {
		if ( ! preg_match( '/^(.*?)(\d+)$/', $number, $m ) ) {
			$job['numbering']['mixed'] = true;
			return;
		}
		$n = &$job['numbering'];
		if ( null === $n['prefix'] ) {
			$n['prefix'] = $m[1];
		} elseif ( $n['prefix'] !== $m[1] ) {
			$n['mixed'] = true;
		}
		$n['max'] = max( (int) $n['max'], (int) $m[2] );
		$n['pad'] = max( (int) $n['pad'], strlen( $m[2] ) );
	}

	/** After the last batch: carry numbering on, delete the file, mark the job done. */
	public static function finish( array &$job ) {
		if ( 'invoices' === $job['type'] && ! empty( $job['options']['continue_numbering'] ) && ! $job['numbering']['mixed'] && null !== $job['numbering']['prefix'] ) {
			Wqinv_Settings::update(
				array(
					'invoice_prefix' => $job['numbering']['prefix'],
					'number_padding' => max( 1, (int) $job['numbering']['pad'] ),
				)
			);
			update_option( 'wqinv_counter_invoice', max( (int) get_option( 'wqinv_counter_invoice', 0 ), (int) $job['numbering']['max'] ), false );
			$job['numbering']['applied'] = true;
		}
		self::remove_files( $job );
		$job['stage'] = 'done';
	}

	/** Undo: remove what this import created. Customers that now have other documents are kept. */
	public static function undo( array &$job ) {
		global $wpdb;
		foreach ( array_reverse( $job['created']['payments'] ) as $id ) {
			Wqinv_Payments::delete( $id );
		}
		foreach ( $job['created']['documents'] as $id ) {
			Wqinv_Documents::force_delete( $id );
		}
		foreach ( $job['created']['contacts'] as $id ) {
			$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE contact_id = %d', Wqinv_Settings::table( 'documents' ), $id ) )
				+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE vendor_id = %d', Wqinv_Settings::table( 'expenses' ), $id ) );
			if ( 0 === $used ) {
				$wpdb->delete( Wqinv_Settings::table( 'contacts' ), array( 'id' => (int) $id ) );
			}
		}
		$job['stage'] = 'undone';
	}
}
