<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recurring invoice profiles: list, editor and actions.
 */
class Wqinv_Admin_Recurring {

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
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Recurring Invoices', 'webquick-invoicing' ) . '</h1> <a class="page-title-action" href="' . esc_url( Wqinv_Admin::url( 'wqinv-recurring', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add New', 'webquick-invoicing' ) . '</a><hr class="wp-header-end">';
		Wqinv_Admin::hint( esc_html__( 'A recurring profile makes an invoice for you on a schedule, as a draft or emailed straight to the customer. WordPress checks once a day, when your site gets a visit.', 'webquick-invoicing' ) );
		echo '<p class="wqinv-needs-edit"><a class="button" href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_recurring_action', array( 'do' => 'run_due' ) ) ) . '">' . esc_html__( 'Run due profiles now', 'webquick-invoicing' ) . '</a></p>';

		$rows = Wqinv_Recurring::all();
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No recurring invoices yet.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		$statuses = Wqinv_Recurring::statuses();
		echo '<table class="widefat striped wqinv-table"><thead><tr><th>' . esc_html__( 'Profile', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Customer', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Repeats', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Next invoice', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Made', 'webquick-invoicing' ) . '</th><th>' . esc_html__( 'Status', 'webquick-invoicing' ) . '</th><th class="wqinv-needs-edit"></th></tr></thead><tbody>';
		foreach ( $rows as $p ) {
			$name = '' !== $p->name ? $p->name : __( '(unnamed)', 'webquick-invoicing' );
			$cust = '' !== (string) $p->contact_company ? $p->contact_company : (string) $p->contact_name;
			$act  = static function ( $do, $label, $class = '', $confirm = '' ) use ( $p ) {
				return '<a' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . ( '' !== $confirm ? ' data-wqinv-confirm="' . esc_attr( $confirm ) . '"' : '' ) . ' href="' . esc_url( Wqinv_Admin::action_url( 'wqinv_recurring_action', array( 'id' => $p->id, 'do' => $do ) ) ) . '">' . esc_html( $label ) . '</a>';
			};
			echo '<tr><td><a href="' . esc_url( Wqinv_Admin::url( 'wqinv-recurring', array( 'action' => 'edit', 'id' => $p->id ) ) ) . '"><strong>' . esc_html( $name ) . '</strong></a>';
			if ( '' !== $p->last_error ) {
				echo '<br><span class="description wqinv-warn">' . esc_html( $p->last_error ) . '</span>';
			}
			echo '</td><td>' . esc_html( $cust ) . '</td><td>' . esc_html( Wqinv_Recurring::describe( $p ) ) . ( 'send' === $p->send_mode ? ' <span class="description">' . esc_html__( '(emailed)', 'webquick-invoicing' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( 'completed' === $p->status ? '-' : Wqinv_Settings::date( $p->next_date ) ) . '</td>';
			echo '<td>' . esc_html( (int) $p->runs . ( (int) $p->max_runs > 0 ? ' / ' . (int) $p->max_runs : '' ) ) . '</td>';
			echo '<td><span class="wqinv-badge wqinv-badge-' . esc_attr( 'active' === $p->status ? 'paid' : ( 'paused' === $p->status ? 'sent' : 'closed' ) ) . '">' . esc_html( $statuses[ $p->status ] ) . '</span></td>';
			echo '<td class="wqinv-needs-edit">';
			if ( 'active' === $p->status ) {
				echo wp_kses_post( $act( 'pause', __( 'Pause', 'webquick-invoicing' ) ) ) . ' &middot; ';
			} elseif ( 'paused' === $p->status ) {
				echo wp_kses_post( $act( 'resume', __( 'Resume', 'webquick-invoicing' ) ) ) . ' &middot; ';
			}
			echo wp_kses_post( $act( 'now', __( 'Create invoice now', 'webquick-invoicing' ) ) ) . ' &middot; ' . wp_kses_post( $act( 'delete', __( 'Delete', 'webquick-invoicing' ), 'button-link-delete', __( 'Delete this profile? Invoices it already made are kept.', 'webquick-invoicing' ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function render_form( $id ) {
		$p = $id ? Wqinv_Recurring::get( $id ) : null;
		if ( $id && ! $p ) {
			echo '<p>' . esc_html__( 'That profile was not found.', 'webquick-invoicing' ) . '</p>';
			return;
		}
		$v = array(
			'name'           => $p ? $p->name : '',
			'contact_id'     => $p ? (int) $p->contact_id : Wqinv_Admin::query_int( 'contact_id' ),
			'every'          => $p ? (int) $p->every : 1,
			'period'         => $p ? $p->period : 'month',
			'start_date'     => $p ? $p->start_date : Wqinv_Settings::today(),
			'end_date'       => $p && $p->end_date ? $p->end_date : '',
			'max_runs'       => $p ? (int) $p->max_runs : 0,
			'send_mode'      => $p ? $p->send_mode : 'draft',
			'terms_days'     => $p ? (int) $p->terms_days : (int) Wqinv_Settings::get( 'payment_terms_days' ),
			'reference'      => $p ? $p->reference : '',
			'discount_type'  => $p ? $p->discount_type : 'percent',
			'discount_value' => $p ? $p->discount_value : 0,
			'notes'          => $p ? $p->notes : Wqinv_Settings::get( 'invoice_notes' ),
			'terms'          => $p ? $p->terms : Wqinv_Settings::get( 'invoice_terms' ),
		);
		$lines = $p ? Wqinv_Recurring::lines( $p ) : array();

		echo '<h1>' . esc_html( $p ? __( 'Edit recurring invoice', 'webquick-invoicing' ) : __( 'New recurring invoice', 'webquick-invoicing' ) ) . '</h1>';
		Wqinv_Admin::form_start( 'wqinv_save_recurring', array( 'id' => $id ) );
		echo '<div class="wqinv-form-grid">';
		echo '<p><label>' . esc_html__( 'Profile name', 'webquick-invoicing' ) . '<input type="text" name="name" value="' . esc_attr( $v['name'] ) . '" placeholder="' . esc_attr__( 'e.g. Monthly hosting', 'webquick-invoicing' ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Customer', 'webquick-invoicing' ) . '<select name="contact_id" required><option value="">' . esc_html__( 'Choose a customer', 'webquick-invoicing' ) . '</option>';
		Wqinv_Admin::contact_options( $v['contact_id'] );
		echo '</select></label></p>';
		echo '<p><label>' . esc_html__( 'Repeat every', 'webquick-invoicing' ) . '<span class="wqinv-inline"><input type="number" min="1" max="99" name="every" value="' . esc_attr( $v['every'] ) . '" class="small-text"><select name="period">';
		foreach ( Wqinv_Recurring::periods() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $v['period'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></span></label></p>';
		echo '<p><label>' . esc_html__( 'First invoice on', 'webquick-invoicing' ) . '<input type="date" name="start_date" value="' . esc_attr( $v['start_date'] ) . '" required></label></p>';
		echo '<p><label>' . esc_html__( 'Stop after (optional)', 'webquick-invoicing' ) . '<input type="date" name="end_date" value="' . esc_attr( $v['end_date'] ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Or stop after this many invoices', 'webquick-invoicing' ) . '<input type="number" min="0" max="999" name="max_runs" value="' . esc_attr( $v['max_runs'] ) . '"><span class="description">' . esc_html__( '0 means never', 'webquick-invoicing' ) . '</span></label></p>';
		echo '<p><label>' . esc_html__( 'When an invoice is due to be made', 'webquick-invoicing' ) . '<select name="send_mode"><option value="draft"' . selected( $v['send_mode'], 'draft', false ) . '>' . esc_html__( 'Save it as a draft for me to check', 'webquick-invoicing' ) . '</option><option value="send"' . selected( $v['send_mode'], 'send', false ) . '>' . esc_html__( 'Email it to the customer straight away', 'webquick-invoicing' ) . '</option></select></label></p>';
		echo '<p><label>' . esc_html__( 'Payment terms (days)', 'webquick-invoicing' ) . '<input type="number" min="0" max="365" name="terms_days" value="' . esc_attr( $v['terms_days'] ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Reference / PO number', 'webquick-invoicing' ) . '<input type="text" name="reference" value="' . esc_attr( $v['reference'] ) . '"></label></p>';
		echo '</div>';
		Wqinv_Admin::hint( esc_html__( 'Use', 'webquick-invoicing' ) . ' <code>{month}</code> ' . esc_html__( 'and', 'webquick-invoicing' ) . ' <code>{year}</code> ' . esc_html__( 'in descriptions, the reference or notes, for example "Hosting for {month} {year}".', 'webquick-invoicing' ) );

		Wqinv_Admin_Documents::lines_editor( $lines );
		echo '<div class="wqinv-form-grid wqinv-form-bottom"><div>';
		echo '<p><label>' . esc_html__( 'Notes (shown to the customer)', 'webquick-invoicing' ) . '<textarea name="notes" rows="3" class="large-text">' . esc_textarea( (string) $v['notes'] ) . '</textarea></label></p>';
		echo '<p><label>' . esc_html__( 'Terms and conditions', 'webquick-invoicing' ) . '<textarea name="terms" rows="3" class="large-text">' . esc_textarea( (string) $v['terms'] ) . '</textarea></label></p></div>';
		Wqinv_Admin_Documents::totals_box( $v['discount_type'], $v['discount_value'] );
		echo '</div>';
		if ( $p && (int) $p->runs > 0 ) {
			echo '<p class="description">' . esc_html__( 'The schedule carries on from the next invoice date. Changing the start date will not move it.', 'webquick-invoicing' ) . '</p>';
		}
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'webquick-invoicing' ) . '</button> <a class="button" href="' . esc_url( Wqinv_Admin::url( 'wqinv-recurring' ) ) . '">' . esc_html__( 'Cancel', 'webquick-invoicing' ) . '</a></p></form>';
	}

	public static function handle_save() {
		Wqinv_Admin::check( 'wqinv_save_recurring' );
		$id     = Wqinv_Admin::posted_int( 'id' );
		$result = Wqinv_Recurring::save(
			array(
				'name'           => Wqinv_Admin::posted_text( 'name' ),
				'contact_id'     => Wqinv_Admin::posted_int( 'contact_id' ),
				'every'          => Wqinv_Admin::posted_int( 'every' ),
				'period'         => Wqinv_Admin::posted_text( 'period' ),
				'start_date'     => Wqinv_Admin::posted_date( 'start_date' ),
				'end_date'       => Wqinv_Admin::posted_date( 'end_date' ),
				'max_runs'       => Wqinv_Admin::posted_int( 'max_runs' ),
				'send_mode'      => Wqinv_Admin::posted_text( 'send_mode' ),
				'terms_days'     => Wqinv_Admin::posted_int( 'terms_days' ),
				'reference'      => Wqinv_Admin::posted_text( 'reference' ),
				'discount_type'  => 'fixed' === Wqinv_Admin::posted_text( 'discount_type' ) ? 'fixed' : 'percent',
				'discount_value' => Wqinv_Admin::posted_float( 'discount_value' ),
				'notes'          => Wqinv_Admin::posted_textarea( 'notes' ),
				'terms'          => Wqinv_Admin::posted_textarea( 'terms' ),
			),
			Wqinv_Admin_Documents::parse_lines(),
			$id
		);
		if ( is_wp_error( $result ) ) {
			Wqinv_Admin::redirect( 'wqinv-recurring', array( 'action' => $id ? 'edit' : 'new', 'id' => $id, 'wqinv_err' => $result->get_error_message() ) );
		}
		Wqinv_Admin::redirect( 'wqinv-recurring', array( 'wqinv_msg' => __( 'Recurring invoice saved.', 'webquick-invoicing' ) ) );
	}

	public static function handle_action() {
		Wqinv_Admin::check( 'wqinv_recurring_action' );
		$id  = Wqinv_Admin::requested_int( 'id' );
		$do  = sanitize_key( Wqinv_Admin::query_text( 'do' ) );
		$msg = array();
		switch ( $do ) {
			case 'pause':
				Wqinv_Recurring::set_status( $id, 'paused' );
				$msg['wqinv_msg'] = __( 'Paused.', 'webquick-invoicing' );
				break;
			case 'resume':
				Wqinv_Recurring::set_status( $id, 'active' );
				$msg['wqinv_msg'] = __( 'Resumed.', 'webquick-invoicing' );
				break;
			case 'delete':
				Wqinv_Recurring::delete( $id );
				$msg['wqinv_msg'] = __( 'Profile deleted.', 'webquick-invoicing' );
				break;
			case 'now':
				$result = Wqinv_Recurring::create_now( $id );
				if ( is_wp_error( $result ) && ! $result->get_error_data() ) {
					$msg['wqinv_err'] = $result->get_error_message();
				} else {
					$new = is_wp_error( $result ) ? (int) $result->get_error_data() : (int) $result;
					Wqinv_Admin::redirect( 'wqinv-invoices', array( 'action' => 'view', 'id' => $new, 'wqinv_msg' => __( 'Invoice created.', 'webquick-invoicing' ) ) );
				}
				break;
			case 'run_due':
				$n = Wqinv_Recurring::run_due();
				/* translators: %d: number of invoices */
				$msg['wqinv_msg'] = sprintf( _n( '%d invoice created.', '%d invoices created.', $n, 'webquick-invoicing' ), $n );
				break;
		}
		Wqinv_Admin::redirect( 'wqinv-recurring', $msg );
	}
}
