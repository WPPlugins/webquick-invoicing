<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Import screen: upload, check the columns, import in batches, summary and undo.
 */
class Wqinv_Admin_Import {

	/* ---------------------------------------------------------------- render */

	public static function render() {
		if ( ! Wqinv_Admin::can( 'settings' ) ) {
			return;
		}
		$job  = Wqinv_Import::job();
		$step = sanitize_key( Wqinv_Admin::query_text( 'step' ) );

		echo '<div class="wrap wqinv-admin">';
		Wqinv_Admin::brand_header();
		Wqinv_Admin::notices();
		echo '<h1>' . esc_html__( 'Import', 'webquick-invoicing' ) . '</h1>';
		Wqinv_Admin::settings_tabs( 'wqinv-import' );

		if ( $job && 'map' === $job['stage'] ) {
			self::render_map( $job );
		} elseif ( $job && 'run' === $job['stage'] ) {
			self::render_run( $job, 'run' === $step );
		} elseif ( $job && in_array( $job['stage'], array( 'done', 'undone' ), true ) ) {
			self::render_summary( $job );
			self::render_upload();
		} else {
			self::render_upload();
		}
		echo '</div>';
	}

	private static function render_upload() {
		echo '<h2>' . esc_html__( 'Import from Zoho Books', 'webquick-invoicing' ) . '</h2>';
		echo '<p class="wqinv-lead">' . esc_html__( 'Export your data from Zoho Books as CSV and upload it here, one file at a time. Do them in this order: customers, then invoices, then payments received (optional).', 'webquick-invoicing' ) . '</p>';
		echo '<ol class="wqinv-steps"><li>' . esc_html__( 'In Zoho Books, open the list (Customers, Invoices or Payments Received), click the More icon (three dots) and choose Export.', 'webquick-invoicing' ) . '</li><li>' . esc_html__( 'Choose all statuses and a date range that covers everything, and choose CSV as the file format. Excel files (XLS, XLSX) are not accepted.', 'webquick-invoicing' ) . '</li><li>' . esc_html__( 'Zoho exports up to 25,000 rows at a time. For more, export in date ranges and import each file in turn.', 'webquick-invoicing' ) . '</li><li>' . esc_html__( 'Include the columns for item name, quantity, item price and tax, so the invoice lines come across. You will be able to check how the columns match before anything is imported.', 'webquick-invoicing' ) . '</li></ol>';
		Wqinv_Admin::hint( esc_html__( 'Run an import on a copy of your site first if you can. Every import can be undone straight afterwards from the summary page.', 'webquick-invoicing' ) );

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wqinv_import_upload">';
		wp_nonce_field( 'wqinv_import_upload' );
		echo '<table class="form-table" role="presentation"><tr><th><label for="wqinv-import-type">' . esc_html__( 'What is in the file?', 'webquick-invoicing' ) . '</label></th><td><select id="wqinv-import-type" name="type">';
		foreach ( Wqinv_Import::types() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr><tr><th><label for="wqinv-import-file">' . esc_html__( 'CSV file', 'webquick-invoicing' ) . '</label></th><td><input type="file" id="wqinv-import-file" name="file" accept=".csv,.txt,text/csv" required>';
		/* translators: %s: maximum upload size */
		echo '<p class="description">' . esc_html( sprintf( __( 'Largest file your server accepts: %s.', 'webquick-invoicing' ), size_format( wp_max_upload_size() ) ) ) . '</p></td></tr></table>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Upload and check columns', 'webquick-invoicing' ) . '</button></p></form>';
	}

