<?php
defined( 'ABSPATH' ) || exit;

/**
 * What became of the orders. One small row per order of a flow, kept equal to WooCommerce,
 * so reports show real sales and stay fast with many orders.
 */
class AmarCheckout_Sales {

	const DONE = 'amarco_sales'; // 'yes' when the orders from before this table are in it.

	public static function init() {
		add_action( 'woocommerce_new_order', array( __CLASS__, 'changed' ), 50 );
		add_action( 'woocommerce_update_order', array( __CLASS__, 'changed' ), 50 );
		add_action( 'woocommerce_untrash_order', array( __CLASS__, 'changed' ), 50 );
		add_action( 'woocommerce_trash_order', array( __CLASS__, 'gone' ) );
		add_action( 'woocommerce_delete_order', array( __CLASS__, 'gone' ) );
		add_action( 'amarco_backfill', array( __CLASS__, 'backfill' ) );
		add_action( 'admin_init', array( __CLASS__, 'start' ), 20 );
	}

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'amarco_orders';
	}

	public static function sql() {
		return 'CREATE TABLE ' . self::table() . " (
			order_id bigint(20) unsigned NOT NULL,
			flow_id bigint(20) unsigned NOT NULL,
			day date NOT NULL,
			state varchar(12) NOT NULL,
			total double NOT NULL DEFAULT 0,
			source varchar(190) NOT NULL DEFAULT '',
			campaign varchar(190) NOT NULL DEFAULT '',
			PRIMARY KEY  (order_id),
			KEY day (day),
			KEY flow_day (flow_id,day)
		)";
	}

	/** Courier plugins add their own statuses, such as "delivered" or "returned". */
	public static function state( $status ) {
		$out = 'open';
		foreach ( array( 'returned' => '/return|refund/', 'cancelled' => '/cancel|fail|reject/', 'delivered' => '/completed|delivered/' ) as $k => $like ) {
			if ( preg_match( $like, $status ) ) {
				$out = $k;
				break;
			}
		}
		return apply_filters( 'amarco_order_state', $out, $status );
	}

	public static function changed( $id ) {
		$order = wc_get_order( $id );
		if ( $order instanceof WC_Order && $order->get_meta( '_amarco_id' ) ) {
			self::keep( $order );
		}
	}

	private static function keep( $order ) {
		global $wpdb;
		if ( in_array( $order->get_status(), array( 'trash', 'auto-draft', 'checkout-draft' ), true ) || ! $order->get_date_created() ) {
			return;
		}
		$state = self::state( $order->get_status() );
		$quiet = $wpdb->suppress_errors(); // The table may not exist yet, right after an update. The backfill catches up.
		$wpdb->replace( self::table(), array(
			'order_id' => $order->get_id(),
			'flow_id'  => (int) $order->get_meta( '_amarco_id' ),
			'day'      => $order->get_date_created()->date( 'Y-m-d' ),
			'state'    => $state,
			// A returned order keeps its value, to show what was lost. It never counts as a sale.
			'total'    => (float) $order->get_total() - ( 'returned' === $state ? 0 : (float) $order->get_total_refunded() ),
			'source'   => mb_substr( (string) $order->get_meta( '_wc_order_attribution_utm_source' ), 0, 190 ),
			'campaign' => mb_substr( (string) $order->get_meta( '_wc_order_attribution_utm_campaign' ), 0, 190 ),
		) );
		$wpdb->suppress_errors( $quiet );
	}

	public static function gone( $id ) {
		global $wpdb;
		$quiet = $wpdb->suppress_errors();
		$wpdb->delete( self::table(), array( 'order_id' => $id ) );
		$wpdb->suppress_errors( $quiet );
	}

	/* ---------- orders from before ---------- */

	public static function ready() {
		return 'yes' === get_option( self::DONE );
	}

	public static function start() {
		if ( ! wp_doing_ajax() && ! self::ready() && function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( 'amarco_backfill' ) ) {
			as_enqueue_async_action( 'amarco_backfill', array( 1 ), 'amarcheckout' );
		}
	}

	public static function backfill( $page ) {
		$orders = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 100, 'paged' => max( 1, (int) $page ), 'orderby' => 'ID', 'order' => 'ASC', 'status' => array_keys( wc_get_order_statuses() ), 'meta_key' => '_amarco_id', 'meta_compare' => 'EXISTS' ) ); // phpcs:ignore
		foreach ( $orders as $o ) {
			self::keep( $o );
		}
		if ( count( $orders ) < 100 ) {
			update_option( self::DONE, 'yes', true );
		} else {
			as_enqueue_async_action( 'amarco_backfill', array( $page + 1 ), 'amarcheckout' );
		}
	}

	/* ---------- numbers ---------- */

	private static function where( $from, $to, $flow ) {
		global $wpdb;
		return $wpdb->prepare( 'day BETWEEN %s AND %s', $from ? $from : '1970-01-01', $to ? $to : '9999-12-31' ) . ( $flow ? $wpdb->prepare( ' AND flow_id=%d', $flow ) : '' );
	}

	/** Sales are orders that were neither cancelled nor returned. */
	public static function by_day( $from, $to, $flow = 0 ) {
		global $wpdb;
		return array_map( 'floatval', array_column( $wpdb->get_results( 'SELECT day, SUM(total) v FROM ' . self::table() . ' WHERE ' . self::where( $from, $to, $flow ) . " AND state IN ('open','delivered') GROUP BY day" ), 'v', 'day' ) );
	}

	/** flow => sales, or null while old orders are still being read. */
	public static function by_flow( $days = 0 ) {
		global $wpdb;
		static $keep = array();
		if ( ! self::ready() ) {
			return null;
		}
		if ( ! isset( $keep[ $days ] ) ) {
			$keep[ $days ] = array_map( 'floatval', array_column( $wpdb->get_results( 'SELECT flow_id, SUM(total) v FROM ' . self::table() . ' WHERE ' . self::where( $days ? wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS ) : '', '', 0 ) . " AND state IN ('open','delivered') GROUP BY flow_id" ), 'v', 'flow_id' ) );
		}
		return $keep[ $days ];
	}

	public static function states( $from, $flow ) {
		global $wpdb;
		$out = array_fill_keys( array( 'open', 'delivered', 'cancelled', 'returned' ), array( 0, 0.0 ) );
		foreach ( $wpdb->get_results( 'SELECT state, COUNT(*) n, SUM(total) v FROM ' . self::table() . ' WHERE ' . self::where( $from, '', $flow ) . ' GROUP BY state' ) as $r ) {
			$out[ $r->state ] = array( (int) $r->n, (float) $r->v );
		}
		return $out;
	}

	public static function campaigns( $from, $flow ) {
		global $wpdb;
		return $wpdb->get_results( 'SELECT source, campaign, COUNT(*) n, SUM(state=\'open\') o, SUM(state=\'delivered\') d, SUM(state IN (\'cancelled\',\'returned\')) x, SUM(IF(state IN (\'open\',\'delivered\'),total,0)) v FROM ' . self::table() . ' WHERE ' . self::where( $from, '', $flow ) . ' GROUP BY source, campaign ORDER BY v DESC, n DESC LIMIT 50' );
	}
}
