<?php
defined( 'ABSPATH' ) || exit;

/** Settings shared by every flow: links, access, tracking, scripts. */
class AmarCheckout_Settings {

	const CAP = 'manage_amarcheckout';

	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant' ), 10, 1 );
		add_action( 'admin_post_amarco_settings', array( __CLASS__, 'save' ) );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 30 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
	}

	public static function get( $key = '' ) {
		$all = array_merge( array( 'base' => 'page', 'noindex' => 0, 'shop_manager' => 1, 'fb' => '', 'ga' => '', 'gmap' => '', 'css' => '', 'js' => '', 'wipe' => 0, 'lead_days' => 60, 'track' => 1, 'max_orders' => 40 ), (array) get_option( 'amarco_settings', array() ) );
		return $key ? $all[ $key ] : $all;
	}

	/** Admins always have access; shop managers only when allowed here. */
	public static function grant( $caps ) {
		if ( ! empty( $caps['manage_options'] ) || ( ! empty( $caps['manage_woocommerce'] ) && self::get( 'shop_manager' ) ) ) {
			$caps[ self::CAP ] = true;
		}
		return $caps;
	}

	public static function tabs() {
		return array(
			'Flow Settings' => array( 'general' => array( 'General', 'gear', 'Defaults for every flow and step.' ), 'permalink' => array( 'Permalink', 'link', 'Choose how the links of your steps look.' ), 'roles' => array( 'User Role Manager', 'user', 'Choose who can open AmarCheckout.' ) ),
			'Integrations'  => array( 'pixels' => array( 'Integrations', 'chart', 'Connect tracking to every step.' ) ),
			'Utilities'     => array( 'scripts' => array( 'Global CSS & Scripts', 'code', 'Added to every step of every flow.' ), 'updates' => array( 'Updates', 'import', 'A new version goes to your test site first, and to all other sites after you approve it.' ), 'advanced' => array( 'Advanced', 'grid', '' ) ),
		);
	}

	public static function save() {
		check_admin_referer( 'amarco_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Only an administrator can change these settings.' );
		}
		$in  = array_filter( wp_unslash( (array) ( $_POST['set'] ?? array() ) ), 'is_string' ); // phpcs:ignore
		$tab = sanitize_key( is_string( $_POST['tab'] ?? '' ) ? $_POST['tab'] ?? '' : '' );
		$s   = self::get();
		$msg = 'saved';
		switch ( $tab ) {
			case 'general':
				$s['noindex']   = empty( $in['noindex'] ) ? 0 : 1;
				$s['lead_days'] = min( 3650, absint( $in['lead_days'] ?? 60 ) );
				break;
			case 'permalink':
				$base = sanitize_title( $in['base'] ?? '' );
				if ( '' === $base || ! preg_match( '/^[a-z][a-z0-9-]*$/', $base ) || in_array( $base, array( 'shop', 'product', 'product-category', 'cart', 'checkout', 'category', 'tag', 'author', 'feed', 'search', 'comments', 'wp-admin', 'wp-content', 'wp-includes', 'wp-json' ), true ) || get_page_by_path( $base ) ) {
					$msg = 'base';
				} else {
					$s['base'] = $base;
				}
				break;
			case 'roles':
				$s['shop_manager'] = empty( $in['shop_manager'] ) ? 0 : 1;
				break;
			case 'pixels':
				$s['track'] = empty( $in['track'] ) ? 0 : 1;
				$s['fb'] = preg_replace( '/\D/', '', $in['fb'] ?? '' );
				$s['gmap'] = preg_replace( '/[^A-Za-z0-9_-]/', '', $in['gmap'] ?? '' );
				$s['ga'] = preg_match( '/^(G|AW|GT)-[A-Z0-9-]+$/', strtoupper( trim( $in['ga'] ?? '' ) ) ) ? strtoupper( trim( $in['ga'] ) ) : '';
				break;
			case 'scripts':
				if ( AmarCheckout_Guard::can_code() ) {
					$s['css'] = wp_strip_all_tags( (string) ( $in['css'] ?? '' ) );
					$s['js']  = trim( (string) ( $in['js'] ?? '' ) );
				}
				break;
			case 'updates':
				$msg = AmarCheckout_Updates::save( $in );
				break;
			case 'advanced':
				$s['wipe']       = empty( $in['wipe'] ) ? 0 : 1;
				$s['max_orders'] = min( 10000, absint( $in['max_orders'] ?? 40 ) );
		}
		update_option( 'amarco_settings', $s, true );
		wp_safe_redirect( admin_url( 'admin.php?page=amarcheckout-settings&tab=' . $tab . '&done=' . $msg ) );
		exit;
	}

	/* ---------- storefront output, only on steps ---------- */

	public static function robots( $r ) {
		if ( is_singular( AmarCheckout_Pages::TYPE ) && ( ( self::get( 'noindex' ) && ! is_front_page() ) || 'thankyou' === get_post_meta( get_the_ID(), '_amarco_kind', true ) ) ) {
			$r['noindex'] = true;
		}
		return $r;
	}

	private static function step_code( $what ) {
		$id   = get_queried_object_id();
		$flow = AmarCheckout_Flow::get( (int) get_post_meta( $id, '_amarco_flow', true ) );
		return self::get( $what ) . "\n" . $flow[ ( 'thankyou' === get_post_meta( $id, '_amarco_kind', true ) ? 'ty_' : 'co_' ) . $what ];
	}

	/** Editors and previews must not send tracking or run custom scripts. */
	private static function quiet() {
		return ! is_singular( AmarCheckout_Pages::TYPE ) || is_preview() || isset( $_GET['elementor-preview'] ); // phpcs:ignore
	}

	public static function head() {
		if ( ! is_singular( AmarCheckout_Pages::TYPE ) ) {
			return;
		}
		$css = trim( self::step_code( 'css' ) );
		if ( '' !== $css ) {
			echo '<style id="amarco-custom">' . str_replace( '</', '<\/', $css ) . "</style>\n"; // phpcs:ignore
		}
		$fb = self::get( 'fb' );
		$ga = self::get( 'ga' );
		if ( self::quiet() || ( ! $fb && ! $ga ) ) {
			return;
		}
		$order = AmarCheckout_Thankyou::current();
		$first = $order && ! $order->get_meta( '_amarco_tracked' ); // A page refresh must not count a second purchase.
		$items = array();
		foreach ( $order ? $order->get_items() : array() as $i ) {
			$items[] = array( 'id' => (string) ( $i->get_variation_id() ? $i->get_variation_id() : $i->get_product_id() ), 'name' => $i->get_name(), 'quantity' => $i->get_quantity(), 'price' => round( $i->get_total() / max( 1, $i->get_quantity() ), 2 ) );
		}
		if ( $fb ) {
			echo "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');"; // phpcs:ignore
			echo 'fbq("init","' . esc_js( $fb ) . '");fbq("track","PageView");';
			if ( $first ) {
				$ids = array_column( $items, 'id' );
				echo 'fbq("track","Purchase",' . wp_json_encode( array( 'value' => (float) $order->get_total(), 'currency' => $order->get_currency(), 'content_type' => 'product', 'content_ids' => $ids ) ) . ',{eventID:"order-' . (int) $order->get_id() . '"});'; // phpcs:ignore
			} elseif ( ! $order && 'checkout' === get_post_meta( get_the_ID(), '_amarco_kind', true ) ) {
				echo 'document.addEventListener("amarco:start",function(e){fbq("track","InitiateCheckout",{value:e.detail.value,currency:"' . esc_js( get_woocommerce_currency() ) . '"})});';
			}
			echo "</script>\n";
		}
		if ( $ga ) {
			echo '<script async src="' . esc_url( 'https://www.googletagmanager.com/gtag/js?id=' . $ga ) . '"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag("js",new Date());gtag("config","' . esc_js( $ga ) . '");'; // phpcs:ignore
			if ( $first ) {
				$list = array_map( function ( $i ) { return array( 'item_id' => $i['id'], 'item_name' => $i['name'], 'quantity' => $i['quantity'], 'price' => $i['price'] ); }, $items );
				echo 'gtag("event","purchase",' . wp_json_encode( array( 'transaction_id' => (string) $order->get_id(), 'value' => (float) $order->get_total(), 'currency' => $order->get_currency(), 'items' => $list ), JSON_HEX_TAG ) . ');'; // phpcs:ignore
			}
			echo "</script>\n";
		}
		if ( $first ) {
			$order->update_meta_data( '_amarco_tracked', 1 );
			$order->save_meta_data();
		}
	}

	public static function footer() {
		if ( self::quiet() ) {
			return;
		}
		$js = trim( self::step_code( 'js' ) );
		if ( '' !== $js ) {
			echo '<script id="amarco-custom-js">' . str_ireplace( '</script', '<\/script', $js ) . "</script>\n"; // phpcs:ignore
		}
	}

	/* ---------- screen ---------- */

	public static function screen() {
		$all = array();
		foreach ( self::tabs() as $g ) {
			$all += $g;
		}
		$tab  = sanitize_key( $_GET['tab'] ?? 'general' ); // phpcs:ignore
		$tab  = isset( $all[ $tab ] ) ? $tab : 'general';
		$s    = self::get();
		$done = sanitize_key( $_GET['done'] ?? '' ); // phpcs:ignore
		$icon = array( 'AmarCheckout_Admin', 'icon' );
		echo '<form class="ac-editor ac-global" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><nav class="ac-nav" aria-label="Settings">';
		foreach ( self::tabs() as $label => $g ) {
			echo '<h4>' . esc_html( $label ) . '</h4>';
			foreach ( $g as $k => $t ) {
				echo '<a href="' . esc_url( admin_url( 'admin.php?page=amarcheckout-settings&tab=' . $k ) ) . '"' . ( $k === $tab ? ' aria-current="page"' : '' ) . '>' . call_user_func( $icon, $t[1] ) . esc_html( $t[0] ) . '</a>'; // phpcs:ignore
			}
		}
		echo '</nav><header class="ac-bar"><div class="ac-barrow"><div><h2>' . esc_html( $all[ $tab ][0] ) . '</h2>' . ( $all[ $tab ][2] ? '<p>' . esc_html( $all[ $tab ][2] ) . '</p>' : '' ) . '</div><span class="ac-gap"></span><button class="ac-btn ac-pri">Save Settings</button></div></header><div class="ac-panels"><input type="hidden" name="action" value="amarco_settings"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">'; // phpcs:ignore
		wp_nonce_field( 'amarco_settings' );
		if ( 'saved' === $done ) {
			echo '<div class="ac-note ok" role="status">Settings saved.</div>';
		} elseif ( 'base' === $done ) {
			echo '<div class="ac-note" role="alert">That base is empty or already used by another page on this site. Choose another word.</div>';
		}
		AmarCheckout_Updates::notice( $done );
		echo '<section class="ac-card"><div class="ac-body">';
		$switch = function ( $k, $label, $help ) use ( $s ) {
			echo '<div class="ac-f ac-f-switch"><label class="ac-switch"><input type="checkbox" name="set[' . esc_attr( $k ) . ']" value="1" ' . checked( $s[ $k ], 1, false ) . '><i></i><span>' . esc_html( $label ) . '</span></label><small>' . esc_html( $help ) . '</small></div>';
		};
		switch ( $tab ) {
			case 'general':
				$switch( 'noindex', 'Disallow search engines from indexing steps', 'Google will not show your checkout pages. Thank you pages are never indexed.' );
				echo '<div class="ac-f"><label for="ac-leaddays">Delete incomplete orders after (days)</label><input type="number" min="0" max="3650" id="ac-leaddays" name="set[lead_days]" value="' . (int) $s['lead_days'] . '"><small>Counted from the last time the customer was seen. 0 = never. WooCommerce orders are not touched.</small></div>';
				break;
			case 'permalink':
				echo '<div class="ac-f"><label for="ac-base">Step base</label><div class="ac-slug"><span>' . esc_html( home_url( '/' ) ) . '</span><input type="text" id="ac-base" name="set[base]" value="' . esc_attr( $s['base'] ) . '" spellcheck="false" required><span>/your-slug/</span></div><small>Every checkout page and thank you page uses this. Old links send visitors to the new ones, so running ads keep working.</small></div>';
				if ( ! get_option( 'permalink_structure' ) ) {
					echo '<div class="ac-note">This site uses plain links. In WordPress, open Settings, Permalinks and choose Post name, or slugs will not be used.</div>';
				}
				break;
			case 'roles':
				$switch( 'shop_manager', 'Shop managers can use AmarCheckout', 'They can edit flows and see orders and incomplete orders. Administrators always have access.' );
				break;
			case 'pixels':
				$found = AmarCheckout_Track::found();
				$switch( 'track', 'Work with tracking plugins', 'Pixel Cat, PixelYourSite and other tracking plugins see your order form as the WooCommerce checkout, with the preselected package. The thank you page always counts as the order page.' );
				if ( $found ) {
					echo '<div class="ac-note' . ( $s['fb'] ? '' : ' ok' ) . '">Found on this site: ' . esc_html( implode( ', ', $found ) ) . '. ' . ( $s['fb'] ? 'If it also has your Meta Pixel, empty the Pixel ID below. Otherwise purchases can count twice.' : 'Leave the Pixel ID below empty if that plugin already has it.' ) . '</div>';
				}
				echo '<div class="ac-f"><label for="ac-fb">Facebook (Meta) Pixel ID</label><input type="text" inputmode="numeric" id="ac-fb" name="set[fb]" value="' . esc_attr( $s['fb'] ) . '" placeholder="123456789012345"><small>Sends PageView, InitiateCheckout and Purchase from your steps. Leave this empty if another plugin such as Pixel Cat or PixelYourSite already does it, or every purchase counts twice.</small></div>';
				echo '<div class="ac-f"><label for="ac-ga">Google tag ID</label><input type="text" id="ac-ga" name="set[ga]" value="' . esc_attr( $s['ga'] ) . '" placeholder="G-XXXXXXX"><small>Sends page views and purchases to Google Analytics.</small></div>';
				echo '<div class="ac-f"><label for="ac-gmap">Google Address Autocomplete: API key</label><div class="ac-slugrow"><input type="text" id="ac-gmap" name="set[gmap]" value="' . esc_attr( $s['gmap'] ) . '" placeholder="AIza..." spellcheck="false" autocomplete="off"><button type="button" class="ac-btn ac-maptest" data-key="' . esc_attr( $s['gmap'] ) . '">Test key</button></div><small class="ac-mapresult" role="status"></small><small>In Google Cloud, turn on billing, then enable <b>Maps JavaScript API</b> and <b>Places API (New)</b>. Limit the key to this website: <code>' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '/*</code>, because visitors can see it. Then turn it on in each flow under Checkout Form, Form Settings.</small></div>';
				break;
			case 'scripts':
				echo '<div class="ac-f"><label for="ac-js">Global JavaScript</label><textarea class="ac-codebox" id="ac-js" name="set[js]" rows="9" spellcheck="false">' . esc_textarea( $s['js'] ) . '</textarea><small>Without the script tags.</small></div><div class="ac-f"><label for="ac-css">Global CSS</label><textarea class="ac-codebox" id="ac-css" name="set[css]" rows="9" spellcheck="false">' . esc_textarea( $s['css'] ) . '</textarea></div>';
				break;
			case 'updates':
				AmarCheckout_Updates::panel();
				break;
			case 'advanced':
				echo '<div class="ac-f"><label for="ac-max">Most orders from one internet connection in 10 minutes</label><input type="number" min="0" max="10000" id="ac-max" name="set[max_orders]" value="' . (int) $s['max_orders'] . '"><small>Stops floods of fake orders. Many mobile customers can share one connection, so keep it well above your busiest 10 minutes. 0 = no limit.</small></div>';
				$switch( 'wipe', 'Delete AmarCheckout data when the plugin is deleted', 'Off is safer: your flows and steps come back if you install the plugin again. WooCommerce orders are never deleted.' );
		}
		echo '</div></section></div></form>';
	}
}
