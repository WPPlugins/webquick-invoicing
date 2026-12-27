<?php
/**
 * WordPress privacy tools: policy text, personal data export and erase.
 *
 * @package WebQuickInvoicing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wqinv_Privacy {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	public static function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . esc_html__( 'Quotes and invoices', 'webquick-invoicing' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'If you buy from us or ask for a quote, we store your name, company, email address, phone number, postal address and tax number, together with the quotes, invoices, credit notes and payments we record for you. We use this to supply what you asked for, to send you your documents and to meet our accounting and tax obligations. These records are kept for as long as the law requires us to keep accounting records.', 'webquick-invoicing' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Each quote and invoice has a private web address that only the people we send it to know. If you have a customer account, you can sign in to see your own quotes, invoices and credit notes. You can ask us to correct your details or to erase them. Where the law requires us to keep an invoice, we remove your personal details from our records but keep the amounts and dates.', 'webquick-invoicing' ) . '</p>';
		wp_add_privacy_policy_content( 'WebQuick Invoicing', wp_kses_post( $text ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['webquick-invoicing'] = array(
			'exporter_friendly_name' => __( 'WebQuick Invoicing contacts and documents', 'webquick-invoicing' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['webquick-invoicing'] = array(
			'eraser_friendly_name' => __( 'WebQuick Invoicing contacts', 'webquick-invoicing' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	public static function export( $email, $page = 1 ) {
		$items = array();
		foreach ( Wqinv_Contacts::by_email( sanitize_email( $email ) ) as $c ) {
			$types = Wqinv_Contacts::types();
			$items[] = array(
				'group_id'    => 'wqinv-contacts',
				'group_label' => __( 'Customers and vendors', 'webquick-invoicing' ),
				'item_id'     => 'wqinv-contact-' . (int) $c->id,
				'data'        => array(
					array( 'name' => __( 'Type', 'webquick-invoicing' ), 'value' => isset( $types[ $c->type ] ) ? $types[ $c->type ] : $c->type ),
					array( 'name' => __( 'Name', 'webquick-invoicing' ), 'value' => (string) $c->name ),
					array( 'name' => __( 'Company', 'webquick-invoicing' ), 'value' => (string) $c->company ),
					array( 'name' => __( 'Email', 'webquick-invoicing' ), 'value' => (string) $c->email ),
					array( 'name' => __( 'Phone', 'webquick-invoicing' ), 'value' => (string) $c->phone ),
					array( 'name' => __( 'Address', 'webquick-invoicing' ), 'value' => (string) $c->address ),
					array( 'name' => __( 'Tax number', 'webquick-invoicing' ), 'value' => (string) $c->tax_number ),
				),
			);

			foreach ( array( 'invoice', 'quote', 'credit_note' ) as $type ) {
				$docs = Wqinv_Documents::query( array( 'doc_type' => $type, 'contact_id' => $c->id, 'limit' => 500 ) );
				foreach ( $docs['rows'] as $d ) {
					$items[] = array(
						'group_id'    => 'wqinv-documents',
						'group_label' => __( 'Quotes, invoices and credit notes', 'webquick-invoicing' ),
						'item_id'     => 'wqinv-document-' . (int) $d->id,
						'data'        => array(
							array( 'name' => __( 'Number', 'webquick-invoicing' ), 'value' => (string) $d->number ),
							array( 'name' => __( 'Date', 'webquick-invoicing' ), 'value' => (string) $d->issue_date ),
							array( 'name' => __( 'Total', 'webquick-invoicing' ), 'value' => Wqinv_Settings::money( $d->total ) ),
							array( 'name' => __( 'Status', 'webquick-invoicing' ), 'value' => (string) $d->status ),
						),
					);
				}
			}
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	public static function erase( $email, $page = 1 ) {
		$contacts = Wqinv_Contacts::by_email( sanitize_email( $email ) );
		foreach ( $contacts as $c ) {
			Wqinv_Contacts::anonymise( $c->id );
		}
		return array(
			'items_removed'  => count( $contacts ) > 0,
			'items_retained' => count( $contacts ) > 0,
			'messages'       => $contacts ? array( __( 'Personal details were removed from the contact. Quotes, invoices and payments are kept, without the person\'s details, because accounting and tax records must be retained.', 'webquick-invoicing' ) ) : array(),
			'done'           => true,
		);
	}
}
