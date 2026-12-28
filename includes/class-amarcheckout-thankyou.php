<?php
defined( 'ABSPATH' ) || exit;

/** Thank you page of a flow. It has its own step link, and WooCommerce and tracking plugins still see it as the order-received page. */
class AmarCheckout_Thankyou {

	/** Order of the current thank you request, for widgets inside an Elementor page. */
	private static $current = null;
	private static $fired   = false;
	private static $sample  = false;
	private static $raw     = false;

	public static function current() {
		return self::$current;
	}

	public static function init() {
		add_action( 'wp', array( __CLASS__, 'step' ), 1 );
		add_filter( 'woocommerce_get_checkout_order_received_url', array( __CLASS__, 'url' ), 20, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'page' ), 50 );
		add_shortcode( 'amarcheckout_thankyou', array( __CLASS__, 'shortcode' ) );
	}

	private static function order( $id, $key ) {
		$order = $id ? wc_get_order( absint( $id ) ) : null;
		return $order instanceof WC_Order && is_string( $key ) && hash_equals( $order->get_order_key(), wc_clean( wp_unslash( $key ) ) ) && $order->get_meta( '_amarco_id' ) ? $order : null;
	}

	/** Published thank you step of an order's flow, or null. */
	private static function step_of( $order ) {
		$id = (int) $order->get_meta( '_amarco_id' );
		if ( ! $id || 'amarco' !== get_post_type( $id ) || ! AmarCheckout_Flow::get( $id )['ty_on'] ) {
			return null;
		}
		$p = AmarCheckout_Pages::get( $id, 'thankyou' );
		return $p && AmarCheckout_Pages::TYPE === $p->post_type && 'publish' === $p->post_status ? $p : null;
	}

	/** Every payment method asks WooCommerce for this link, so all of them land on the flow's own step. */
	public static function url( $url, $order ) {
		$step = self::$raw || ! $order instanceof WC_Order || $order->has_status( 'failed' ) ? null : self::step_of( $order );
		return $step ? add_query_arg( array( 'amarco-order' => $order->get_id(), 'key' => $order->get_order_key() ), get_permalink( $step ) ) : $url;
	}

	/** Runs when a thank you step is opened. */
	public static function step() {
		if ( is_admin() || ! is_singular( AmarCheckout_Pages::TYPE ) || 'thankyou' !== get_post_meta( get_queried_object_id(), '_amarco_kind', true ) ) {
			return;
		}
		$order = self::order( $_GET['amarco-order'] ?? 0, $_GET['key'] ?? '' ); // phpcs:ignore
		if ( ! $order ) {
			if ( current_user_can( AmarCheckout_Settings::CAP ) ) {
				self::$sample = true; // Staff see a sample order while designing.
				return;
			}
			$shop = AmarCheckout_Pages::get( (int) get_post_meta( get_queried_object_id(), '_amarco_flow', true ), 'checkout' );
			wp_safe_redirect( $shop && 'publish' === $shop->post_status ? get_permalink( $shop ) : home_url( '/' ) );
			exit;
		}
		if ( $order->has_status( 'failed' ) ) { // WooCommerce's page has the "pay again" button.
			self::$raw = true;
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		self::$current = $order;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'AmarCheckout order details' );
		nocache_headers();
		global $wp;
		$wp->query_vars['order-received'] = $order->get_id();
		set_query_var( 'order-received', $order->get_id() );
		add_filter( 'woocommerce_is_order_received_page', '__return_true' );
		add_filter( 'woocommerce_is_checkout', '__return_true' );
		add_action( 'wp_footer', function () use ( $order ) {
			echo self::hooks( $order ); // phpcs:ignore
		}, 1 );
	}

	/** Orders of flows without a thank you step of their own. */
	public static function page() {
		if ( is_singular( AmarCheckout_Pages::TYPE ) || ! is_order_received_page() ) {
			return;
		}
		$order = self::order( get_query_var( 'order-received' ), $_GET['key'] ?? '' ); // phpcs:ignore
		// Failed payments keep the WooCommerce page, which has the "pay again" button.
		if ( ! $order || $order->has_status( 'failed' ) ) {
			return;
		}
		if ( self::step_of( $order ) ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		$flow = AmarCheckout_Flow::get( (int) $order->get_meta( '_amarco_id' ) );
		if ( ! $flow['ty_on'] ) {
			return;
		}
		nocache_headers();
		wp_enqueue_style( 'amarco' );
		self::$current = $order;

		// Rendered before wp_head so that Elementor's styles land in the head.
		$page = AmarCheckout_Pages::get( $flow['id'], 'thankyou' );
		$html = $page && 'publish' === $page->post_status ? self::designed( $page ) : '';
		$own  = '' !== $html;
		$html = $own ? $html : '<main class="of-ty-wrap">' . self::content( $order, $flow ) . '</main>';
		$html .= self::hooks( $order );
		add_filter( 'body_class', function ( $c ) use ( $own ) { $c[] = $own ? 'amarco-ty-own' : 'amarco-ty-page'; return $c; } );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php echo $html; // phpcs:ignore ?>
<?php wp_footer(); ?>
</body>
</html>
		<?php
		exit;
	}

	/** Design from the flow's own page, still on WooCommerce's thank you URL. */
	private static function designed( $page ) {
		if ( AmarCheckout_Pages::has_elementor() ) {
			$el  = \Elementor\Plugin::$instance;
			$doc = $el->documents->get( $page->ID );
			if ( $doc && $doc->is_built_with_elementor() ) {
				add_action( 'wp_enqueue_scripts', array( $el->frontend, 'enqueue_styles' ) );
				add_action( 'wp_footer', array( $el->frontend, 'enqueue_scripts' ), 5 );
				add_filter( 'body_class', function ( $c ) use ( $el ) {
					return array_merge( $c, array( 'elementor-default', 'elementor-kit-' . $el->kits_manager->get_active_id() ) );
				} );
				return (string) $el->frontend->get_builder_content( $page->ID, true );
			}
		}
		$content = trim( $page->post_content );
		return '' === $content ? '' : '<main class="of-ty-wrap">' . apply_filters( 'the_content', $content ) . '</main>';
	}

	/** Same hooks as WooCommerce, once per page view, so pixel, SMS and courier plugins see the order. */
	private static function hooks( $order ) {
		if ( self::$fired ) {
			return '';
		}
		self::$fired = true;
		if ( ! $order->get_meta( '_amarco_seen' ) ) {
			$order->update_meta_data( '_amarco_seen', 1 );
			$order->save_meta_data();
			AmarCheckout_Flow::bump_stat( (int) $order->get_meta( '_amarco_id' ), 'ty_views' );
		}
		ob_start();
		$gw = WC()->payment_gateways()->payment_gateways()['cod'] ?? null;
		if ( $gw ) {
			remove_action( 'woocommerce_thankyou_cod', array( $gw, 'thankyou_page' ) ); // The flow's own message replaces it.
		}
		// WooCommerce's order table is left out because the summary is already shown.
		remove_action( 'woocommerce_thankyou', 'woocommerce_order_details_table', 10 );
		do_action( 'woocommerce_before_thankyou', $order->get_id() );
		do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() );
		do_action( 'woocommerce_thankyou', $order->get_id() );
		return ob_get_clean();
	}

	/** Unsaved order that fills the widget while it is being designed. */
	private static function sample( $flow ) {
		$order = new WC_Order();
		$order->set_billing_first_name( 'রহিম উদ্দিন' );
		$order->set_billing_phone( '01712345678' );
		$order->set_billing_address_1( 'বাসা ১২, রোড ৩, মিরপুর' );
		$order->set_payment_method_title( AmarCheckout_Flow::all_texts( $flow )['cod'] );
		$order->set_date_created( time() );
		$offers = AmarCheckout_Flow::offers( $flow );
		$offer  = reset( $offers );
		$amount = $offer ? $offer['amount'] : 500;
		$ship   = $flow['own_ship'] && $flow['shipping'] ? (float) $flow['shipping'][0]['cost'] : 0;
		$item   = new WC_Order_Item_Product();
		$item->set_props( array( 'name' => $offer ? $offer['name'] : 'Product', 'quantity' => 1, 'subtotal' => $amount, 'total' => $amount ) );
		$order->add_item( $item );
		$line = new WC_Order_Item_Shipping();
		$line->set_total( $ship );
		$order->add_item( $line );
		$order->set_shipping_total( $ship );
		$order->set_total( $amount + $ship );
		return $order;
	}

	public static function widget( $flow_id, $over, $editing ) {
		if ( $editing || self::$sample ) {
			$flow = 'amarco' === get_post_type( $flow_id ) ? AmarCheckout_Flow::get( $flow_id ) : null;
			return $flow ? self::content( self::sample( $flow ), $over + $flow ) : '<p>AmarCheckout: select a flow to see the preview.</p>';
		}
		$order = self::$current ? self::$current : self::order( $_GET['order_id'] ?? 0, $_GET['key'] ?? '' ); // phpcs:ignore
		if ( ! $order ) {
			return '';
		}
		$html = self::content( $order, $over + AmarCheckout_Flow::get( (int) $order->get_meta( '_amarco_id' ) ) );
		return $html . ( self::$current ? '' : self::hooks( $order ) );
	}

	/** For a thank you page designed in Elementor: the flow's custom URL passes order_id and key. */
	public static function shortcode() {
		$order = self::$current ? self::$current : self::order( $_GET['order_id'] ?? 0, $_GET['key'] ?? '' ); // phpcs:ignore
		if ( ! $order && self::$sample ) {
			$flow = AmarCheckout_Flow::get( (int) get_post_meta( get_queried_object_id(), '_amarco_flow', true ) );
			AmarCheckout_Checkout::assets();
			wp_enqueue_style( 'amarco' );
			return self::content( self::sample( $flow ), $flow );
		}
		if ( ! $order ) {
			return current_user_can( AmarCheckout_Settings::CAP ) ? '<p>AmarCheckout: the order details appear here after an order. (only admins see this)</p>' : '';
		}
		AmarCheckout_Checkout::assets();
		wp_enqueue_style( 'amarco' );
		return self::content( $order, AmarCheckout_Flow::get( (int) $order->get_meta( '_amarco_id' ) ) ) . ( self::$current ? '' : self::hooks( $order ) );
	}

	private static function icon( $k ) {
		$d = array(
			'check' => '<path d="M5 12.500l4.500 4.500L19 7.500"/>',
			'call'  => '<path d="M6.500 3.500h3l1.500 4-2 1.500a11 11 0 0 0 6 6l1.500-2 4 1.500v3a2 2 0 0 1-2 2A15.500 15.500 0 0 1 4.500 5.500a2 2 0 0 1 2-2z"/>',
			'truck' => '<path d="M2.500 6.500h11v10h-11zM13.500 10h4l3.500 3.500v3h-7.500"/><circle cx="7" cy="17.500" r="2"/><circle cx="17" cy="17.500" r="2"/>',
			'chat'  => '<path d="M4 20l1.300-4A8 8 0 1 1 8.300 19z"/><path d="M8.500 11h7M8.500 14h4"/>',
			'copy'  => '<rect x="8.500" y="8.500" width="11" height="11" rx="2"/><path d="M15.500 8.500v-2a2 2 0 0 0-2-2h-7a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h2"/>',
			'bag'   => '<path d="M5 8h14l1 12H4zM8.500 10.500V7a3.500 3.500 0 0 1 7 0v3.500"/>',
			'pin'   => '<path d="M12 21s7-6.200 7-11.500a7 7 0 0 0-14 0C5 14.800 12 21 12 21z"/><circle cx="12" cy="9.500" r="2.500"/>',
			'down'  => '<path d="M6 9.500l6 6 6-6"/>',
		);
		return '<svg class="of-i of-i-' . $k . '" viewBox="0 0 24 24" aria-hidden="true">' . $d[ $k ] . '</svg>';
	}

	private static function row( $label, $value, $class = '' ) {
		return '<div class="of-line ' . $class . '"><span>' . esc_html( $label ) . '</span><span>' . esc_html( $value ) . '</span></div>';
	}

	private static function content( $order, $flow ) {
		// Personal details are shown only shortly after ordering, or to the customer's own account.
		$t     = AmarCheckout_Flow::all_texts( $flow );
		$label = array_column( $flow['fields'], 'label', 'key' );
		$fresh = $order->get_date_created()->getTimestamp() > time() - HOUR_IN_SECONDS
			|| ( $order->get_customer_id() && get_current_user_id() === $order->get_customer_id() );
		$text  = str_replace( '{name}', $fresh ? $order->get_billing_first_name() : '', $flow['ty_text'] );

		$num  = '#' . ( $order->get_id() ? $order->get_order_number() : '1234' );
		$done = $order->has_status( 'completed' ) ? 3 : 1;
		if ( $flow['ty_anim'] || $order->get_id() ) {
			AmarCheckout_Checkout::assets();
			wp_enqueue_script( 'amarco-ty' );
		}

		ob_start();
		?>
		<div class="amarco amarco-ty<?php echo $flow['ty_anim'] ? ' of-anim' : ''; ?>" style="<?php echo esc_attr( AmarCheckout_Flow::style( $flow ) ); ?>"<?php echo $order->get_id() ? ' data-order="' . (int) $order->get_id() . '"' : ''; ?>><div class="of-form">
			<div class="of-ty-top">
				<svg class="of-tick" viewBox="0 0 64 64" aria-hidden="true"><circle class="of-halo" cx="32" cy="32" r="30"/><circle class="of-disc" cx="32" cy="32" r="30"/><path pathLength="1" d="M19 33l9 9 18-19"/></svg>
				<h1 class="of-ty-title"><?php echo esc_html( $flow['ty_title'] ); ?></h1>
				<?php if ( '' !== trim( $text ) ) : ?><p class="of-ty-text"><?php echo nl2br( esc_html( $text ) ); ?></p><?php endif; ?>
				<div class="of-ty-num"><span><?php echo esc_html( $t['ty_number'] ); ?></span> <b><?php echo esc_html( $num ); ?></b><button type="button" class="of-copy" data-copy="<?php echo esc_attr( ltrim( $num, '#' ) ); ?>" data-done="<?php echo esc_attr( $t['ty_copied'] ); ?>"><?php echo self::icon( 'copy' ); // phpcs:ignore ?><span aria-live="polite"><?php echo esc_html( $t['ty_copy'] ); ?></span></button></div>
			</div>
			<?php if ( $flow['ty_steps'] ) : ?>
			<ol class="of-ty-steps" data-done="<?php echo (int) $done; ?>">
				<?php foreach ( array( 'check', 'call', 'truck' ) as $i => $ic ) : ?>
				<li class="<?php echo $i < $done ? 'is-done' : ( $i === $done ? 'is-next' : '' ); ?>"><i><?php echo self::icon( $i < $done ? 'check' : $ic ); // phpcs:ignore ?></i><span><?php echo esc_html( $t[ 'ty_s' . ( $i + 1 ) ] ); ?></span></li>
				<?php endforeach; ?>
			</ol>
			<?php endif; ?>
			<?php if ( $flow['ty_sum'] ) : ?>
			<details class="of-ty-card of-ty-sum" open><summary><?php echo self::icon( 'bag' ) . '<span>' . esc_html( $t['ty_order'] ) . '</span><b>' . esc_html( AmarCheckout_Flow::money( $order->get_total() ) ) . '</b>' . self::icon( 'down' ); // phpcs:ignore ?></summary>
			<div class="of-summary">
				<?php
				foreach ( $order->get_items() as $item ) {
					$p    = $item->get_product();
					$name = $item->get_meta( 'Package' ) ? $item->get_meta( 'Package' ) : $item->get_name();
					$sub  = AmarCheckout_Flow::money( $order->get_line_subtotal( $item, true ) );
					$pic  = $flow['images'] && $p ? $p->get_image( 'woocommerce_gallery_thumbnail', array( 'class' => 'of-img', 'alt' => '' ) ) : '';
					echo '<div class="of-line of-ty-item">' . $pic . '<span>' . esc_html( $name ) . ' <small>× ' . esc_html( $item->get_quantity() ) . '</small></span><span>' . esc_html( $sub ) . '</span></div>'; // phpcs:ignore
				}
				if ( (float) $order->get_discount_total() > 0 ) {
					echo self::row( $t['discount'], '- ' . AmarCheckout_Flow::money( $order->get_total_discount( false ) ) ); // phpcs:ignore
				}
				foreach ( $order->get_items( 'fee' ) as $fee ) {
					$sum = (float) $order->get_line_total( $fee, true );
					echo self::row( $fee->get_name(), ( $sum < 0 ? '- ' : '' ) . AmarCheckout_Flow::money( abs( $sum ) ) ); // phpcs:ignore
				}
				if ( $order->get_items( 'shipping' ) ) {
					$ship = (float) $order->get_shipping_total() + (float) $order->get_shipping_tax();
					echo self::row( $t['charge'], $ship ? AmarCheckout_Flow::money( $ship ) : $t['free'] ); // phpcs:ignore
				}
				echo self::row( $t['total'], AmarCheckout_Flow::money( $order->get_total() ), 'of-total' ); // phpcs:ignore
				?>
			</div></details>
			<?php endif; ?>
			<?php if ( $flow['ty_info'] ) : ?>
			<details class="of-ty-card of-ty-who" open><summary><?php echo self::icon( 'pin' ) . '<span>' . esc_html( $t['ty_who'] ) . '</span>' . self::icon( 'down' ); // phpcs:ignore ?></summary>
			<dl class="of-ty-info">
				<?php if ( $fresh ) : ?>
				<?php
				$who = array(
					'name'    => $order->get_billing_first_name(),
					'phone'   => $order->get_billing_phone(),
					'address' => implode( ', ', array_filter( array( $order->get_billing_address_1(), $order->get_billing_city() ) ) ),
				);
				$rows = array();
				foreach ( $who as $k => $v ) {
					$rows[] = array( $label[ $k ] ?? '', $v );
				}
				$more = $order->get_meta( '_amarco_fields' );
				foreach ( array_merge( $rows, is_array( $more ) ? $more : array() ) as $r ) {
					if ( '' !== $r[1] && empty( $r['hidden'] ) ) {
						echo '<dt>' . esc_html( $r[0] ) . '</dt><dd>' . nl2br( esc_html( $r[1] ) ) . '</dd>';
					}
				}
				?>
				<?php endif; ?>
				<dt><?php echo esc_html( $t['pay'] ); ?></dt><dd><?php echo esc_html( $order->get_payment_method_title() ); ?></dd>
			</dl></details>
			<?php endif; ?>
			<?php if ( $flow['ty_phone'] || $flow['ty_whatsapp'] ) : ?>
			<div class="of-ty-help"><p><?php echo esc_html( $t['ty_help'] ); ?></p><div>
				<?php if ( $flow['ty_phone'] ) : ?><a href="tel:<?php echo esc_attr( preg_replace( '/[^\d+]/', '', $flow['ty_phone'] ) ); ?>"><?php echo self::icon( 'call' ) . esc_html( $t['ty_call'] ); // phpcs:ignore ?></a><?php endif; ?>
				<?php if ( $flow['ty_whatsapp'] ) : ?><a target="_blank" rel="noopener" href="https://wa.me/<?php echo esc_attr( preg_replace( '/^(?=01\d{9}$)/', '88', preg_replace( '/\D/', '', $flow['ty_whatsapp'] ) ) ); ?>?text=<?php echo rawurlencode( $t['ty_number'] . ' #' . $order->get_order_number() ); ?>"><?php echo self::icon( 'chat' ) . esc_html( $t['ty_wa'] ); // phpcs:ignore ?></a><?php endif; ?>
			</div></div>
			<?php endif; ?>
			<?php if ( $flow['ty_btn'] && $flow['ty_url'] ) : ?><a class="of-btn" href="<?php echo esc_url( $flow['ty_url'] ); ?>"><?php echo esc_html( $flow['ty_btn'] ); ?></a><?php endif; ?>
		</div></div>
		<?php
		return ob_get_clean();
	}
}
