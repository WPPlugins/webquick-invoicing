<?php
/**
 * Optional, opt-in sharing: anonymous usage data, and a newsletter sign-up.
 *
 * Nothing is sent until the site owner ticks a box. Both boxes start unticked, can be changed at
 * any time under WQ Invoicing > Settings, and no customer, invoice or payment data is ever included.
 *
 * @package WebQuickInvoicing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wqinv_Optin {

	const OPTION = 'wqinv_optin';
	const CRON   = 'wqinv_optin_weekly';

	/** Where the choices are sent. Filterable for testing. */
	const ENDPOINT = 'https://rankify.co.za/wp-json/webquick-insights/v1/collect';

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'send_usage' ) );
		if ( is_admin() ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
			add_action( 'admin_post_wqinv_optin', array( __CLASS__, 'handle' ) );
		}
	}

	/** Saved choices. */
	public static function get() {
		$o = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $o ) ? $o : array(),
			array(
				'decided' => 0,
				'usage'   => 0,
				'news'    => 0,
				'email'   => '',
			)
		);
	}

	private static function on_plugin_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, only decides where to show a notice.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return 0 === strpos( $page, 'wqinv' );
	}

	/** The two checkboxes, used in the notice and on the Settings screen. */
	public static function form( $submit_label, $show_skip ) {
		$o = self::get();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wqinv-optin">';
		wp_nonce_field( 'wqinv_optin' );
		echo '<input type="hidden" name="action" value="wqinv_optin"><input type="hidden" name="return" value="' . esc_attr( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' ) . '">';
		echo '<p><label><input type="checkbox" name="usage" value="1"' . checked( ! empty( $o['usage'] ), true, false ) . '> <strong>' . esc_html__( 'Help improve WebQuick Invoicing', 'webquick-invoicing' ) . '</strong> &mdash; ' . esc_html__( 'share anonymous usage data: your site address, plugin, WordPress and PHP versions, language, and which features are switched on. No customer, invoice or payment data is ever sent.', 'webquick-invoicing' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="news" value="1"' . checked( ! empty( $o['news'] ), true, false ) . '> <strong>' . esc_html__( 'Send me news and special offers', 'webquick-invoicing' ) . '</strong> &mdash; ' . esc_html__( 'occasional emails about new features and offers. You can unsubscribe from any email.', 'webquick-invoicing' ) . '</label></p>';
		$email = '' !== $o['email'] ? $o['email'] : get_option( 'admin_email' );
		echo '<p><label>' . esc_html__( 'Send news to this email address:', 'webquick-invoicing' ) . ' <input type="email" name="email" class="regular-text" value="' . esc_attr( $email ) . '"></label></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html( $submit_label ) . '</button>';
		if ( $show_skip ) {
			echo ' <button type="submit" name="skip" value="1" class="button">' . esc_html__( 'No thanks', 'webquick-invoicing' ) . '</button>';
		}
		echo '</p></form>';
	}

	/** Ask once, on this plugin's own screens only. */
	public static function notice() {
		if ( ! Wqinv_Admin::can( 'settings' ) || ! self::on_plugin_screen() ) {
			return;
		}
		$o = self::get();
		if ( ! empty( $o['decided'] ) ) {
			return;
		}
		echo '<div class="notice notice-info"><h3 style="margin-bottom:4px">' . esc_html__( 'Welcome to WebQuick Invoicing', 'webquick-invoicing' ) . '</h3><p>' . esc_html__( 'Two optional choices. Both are off unless you tick them, and you can change them any time under WQ Invoicing > Settings.', 'webquick-invoicing' ) . '</p>';
		self::form( __( 'Save my choices', 'webquick-invoicing' ), true );
		echo '</div>';
	}

	/** Settings screen section. */
	public static function settings_section() {
		echo '<div class="wqinv-optin-box" style="max-width:900px;margin-top:28px"><h2>' . esc_html__( 'Privacy and Updates', 'webquick-invoicing' ) . '</h2>';
		self::form( __( 'Save choices', 'webquick-invoicing' ), false );
		$last = get_option( 'wqinv_optin_last' );
		if ( is_array( $last ) && ! empty( $last['time'] ) ) {
			/* translators: 1: action, 2: date and time, 3: result */
			echo '<p class="description">' . esc_html( sprintf( __( 'Last message (%1$s) sent %2$s: %3$s', 'webquick-invoicing' ), $last['action'], wp_date( 'j M Y H:i', (int) $last['time'] ), $last['code'] ? $last['code'] . ' ' . $last['note'] : $last['note'] ) ) . '</p>';
		}
		echo '</div>';
	}

	public static function handle() {
		check_admin_referer( 'wqinv_optin' );
		if ( ! Wqinv_Admin::can( 'settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'webquick-invoicing' ) );
		}
		$old  = self::get();
		$skip = ! empty( $_POST['skip'] );
		$new  = array(
			'decided' => time(),
			'usage'   => ( ! $skip && ! empty( $_POST['usage'] ) ) ? 1 : 0,
			'news'    => ( ! $skip && ! empty( $_POST['news'] ) ) ? 1 : 0,
			'email'   => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
		);
		if ( $new['news'] && ! is_email( $new['email'] ) ) {
			$new['email'] = sanitize_email( get_option( 'admin_email' ) );
		}
		update_option( self::OPTION, $new, false );

		if ( $new['usage'] ) {
			if ( ! wp_next_scheduled( self::CRON ) ) {
				wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::CRON );
			}
			if ( empty( $old['usage'] ) ) {
				self::send_usage();
			}
		} else {
			wp_clear_scheduled_hook( self::CRON );
		}

		// Turning the first box off deletes what the server holds for this site. That also removes a newsletter sign-up, so it is sent again if the second box is still ticked.
		if ( ! empty( $old['usage'] ) && ! $new['usage'] ) {
			self::post( 'forget', array() );
			if ( $new['news'] ) {
				self::post( 'subscribe', array( 'email' => $new['email'] ) );
			}
		} elseif ( $new['news'] && ( empty( $old['news'] ) || $old['email'] !== $new['email'] ) ) {
			self::post( 'subscribe', array( 'email' => $new['email'] ) );
		} elseif ( ! $new['news'] && ! empty( $old['news'] ) ) {
			self::post( 'unsubscribe', array( 'email' => $old['email'] ) );
		}

		$back = isset( $_POST['return'] ) ? esc_url_raw( wp_unslash( $_POST['return'] ) ) : '';
		wp_safe_redirect( '' !== $back ? $back : Wqinv_Admin::url( 'wqinv-settings' ) );
		exit;
	}

	/** Anonymous random ID for this site, created the first time it is needed. */
	public static function site_id() {
		$id = get_option( 'wqinv_site_id', '' );
		if ( ! is_string( $id ) || ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id ) ) {
			$id = strtolower( wp_generate_uuid4() );
			update_option( 'wqinv_site_id', $id, false );
		}
		return $id;
	}

	/** Facts about the install, with no customer, invoice or payment data. Sent only when the first box is ticked. */
	public static function usage_data() {
		global $wp_version, $wpdb;
		$s   = Wqinv_Settings::all();
		$pro = function_exists( 'wqinv_pro_active' ) && wqinv_pro_active();
		return array(
			'plugin_version' => WQINV_VERSION,
			'pro_active'     => $pro ? 1 : 0,
			'pro_version'    => defined( 'WQINV_PRO_VERSION' ) ? WQINV_PRO_VERSION : '',
			'wp_version'     => $wp_version,
			'php_version'    => PHP_VERSION,
			'database'       => 'mysql ' . $wpdb->db_version(),
			'locale'         => get_locale(),
			'theme'          => wp_get_theme()->get( 'Name' ),
			'multisite'      => is_multisite() ? 1 : 0,
			'modules'        => array(
				'portal' => ! empty( $s['portal_page_id'] ) ? 1 : 0,
				'import' => is_array( get_option( 'wqinv_import_job' ) ) ? 1 : 0,
			),
			'elementor'      => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '',
			'woocommerce'    => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'currency'       => isset( $s['currency_code'] ) ? (string) $s['currency_code'] : '',
		);
	}

	public static function send_usage() {
		$o = self::get();
		if ( empty( $o['usage'] ) ) {
			return;
		}
		self::post( 'report', self::usage_data() );
	}

	/** Send one message in the format the WebQuick Insights server expects. */
	public static function post( $action, array $data ) {
		$body = array_merge(
			array(
				'action'   => $action,
				'product'  => 'invoicing',
				'site_id'  => self::site_id(),
				'site_url' => home_url(),
				'locale'   => get_locale(),
			),
			$data
		);
		/**
		 * Filter the address the opt-in data is sent to.
		 *
		 * @param string $url Endpoint.
		 */
		$url = apply_filters( 'wqinv_insights_url', self::ENDPOINT );
		$args = array(
			'timeout' => 8,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body ),
		);
		$res  = self::try_post( $url, $args, $code, $note );
		if ( 'ok' !== $note ) {
			// Some sites do not serve /wp-json/ (plain permalinks, firewalls). The query-string form of the same route always works.
			$alt = self::alt_url( $url );
			if ( '' !== $alt ) {
				self::try_post( $alt, $args, $code, $note );
			}
		}
		update_option(
			'wqinv_optin_last',
			array(
				'time'   => time(),
				'action' => $action,
				'code'   => $code,
				'note'   => $note,
			),
			false
		);
	}

	/** One attempt. Success means the server answered with JSON that says ok. */
	private static function try_post( $url, array $args, &$code, &$note ) {
		$res = wp_remote_post( $url, $args );
		if ( is_wp_error( $res ) ) {
			$code = 0;
			$note = $res->get_error_message();
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 === $code && is_array( $json ) && ! empty( $json['ok'] ) ) {
			$note = 'ok';
		} elseif ( is_array( $json ) && ! empty( $json['why'] ) ) {
			$note = (string) $json['why'];
		} else {
			$note = 200 === $code ? 'the address did not return a WebQuick reply' : wp_strip_all_tags( substr( (string) wp_remote_retrieve_body( $res ), 0, 120 ) );
		}
		return $res;
	}

	/** Query-string form of a /wp-json/ address. */
	private static function alt_url( $url ) {
		$pos = strpos( $url, '/wp-json/' );
		if ( false === $pos ) {
			return '';
		}
		return substr( $url, 0, $pos ) . '/?rest_route=/' . substr( $url, $pos + 9 );
	}
}
