<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reports screen and CSV export. The maths lives in Wqinv_Reports.
 */
class Wqinv_Admin_Reports {

	/** Read and validate the report id, dates and basis from the query string. */
	private static function params( $source ) {
		$catalog = Wqinv_Reports::catalog();
		$report  = isset( $source['report'] ) ? sanitize_key( $source['report'] ) : '';
		$report  = isset( $catalog[ $report ] ) ? $report : '';
		$ok      = static function ( $d ) {
			return is_string( $d ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d );
		};
		$from  = isset( $source['from'] ) ? sanitize_text_field( $source['from'] ) : '';
		$to    = isset( $source['to'] ) ? sanitize_text_field( $source['to'] ) : '';
		$basis = isset( $source['basis'] ) && 'cash' === $source['basis'] ? 'cash' : ( isset( $source['basis'] ) ? 'accrual' : Wqinv_Settings::get( 'report_basis' ) );
		return array(
			'report' => $report,
			'from'   => $ok( $from ) ? $from : Wqinv_Settings::fiscal_year_start(),
			'to'     => $ok( $to ) ? $to : Wqinv_Settings::today(),
			'basis'  => 'cash' === $basis ? 'cash' : 'accrual',
		);
	}

	private static function run( $p ) {
		$catalog = Wqinv_Reports::catalog();
		$def     = $catalog[ $p['report'] ];
		return call_user_func( $def['callback'], $p['from'], $p['to'], $p['basis'] );
	}

	public static function render() {
		if ( ! Wqinv_Admin::can( 'view' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filters.
		$p       = self::params( wp_unslash( $_GET ) );
		$catalog = Wqinv_Reports::catalog();

		echo '<div class="wrap wqinv-admin">';
		Wqinv_Admin::brand_header();
		echo '<h1>' . esc_html__( 'Reports', 'webquick-invoicing' ) . '</h1>';

		if ( '' === $p['report'] ) {
			echo '<div class="wqinv-report-cards">';
			foreach ( $catalog as $id => $def ) {
				echo '<a class="wqinv-report-card" href="' . esc_url( Wqinv_Admin::url( 'wqinv-reports', array( 'report' => $id ) ) ) . '"><strong>' . esc_html( $def['title'] ) . '</strong><span>' . esc_html( $def['text'] ) . '</span></a>';
			}
			echo '</div></div>';
			return;
		}

		$def = $catalog[ $p['report'] ];
		echo '<p><a href="' . esc_url( Wqinv_Admin::url( 'wqinv-reports' ) ) . '">&larr; ' . esc_html__( 'All reports', 'webquick-invoicing' ) . '</a></p>';
		echo '<form method="get" class="wqinv-filters"><input type="hidden" name="page" value="wqinv-reports"><input type="hidden" name="report" value="' . esc_attr( $p['report'] ) . '">';
		if ( 'asof' === $def['range'] ) {
			echo '<label>' . esc_html__( 'As at', 'webquick-invoicing' ) . ' <input type="date" name="to" value="' . esc_attr( $p['to'] ) . '"></label> ';
		} else {
			echo '<label>' . esc_html__( 'From', 'webquick-invoicing' ) . ' <input type="date" name="from" value="' . esc_attr( $p['from'] ) . '"></label> <label>' . esc_html__( 'To', 'webquick-invoicing' ) . ' <input type="date" name="to" value="' . esc_attr( $p['to'] ) . '"></label> ';
		}
		if ( ! empty( $def['basis'] ) ) {
			echo '<select name="basis"><option value="accrual"' . selected( $p['basis'], 'accrual', false ) . '>' . esc_html__( 'Accrual basis', 'webquick-invoicing' ) . '</option><option value="cash"' . selected( $p['basis'], 'cash', false ) . '>' . esc_html__( 'Cash basis', 'webquick-invoicing' ) . '</option></select> ';
		}
		echo '<button class="button button-primary">' . esc_html__( 'Run report', 'webquick-invoicing' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_export_report', array( 'report' => $p['report'], 'from' => $p['from'], 'to' => $p['to'], 'basis' => $p['basis'] ) ) ) . '">' . esc_html__( 'Download CSV', 'webquick-invoicing' ) . '</a></form>';

		self::table( self::run( $p ) );

		/**
		 * Fires under a report's table.
		 *
		 * @param string $report Report id.
		 * @param array  $params report, from, to and basis.
		 */
		do_action( 'wqinv_report_after', $p['report'], $p );
		echo '</div>';
	}

	private static function cell( $value, $type ) {
		if ( null === $value || '' === $value ) {
			return '';
		}
		if ( 'money' === $type ) {
			return Wqinv_Settings::money( $value );
		}
		if ( 'number' === $type ) {
			return number_format_i18n( (float) $value );
		}
		return (string) $value;
	}

	private static function table( array $r ) {
		echo '<h2>' . esc_html( $r['title'] ) . '</h2>';
		if ( ! empty( $r['note'] ) ) {
			echo '<p class="description">' . esc_html( $r['note'] ) . '</p>';
		}
		if ( ! $r['rows'] ) {
			echo '<p>' . esc_html__( 'Nothing to report for this period.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		echo '<div class="wqinv-scroll"><table class="widefat striped wqinv-table wqinv-report"><thead><tr>';
		foreach ( $r['columns'] as $i => $col ) {
			echo '<th' . ( 'text' !== $r['types'][ $i ] ? ' class="r"' : '' ) . '>' . esc_html( $col ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $r['rows'] as $row ) {
			echo '<tr' . ( ! empty( $row['h'] ) ? ' class="wqinv-rowhead"' : '' ) . '>';
			foreach ( $r['columns'] as $i => $col ) {
				echo '<td' . ( 'text' !== $r['types'][ $i ] ? ' class="r"' : '' ) . '>' . esc_html( self::cell( isset( $row[ $i ] ) ? $row[ $i ] : null, $r['types'][ $i ] ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody>';
		if ( ! empty( $r['footer'] ) ) {
			echo '<tfoot><tr>';
			foreach ( $r['columns'] as $i => $col ) {
				echo '<th' . ( 'text' !== $r['types'][ $i ] ? ' class="r"' : '' ) . '>' . esc_html( self::cell( isset( $r['footer'][ $i ] ) ? $r['footer'][ $i ] : null, $r['types'][ $i ] ) ) . '</th>';
			}
			echo '</tr></tfoot>';
		}
		echo '</table></div>';
	}

	public static function handle_export() {
		Wqinv_Admin::check( 'wqinv_export_report' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce is verified in Wqinv_Admin::check().
		$p = self::params( wp_unslash( $_GET ) );
		if ( '' === $p['report'] ) {
			wp_die( esc_html__( 'Unknown report.', 'webquick-invoicing' ) );
		}
		$r = self::run( $p );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="webquick-invoicing-' . $p['report'] . '-' . $p['to'] . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming CSV to the browser.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 marker so Excel reads accents.
		$safe = static function ( $v ) {
			// Stop spreadsheet formula injection from text that starts with = + - @.
			return is_string( $v ) && preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
		};
		fputcsv( $out, array_map( $safe, $r['columns'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
		foreach ( $r['rows'] as $row ) {
			$cells = array();
			foreach ( $r['columns'] as $i => $col ) {
				$cells[] = $safe( isset( $row[ $i ] ) ? $row[ $i ] : '' );
			}
			fputcsv( $out, $cells ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
		}
		if ( ! empty( $r['footer'] ) ) {
			fputcsv( $out, array_map( $safe, array_map( static function ( $v ) { return null === $v ? '' : $v; }, $r['footer'] ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
