<?php
defined( 'ABSPATH' ) || exit;

/** Order button and price box for landing pages. Both read the flow, so a price is typed in one place only. */
class AmarCheckout_Parts {

	public static function init() {
		add_action( 'woocommerce_update_product', array( __CLASS__, 'product_saved' ) );
	}

	/** The chosen flow, or the one this step belongs to. */
	private static function flow( $id, $editing ) {
		$id = $id ? $id : (int) get_post_meta( (int) get_the_ID(), '_amarco_flow', true );
		if ( ! $id || 'amarco' !== get_post_type( $id ) ) {
			return null;
		}
		return $editing ? AmarCheckout_Flow::get( $id ) : AmarCheckout_Flow::live( $id );
	}

	/** Package number $n (1, 2, ...), or for 0 the one that is selected when the form opens. */
	private static function offer( $flow, $n ) {
		$all = AmarCheckout_Flow::offers( $flow );
		if ( $n ) {
			return isset( $all[ $n - 1 ] ) ? $all[ $n - 1 ] : null;
		}
		$usable = array_filter( $all, function ( $o ) { return $o['in_stock']; } );
		foreach ( $usable as $o ) {
			if ( $o['default'] ) {
				return $o;
			}
		}
		return $usable ? reset( $usable ) : ( $all ? reset( $all ) : null );
	}

