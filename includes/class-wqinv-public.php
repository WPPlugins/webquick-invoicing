<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The shareable page for a quote or invoice: https://yoursite.com/?wqinv=<secret token>.
 *
 * Anyone with the link can view that one document (the token is 32 random characters), print it or
 * save it as a PDF from the browser, and answer a quote. The page is never indexed.
 */
class Wqinv_Public {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
	}

	public static function query_vars( $vars ) {
		$vars[] = 'wqinv';
		return $vars;
	}

	public static function maybe_render() {
		$token = get_query_var( 'wqinv' );
		if ( ! $token || ! is_string( $token ) ) {
			return;
		}
		$doc = Wqinv_Documents::get_by_token( $token );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );

		if ( ! $doc || 'draft' === $doc->status ) {
			status_header( 404 );
			self::shell( __( 'Not found', 'webquick-invoicing' ), '<div class="wqinv-doc"><p>' . esc_html__( 'This link is not valid, or the document is not available yet.', 'webquick-invoicing' ) . '</p></div>' );
			exit;
		}

		$message = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified just below.
		if ( 'quote' === $doc->doc_type && isset( $_POST['wqinv_answer'] ) ) {
			$message = self::handle_answer( $doc );
			$doc     = Wqinv_Documents::get( $doc->id );
		}

		Wqinv_Documents::mark_viewed( $doc->id );
		status_header( 200 );
		self::shell( $doc->number, self::document_html( $doc, true, $message ) );
		exit;
	}

	private static function handle_answer( $doc ) {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wqinv_answer_' . $doc->id ) ) {
			return __( 'That page expired. Please reload it and try again.', 'webquick-invoicing' );
		}
		if ( 'sent' !== $doc->status || Wqinv_Documents::display_status( $doc ) !== 'sent' ) {
			return __( 'This quote can no longer be answered.', 'webquick-invoicing' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$answer = isset( $_POST['wqinv_answer'] ) ? sanitize_key( wp_unslash( $_POST['wqinv_answer'] ) ) : '';
		if ( 'accept' === $answer ) {
			Wqinv_Documents::set_status( $doc->id, 'accepted' );
			do_action( 'wqinv_quote_responded', Wqinv_Documents::get( $doc->id ), 'accepted' );
			return __( 'Thank you. You have accepted this quote.', 'webquick-invoicing' );
		}
		if ( 'decline' === $answer ) {
			Wqinv_Documents::set_status( $doc->id, 'declined' );
			do_action( 'wqinv_quote_responded', Wqinv_Documents::get( $doc->id ), 'declined' );
			return __( 'You have declined this quote.', 'webquick-invoicing' );
		}
		return '';
	}

	/** Minimal standalone page, so the document looks the same on every theme and prints cleanly. */
	private static function shell( $title, $inner ) {
		wp_enqueue_style( 'wqinv-public', WQINV_URL . 'assets/css/public.css', array(), WQINV_VERSION );
		$accent    = Wqinv_Settings::clean_color( Wqinv_Settings::get( 'accent_color' ), '#0071e3' );
		$highlight = Wqinv_Settings::clean_color( Wqinv_Settings::get( 'highlight_color' ), '#34c759' );
		wp_add_inline_style( 'wqinv-public', ':root{--wqinv-accent:' . $accent . ';--wqinv-highlight:' . $highlight . '}' );
		echo '<!DOCTYPE html><html ';
		language_attributes();
		echo '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">';
		echo '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">';
		echo '<title>' . esc_html( $title . ' - ' . Wqinv_Settings::get( 'business_name' ) ) . '</title>';
		wp_print_styles( 'wqinv-public' );
		echo '</head><body class="wqinv-public">' . $inner . '</body></html>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}

	/**
	 * The document itself. Every value is escaped where it is written.
	 *
	 * @param object $doc     Quote or invoice.
	 * @param bool   $actions Show print and accept/decline buttons (the public page); false for previews.
	 * @param string $message Optional notice above the document.
	 * @return string HTML.
	 */
	public static function document_html( $doc, $actions = true, $message = '' ) {
		$s        = Wqinv_Settings::all();
		$contact  = Wqinv_Contacts::get( $doc->contact_id );
		$lines    = Wqinv_Documents::lines( $doc->id );
		$is_quote = 'quote' === $doc->doc_type;
		$is_credit = 'credit_note' === $doc->doc_type;
		$status   = Wqinv_Documents::display_status( $doc );
		$labels   = Wqinv_Documents::statuses( $doc->doc_type );
		$logo     = Wqinv_Settings::logo_url();
		$balance  = Wqinv_Documents::balance( $doc );

		$h = '<div class="wqinv-doc">';
		if ( '' !== $message ) {
			$h .= '<div class="wqinv-notice">' . esc_html( $message ) . '</div>';
		}
		if ( $actions ) {
			$h .= '<div class="wqinv-bar"><button type="button" class="wqinv-btn" onclick="window.print()">' . esc_html__( 'Print or save as PDF', 'webquick-invoicing' ) . '</button></div>';
		}

		$h .= '<div class="wqinv-head"><div class="wqinv-from">';
		if ( $logo ) {
			$h .= '<img class="wqinv-logo" src="' . esc_url( $logo ) . '" alt="">';
		}
		$h .= '<strong>' . esc_html( $s['business_name'] ) . '</strong>';
		foreach ( array( $s['business_address'] ) as $block ) {
			if ( '' !== trim( (string) $block ) ) {
				$h .= '<div>' . nl2br( esc_html( $block ) ) . '</div>';
			}
		}
		foreach ( array( 'business_email', 'business_phone' ) as $k ) {
			if ( '' !== $s[ $k ] ) {
				$h .= '<div>' . esc_html( $s[ $k ] ) . '</div>';
			}
		}
		if ( '' !== $s['tax_number'] ) {
			$h .= '<div>' . esc_html__( 'Tax no.', 'webquick-invoicing' ) . ' ' . esc_html( $s['tax_number'] ) . '</div>';
		}
		if ( '' !== $s['registration_no'] ) {
			$h .= '<div>' . esc_html__( 'Reg. no.', 'webquick-invoicing' ) . ' ' . esc_html( $s['registration_no'] ) . '</div>';
		}
		$h .= '</div><div class="wqinv-title"><h1>' . esc_html( $is_quote ? __( 'Quote', 'webquick-invoicing' ) : ( $is_credit ? __( 'Credit note', 'webquick-invoicing' ) : __( 'Invoice', 'webquick-invoicing' ) ) ) . '</h1>';
		$h .= '<div class="wqinv-num">' . esc_html( $doc->number ) . '</div>';
		$h .= '<span class="wqinv-status wqinv-status-' . esc_attr( $status ) . '">' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</span></div></div>';

		$h .= '<div class="wqinv-meta"><div><span>' . esc_html( $is_quote ? __( 'Prepared for', 'webquick-invoicing' ) : ( $is_credit ? __( 'Credit to', 'webquick-invoicing' ) : __( 'Bill to', 'webquick-invoicing' ) ) ) . '</span>';
		if ( $contact ) {
			$h .= '<strong>' . esc_html( '' !== $contact->company ? $contact->company : $contact->name ) . '</strong>';
			if ( '' !== $contact->company ) {
				$h .= '<div>' . esc_html( $contact->name ) . '</div>';
			}
			if ( '' !== trim( (string) $contact->address ) ) {
				$h .= '<div>' . nl2br( esc_html( $contact->address ) ) . '</div>';
			}
			if ( '' !== $contact->tax_number ) {
				$h .= '<div>' . esc_html__( 'Tax no.', 'webquick-invoicing' ) . ' ' . esc_html( $contact->tax_number ) . '</div>';
			}
		}
		$h .= '</div><div class="wqinv-dates"><div><span>' . esc_html__( 'Issued', 'webquick-invoicing' ) . '</span>' . esc_html( Wqinv_Settings::date( $doc->issue_date ) ) . '</div>';
		if ( ! $is_credit ) {
			$h .= '<div><span>' . esc_html( $is_quote ? __( 'Valid until', 'webquick-invoicing' ) : __( 'Due', 'webquick-invoicing' ) ) . '</span>' . esc_html( Wqinv_Settings::date( $doc->due_date ) ) . '</div>';
		}
		if ( '' !== $doc->reference ) {
			$h .= '<div><span>' . esc_html__( 'Reference', 'webquick-invoicing' ) . '</span>' . esc_html( $doc->reference ) . '</div>';
		}
		$h .= '</div></div>';

		$h .= '<div class="wqinv-scroll"><table class="wqinv-lines"><thead><tr><th>' . esc_html__( 'Description', 'webquick-invoicing' ) . '</th><th class="r">' . esc_html__( 'Qty', 'webquick-invoicing' ) . '</th><th class="r">' . esc_html__( 'Rate', 'webquick-invoicing' ) . '</th><th class="r">' . esc_html__( 'Tax', 'webquick-invoicing' ) . '</th><th class="r">' . esc_html__( 'Amount', 'webquick-invoicing' ) . '</th></tr></thead><tbody>';
		foreach ( $lines as $l ) {
			$h .= '<tr><td>' . nl2br( esc_html( (string) $l->description ) ) . '</td><td class="r">' . esc_html( rtrim( rtrim( number_format( (float) $l->qty, 3, '.', '' ), '0' ), '.' ) ) . '</td><td class="r">' . esc_html( Wqinv_Settings::money( $l->rate ) ) . '</td><td class="r">' . esc_html( $l->tax_id ? $l->tax_name . ' ' . rtrim( rtrim( number_format( (float) $l->tax_rate, 3, '.', '' ), '0' ), '.' ) . '%' : '-' ) . '</td><td class="r">' . esc_html( Wqinv_Settings::money( $l->net ) ) . '</td></tr>';
		}
		$h .= '</tbody></table></div>';

		$h .= '<table class="wqinv-totals"><tr><td>' . esc_html__( 'Subtotal', 'webquick-invoicing' ) . '</td><td class="r">' . esc_html( Wqinv_Settings::money( $doc->subtotal ) ) . '</td></tr>';
		if ( (float) $doc->discount_total > 0 ) {
			$h .= '<tr><td>' . esc_html__( 'Discount', 'webquick-invoicing' ) . '</td><td class="r">-' . esc_html( Wqinv_Settings::money( $doc->discount_total ) ) . '</td></tr>';
		}
		$h .= '<tr><td>' . esc_html__( 'Tax', 'webquick-invoicing' ) . '</td><td class="r">' . esc_html( Wqinv_Settings::money( $doc->tax_total ) ) . '</td></tr>';
		$h .= '<tr class="grand"><td>' . esc_html__( 'Total', 'webquick-invoicing' ) . '</td><td class="r">' . esc_html( Wqinv_Settings::money( $doc->total ) ) . '</td></tr>';
		if ( $is_credit && (float) $doc->amount_paid > 0 ) {
			$h .= '<tr><td>' . esc_html__( 'Credit used', 'webquick-invoicing' ) . '</td><td class="r">-' . esc_html( Wqinv_Settings::money( $doc->amount_paid ) ) . '</td></tr>';
			$h .= '<tr class="grand"><td>' . esc_html__( 'Credit remaining', 'webquick-invoicing' ) . '</td><td class="r">' . esc_html( Wqinv_Settings::money( $balance ) ) . '</td></tr>';
		}
		if ( ! $is_quote && ! $is_credit && (float) $doc->amount_paid > 0 ) {
			$h .= '<tr><td>' . esc_html__( 'Paid', 'webquick-invoicing' ) . '</td><td class="r">-' . esc_html( Wqinv_Settings::money( $doc->amount_paid ) ) . '</td></tr>';
			$h .= '<tr class="grand"><td>' . esc_html__( 'Balance due', 'webquick-invoicing' ) . '</td><td class="r">' . esc_html( Wqinv_Settings::money( $balance ) ) . '</td></tr>';
		}
		$h .= '</table>';

		if ( '' !== trim( (string) $doc->notes ) ) {
			$h .= '<div class="wqinv-block"><span>' . esc_html__( 'Notes', 'webquick-invoicing' ) . '</span>' . nl2br( esc_html( $doc->notes ) ) . '</div>';
		}
		if ( ! $is_quote && ! $is_credit && $balance > 0 && '' !== trim( (string) $s['bank_details'] ) ) {
			$h .= '<div class="wqinv-block"><span>' . esc_html__( 'How to pay', 'webquick-invoicing' ) . '</span>' . nl2br( esc_html( $s['bank_details'] ) ) . '</div>';
		}
		if ( '' !== trim( (string) $doc->terms ) ) {
			$h .= '<div class="wqinv-block"><span>' . esc_html__( 'Terms', 'webquick-invoicing' ) . '</span>' . nl2br( esc_html( $doc->terms ) ) . '</div>';
		}

		if ( $actions && $is_quote && 'sent' === $doc->status && 'sent' === $status ) {
			$h .= '<form method="post" class="wqinv-answer">' . wp_nonce_field( 'wqinv_answer_' . $doc->id, '_wpnonce', true, false );
			$h .= '<button class="wqinv-btn wqinv-btn-primary" name="wqinv_answer" value="accept">' . esc_html__( 'Accept quote', 'webquick-invoicing' ) . '</button> ';
			$h .= '<button class="wqinv-btn" name="wqinv_answer" value="decline">' . esc_html__( 'Decline', 'webquick-invoicing' ) . '</button></form>';
		}
		return $h . '</div>';
	}
}
