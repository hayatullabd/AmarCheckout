<?php
defined( 'ABSPATH' ) || exit;

/** Dashboard and analytics screens. */
class AmarCheckout_Reports {

	/** Day-by-day numbers. Days without activity are filled with zero. */
	private static function series( $days, $flow = 0, $back = 0 ) {
		global $wpdb;
		$t   = $wpdb->prefix . 'amarco_daily';
		$end = time() - $back * DAY_IN_SECONDS;
		if ( ! $days ) {
			$first = $wpdb->get_var( "SELECT MIN(day) FROM $t" );
			$days  = $first ? min( 730, (int) floor( ( strtotime( wp_date( 'Y-m-d' ) ) - strtotime( $first ) ) / DAY_IN_SECONDS ) + 1 ) : 1;
		}
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out[ wp_date( 'Y-m-d', $end - $i * DAY_IN_SECONDS ) ] = array( 'views' => 0.0, 'orders' => 0.0, 'revenue' => 0.0 );
		}
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT day, stat, SUM(value) v FROM $t WHERE day BETWEEN %s AND %s AND stat IN ('views','orders','revenue') " . ( $flow ? $wpdb->prepare( ' AND flow_id = %d', $flow ) : '' ) . ' GROUP BY day, stat',
			array_key_first( $out ), array_key_last( $out )
		) );
		foreach ( $rows as $r ) {
			$out[ $r->day ][ $r->stat ] = (float) $r->v;
		}
		if ( AmarCheckout_Sales::ready() ) {
			$sales = AmarCheckout_Sales::by_day( array_key_first( $out ), array_key_last( $out ), $flow );
			foreach ( $out as $day => $v ) {
				$out[ $day ]['revenue'] = $sales[ $day ] ?? 0.0;
			}
		}
		return $out;
	}

	private static function total( $series ) {
		return array( 'views' => array_sum( array_column( $series, 'views' ) ), 'orders' => array_sum( array_column( $series, 'orders' ) ), 'revenue' => array_sum( array_column( $series, 'revenue' ) ) );
	}

	/** Change against the period before, in words as well as colour. */
	private static function change( $now, $before ) {
		if ( null === $before || $before <= 0 ) {
			return '';
		}
		$p = round( ( $now - $before ) / $before * 100 );
		return '<em class="ac-chg ' . ( $p < 0 ? 'down' : 'up' ) . '" title="Compared with the period before">' . ( $p < 0 ? '&darr; ' : '&uarr; ' ) . esc_html( number_format_i18n( abs( $p ) ) ) . '%</em>';
	}

	/** Clickable totals with one chart under them. */
	private static function chart( $days, $flow = 0 ) {
		$s    = self::series( $days, $flow );
		$now  = self::total( $s );
		$prev = $days ? self::total( self::series( $days, $flow, $days ) ) : null;
		$list = array(
			'revenue' => array( 'Sales', AmarCheckout_Flow::money( $now['revenue'] ) ),
			'orders'  => array( 'Orders', number_format_i18n( $now['orders'] ) ),
			'views'   => array( 'Visitors', number_format_i18n( $now['views'] ) ),
		);
		$data = array();
		foreach ( $s as $day => $v ) {
			$data[] = array( 'd' => wp_date( 'j M', strtotime( $day . ' 12:00' ) ), 'revenue' => $v['revenue'], 'orders' => $v['orders'], 'views' => $v['views'] );
		}
		echo '<div class="ac-chartbox" data-series="' . esc_attr( wp_json_encode( $data ) ) . '" data-money="' . esc_attr( html_entity_decode( get_woocommerce_currency_symbol() ) ) . '"><div class="ac-tiles">';
		foreach ( $list as $k => $t ) {
			echo '<button type="button" class="ac-tile" data-metric="' . esc_attr( $k ) . '" aria-pressed="' . ( 'revenue' === $k ? 'true' : 'false' ) . '"><span>' . esc_html( $t[0] ) . '</span><b>' . esc_html( $t[1] ) . '</b>' . self::change( $now[ $k ], $prev ? $prev[ $k ] : null ) . '</button>'; // phpcs:ignore
		}
		$rate = AmarCheckout_Admin::rate( $now['orders'], $now['views'] );
		$sold = $now['orders'];
		if ( AmarCheckout_Sales::ready() ) {
			$kinds = AmarCheckout_Sales::states( $days ? array_key_first( $s ) : '', $flow );
			$sold  = $kinds['open'][0] + $kinds['delivered'][0];
		}
		$avg  = $sold ? AmarCheckout_Flow::money( round( $now['revenue'] / $sold ) ) : '-';
		echo '<div class="ac-tile"><span>Conversion</span><b>' . esc_html( $rate ) . '</b></div><div class="ac-tile"><span>Average order</span><b>' . esc_html( $avg ) . '</b></div></div>';
		echo '<div class="ac-chart" role="img" aria-label="Daily chart. The same numbers are in the table below."></div>';
		echo '<details class="ac-days"><summary>Show daily numbers</summary><div class="ac-daywrap"><table class="ac-table"><thead><tr><th>Day</th><th class="n">Visitors</th><th class="n">Orders</th><th class="n">Sales</th></tr></thead><tbody>';
		foreach ( array_reverse( $data ) as $d ) {
			echo '<tr><td>' . esc_html( $d['d'] ) . '</td><td class="n">' . esc_html( number_format_i18n( $d['views'] ) ) . '</td><td class="n">' . esc_html( number_format_i18n( $d['orders'] ) ) . '</td><td class="n">' . esc_html( AmarCheckout_Flow::money( $d['revenue'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div></details></div>';
	}

	/** What happened to the orders after they were placed, and which ads brought them. */
	private static function outcome( $days, $flow ) {
		if ( ! AmarCheckout_Sales::ready() ) {
			return;
		}
		$from  = $days ? wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS ) : '';
		$s     = AmarCheckout_Sales::states( $from, $flow );
		$all   = array_sum( array_column( $s, 0 ) );
		$ended = $all - $s['open'][0];
		echo '<section class="ac-card"><div class="ac-cardhead"><h3>What became of the orders</h3><span>' . ( $ended ? esc_html( AmarCheckout_Admin::rate( $s['delivered'][0], $ended ) ) . ' of finished orders were delivered' : '' ) . '</span></div><div class="ac-tiles">';
		foreach ( array( 'open' => 'In progress', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'returned' => 'Returned' ) as $k => $label ) {
			echo '<div class="ac-tile"><span>' . esc_html( $label ) . '</span><b>' . esc_html( number_format_i18n( $s[ $k ][0] ) ) . '</b><small>' . esc_html( AmarCheckout_Flow::money( $s[ $k ][1] ) . ( $all ? ', ' . AmarCheckout_Admin::rate( $s[ $k ][0], $all ) : '' ) ) . '</small></div>';
		}
		echo '</div></section><section class="ac-card"><div class="ac-cardhead"><h3>By campaign</h3></div>';
		$rows = AmarCheckout_Sales::campaigns( $from, $flow );
		if ( ! $rows ) {
			echo '<p class="ac-none">No orders in this period.</p></section>';
			return;
		}
		echo '<div class="ac-scroll ac-plain"><table class="ac-table"><thead><tr><th>Source</th><th>Campaign</th><th class="n">Orders</th><th class="n">In progress</th><th class="n">Delivered</th><th class="n">Cancelled or returned</th><th class="n">Sales</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . ( '' !== $r->source ? esc_html( $r->source ) : '<span class="ac-dim">No campaign link</span>' ) . '</td><td>' . esc_html( $r->campaign ) . '</td>';
			foreach ( array( $r->n, $r->o, $r->d, $r->x ) as $n ) {
				echo '<td class="n">' . esc_html( number_format_i18n( $n ) ) . '</td>';
			}
			echo '<td class="n">' . esc_html( AmarCheckout_Flow::money( $r->v ) ) . '</td></tr>';
		}
		echo '</tbody></table></div><p class="ac-fine ac-in">Counted from the utm_source and utm_campaign in the links of your ads.</p></section>';
	}

	private static function flows() {
		return get_posts( array( 'post_type' => 'amarco', 'numberposts' => 200, 'post_status' => array( 'publish', 'draft' ), 'orderby' => 'modified' ) );
	}

	public static function dashboard() {
		global $wpdb;
		$flows = self::flows();
		$days  = isset( $_GET['days'] ) ? AmarCheckout_Admin::days() : 7; // phpcs:ignore
		$new   = '<button type="button" class="ac-btn ac-pri" data-open="ac-new">' . AmarCheckout_Admin::icon( 'plus' ) . 'New flow</button>';

		$first = $flows ? $flows[0]->ID : 0;
		$any   = array( 'offer' => 0, 'page' => 0, 'bump' => 0, 'up' => 0, 'order' => 0 );
		AmarCheckout_Pages::prime( $flows );
		foreach ( $flows as $p ) {
			if ( ! in_array( 0, $any, true ) ) {
				break; // Every step was found: the other flows change nothing.
			}
			$f            = AmarCheckout_Flow::get( $p->ID );
			$page         = AmarCheckout_Pages::get( $p->ID, 'checkout' );
			$any['offer'] = $any['offer'] ?: ( AmarCheckout_Flow::offers( $f ) ? $p->ID : 0 );
			$any['page']  = $any['page'] ?: ( $page && 'publish' === $page->post_status ? $p->ID : 0 );
			$any['bump']  = $any['bump'] ?: ( AmarCheckout_Flow::extra( $f, 'bump' ) ? $p->ID : 0 );
			$any['up']    = $any['up'] ?: ( AmarCheckout_Flow::extra( $f, 'up' ) ? $p->ID : 0 );
			$any['order'] = $any['order'] ?: ( AmarCheckout_Flow::stats( $p->ID )['orders'] > 0 ? $p->ID : 0 );
		}
		$go    = function ( $tab ) use ( $first ) { return $first ? AmarCheckout_Admin::url( array( 'flow' => $first, 'tab' => $tab ) ) : ''; };
		$tasks = array(
			array( 'Create a flow with a product', $any['offer'], $go( 'products' ) ),
			array( 'Publish the checkout page', $any['page'], $go( 'steps' ) ),
			array( 'Place a test order', $any['order'], $go( 'steps' ) ),
			array( 'Add an order bump', $any['bump'], $go( 'bump' ) ),
			array( 'Add an upsell', $any['up'], $go( 'upsell' ) ),
		);
		$done  = count( array_filter( array_column( $tasks, 1 ) ) );

		echo '<div class="ac-head"><h2>Dashboard</h2>' . $new . '</div><div class="ac-dash"><div>'; // phpcs:ignore
		echo '<section class="ac-card"><div class="ac-cardhead"><h3>Overview</h3>' . AmarCheckout_Admin::range_tabs( admin_url( 'admin.php?page=amarcheckout' ), $days ) . '</div>'; // phpcs:ignore
		self::chart( $days );
		echo '</section><section class="ac-card"><div class="ac-cardhead"><h3>Recent flows</h3><a href="' . esc_url( AmarCheckout_Admin::url() ) . '">All flows</a></div>';
		if ( $flows ) {
			echo '<ul class="ac-list">';
			foreach ( array_slice( $flows, 0, 5 ) as $p ) {
				$s = AmarCheckout_Flow::stats( $p->ID );
				echo '<li><div><a class="ac-name" href="' . esc_url( AmarCheckout_Admin::url( array( 'flow' => $p->ID ) ) ) . '">' . esc_html( $p->post_title ) . '</a><small>' . esc_html( number_format_i18n( $s['orders'] ) . ( 1.0 === $s['orders'] ? ' order' : ' orders' ) ) . '</small></div><b>' . esc_html( AmarCheckout_Flow::money( $s['revenue'] ) ) . '</b></li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="ac-none">A flow is one product offer: the order form, the extra offers and the thank you page.</p>';
		}
		echo '</section></div><div>';
		if ( $done < count( $tasks ) ) {
			echo '<section class="ac-card ac-setup"><div class="ac-cardhead"><h3>Get ready to sell</h3><span>' . (int) $done . ' of ' . count( $tasks ) . ' done</span></div><progress max="' . count( $tasks ) . '" value="' . (int) $done . '"></progress><ul>';
			foreach ( $tasks as $t ) {
				$act = $t[1] ? '<span>Done</span>' : ( $t[2] ? '<a href="' . esc_url( $t[2] ) . '">Do this</a>' : '<button type="button" data-open="ac-new">Do this</button>' );
				echo '<li class="' . ( $t[1] ? 'done' : '' ) . '">' . AmarCheckout_Admin::icon( $t[1] ? 'check' : 'ring' ) . '<span>' . esc_html( $t[0] ) . '</span>' . $act . '</li>'; // phpcs:ignore
			}
			echo '</ul></section>';
		}
		$leads = $wpdb->get_results( 'SELECT * FROM ' . AmarCheckout_Leads::table() . " WHERE status='open' ORDER BY updated_at DESC LIMIT 5" );
		echo '<section class="ac-card"><div class="ac-cardhead"><h3>Incomplete orders</h3><a href="' . esc_url( admin_url( 'admin.php?page=amarcheckout-leads' ) ) . '">See all</a></div>';
		if ( $leads ) {
			echo '<ul class="ac-list">';
			foreach ( $leads as $l ) {
				echo '<li><div><b class="ac-name">' . esc_html( $l->phone ) . '</b><small>' . esc_html( ( $l->name ? $l->name . ', ' : '' ) . human_time_diff( strtotime( $l->updated_at . ' UTC' ) ) ) . ' ago</small></div><a class="ac-btn" href="tel:' . esc_attr( $l->phone ) . '">Call</a></li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="ac-none">No one to follow up right now.</p>';
		}
		echo '</section></div></div>';
	}

	public static function analytics() {
		$flows = self::flows();
		$days  = isset( $_GET['days'] ) ? AmarCheckout_Admin::days() : 30; // phpcs:ignore
		$one   = absint( $_GET['only'] ?? 0 ); // phpcs:ignore
		$base  = admin_url( 'admin.php?page=amarcheckout-analytics' );
		$pick  = '<select class="ac-jump" aria-label="Flow"><option value="' . esc_url( add_query_arg( 'days', $days, $base ) ) . '">All flows</option>';
		foreach ( $flows as $p ) {
			$pick .= '<option value="' . esc_url( add_query_arg( array( 'days' => $days, 'only' => $p->ID ), $base ) ) . '"' . selected( $one, $p->ID, false ) . '>' . esc_html( $p->post_title ) . '</option>';
		}
		echo '<div class="ac-head"><h2>Analytics</h2><div class="ac-do">' . $pick . '</select>' . AmarCheckout_Admin::range_tabs( $one ? add_query_arg( 'only', $one, $base ) : $base, $days ) . '</div></div><section class="ac-card">'; // phpcs:ignore
		self::chart( $days, $one );
		echo '</section>';
		self::outcome( $days, $one );
		echo '<section class="ac-card"><div class="ac-cardhead"><h3>By flow</h3></div><div class="ac-scroll ac-plain"><table class="ac-table"><thead><tr><th>Flow</th><th class="n">Visitors</th><th class="n">Orders</th><th class="n">Conversion</th><th class="n">Order bumps</th><th class="n">Upsells</th><th class="n">Sales</th></tr></thead><tbody>';
		$all  = $days ? AmarCheckout_Flow::all_stats( $days ) : array();
		$zero = array_fill_keys( array( 'views', 'orders', 'revenue', 'bumps', 'upsells' ), 0.0 );
		foreach ( $flows as $p ) {
			if ( $one && $one !== $p->ID ) {
				continue;
			}
			$s = $days ? ( $all[ $p->ID ] ?? array() ) + $zero : AmarCheckout_Flow::stats( $p->ID );
			echo '<tr><td><a class="ac-name" href="' . esc_url( AmarCheckout_Admin::url( array( 'flow' => $p->ID ) ) ) . '">' . esc_html( $p->post_title ) . '</a></td>';
			foreach ( array( number_format_i18n( $s['views'] ), number_format_i18n( $s['orders'] ), AmarCheckout_Admin::rate( $s['orders'], $s['views'] ), number_format_i18n( $s['bumps'] ), number_format_i18n( $s['upsells'] ), AmarCheckout_Flow::money( $s['revenue'] ) ) as $c ) {
				echo '<td class="n">' . esc_html( $c ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div></section><p class="ac-fine">' . ( AmarCheckout_Sales::ready() ? 'Sales leave out cancelled and returned orders.' : 'Older orders are still being read, so for a few minutes sales include cancelled orders.' ) . ' Shop staff who are logged in are not counted as visitors. Daily numbers start from version 1.5.</p>';
	}
}
