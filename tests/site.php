<?php
// Prepares and inspects the test site: php site.php <wordpress folder> <command> [json]
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
list( , $root, $do ) = $argv;
$in                   = json_decode( $argv[3] ?? '{}', true );
$_SERVER['HTTP_HOST'] = 'localhost:8099';

if ( 'install' === $do ) {
	mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
	$db = new mysqli( getenv( 'DB_HOST' ), getenv( 'DB_USER' ), getenv( 'DB_PASS' ) );
	$n  = preg_replace( '/\W/', '', getenv( 'DB_NAME' ) );
	$db->query( "DROP DATABASE IF EXISTS `$n`" );
	$db->query( "CREATE DATABASE `$n` CHARACTER SET utf8mb4" );
	define( 'WP_INSTALLING', true );
	require $root . '/wp-load.php';
	require ABSPATH . 'wp-admin/includes/upgrade.php';
	wp_install( 'Test', 'admin', 'admin@example.test', true, '', bin2hex( random_bytes( 12 ) ) );
	exit;
}
require $root . '/wp-load.php';
wp_set_current_user( 1 );

if ( 'activate' === $do ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	foreach ( array( 'woocommerce/woocommerce.php', 'amarcheckout/amarcheckout.php' ) as $p ) {
		$r = activate_plugin( $p );
		if ( is_wp_error( $r ) ) {
			fwrite( STDERR, $p . ': ' . $r->get_error_message() . "\n" );
			exit( 1 );
		}
	}
	exit;
}

/** Settings every test starts from. */
function amarco_test_flow( $change ) {
	$ids = get_option( 'amarco_test_ids' );
	return array_merge( array(
		'mode' => 'single', 'qty' => 1, 'images' => 1, 'summary' => 1, 'btn_total' => 1, 'bd_phone' => 1, 'capture' => 1, 'own_ship' => 1,
		'coupon_on' => 1, 'ty_on' => 1, 'ty_sum' => 1, 'ty_info' => 1, 'deal_on' => 1, 'deal_note' => 1, 'deal_coupon' => 1,
		'bump_on' => 1, 'bump_product' => $ids['c'], 'up_on' => 0, 'up_product' => $ids['c'], 'gateways' => array( 'cod' ),
		'offers'   => array( array( 'product' => $ids['a'], 'label' => 'Pack A', 'default' => 1 ), array( 'product' => $ids['b'], 'label' => 'Pack B' ) ),
		'shipping' => array( array( 'label' => 'Dhaka', 'cost' => 70, 'default' => 1 ), array( 'label' => 'Outside', 'cost' => 130 ) ),
		'fields'   => array(
			array( 'key' => 'name', 'label' => 'Name', 'on' => 1, 'req' => 1 ),
			array( 'key' => 'phone', 'label' => 'Phone' ),
			array( 'key' => 'address', 'label' => 'Address', 'on' => 1, 'req' => 1 ),
			array( 'key' => 'c_slot0001', 'id' => 'slot', 'type' => 'radio', 'label' => 'Slot', 'on' => 1, 'options' => "Morning\nEvening", 'def' => 'Morning' ),
			array( 'key' => 'c_secret01', 'id' => 'source', 'type' => 'hidden', 'label' => 'Source', 'on' => 1, 'def' => 'hidden-value-x' ),
		),
	), $change );
}

