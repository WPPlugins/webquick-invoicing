<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emails to customers (quote, invoice, payment receipt) and to you (quote accepted or declined).
 */
class Wqinv_Emails {

	public static function init() {
		add_action( 'wqinv_quote_responded', array( __CLASS__, 'notify_admin' ), 10, 2 );
	}

	/** Values for the {placeholders} in the editable templates. Not yet escaped. */
	private static function replacements( $doc, $amount = null ) {
		$contact = Wqinv_Contacts::get( $doc->contact_id );
		$map     = array(
			'{customer_name}' => $contact ? $contact->name : '',
			'{number}'        => $doc->number,
			'{total}'         => Wqinv_Settings::money( $doc->total ),
			'{balance}'       => Wqinv_Settings::money( Wqinv_Documents::balance( $doc ) ),
			'{amount}'        => null === $amount ? '' : Wqinv_Settings::money( $amount ),
			'{due_date}'      => Wqinv_Settings::date( $doc->due_date ),
			'{issue_date}'    => Wqinv_Settings::date( $doc->issue_date ),
			'{link}'          => Wqinv_Documents::public_url( $doc ),
			'{business_name}' => Wqinv_Settings::get( 'business_name' ),
		);
		return apply_filters( 'wqinv_email_replacements', $map, $doc );
	}

	private static function from_headers() {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$email   = sanitize_email( Wqinv_Settings::get( 'business_email' ) );
		$name    = Wqinv_Settings::get( 'email_from_name' );
		$name    = '' !== $name ? $name : Wqinv_Settings::get( 'business_name' );
		if ( $email ) {
			$headers[] = 'Reply-To: ' . str_replace( array( "\r", "\n", ',' ), '', $name ) . ' <' . $email . '>';
		}
		return $headers;
	}

	/** Wrap plain text in a simple branded HTML email. */
	private static function wrap( $text, $title ) {
		$accent = Wqinv_Settings::get( 'accent_color' );
		$body   = nl2br( esc_html( $text ) );
		$body   = preg_replace( '#(https?://[^\s<]+)#', '<a href="$1" style="color:' . esc_attr( $accent ) . '">$1</a>', $body );
		$logo   = Wqinv_Settings::logo_url();
		$head   = $logo ? '<img src="' . esc_url( $logo ) . '" alt="" style="max-width:160px;height:auto">' : esc_html( $title );

		return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="color-scheme" content="light only"></head><body style="margin:0;background:#f4f4fb;padding:24px;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1f2040">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center"><table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:10px;overflow:hidden">'
			. '<tr><td style="background:' . esc_attr( $accent ) . ';color:#fff;padding:18px 24px;font-size:18px;font-weight:700">' . $head . '</td></tr>'
			. '<tr><td style="padding:24px;font-size:15px;line-height:1.6">' . $body . '</td></tr></table></td></tr></table></body></html>';
	}

	/**
	 * Email a quote or invoice to the customer, and mark a draft as sent.
	 *
	 * @return true|WP_Error
	 */
	public static function send_document( $id ) {
		$doc = Wqinv_Documents::get( $id );
		if ( ! $doc ) {
			return new WP_Error( 'wqinv_missing', __( 'That document no longer exists.', 'webquick-invoicing' ) );
		}
		$contact = Wqinv_Contacts::get( $doc->contact_id );
		if ( ! $contact || ! is_email( $contact->email ) ) {
			return new WP_Error( 'wqinv_email', __( 'This customer has no valid email address.', 'webquick-invoicing' ) );
		}
		if ( 'void' === $doc->status ) {
			return new WP_Error( 'wqinv_void', __( 'A void invoice cannot be sent.', 'webquick-invoicing' ) );
		}
		$kind    = in_array( $doc->doc_type, array( 'quote', 'credit_note' ), true ) ? $doc->doc_type : 'invoice';
		$map     = self::replacements( $doc );
		$subject = strtr( (string) Wqinv_Settings::get( 'tpl_' . $kind . '_subject' ), $map );
		$text    = strtr( (string) Wqinv_Settings::get( 'tpl_' . $kind . '_body' ), $map );
		$headers = self::from_headers();
		if ( Wqinv_Settings::get( 'email_copy_admin' ) && is_email( Wqinv_Settings::get( 'business_email' ) ) ) {
			$headers[] = 'Bcc: ' . sanitize_email( Wqinv_Settings::get( 'business_email' ) );
		}
		$sent = wp_mail( $contact->email, wp_strip_all_tags( $subject ), self::wrap( $text, Wqinv_Settings::get( 'business_name' ) ), $headers );
		if ( ! $sent ) {
			return new WP_Error( 'wqinv_mail', __( 'WordPress could not send the email. Check your site\'s email setup.', 'webquick-invoicing' ) );
		}
		if ( 'draft' === $doc->status ) {
			Wqinv_Documents::set_status( $id, 'sent' );
		}
		return true;
	}

	public static function send_receipt( $payment_id ) {
		$payment = Wqinv_Payments::get( $payment_id );
		$doc     = $payment ? Wqinv_Documents::get( $payment->document_id ) : null;
		$contact = $doc ? Wqinv_Contacts::get( $doc->contact_id ) : null;
		if ( ! $contact || ! is_email( $contact->email ) ) {
			return new WP_Error( 'wqinv_email', __( 'This customer has no valid email address.', 'webquick-invoicing' ) );
		}
		$map  = self::replacements( $doc, $payment->amount );
		$sent = wp_mail( $contact->email, wp_strip_all_tags( strtr( (string) Wqinv_Settings::get( 'tpl_receipt_subject' ), $map ) ), self::wrap( strtr( (string) Wqinv_Settings::get( 'tpl_receipt_body' ), $map ), Wqinv_Settings::get( 'business_name' ) ), self::from_headers() );
		return $sent ? true : new WP_Error( 'wqinv_mail', __( 'WordPress could not send the email. Check your site\'s email setup.', 'webquick-invoicing' ) );
	}

	/** Tell the business owner when a customer answers a quote. */
	public static function notify_admin( $doc, $answer ) {
		$to = sanitize_email( Wqinv_Settings::get( 'business_email' ) );
		if ( ! is_email( $to ) ) {
			return;
		}
		$contact = Wqinv_Contacts::get( $doc->contact_id );
		/* translators: 1: quote number, 2: accepted or declined */
		$subject = sprintf( __( 'Quote %1$s was %2$s', 'webquick-invoicing' ), $doc->number, 'accepted' === $answer ? __( 'accepted', 'webquick-invoicing' ) : __( 'declined', 'webquick-invoicing' ) );
		/* translators: 1: customer name, 2: quote number, 3: accepted or declined, 4: total */
		$text = sprintf( __( '%1$s %3$s quote %2$s (%4$s).', 'webquick-invoicing' ), $contact ? $contact->name : __( 'A customer', 'webquick-invoicing' ), $doc->number, 'accepted' === $answer ? __( 'accepted', 'webquick-invoicing' ) : __( 'declined', 'webquick-invoicing' ), Wqinv_Settings::money( $doc->total ) );
		$text .= "\n\n" . admin_url( 'admin.php?page=wqinv-quotes&action=view&id=' . (int) $doc->id );
		wp_mail( $to, $subject, self::wrap( $text, Wqinv_Settings::get( 'business_name' ) ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
