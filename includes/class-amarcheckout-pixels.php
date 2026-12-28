<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tracking without another plugin: Meta Pixel with Conversions API, Google Analytics 4, Google Tag Manager and TikTok.
 * assets/track.js sends the browser's part. Meta gets the same events from this server too, with the same event ID,
 * so it counts each one once, also when the browser blocks the pixel.
 */
class AmarCheckout_Pixels {

	const HEALTH = 'amarco_capi';
	const NAMES  = array( 'view_item' => 'ViewContent', 'add_to_cart' => 'AddToCart', 'begin_checkout' => 'InitiateCheckout' );

	private static $added = array();

	public static function init() {
		add_action( 'amarco_capi', array( __CLASS__, 'send_purchase' ), 10, 2 ); // Also after the settings changed, for what is still queued.
		add_action( 'wp_ajax_amarco_pixel_test', array( __CLASS__, 'ajax_test' ) );
		if ( ! self::ids() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'scripts' ), 5 );
		add_action( 'wp_body_open', array( __CLASS__, 'gtm_frame' ), 1 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'added' ), 20, 4 );
		if ( self::has_api() ) {
			add_action( 'wp_ajax_amarco_event', array( __CLASS__, 'ajax_event' ) );
			add_action( 'wp_ajax_nopriv_amarco_event', array( __CLASS__, 'ajax_event' ) );
			add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'remember' ), 20 );
			add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'remember_block' ), 20 );
			add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status' ), 20, 4 );
		}
	}

	/** The IDs that are filled in. */
	public static function ids() {
		$s = AmarCheckout_Settings::get();
		return array_filter( array( 'fb' => $s['fb'], 'ga' => $s['ga'], 'gtm' => $s['gtm'], 'tt' => $s['tt'] ) );
	}

	public static function has_api() {
		return AmarCheckout_Settings::get( 'fb' ) && AmarCheckout_Settings::get( 'fb_token' );
	}

	/** ID of a product the way the catalogue of the shop knows it. */
	private static function product_id( $p ) {
		return 'sku' === AmarCheckout_Settings::get( 'fb_ids' ) && $p->get_sku() ? (string) $p->get_sku() : (string) $p->get_id();
	}

	private static function item( $p, $qty, $price, $name = '' ) {
		return array( 'id' => self::product_id( $p ), 'name' => '' !== $name ? $name : wp_strip_all_tags( $p->get_name() ), 'q' => (int) $qty, 'p' => round( (float) $price, 2 ) );
	}

	/** Package of a flow as one item. Used by the order form too. */
	public static function offer_item( $o ) {
		return self::item( $o['obj'], $o['qty'], $o['amount'] / max( 1, $o['qty'] ), $o['name'] );
	}

	/* ---------- in the page ---------- */

	public static function scripts() {
		$flow = AmarCheckout_Track::flow_id();
		$step = is_singular( AmarCheckout_Pages::TYPE );
		if ( is_preview() || isset( $_GET['elementor-preview'] ) || is_customize_preview() || ( ! $step && ! $flow && ! AmarCheckout_Settings::get( 'track_all' ) && ! self::own_order() ) || ! apply_filters( 'amarco_track_allowed', true ) ) { // phpcs:ignore
			return;
		}
		$data = self::ids() + array( 'cur' => get_woocommerce_currency(), 'ev' => array_values( array_filter( array( self::page_event( $flow ) ) ) ) );
		if ( self::has_api() ) {
			$data['api'] = admin_url( 'admin-ajax.php' );
		}
		wp_enqueue_script( 'amarco-track', AMARCHECKOUT_URL . 'assets/track.js', array(), AMARCHECKOUT_VERSION, array( 'strategy' => 'defer' ) );
		wp_add_inline_script( 'amarco-track', 'window.amarcoTrack=' . wp_json_encode( $data, JSON_HEX_TAG ) . ';', 'before' );
	}

	public static function gtm_frame() {
		if ( AmarCheckout_Settings::get( 'gtm' ) && wp_script_is( 'amarco-track', 'enqueued' ) ) {
			echo '<noscript><iframe src="' . esc_url( 'https://www.googletagmanager.com/ns.html?id=' . AmarCheckout_Settings::get( 'gtm' ) ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
		}
	}

	/** Order whose thank you page is open: our own step, or the page of WooCommerce. */
	private static function shown_order() {
		$order = AmarCheckout_Thankyou::current();
		if ( ! $order && is_order_received_page() ) {
			$order = wc_get_order( absint( get_query_var( 'order-received' ) ) );
			$key   = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore
			$order = $order instanceof WC_Order && hash_equals( $order->get_order_key(), $key ) ? $order : null;
		}
		return $order;
	}

	private static function own_order() {
		$order = self::shown_order();
		return $order && $order->get_meta( '_amarco_id' );
	}

	/** What opening this page means. The script gives it an event ID, because the page can come from a cache. */
	private static function page_event( $flow_id ) {
		$order = self::shown_order();
		if ( $order ) {
			if ( $order->get_meta( '_amarco_tracked' ) || $order->has_status( 'failed' ) ) { // A refresh must not count a second purchase.
				return null;
			}
			$order->update_meta_data( '_amarco_tracked', 1 );
			$order->save_meta_data();
			return array( 'n' => 'purchase', 'id' => 'order-' . $order->get_id(), 't' => (string) $order->get_id(), 'v' => (float) $order->get_total(), 'tax' => (float) $order->get_total_tax(), 'ship' => (float) $order->get_shipping_total(), 'code' => implode( ',', $order->get_coupon_codes() ), 'items' => self::order_items( $order ) );
		}
		if ( $flow_id ) {
			$flow   = AmarCheckout_Flow::live( $flow_id );
			$offers = $flow ? array_filter( AmarCheckout_Flow::offers( $flow ), function ( $o ) { return $o['in_stock']; } ) : array();
			$first  = array_filter( $offers, function ( $o ) { return $o['default']; } );
			$o      = $first ? reset( $first ) : reset( $offers );
			return $o ? array( 'n' => 'view_item', 'v' => (float) $o['amount'], 'items' => array( self::offer_item( $o ) ) ) : null;
		}
		if ( is_product() ) {
			$p = wc_get_product( get_queried_object_id() );
			return $p ? array( 'n' => 'view_item', 'v' => (float) wc_get_price_to_display( $p ), 'items' => array( self::item( $p, 1, wc_get_price_to_display( $p ) ) ) ) : null;
		}
		if ( ( is_cart() || is_checkout() ) && WC()->cart && ! WC()->cart->is_empty() && ! is_wc_endpoint_url() ) {
			$items = array();
			foreach ( WC()->cart->get_cart() as $c ) {
				$items[] = self::item( $c['data'], $c['quantity'], ( $c['line_total'] + $c['line_tax'] ) / max( 1, $c['quantity'] ) );
			}
			return array( 'n' => is_cart() ? 'view_cart' : 'begin_checkout', 'v' => round( array_sum( array_map( function ( $i ) { return $i['p'] * $i['q']; }, $items ) ), 2 ), 'items' => $items );
		}
		return null;
	}

	private static function order_items( $order ) {
		$out = array();
		foreach ( $order->get_items() as $i ) {
			$p     = $i->get_product();
			$price = ( (float) $i->get_total() + (float) $i->get_total_tax() ) / max( 1, $i->get_quantity() );
			$out[] = $p ? self::item( $p, $i->get_quantity(), $price, $i->get_name() ) : array( 'id' => (string) $i->get_product_id(), 'name' => $i->get_name(), 'q' => $i->get_quantity(), 'p' => round( $price, 2 ) );
		}
		return $out;
	}

	/** Every kind of "Add to cart" button ends here. A short cookie hands it to the script, also when pages are cached. */
	public static function added( $key, $product_id, $qty, $variation_id ) {
		$p = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $p || headers_sent() || ! AmarCheckout_Settings::get( 'track_all' ) || count( self::$added ) > 4 ) {
			return;
		}
		$price         = (float) wc_get_price_to_display( $p );
		self::$added[] = array( 'n' => 'add_to_cart', 'v' => round( $price * $qty, 2 ), 'items' => array( self::item( $p, $qty, $price, mb_substr( wp_strip_all_tags( $p->get_name() ), 0, 40 ) ) ) );
		setcookie( 'amarco_ev', rawurlencode( wp_json_encode( self::$added ) ), array( 'expires' => time() + 600, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => (string) COOKIE_DOMAIN, 'secure' => is_ssl(), 'samesite' => 'Lax' ) );
	}

	/* ---------- Meta Conversions API ---------- */

	private static function hash( $v ) {
		$v = mb_strtolower( trim( (string) $v ) );
		return '' === $v ? null : hash( 'sha256', $v );
	}

	private static function cookie( $k ) {
		$v = isset( $_COOKIE[ $k ] ) && is_string( $_COOKIE[ $k ] ) ? wp_unslash( $_COOKIE[ $k ] ) : ''; // phpcs:ignore
		return preg_match( '/^fb\.\d\.\d+\.[\w.-]{1,500}$/', $v ) ? $v : '';
	}

	/** Who is visiting now, in the words of Meta. */
	private static function visitor() {
		return array_filter( array(
			'client_ip_address' => WC_Geolocation::get_ip_address(),
			'client_user_agent' => mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), 0, 500 ),
			'fbp'               => self::cookie( '_fbp' ),
			'fbc'               => self::cookie( '_fbc' ),
		) );
	}

	/** Meta wants the number with its country code and without a plus sign. */
	private static function phone( $phone, $country ) {
		$n    = preg_replace( '/\D/', '', $phone );
		$code = preg_replace( '/\D/', '', (string) WC()->countries->get_country_calling_code( $country ) );
		return '' !== $n && '0' === $n[0] && 0 !== strpos( $n, '00' ) ? $code . ltrim( $n, '0' ) : ltrim( $n, '0' );
	}

	private static function custom( $items, $value ) {
		return array(
			'currency'     => get_woocommerce_currency(),
			'value'        => $value,
			'content_type' => 'product',
			'content_ids'  => array_column( $items, 'id' ),
			'contents'     => array_map( function ( $i ) { return array( 'id' => $i['id'], 'quantity' => $i['q'], 'item_price' => $i['p'] ); }, $items ),
			'num_items'    => array_sum( array_column( $items, 'q' ) ),
		);
	}

	/** Sends events. With $wait it returns true or what went wrong. */
	private static function post( $events, $wait ) {
		$s    = AmarCheckout_Settings::get();
		$body = array( 'data' => wp_json_encode( $events ), 'access_token' => $s['fb_token'] );
		if ( '' !== $s['fb_test'] ) {
			$body['test_event_code'] = $s['fb_test'];
		}
		$url = 'https://graph.facebook.com/' . apply_filters( 'amarco_meta_api_version', 'v25.0' ) . '/' . $s['fb'] . '/events';
		$r   = wp_safe_remote_post( $url, array( 'timeout' => $wait ? 15 : 2, 'blocking' => $wait, 'redirection' => 0, 'body' => $body ) );
		if ( ! $wait ) {
			return true;
		}
		if ( is_wp_error( $r ) ) {
			return 'Meta did not answer: ' . $r->get_error_message();
		}
		$d = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( 200 === wp_remote_retrieve_response_code( $r ) && ! empty( $d['events_received'] ) ) {
			return true;
		}
		$why = $d['error']['error_user_msg'] ?? ( $d['error']['message'] ?? 'error ' . wp_remote_retrieve_response_code( $r ) );
		return 'Meta refused it: ' . mb_substr( str_replace( $s['fb_token'], '...', wp_strip_all_tags( is_string( $why ) ? $why : '' ) ), 0, 300 );
	}

	/** View, cart and checkout events of a browser. Purchases never come from here. */
	public static function ajax_event() {
		nocache_headers();
		$name  = isset( $_POST['n'] ) && is_string( $_POST['n'] ) ? $_POST['n'] : ''; // phpcs:ignore
		$id    = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? $_POST['id'] : ''; // phpcs:ignore
		$url   = isset( $_POST['url'] ) && is_string( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : ''; // phpcs:ignore
		$items = isset( $_POST['items'] ) && is_string( $_POST['items'] ) ? json_decode( wp_unslash( $_POST['items'] ), true ) : null; // phpcs:ignore
		if ( ! isset( self::NAMES[ $name ] ) || ! preg_match( '/^[a-z0-9-]{8,60}$/', $id ) || ! is_array( $items ) || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) || AmarCheckout_Guard::full( 'event', 200 ) ) {
			wp_send_json_error();
		}
		AmarCheckout_Guard::hit( 'event', 10 * MINUTE_IN_SECONDS );
		$clean = array();
		foreach ( array_slice( $items, 0, 20 ) as $i ) {
			if ( is_array( $i ) && is_scalar( $i['id'] ?? null ) ) {
				$clean[] = array( 'id' => mb_substr( sanitize_text_field( (string) $i['id'] ), 0, 100 ), 'q' => max( 1, min( 1000, (int) ( $i['q'] ?? 1 ) ) ), 'p' => max( 0, (float) ( $i['p'] ?? 0 ) ) );
			}
		}
		self::post( array( array(
			'event_name'       => self::NAMES[ $name ],
			'event_time'       => time(),
			'event_id'         => $id,
			'action_source'    => 'website',
			'event_source_url' => $url,
			'user_data'        => self::visitor(),
			'custom_data'      => self::custom( $clean, round( array_sum( array_map( function ( $i ) { return $i['p'] * $i['q']; }, $clean ) ), 2 ) ),
		) ), false );
		wp_send_json_success();
	}

	/** Keeps on the order what only this request knows. The purchase is sent a little later. */
	public static function remember( $order, $by_phone = false ) {
		if ( ! $order instanceof WC_Order || ! self::has_api() || ( ! AmarCheckout_Settings::get( 'track_all' ) && ! $order->get_meta( '_amarco_id' ) ) ) {
			return;
		}
		$ref = wp_get_raw_referer();
		// Staff who confirm by phone are not the visitor: their address and browser say nothing about the customer.
		$order->update_meta_data( '_amarco_meta', true === $by_phone ? array( 'phone' => 1 ) : array( 'who' => self::visitor(), 'url' => $ref ? esc_url_raw( strtok( $ref, '#' ) ) : home_url( '/' ) ) );
	}

	public static function remember_block( $order ) {
		self::remember( $order );
	}

	/** An order counts when it was accepted: placed for cash on delivery, paid for online payment. */
	public static function status( $id, $from, $to, $order ) {
		if ( ! in_array( $to, array( 'processing', 'on-hold', 'completed' ), true ) || ! $order->get_meta( '_amarco_meta' ) || $order->get_meta( '_amarco_capi' ) ) {
			return;
		}
		$order->update_meta_data( '_amarco_capi', 'queued' );
		$order->save_meta_data();
		$flow = (int) $order->get_meta( '_amarco_id' );
		// With an upsell the total may still grow for a few minutes.
		self::queue( $id, 1, $flow && AmarCheckout_Flow::extra( AmarCheckout_Flow::get( $flow ), 'up' ) ? 10 * MINUTE_IN_SECONDS : 0 );
	}

	private static function queue( $id, $try, $wait ) {
		if ( $wait ) {
			as_schedule_single_action( time() + $wait, 'amarco_capi', array( $id, $try ), 'amarcheckout' );
		} else {
			as_enqueue_async_action( 'amarco_capi', array( $id, $try ), 'amarcheckout' );
		}
	}

	public static function send_purchase( $id, $try = 1 ) {
		$order = wc_get_order( $id );
		$keep  = $order ? $order->get_meta( '_amarco_meta' ) : null;
		if ( ! is_array( $keep ) || 'sent' === $order->get_meta( '_amarco_capi' ) || ! self::has_api() ) {
			return;
		}
		$who = ( $keep['who'] ?? array() ) + array_filter( array(
			'ph'      => self::hash( self::phone( $order->get_billing_phone(), $order->get_billing_country() ) ),
			'em'      => self::hash( $order->get_billing_email() ),
			'fn'      => self::hash( $order->get_billing_first_name() ),
			'ln'      => self::hash( $order->get_billing_last_name() ),
			'ct'      => self::hash( preg_replace( '/[\s\p{P}]/u', '', $order->get_billing_city() ) ),
			'country' => self::hash( $order->get_billing_country() ),
		) );
		$event = array(
			'event_name'    => 'Purchase',
			'event_time'    => $order->get_date_created()->getTimestamp(),
			'event_id'      => 'order-' . $order->get_id(),
			'action_source' => empty( $keep['phone'] ) ? 'website' : 'phone_call',
			'user_data'     => $who,
			'custom_data'   => array( 'currency' => $order->get_currency(), 'order_id' => (string) $order->get_order_number() ) + self::custom( self::order_items( $order ), (float) $order->get_total() ),
		);
		if ( ! empty( $keep['url'] ) ) {
			$event['event_source_url'] = $keep['url'];
		}
		$ok = self::post( array( $event ), true );
		update_option( self::HEALTH, array( 'time' => time(), 'order' => $order->get_id(), 'ok' => true === $ok ? 1 : 0, 'text' => true === $ok ? '' : $ok ), false );
		if ( true === $ok ) {
			$order->update_meta_data( '_amarco_capi', 'sent' );
			$order->save_meta_data();
		} elseif ( $try < 4 ) {
			self::queue( $id, $try + 1, $try * $try * 10 * MINUTE_IN_SECONDS );
		} else {
			wc_get_logger()->warning( 'Purchase of order ' . $id . ' was not sent to Meta. ' . $ok, array( 'source' => 'amarcheckout' ) );
		}
	}

	/* ---------- settings ---------- */

	public static function ajax_test() {
		check_ajax_referer( 'amarco_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed.' ) );
		}
		if ( ! self::has_api() ) {
			wp_send_json_error( array( 'message' => 'Save a Pixel ID and an access token first.' ) );
		}
		if ( '' === AmarCheckout_Settings::get( 'fb_test' ) ) {
			wp_send_json_error( array( 'message' => 'Save a test event code first. Without it the test would count as a real event.' ) );
		}
		$ok = self::post( array( array( 'event_name' => 'PageView', 'event_time' => time(), 'event_id' => 'test-' . time(), 'action_source' => 'website', 'event_source_url' => home_url( '/' ), 'user_data' => self::visitor() ) ), true );
		if ( true === $ok ) {
			wp_send_json_success( array( 'message' => 'Meta received it. Look under Test events in Events Manager.' ) );
		}
		wp_send_json_error( array( 'message' => $ok ) );
	}

	public static function save( $s, $in ) {
		$s['fb']        = preg_replace( '/\D/', '', $in['fb'] ?? '' );
		$token          = preg_replace( '/[^A-Za-z0-9_|-]/', '', $in['fb_token'] ?? '' );
		$s['fb_token']  = empty( $in['fb_notoken'] ) ? ( '' !== $token ? $token : $s['fb_token'] ) : '';
		$s['fb_test']   = preg_replace( '/[^A-Za-z0-9]/', '', $in['fb_test'] ?? '' );
		$s['fb_ids']    = 'sku' === ( $in['fb_ids'] ?? '' ) ? 'sku' : 'id';
		$ga             = strtoupper( trim( $in['ga'] ?? '' ) );
		$s['ga']        = preg_match( '/^(G|AW|GT)-[A-Z0-9-]+$/', $ga ) ? $ga : '';
		$gtm            = strtoupper( trim( $in['gtm'] ?? '' ) );
		$s['gtm']       = preg_match( '/^GTM-[A-Z0-9]+$/', $gtm ) ? $gtm : '';
		$tt             = strtoupper( trim( $in['tt'] ?? '' ) );
		$s['tt']        = preg_match( '/^[A-Z0-9]{10,40}$/', $tt ) ? $tt : '';
		$s['track_all'] = empty( $in['track_all'] ) ? 0 : 1;
		return $s;
	}

	private static function text( $k, $label, $value, $hint, $help, $attr = '' ) {
		echo '<div class="ac-f"><label for="ac-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label><input type="text" id="ac-' . esc_attr( $k ) . '" name="set[' . esc_attr( $k ) . ']" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $hint ) . '" spellcheck="false" autocomplete="off" ' . $attr . '><small>' . wp_kses( $help, array( 'b' => array() ) ) . '</small></div>'; // phpcs:ignore
	}

	/** Fields of the Tracking screen. $switch draws an on/off setting. */
	public static function panel( $s, $switch ) {
		$found = AmarCheckout_Track::found();
		if ( $found ) {
			$both = (bool) self::ids();
			echo '<div class="ac-f"><div class="ac-note' . ( $both ? '' : ' ok' ) . '">Found on this site: ' . esc_html( implode( ', ', $found ) ) . '. ' . ( $both ? 'Use one or the other. When both have the same pixel or tag, every purchase counts twice.' : 'You can keep using it and leave the fields below empty, or fill them in and turn that plugin off.' ) . '</div></div>';
		}
		$switch( 'track_all', 'Track the whole shop', 'On: also product pages, Add to cart, the cart, the normal WooCommerce checkout and its orders. Off: only your flows.' );
		AmarCheckout_Settings::split( 'Meta (Facebook and Instagram)', (bool) $s['fb'] );
		self::text( 'fb', 'Pixel ID', $s['fb'], '123456789012345', 'Sends PageView, ViewContent, AddToCart, InitiateCheckout and Purchase.', 'inputmode="numeric"' );
		echo '<div class="ac-f"><label for="ac-fb_token">Conversions API access token</label><input type="password" id="ac-fb_token" name="set[fb_token]" value="" autocomplete="new-password" placeholder="' . ( $s['fb_token'] ? 'A token is saved. Type a new one to replace it.' : '' ) . '"><small>Your server then sends the same events too, so purchases arrive even when the browser blocks the pixel. Make the token in Events Manager, Settings, Conversions API. Meta counts each event once.</small></div>';
		if ( $s['fb_token'] ) {
			echo '<div class="ac-f ac-f-switch"><label class="ac-switch"><input type="checkbox" name="set[fb_notoken]" value="1"><i></i><span>Remove the saved token</span></label></div>';
			$h = get_option( self::HEALTH );
			if ( is_array( $h ) ) {
				echo '<div class="ac-f"><div class="ac-note' . ( $h['ok'] ? ' ok' : '' ) . '">' . esc_html( ( $h['ok'] ? 'Last purchase sent to Meta: order ' . $h['order'] : 'The purchase of order ' . $h['order'] . ' could not be sent. ' . $h['text'] ) . ', ' . human_time_diff( $h['time'] ) . ' ago.' ) . '</div></div>';
			}
		}
		echo '<div class="ac-f"><label for="ac-fb_test">Test event code</label><div class="ac-slugrow"><input type="text" id="ac-fb_test" name="set[fb_test]" value="' . esc_attr( $s['fb_test'] ) . '" placeholder="TEST12345" spellcheck="false" autocomplete="off"><button type="button" class="ac-btn ac-pixeltest">Send a test</button></div><small class="ac-pixelresult" role="status"></small><small>' . ( $s['fb_test'] ? '<b>Empty this when you are done.</b> While it is filled in, server events only show up under Test events.' : 'Only for testing. From Events Manager, Test events.' ) . '</small></div>';
		echo '<div class="ac-f"><label for="ac-fb_ids">Product ID in your catalogue</label><select id="ac-fb_ids" name="set[fb_ids]"><option value="id">WooCommerce product ID</option><option value="sku" ' . selected( $s['fb_ids'], 'sku', false ) . '>SKU</option></select><small>Must be the same as in your Meta, Google or TikTok catalogue, for catalogue ads.</small></div>';
		AmarCheckout_Settings::split( 'Google', $s['gtm'] || $s['ga'] );
		self::text( 'gtm', 'Tag Manager container ID', $s['gtm'], 'GTM-XXXXXXX', 'Loads your container and fills the data layer with view_item, add_to_cart, view_cart, begin_checkout and purchase, in the format of Google Analytics 4.' );
		self::text( 'ga', 'Google tag ID', $s['ga'], 'G-XXXXXXX', 'Sends the same events straight to Google Analytics. Leave it empty when your Tag Manager container already has a Google Analytics tag.' );
		AmarCheckout_Settings::split( 'TikTok', (bool) $s['tt'] );
		self::text( 'tt', 'Pixel ID', $s['tt'], 'CXXXXXXXXXXXXXXXXXXX', 'Sends ViewContent, AddToCart, InitiateCheckout and CompletePayment.' );
		AmarCheckout_Settings::split( 'Other tracking plugins' );
	}
}