switch ( $do ) {
	case 'seed':
		foreach ( array( 'woocommerce_default_country' => 'BD:BD-13', 'woocommerce_currency' => 'BDT', 'woocommerce_price_num_decimals' => 0, 'woocommerce_coming_soon' => 'no', 'permalink_structure' => '/%postname%/', 'amarco_settings' => array( 'max_orders' => 0 ) ) as $k => $v ) {
			update_option( $k, $v );
		}
		WC_Install::create_pages();
		$ids = array();
		foreach ( array( 'a' => 500, 'b' => 900, 'c' => 200 ) as $k => $price ) {
			$p = new WC_Product_Simple();
			$p->set_name( 'Product ' . strtoupper( $k ) );
			$p->set_regular_price( $price );
			$ids[ $k ] = $p->save();
		}
		$c = new WC_Coupon();
		$c->set_code( 'ten' );
		$c->set_discount_type( 'percent' );
		$c->set_amount( 10 );
		$c->save();
		$ids['flow'] = wp_insert_post( array( 'post_type' => 'amarco', 'post_status' => 'publish', 'post_title' => 'Test' ) );
		update_option( 'amarco_test_ids', $ids );
		update_post_meta( $ids['flow'], '_amarco', wp_slash( AmarCheckout_Flow::sanitize( amarco_test_flow( array() ) ) ) );
		AmarCheckout_Pages::create( $ids['flow'], 'checkout' );
		AmarCheckout_Pages::create( $ids['flow'], 'thankyou' );
		flush_rewrite_rules();
		break;

	case 'flow': // Back to the starting settings, plus the given changes.
		$ids = get_option( 'amarco_test_ids' );
		update_post_meta( $ids['flow'], '_amarco', wp_slash( AmarCheckout_Flow::sanitize( amarco_test_flow( $in ) ) ) );
		echo wp_json_encode( array( 'flow' => $ids['flow'], 'url' => get_permalink( AmarCheckout_Pages::get( $ids['flow'], 'checkout' ) ) ) );
		break;

	case 'order':
		$all = wc_get_orders( array( 'limit' => 1, 'orderby' => 'id', 'order' => 'DESC' ) );
		$o   = $all ? $all[0] : null;
		echo wp_json_encode( ! $o ? null : array(
			'id' => $o->get_id(), 'status' => $o->get_status(), 'total' => (float) $o->get_total(), 'phone' => $o->get_billing_phone(), 'coupon' => (float) $o->get_discount_total(),
			'deal' => array_sum( array_map( function ( $f ) { return (float) $f->get_total(); }, $o->get_items( 'fee' ) ) ), 'items' => count( $o->get_items() ),
			'slot' => $o->get_meta( '_amarco_f_slot' ), 'source' => $o->get_meta( '_amarco_f_source' ),
		) );
		break;

	case 'settings': // Plugin settings, on top of the defaults.
		update_option( 'amarco_settings', $in + array( 'max_orders' => 0 ) );
		break;

	case 'queue': // Runs what WooCommerce does in the background.
		foreach ( as_get_scheduled_actions( array( 'group' => 'amarcheckout', 'status' => 'pending', 'per_page' => 50 ), 'ids' ) as $a ) {
			ActionScheduler::runner()->process_action( $a );
		}
		break;

	case 'meta': // What Meta got since the last look.
		$f = WP_CONTENT_DIR . '/meta.txt';
		echo wp_json_encode( is_file( $f ) ? array_map( function ( $l ) { return json_decode( $l, true ); }, file( $f, FILE_IGNORE_NEW_LINES ) ) : array() );
		if ( is_file( $f ) ) {
			unlink( $f );
		}
		break;

	case 'status':
		wc_get_order( $in['id'] )->update_status( $in['to'] );
		break;

	case 'refund':
		wc_create_refund( array( 'order_id' => $in['id'], 'amount' => $in['amount'] ) );
		break;

	case 'forget_sales':
		$wpdb->query( "TRUNCATE {$wpdb->prefix}amarco_orders" );
		delete_option( 'amarco_sales' );
		AmarCheckout_Sales::start();
		break;

	case 'sales':
		echo wp_json_encode( array( 'states' => AmarCheckout_Sales::states( '', 0 ), 'campaigns' => AmarCheckout_Sales::campaigns( '', 0 ), 'ready' => AmarCheckout_Sales::ready() ) );
		break;

	case 'dump': // Everything that is saved.
		$ids = get_option( 'amarco_test_ids' );
		$f   = get_post_meta( $ids['flow'], '_amarco', true );
		ksort( $f );
		$s = AmarCheckout_Settings::get();
		ksort( $s );
		echo wp_json_encode( array( 'flow' => $f, 'settings' => $s ) );
		break;

	case 'login': // Cookies of the administrator, so no password is needed.
		$end = time() + DAY_IN_SECONDS;
		echo wp_json_encode( array( AUTH_COOKIE => wp_generate_auth_cookie( 1, $end, 'auth' ), LOGGED_IN_COOKIE => wp_generate_auth_cookie( 1, $end, 'logged_in' ) ) );
}