	private static function digits( $text, $bangla ) {
		return $bangla ? strtr( $text, array_combine( range( 0, 9 ), array( '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ) ) ) : $text;
	}

	/** Words the text may contain: {price} {old} {save} {percent} {name}. */
	private static function words( $o ) {
		$now = $o ? (float) $o['amount'] : 0;
		$old = $o && '' !== (string) $o['compare'] && (float) $o['compare'] > $now ? (float) $o['compare'] : 0;
		return array(
			'{price}'   => $o ? AmarCheckout_Flow::money( $now ) : '',
			'{old}'     => $old ? AmarCheckout_Flow::money( $old ) : '',
			'{save}'    => $old ? AmarCheckout_Flow::money( $old - $now ) : '',
			'{percent}' => $old ? round( ( 1 - $now / $old ) * 100 ) . '%' : '',
			'{name}'    => $o ? $o['name'] : '',
		);
	}

	private static function fill( $text, $words, $bangla ) {
		foreach ( $words as $k => $v ) {
			// Without a value, also the dash or colon around the word goes.
			$text = '' === $v ? preg_replace( '/\s*[-–—:|]?\s*' . preg_quote( $k, '/' ) . '/u', '', $text ) : str_replace( $k, self::digits( $v, $bangla && '{name}' !== $k ), $text );
		}
		return trim( $text );
	}

	/** $icon is finished HTML from Elementor. */
	public static function button( $a, $icon = '', $editing = false ) {
		$flow = self::flow( $a['flow'], $editing );
		$o    = $flow ? self::offer( $flow, $a['pack'] ) : null;
		if ( ! $flow && current_user_can( AmarCheckout_Settings::CAP ) && $editing ) {
			return '<p style="padding:12px;border:1px dashed #b32d2e;color:#b32d2e">AmarCheckout: choose a flow.</p>';
		}
		wp_enqueue_style( 'amarco' );
		wp_enqueue_script( 'amarco' );
		$step = $flow ? AmarCheckout_Pages::get( $flow['id'], 'checkout' ) : null;
		$here = $step && (int) get_queried_object_id() === $step->ID;
		$href = $step && ! $here ? get_permalink( $step ) . '#order' : '#order';
		$text = self::fill( $a['text'], self::words( $o ), $a['bangla'] );
		$sub  = self::fill( $a['sub'], self::words( $o ), $a['bangla'] );
		return '<div class="amarco of-part of-go' . ( $a['fixed'] ? ' of-fixed' : '' ) . ( $a['pulse'] ? ' of-pulse' : '' ) . '"' . ( $flow ? ' style="' . esc_attr( AmarCheckout_Flow::style( $flow ) ) . '"' : '' ) . '><a class="of-btn" href="' . esc_url( $href ) . '"' . ( $a['pack'] ? ' data-pick="' . (int) ( $a['pack'] - 1 ) . '"' : '' ) . '><span class="of-go-t">' . $icon . '<span>' . esc_html( '' !== $text ? $text : 'অর্ডার করুন' ) . '</span></span>' . ( '' !== $sub ? '<small>' . esc_html( $sub ) . '</small>' : '' ) . '</a></div>';
	}

	public static function price( $a, $editing = false ) {
		$flow = self::flow( $a['flow'], $editing );
		$o    = $flow ? self::offer( $flow, $a['pack'] ) : null;
		if ( ! $o ) {
			return current_user_can( AmarCheckout_Settings::CAP ) ? '<p style="padding:12px;border:1px dashed #b32d2e;color:#b32d2e">AmarCheckout: ' . ( $flow ? 'this package has no usable product in the flow.' : 'choose a published flow.' ) . ' (only admins see this)</p>' : '';
		}
		wp_enqueue_style( 'amarco' );
		$w    = self::words( $o );
		$show = function ( $text ) use ( $w, $a ) { return esc_html( self::fill( $text, $w, $a['bangla'] ) ); };
		$out  = '' !== $a['before'] ? '<span class="of-pr-label">' . $show( $a['before'] ) . '</span>' : '';
		$out .= '<span class="of-pr-row">' . ( '' !== $w['{old}'] && $a['old'] ? '<del>' . $show( '{old}' ) . '</del>' : '' ) . '<strong>' . $show( '{price}' ) . '</strong></span>';
		$out .= '' !== $w['{old}'] && '' !== $a['save'] ? '<span class="of-pr-save">' . $show( $a['save'] ) . '</span>' : '';
		$out .= '' !== $a['after'] ? '<span class="of-pr-note">' . $show( $a['after'] ) . '</span>' : '';
		return '<div class="amarco of-part of-pr" style="' . esc_attr( AmarCheckout_Flow::style( $flow ) ) . '">' . $out . '</div>';
	}

	/* ---------- cached pages ---------- */

	/** A new price must reach pages that a cache plugin keeps, or customers would see the old one and get an error. */
	public static function fresh( $flow_id ) {
		global $wpdb;
		$ids = array( (int) get_post_meta( $flow_id, '_amarco_page_checkout', true ), (int) get_post_meta( $flow_id, '_amarco_page_thankyou', true ) );
		// Other pages with our widgets or shortcode for this flow.
		$ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND meta_value LIKE %s AND meta_value LIKE %s LIMIT 200", '%"amarco\\_%', '%"flow":"' . $wpdb->esc_like( (string) (int) $flow_id ) . '"%' ) ) );
		$ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post','amarco_step') AND post_content LIKE %s LIMIT 200", '%[amarcheckout id="' . (int) $flow_id . '"%' ) ) );
		foreach ( array_unique( array_filter( array_map( 'intval', $ids ) ) ) as $id ) {
			$url = get_permalink( $id );
			clean_post_cache( $id );
			do_action( 'litespeed_purge_post', $id );
			do_action( 'wpfc_clear_post_cache_by_id', $id );
			do_action( 'cache_enabler_clear_page_cache_by_post', $id );
			foreach ( array( 'rocket_clean_post' => $id, 'w3tc_flush_post' => $id, 'wp_cache_post_change' => $id, 'wpsc_delete_post_cache' => $id ) as $fn => $arg ) {
				if ( function_exists( $fn ) ) {
					$fn( $arg );
				}
			}
			if ( function_exists( 'sg_cachepress_purge_cache' ) && $url ) {
				sg_cachepress_purge_cache( $url );
			}
		}
	}

	/** Packages without an own price follow the product, so its pages go stale too. Only when staff saves it: orders also touch products. */
	public static function product_saved( $id ) {
		static $done = array();
		if ( isset( $done[ $id ] ) || ! is_admin() || ! current_user_can( 'edit_products' ) ) {
			return;
		}
		$done[ $id ] = 1;
		foreach ( get_posts( array( 'post_type' => 'amarco', 'post_status' => 'publish', 'numberposts' => 200 ) ) as $p ) {
			$f = AmarCheckout_Flow::get( $p->ID );
			if ( in_array( (int) $id, array_map( 'intval', array_merge( array_column( $f['offers'], 'product' ), array( $f['bump_product'] ) ) ), true ) ) {
				self::fresh( $p->ID );
			}
		}
	}
}
