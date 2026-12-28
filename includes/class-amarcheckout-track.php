<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lets tracking plugins (Pixel Cat, PixelYourSite, Facebook for WooCommerce, GTM4WP and others) see the order form
 * as the WooCommerce checkout with the preselected package in the cart. They ask WooCommerce, not this plugin.
 *
 * Only while the plugins do their work: in between, and at the end, the page is a normal page with the visitor's own
 * cart again. So page caches keep storing it, and nothing is ever written to the visitor's session.
 */
class AmarCheckout_Track {

	private static $on    = false;
	private static $pause = false;
	private static $ours  = null;
	private static $saved = null;
	private static $had   = array();

	public static function init() {
		if ( AmarCheckout_Settings::get( 'track' ) ) {
			add_action( 'wp', array( __CLASS__, 'start' ), 3 );
		}
	}

	/** Flow whose form is on the page that is being opened, or 0. */
	private static function flow_id() {
		$id = get_queried_object_id();
		if ( AmarCheckout_Pages::TYPE === get_post_type( $id ) ) {
			return 'checkout' === get_post_meta( $id, '_amarco_kind', true ) ? (int) get_post_meta( $id, '_amarco_flow', true ) : 0;
		}
		if ( preg_match( '/\[amarcheckout\s[^\]]*id=["\']?(\d+)/', (string) get_post_field( 'post_content', $id ), $m ) ) {
			return (int) $m[1];
		}
		$design = (string) get_post_meta( $id, '_elementor_data', true );
		if ( false !== strpos( $design, '"amarco_checkout"' ) && preg_match( '/"flow":"(\d+)"/', $design, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	public static function start() {
		if ( is_admin() || ! is_singular() || is_preview() || isset( $_GET['elementor-preview'] ) || is_checkout() || ! WC()->cart ) { // phpcs:ignore
			return;
		}
		$id   = self::flow_id();
		$flow = $id ? AmarCheckout_Flow::live( $id ) : null;
		$cart = $flow ? self::cart( $flow ) : null;
		if ( ! $cart ) {
			return;
		}
		self::$ours = $cart;
		add_filter( 'woocommerce_is_checkout', function ( $yes ) { return self::$on ? true : $yes; } );
		foreach ( array( 'template_redirect', 'wp_head', 'wp_footer' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on' ), -9999 );
			add_action( $hook, array( __CLASS__, 'off' ), 9999 );
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'before_scripts' ), -9999 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'no_woo_scripts' ), 9999 );
		add_action( 'wp_footer', array( __CLASS__, 'form_hooks' ), 1 );
		add_action( 'shutdown', array( __CLASS__, 'off' ), -9999 ); // Also when a page ends early.
		// With a cart, WooCommerce has the browser fetch its own cart and checkout scripts in advance: 45 files that this
		// form never uses. So it looks at the visitor's real cart for that one question.
		add_filter( 'wp_resource_hints', function ( $urls ) {
			if ( self::$on ) {
				self::off();
				self::$pause = true;
			}
			return $urls;
		}, 9 );
		add_filter( 'wp_resource_hints', function ( $urls ) {
			if ( self::$pause ) {
				self::$pause = false;
				self::on();
			}
			return $urls;
		}, 11 );
	}

	public static function on() {
		if ( ! self::$on && WC()->cart ) {
			self::$on    = true;
			self::$saved = WC()->cart;
			WC()->cart   = self::$ours;
		}
	}

	public static function off() {
		if ( self::$on ) {
			self::$on    = false;
			WC()->cart   = self::$saved;
			self::$saved = null;
		}
	}

	private static function cart( $flow ) {
		$offers = array_filter( AmarCheckout_Flow::offers( $flow ), function ( $o ) { return $o['in_stock']; } );
		if ( ! $offers ) {
			return null;
		}
		$pick = array_filter( $offers, function ( $o ) { return $o['default']; } );
		$pick = $pick ? $pick : array_slice( $offers, 0, 1, true );
		$pick = 'multi' === $flow['mode'] ? $pick : array_slice( $pick, 0, 1, true );
		require_once AMARCHECKOUT_DIR . 'includes/class-amarcheckout-track-cart.php';
		return new AmarCheckout_Track_Cart( $pick );
	}

	/** WooCommerce adds its own checkout scripts to a checkout page. This form does not use them. */
	private static function woo_scripts() {
		return array( 'wc-checkout', 'wc-country-select', 'wc-address-i18n', 'selectWoo', 'select2', 'wc-password-strength-meter' );
	}

	public static function before_scripts() {
		self::$had = array_filter( self::woo_scripts(), function ( $h ) { return wp_script_is( $h, 'enqueued' ); } );
	}

	public static function no_woo_scripts() {
		foreach ( array_diff( self::woo_scripts(), self::$had ) as $h ) {
			wp_dequeue_script( $h );
		}
		if ( ! in_array( 'select2', self::$had, true ) ) {
			wp_dequeue_style( 'select2' );
		}
	}

	/** Some plugins wait for WooCommerce's checkout form. Only their scripts are printed, no second form or login box. */
	public static function form_hooks() {
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_output_all_notices', 10 );
		$level = ob_get_level();
		ob_start();
		try {
			do_action( 'woocommerce_before_checkout_form', WC()->checkout() );
			do_action( 'woocommerce_after_checkout_form', WC()->checkout() );
		} catch ( Throwable $e ) { // Another plugin's fault must not take the order form down.
			wc_get_logger()->warning( 'Tracking hook: ' . $e->getMessage(), array( 'source' => 'amarcheckout' ) );
		}
		$html = '';
		while ( ob_get_level() > $level ) {
			$html = ob_get_clean() . $html;
		}
		if ( preg_match_all( '#<(script|noscript)\b[^>]*>.*?</\1>#is', $html, $m ) ) {
			echo implode( "\n", $m[0] ); // phpcs:ignore
		}
	}

	/** Active tracking plugins on this site, by name. */
	public static function found() {
		$known = array(
			'pixelyoursite-pro/'                      => 'PixelYourSite Pro',
			'pixelyoursite/'                          => 'PixelYourSite',
			'facebook-conversion-pixel'               => 'Pixel Cat',
			'facebook-for-woocommerce/'               => 'Facebook for WooCommerce',
			'official-facebook-pixel/'                => 'Meta pixel for WordPress',
			'woocommerce-google-adwords-conversion-tracking-tag/' => 'Pixel Manager',
			'duracelltomi-google-tag-manager/'        => 'GTM4WP',
			'woocommerce-google-analytics-integration/' => 'Google Analytics for WooCommerce',
			'google-listings-and-ads/'                => 'Google for WooCommerce',
			'google-site-kit/'                        => 'Site Kit by Google',
			'tiktok-for-business/'                    => 'TikTok',
		);
		$out = array();
		$all = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		foreach ( $all as $p ) {
			foreach ( $known as $k => $name ) {
				if ( 0 === strpos( $p, $k ) ) {
					$out[ $name ] = $name;
				}
			}
		}
		return array_values( $out );
	}
}