	private static function render_map( array $job ) {
		$fields  = Wqinv_Import::fields( $job['type'] );
		$headers = $job['headers'];
		$types   = Wqinv_Import::types();

		/* translators: 1: file type such as Invoices, 2: number of columns */
		echo '<h2>' . esc_html( sprintf( __( 'Check the columns: %1$s (%2$d columns found)', 'webquick-invoicing' ), $types[ $job['type'] ], count( $headers ) ) ) . '</h2>';
		Wqinv_Admin::hint( esc_html__( 'Each field was matched to a column by its name. Correct anything that looks wrong. Fields marked * are required.', 'webquick-invoicing' ) );

		Wqinv_Admin::form_start( 'wqinv_import_start' );
		echo '<table class="widefat striped wqinv-table wqinv-narrow"><thead><tr><th>' . esc_html__( 'Field', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Column in your file', 'webquick-invoicing' ) . '</th></tr></thead><tbody>';
		foreach ( $fields as $key => $def ) {
			echo '<tr><td>' . esc_html( $def[0] ) . ( $def[1] ? ' <strong>*</strong>' : '' ) . '</td><td><select name="map[' . esc_attr( $key ) . ']"><option value="">' . esc_html__( '- do not import -', 'webquick-invoicing' ) . '</option>';
			foreach ( $headers as $i => $h ) {
				echo '<option value="' . esc_attr( $i ) . '"' . selected( $job['mapping'][ $key ], $i, false ) . '>' . esc_html( '' !== $h ? $h : sprintf( /* translators: %d: column number */ __( 'Column %d', 'webquick-invoicing' ), $i + 1 ) ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table>';

		if ( in_array( $job['type'], array( 'invoices', 'payments' ), true ) ) {
			echo '<h3>' . esc_html__( 'Options', 'webquick-invoicing' ) . '</h3><table class="form-table" role="presentation">';
			echo '<tr><th><label for="wqinv-df">' . esc_html__( 'Date format in the file', 'webquick-invoicing' ) . '</label></th><td><select id="wqinv-df" name="date_format">';
			foreach ( Wqinv_Import::date_formats() as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $job['options']['date_format'], $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select><p class="description">' . esc_html__( 'Matched from your first rows. Check it against the sample below.', 'webquick-invoicing' ) . '</p></td></tr>';
		}
		if ( 'invoices' === $job['type'] ) {
			echo '<tr><th>' . esc_html__( 'Customers', 'webquick-invoicing' ) . '</th><td><label><input type="checkbox" name="create_customers" value="1" checked> ' . esc_html__( 'Create customers that are not in the plugin yet', 'webquick-invoicing' ) . '</label></td></tr>';
			echo '<tr><th>' . esc_html__( 'Paid invoices', 'webquick-invoicing' ) . '</th><td><label><input type="radio" name="paid_mode" value="now" checked> ' . esc_html__( 'Record one payment for the amount already paid, dated on the invoice date', 'webquick-invoicing' ) . '</label><br><label><input type="radio" name="paid_mode" value="later"> ' . esc_html__( 'Import invoices as unpaid, then import my Payments Received file for the real payment dates', 'webquick-invoicing' ) . '</label></td></tr>';
			echo '<tr><th>' . esc_html__( 'Other currencies', 'webquick-invoicing' ) . '</th><td><label><input type="radio" name="currency_mode" value="skip" checked> ' . esc_html__( 'Skip invoices not in my currency (recommended: multi-currency is not in the free version)', 'webquick-invoicing' ) . '</label><br><label><input type="radio" name="currency_mode" value="face"> ' . esc_html__( 'Import them at face value, with no conversion', 'webquick-invoicing' ) . '</label></td></tr>';
			echo '<tr><th>' . esc_html__( 'Numbering', 'webquick-invoicing' ) . '</th><td><label><input type="checkbox" name="continue_numbering" value="1" checked> ' . esc_html__( 'Carry on from the highest imported invoice number (sets the prefix, number length and next number)', 'webquick-invoicing' ) . '</label></td></tr>';
		}
		if ( in_array( $job['type'], array( 'customers', 'vendors' ), true ) ) {
			echo '<p class="description">' . esc_html__( 'Contacts whose name already exists are skipped, so it is safe to import the same file twice.', 'webquick-invoicing' ) . '</p>';
		}
		if ( in_array( $job['type'], array( 'invoices', 'payments' ), true ) ) {
			echo '</table>';
		}

		echo '<h3>' . esc_html__( 'First rows of your file', 'webquick-invoicing' ) . '</h3><div class="wqinv-scroll"><table class="widefat striped wqinv-table"><thead><tr>';
		foreach ( $headers as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $job['sample'] as $row ) {
			echo '<tr>';
			foreach ( array_keys( $headers ) as $i ) {
				echo '<td>' . esc_html( isset( $row[ $i ] ) ? wp_html_excerpt( (string) $row[ $i ], 60, '...' ) : '' ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';

		echo '<p><button class="button button-primary">' . esc_html__( 'Start import', 'webquick-invoicing' ) . '</button> <a class="button button-link-delete" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_import_discard' ) ) . '">' . esc_html__( 'Cancel', 'webquick-invoicing' ) . '</a></p></form>';
	}

	/** Import the next batch (when asked to with a valid nonce) and show progress. */
	private static function render_run( array $job, $requested ) {
		$nonce = Wqinv_Admin::query_text( '_wpnonce' );
		if ( $requested && wp_verify_nonce( $nonce, 'wqinv_import_run' ) ) {
			$finished = Wqinv_Import::run_chunk( $job );
			if ( $finished ) {
				Wqinv_Import::finish( $job );
				Wqinv_Import::save_job( $job );
				self::render_summary( $job );
				return;
			}
			Wqinv_Import::save_job( $job );
		}
		$done = min( (int) $job['cursor'], (int) $job['total'] );
		$pct  = $job['total'] > 0 ? (int) round( $done / $job['total'] * 100 ) : 0;
		$next = self::run_url();

		echo '<h2>' . esc_html__( 'Importing...', 'webquick-invoicing' ) . '</h2>';
		/* translators: 1: records done, 2: total records */
		echo '<p>' . esc_html( sprintf( __( '%1$d of %2$d records processed. Keep this page open.', 'webquick-invoicing' ), $done, $job['total'] ) ) . '</p>';
		echo '<div class="wqinv-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( $pct ) . '"><span style="width:' . esc_attr( $pct ) . '%"></span></div>';
		echo '<p data-wqinv-next="' . esc_url( $next ) . '"><a class="button button-primary" href="' . esc_url( $next ) . '">' . esc_html__( 'Continue', 'webquick-invoicing' ) . '</a></p>';
	}

	private static function render_summary( array $job ) {
		$s     = $job['stats'];
		$types = Wqinv_Import::types();
		$undone = 'undone' === $job['stage'];

		echo '<h2>' . esc_html( $undone ? __( 'Import undone', 'webquick-invoicing' ) : __( 'Import finished', 'webquick-invoicing' ) ) . ': ' . esc_html( $types[ $job['type'] ] ) . '</h2>';
		if ( $undone ) {
			echo '<p>' . esc_html__( 'Everything that import created has been removed.', 'webquick-invoicing' ) . '</p>';
		} else {
			echo '<div class="wqinv-stats">';
			foreach ( array(
				array( (int) $s['created'], __( 'Imported', 'webquick-invoicing' ) ),
				array( (int) $s['skipped'], __( 'Skipped (already there or other currency)', 'webquick-invoicing' ) ),
				array( (int) $s['fail'], __( 'Failed', 'webquick-invoicing' ) ),
				array( (int) $s['warn'], __( 'Imported with a warning', 'webquick-invoicing' ) ),
			) as $st ) {
				echo '<div class="wqinv-stat"><span class="wqinv-stat-num">' . esc_html( number_format_i18n( $st[0] ) ) . '</span><span class="wqinv-stat-label">' . esc_html( $st[1] ) . '</span></div>';
			}
			echo '</div>';
			if ( ! empty( $job['numbering']['applied'] ) ) {
				/* translators: 1: prefix, 2: next number */
				echo '<p>' . esc_html( sprintf( __( 'Numbering now carries on after your last imported invoice (prefix "%1$s", next number %2$d).', 'webquick-invoicing' ), $job['numbering']['prefix'], (int) $job['numbering']['max'] + 1 ) ) . '</p>';
			} elseif ( 'invoices' === $job['type'] && ! empty( $job['numbering']['mixed'] ) ) {
				echo '<p>' . esc_html__( 'Your invoice numbers use more than one pattern, so numbering was left alone. Set the prefix under Settings.', 'webquick-invoicing' ) . '</p>';
			}
			$next = array(
				'customers' => __( 'Next: import your Invoices file.', 'webquick-invoicing' ),
				'vendors'   => __( 'Vendors are used on expenses.', 'webquick-invoicing' ),
				'invoices'  => __( 'Next: if you chose to, import your Payments Received file. Then open Reports and compare the totals with Zoho Books.', 'webquick-invoicing' ),
				'payments'  => __( 'Open Reports and compare the totals with Zoho Books.', 'webquick-invoicing' ),
			);
			echo '<p>' . esc_html( $next[ $job['type'] ] ) . '</p>';
		}

		if ( $job['issues'] ) {
			$labels = array(
				'fail'         => __( 'Not imported', 'webquick-invoicing' ),
				'warn'         => __( 'Check', 'webquick-invoicing' ),
				'skipped_info' => __( 'Skipped', 'webquick-invoicing' ),
			);
			echo '<h3>' . esc_html__( 'Details', 'webquick-invoicing' ) . '</h3><table class="widefat striped wqinv-table"><tbody>';
			foreach ( $job['issues'] as $issue ) {
				echo '<tr><td style="width:120px"><strong>' . esc_html( isset( $labels[ $issue[0] ] ) ? $labels[ $issue[0] ] : $issue[0] ) . '</strong></td><td>' . esc_html( $issue[1] ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( ( (int) $s['fail'] + (int) $s['warn'] + (int) $s['skipped'] ) > count( $job['issues'] ) ) {
				echo '<p class="description">' . esc_html__( 'Only the first 200 messages are shown.', 'webquick-invoicing' ) . '</p>';
			}
		}
		if ( ! $undone && ( $job['created']['contacts'] || $job['created']['documents'] || $job['created']['payments'] ) ) {
			echo '<p><a class="button button-link-delete" data-wqinv-confirm="' . esc_attr__( 'Remove everything this import created?', 'webquick-invoicing' ) . '" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_import_undo' ) ) . '">' . esc_html__( 'Undo this import', 'webquick-invoicing' ) . '</a></p>';
		}
	}

	/** Address that imports the next batch. Built with add_query_arg because wp_nonce_url() HTML-escapes its result. */
	private static function run_url() {
		return add_query_arg( '_wpnonce', wp_create_nonce( 'wqinv_import_run' ), Wqinv_Admin::url( 'wqinv-import', array( 'step' => 'run' ) ) );
	}

	/* -------------------------------------------------------------- handlers */

	public static function upload_dir( $dirs ) {
		$dirs['subdir'] = '/wqinv-import';
		$dirs['path']   = $dirs['basedir'] . '/wqinv-import';
		$dirs['url']    = $dirs['baseurl'] . '/wqinv-import';
		return $dirs;
	}

	/** Private folder for the uploaded file: no listing, no direct web access. */
	private static function prepare_dir() {
		$up  = wp_upload_dir();
		$dir = $up['basedir'] . '/wqinv-import';
		wp_mkdir_p( $dir );
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	public static function handle_upload() {
		Wqinv_Admin::check( 'wqinv_import_upload', 'settings' );
		$type = Wqinv_Admin::posted_text( 'type' );
		if ( ! isset( Wqinv_Import::types()[ $type ] ) ) {
			Wqinv_Admin::redirect( 'wqinv-import', array( 'wqinv_err' => __( 'Choose what the file contains.', 'webquick-invoicing' ) ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in check(); the name is validated below and the file is checked by wp_handle_upload().
		$file = isset( $_FILES['file'] ) && is_array( $_FILES['file'] ) ? $_FILES['file'] : array();
		$name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		if ( '' === $name || empty( $file['tmp_name'] ) ) {
			Wqinv_Admin::redirect( 'wqinv-import', array( 'wqinv_err' => __( 'Choose a CSV file to upload.', 'webquick-invoicing' ) ) );
		}
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, array( 'xls', 'xlsx' ), true ) ) {
			Wqinv_Admin::redirect( 'wqinv-import', array( 'wqinv_err' => __( 'That is an Excel file. In Zoho Books, export again and choose CSV as the file format.', 'webquick-invoicing' ) ) );
		}
		if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) ) {
			Wqinv_Admin::redirect( 'wqinv-import', array( 'wqinv_err' => __( 'Only CSV files can be imported.', 'webquick-invoicing' ) ) );
		}

		// Replace any earlier import's leftovers.
		$old = Wqinv_Import::job();
		if ( $old ) {
			Wqinv_Import::remove_files( $old );
		}

		self::prepare_dir();
		add_filter( 'upload_dir', array( __CLASS__, 'upload_dir' ) );
		$moved = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'test_type'                => false,
				'unique_filename_callback' => static function () {
					return 'import-' . wp_generate_password( 20, false, false ) . '.csv';
				},
			)
		);
		remove_filter( 'upload_dir', array( __CLASS__, 'upload_dir' ) );
		if ( ! empty( $moved['error'] ) || empty( $moved['file'] ) ) {
			Wqinv_Admin::redirect( 'wqinv-import', array( 'wqinv_err' => ! empty( $moved['error'] ) ? $moved['error'] : __( 'The upload failed.', 'webquick-invoicing' ) ) );
		}

		$delim = Wqinv_Import::delimiter( $moved['file'] );
		list( $headers, $sample ) = Wqinv_Import::sample( $moved['file'], $delim, 3 );
		if ( count( $headers ) < 2 || ! $sample ) {
			wp_delete_file( $moved['file'] );
			Wqinv_Admin::redirect( 'wqinv-import', array( 'wqinv_err' => __( 'That file looks empty or is not a CSV with a header row.', 'webquick-invoicing' ) ) );
		}

		$mapping = Wqinv_Import::guess_mapping( $type, $headers );
		$guess   = 'auto';
		if ( isset( $mapping['date'] ) && '' !== $mapping['date'] ) {
			$values = array();
			foreach ( $sample as $r ) {
				$values[] = isset( $r[ $mapping['date'] ] ) ? $r[ $mapping['date'] ] : '';
			}
			$guess = Wqinv_Import::guess_date_format( $values );
		}

		Wqinv_Import::save_job(
			array(
				'id'        => wp_generate_password( 12, false, false ),
				'type'      => $type,
				'stage'     => 'map',
				'file'      => $moved['file'],
				'idx_file'  => $moved['file'] . '.idx',
				'delim'     => $delim,
				'headers'   => $headers,
				'sample'    => $sample,
				'mapping'   => $mapping,
				'options'   => array(
					'date_format'        => $guess,
					'create_customers'   => 1,
					'paid_mode'          => 'now',
					'currency_mode'      => 'skip',
					'continue_numbering' => 1,
				),
				'cursor'    => 0,
				'total'     => 0,
				'stats'     => array(
					'created' => 0,
					'skipped' => 0,
					'fail'    => 0,
					'warn'    => 0,
				),
				'issues'    => array(),
				'created'   => array(
					'contacts'  => array(),
					'documents' => array(),
					'payments'  => array(),
				),
				'numbering' => array(
					'prefix' => null,
					'max'    => 0,
					'pad'    => 0,
					'mixed'  => false,
				),
			)
		);
		Wqinv_Admin::redirect( 'wqinv-import' );
	}

	public static function handle_start() {
		Wqinv_Admin::check( 'wqinv_import_start', 'settings' );
		$job = Wqinv_Import::job();
		if ( ! $job || 'map' !== $job['stage'] ) {
			Wqinv_Admin::redirect( 'wqinv-import' );
		}
		$posted  = Wqinv_Admin::posted_array( 'map' );
		$mapping = array();
		$count   = count( $job['headers'] );
		foreach ( Wqinv_Import::fields( $job['type'] ) as $key => $def ) {
			$v = isset( $posted[ $key ] ) ? $posted[ $key ] : '';
			$mapping[ $key ] = '' !== $v && is_numeric( $v ) && (int) $v < $count ? (int) $v : '';
			if ( $def[1] && '' === $mapping[ $key ] ) {
				/* translators: %s: field name */
				Wqinv_Admin::redirect( 'wqinv-import', array( 'wqinv_err' => sprintf( __( 'Please choose a column for "%s".', 'webquick-invoicing' ), $def[0] ) ) );
			}
		}
		if ( in_array( $job['type'], array( 'customers', 'vendors' ), true ) && '' === $mapping['display_name'] && '' === $mapping['company'] && '' === $mapping['first_name'] ) {
			Wqinv_Admin::redirect( 'wqinv-import', array( 'wqinv_err' => __( 'Please choose a column for the name or company.', 'webquick-invoicing' ) ) );
		}

		$formats = Wqinv_Import::date_formats();
		$df      = Wqinv_Admin::posted_text( 'date_format' );
		$job['mapping'] = $mapping;
		$job['options'] = array(
			'date_format'        => isset( $formats[ $df ] ) ? $df : 'auto',
			'create_customers'   => Wqinv_Admin::posted_int( 'create_customers' ),
			'paid_mode'          => 'later' === Wqinv_Admin::posted_text( 'paid_mode' ) ? 'later' : 'now',
			'currency_mode'      => 'face' === Wqinv_Admin::posted_text( 'currency_mode' ) ? 'face' : 'skip',
			'continue_numbering' => Wqinv_Admin::posted_int( 'continue_numbering' ),
		);

		$job['total'] = Wqinv_Import::build_index( $job );
		if ( $job['total'] < 1 ) {
			Wqinv_Import::remove_files( $job );
			delete_option( Wqinv_Import::OPTION );
			Wqinv_Admin::redirect( 'wqinv-import', array( 'wqinv_err' => __( 'No records were found in that file.', 'webquick-invoicing' ) ) );
		}
		$job['stage']  = 'run';
		$job['cursor'] = 0;
		Wqinv_Import::save_job( $job );
		wp_safe_redirect( self::run_url() );
		exit;
	}

	public static function handle_undo() {
		Wqinv_Admin::check( 'wqinv_import_undo', 'settings' );
		$job = Wqinv_Import::job();
		if ( $job && 'done' === $job['stage'] ) {
			Wqinv_Import::undo( $job );
			Wqinv_Import::save_job( $job );
		}
		Wqinv_Admin::redirect( 'wqinv-import' );
	}

	public static function handle_discard() {
		Wqinv_Admin::check( 'wqinv_import_discard', 'settings' );
		$job = Wqinv_Import::job();
		if ( $job ) {
			Wqinv_Import::remove_files( $job );
			delete_option( Wqinv_Import::OPTION );
		}
		Wqinv_Admin::redirect( 'wqinv-import' );
	}
}
