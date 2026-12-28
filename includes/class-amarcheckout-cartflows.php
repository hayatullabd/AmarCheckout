<?php
defined( 'ABSPATH' ) || exit;

/** Reads the export file of CartFlows and turns it into the shape of our own export file. */
class AmarCheckout_Cartflows {

	/** The flows inside a CartFlows file, or an empty array when the file is something else. */
	public static function flows( $data ) {
		if ( is_string( $data ) ) {
			$data = json_decode( $data, true ); // CartFlows encodes its file twice.
		}
		if ( ! is_array( $data ) ) {
			return array();
		}
		$list = isset( $data['steps'] ) ? array( $data ) : $data;
		return array_values( array_filter( $list, function ( $f ) {
			return is_array( $f ) && ! isset( $f['amarcheckout'] ) && ! empty( $f['steps'] ) && is_array( $f['steps'] ) && isset( reset( $f['steps'] )['type'] );
		} ) );
	}

	/** One value of a step. The file keeps post meta the way the database does: a list with one, often serialized, value. */
	private static function meta( $step, $key ) {
		$v = $step['meta'][ $key ] ?? '';
		if ( '_elementor_data' !== $key && is_array( $v ) && array_key_exists( 0, $v ) ) {
			$v = $v[0];
		}
		if ( ! is_string( $v ) || ! is_serialized( $v ) ) {
			return $v;
		}
		// Never objects: a file must not be able to start code. The round trip through JSON leaves plain values only.
		return json_decode( (string) wp_json_encode( @unserialize( $v, array( 'allowed_classes' => false ) ) ), true ); // phpcs:ignore
	}

	private static function text( $step, $key ) {
		$v = self::meta( $step, $key );
		return is_scalar( $v ) ? trim( (string) $v ) : '';
	}

	private static function yes( $step, $key ) {
		return 'yes' === self::text( $step, $key ) ? 1 : 0;
	}

	private static function design( $step ) {
		$v = self::meta( $step, '_elementor_data' );
		if ( is_array( $v ) && is_string( $v[0] ?? null ) ) {
			$v = $v[0];
		}
		$v = is_string( $v ) ? json_decode( $v, true ) : $v;
		return is_array( $v ) ? array_values( array_filter( $v, 'is_array' ) ) : array();
	}

	private static function color( $v ) {
		return is_string( $v ) && preg_match( '/^#[0-9a-f]{6}/i', $v ) ? substr( $v, 0, 7 ) : '';
	}

	/** Replaces the widgets of CartFlows with ours. $seen collects what was found. */
	private static function widgets( $els, &$seen, $title = false ) {
		$els = array_values( array_filter( $els, 'is_array' ) );
		foreach ( $els as $i => $e ) {
			$type = $e['widgetType'] ?? '';
			$set  = is_array( $e['settings'] ?? null ) ? $e['settings'] : array();
			$new  = array();
			$old  = is_string( $set['shortcode'] ?? null ) ? $set['shortcode'] : '';
			// Position, margin and display rules of the old widget stay.
			foreach ( $set as $k => $v ) {
				if ( 0 === strpos( $k, '_' ) || 0 === strpos( $k, 'hide_' ) ) {
					$new[ $k ] = $v;
				}
			}
			if ( 'checkout-form' === $type || ( 'shortcode' === $type && false !== strpos( $old, '[cartflows_checkout' ) ) ) {
				$seen['form']            = $set;
				$els[ $i ]['widgetType'] = 'amarco_checkout';
				$els[ $i ]['settings']   = $new;
			} elseif ( 'order-details-form' === $type || ( 'shortcode' === $type && false !== strpos( $old, '[cartflows_order_details' ) ) ) {
				$seen['order']           = $set;
				$els[ $i ]['widgetType'] = 'amarco_thankyou';
				$els[ $i ]['settings']   = $new + ( $title ? array( 'h_tick' => 'none', 'h_title' => 'none', 'h_text' => 'none' ) : array() );
			} elseif ( 'next-step-button' === $type ) {
				$t = '';
				foreach ( array( 'next_step_text', 'button_text', 'text', 'title' ) as $k ) {
					$t = '' === $t && is_string( $set[ $k ] ?? null ) ? $set[ $k ] : $t;
				}
				$els[ $i ]['widgetType'] = 'amarco_button';
				$els[ $i ]['settings']   = $new + array( 't_text' => '' !== $t ? $t : 'অর্ডার করুন' );
			}
			// Links that went to the next step go to the form on this page.
			$url = $set['link']['url'] ?? '';
			if ( is_string( $url ) && preg_match( '/wcf-next-step|class=wcf/', $url ) ) {
				$els[ $i ]['settings']['link']['url'] = '#order';
			}
			if ( ! empty( $e['elements'] ) && is_array( $e['elements'] ) ) {
				$els[ $i ]['elements'] = self::widgets( $e['elements'], $seen, $title );
			}
		}
		return $els;
	}

	private static function section( $widget ) {
		$id = function () {
			return substr( md5( wp_generate_uuid4() ), 0, 7 );
		};
		return array( 'id' => $id(), 'elType' => 'section', 'isInner' => false, 'settings' => array(), 'elements' => array( array( 'id' => $id(), 'elType' => 'column', 'isInner' => false, 'settings' => array( '_column_size' => 100, '_inline_size' => null ), 'elements' => array( array( 'id' => $id(), 'elType' => 'widget', 'widgetType' => $widget, 'settings' => array(), 'elements' => array() ) ) ) ) );
	}

	/** Our step from one or more of theirs. */
	private static function step( $steps, $widget, $code, &$seen ) {
		$last   = end( $steps );
		$design = array();
		$body   = '';
		foreach ( $steps as $s ) {
			$els    = self::design( $s );
			// A page with its own title above the order details and message does not need ours as well.
			$title  = false !== strpos( (string) wp_json_encode( $els ), '"widgetType":"heading"' );
			$design = array_merge( $design, self::widgets( $els, $seen, $title ) );
			$body  .= is_string( $s['post_content'] ?? null ) ? $s['post_content'] . "\n" : '';
		}
		$out = array( 'title' => $last['title'] ?? '', 'slug' => $last['title'] ?? '' );
		$tpl = self::text( $last, '_wp_page_template' );
		if ( $design ) {
			if ( ! isset( $seen[ 'amarco_checkout' === $widget ? 'form' : 'order' ] ) ) {
				$design[] = self::section( $widget );
			}
			$page = self::meta( $last, '_elementor_page_settings' );
			// The text copy inside a CartFlows file is the finished HTML of the page. Elementor makes its own.
			return $out + array( 'content' => $code, 'design' => $design, 'page' => is_array( $page ) ? $page : array(), 'template' => 'cartflows-default' === $tpl || 'default' === $tpl ? 'default' : ( 'elementor_header_footer' === $tpl ? $tpl : 'elementor_canvas' ) );
		}
		$n    = 0;
		$body = preg_replace( array( '/\[cartflows_(checkout|order_details)[^\]]*\]/', '/<!-- wp:wcfb\/(checkout-form|order-detail-form)\b.*?(\/-->|<!-- \/wp:wcfb\/\1 -->)/s' ), $code, $body, 1, $n );
		return $out + array( 'content' => $n ? $body : trim( $body . "\n\n" . $code ), 'template' => '' );
	}

	/** CartFlows saved switches in several ways over the years. */
	private static function on( $v ) {
		return in_array( $v, array( true, 1, '1', 'yes', 'on', 'true', 'checked' ), true );
	}

	private static function fields( $step, $bangla ) {
		$rows = array();
		$map  = array( 'billing_first_name' => 'name', 'billing_phone' => 'phone', 'billing_address_1' => 'address', 'billing_state' => 'district', 'billing_email' => 'email', 'order_comments' => 'note' );
		$out  = array();
		foreach ( array( 'wcf_field_order_billing', 'wcf_field_order_shipping', 'wcf_field_order_additional' ) as $k ) {
			$v    = self::meta( $step, $k );
			$rows = is_array( $v ) ? $rows + $v : $rows;
		}
		if ( ! $rows || ! self::yes( $step, 'wcf-custom-checkout-fields' ) ) {
			return null;
		}
		$built = AmarCheckout_Flow::builtin();
		foreach ( $rows as $key => $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$on    = ! empty( $r['enabled'] );
			$label = is_scalar( $r['label'] ?? '' ) ? trim( (string) ( $r['label'] ?? '' ) ) : '';
			$own   = $map[ $key ] ?? '';
			if ( '' === $own && ! empty( $r['custom'] ) && ( preg_match( '/note$/i', $label ) || preg_match( '/notes?$/', $key ) ) ) {
				$own = 'note';
			}
			// Fields that are off and unknown to us, such as country and postcode, are left behind.
			if ( isset( $out[ $own ] ) || ( '' === $own && ( ! $on || 0 === strpos( $key, 'shipping_' ) || 'billing_country' === $key ) ) ) {
				continue;
			}
			// On a Bangla page our Bangla words are better than the untouched English ones of WooCommerce.
			if ( '' !== $own && ( '' === $label || ( $bangla && ! preg_match( '/[^\x00-\x7F]/', $label ) ) ) ) {
				$label = $built[ $own ][1];
			}
			$opt = $r['options'] ?? '';
			$opt = is_array( $opt ) ? array_filter( $opt, 'is_scalar' ) : preg_split( '/[,|\n]/', (string) $opt );
			$ph  = is_scalar( $r['placeholder'] ?? '' ) ? (string) ( $r['placeholder'] ?? '' ) : '';
			$row = array(
				'key'     => $own ? $own : 'c_' . substr( md5( (string) $key ), 0, 8 ),
				'type'    => array( 'textarea' => 'textarea', 'select' => 'select', 'radio' => 'radio', 'checkbox' => 'checkbox', 'number' => 'number', 'date' => 'date', 'time' => 'time', 'datetime-local' => 'datetime', 'hidden' => 'hidden' )[ is_string( $r['type'] ?? '' ) ? $r['type'] ?? '' : '' ] ?? 'text',
				'label'   => $label,
				'ph'      => '' !== $ph || ! $own ? $ph : $built[ $own ][2],
				'on'      => $on ? 1 : 0,
				'req'     => ! empty( $r['required'] ) ? 1 : 0,
				'width'   => $on ? (int) ( $r['width'] ?? 100 ) : 100,
				'id'      => (string) $key,
				'def'     => is_scalar( $r['default'] ?? '' ) ? (string) ( $r['default'] ?? '' ) : '',
				'email'   => ! isset( $r['show_in_email'] ) || self::on( $r['show_in_email'] ) ? 1 : 0,
				'fold'    => self::on( $r['optimized'] ?? '' ) ? 1 : 0,
				'options' => implode( "\n", array_map( 'trim', $opt ) ),
			);
			$out[ $row['key'] ] = $row;
		}
		return array_values( $out );
	}

	/** The file holds no products. When its flow still lives on this very site, they are read from there. */
	private static function products( $data, $step, &$flow ) {
		$id = absint( self::text( $step, 'wcf-flow-id' ) );
		$p  = $id ? get_post( $id ) : null;
		if ( ! $p || 'cartflows_flow' !== $p->post_type || $p->post_title !== ( $data['title'] ?? '' ) ) {
			return;
		}
		$found = get_posts( array( 'post_type' => 'cartflows_step', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => 'wcf-flow-id', 'value' => $id ), array( 'key' => 'wcf-step-type', 'value' => 'checkout' ) ) ) ); // phpcs:ignore
		if ( ! $found ) {
			return;
		}
		$disc = function ( $r, $a, $b ) {
			$t = array( 'discount_percent' => 'percent', 'discount_price' => 'fixed' )[ $r['discount_type'] ?? '' ] ?? 'none';
			return array( $a => $t, $b => 'none' === $t ? '' : ( $r['discount_value'] ?? '' ) );
		};
		$opt  = get_post_meta( $found[0], 'wcf-product-options-data', true );
		foreach ( (array) get_post_meta( $found[0], 'wcf-checkout-products', true ) as $r ) {
			$pid = is_array( $r ) ? absint( $r['product'] ?? 0 ) : 0;
			if ( ! $pid || ! wc_get_product( $pid ) ) {
				continue;
			}
			$o    = is_array( $opt[ $r['unique_id'] ?? '' ] ?? null ) ? $opt[ $r['unique_id'] ] : array();
			$name = is_string( $o['product_name'] ?? null ) && false === strpos( $o['product_name'], '{' ) ? $o['product_name'] : '';
			$desc = is_string( $o['product_subtext'] ?? null ) && false === strpos( $o['product_subtext'], '{' ) ? $o['product_subtext'] : '';
			$flow['offers'][] = array( 'product' => $pid, 'qty' => max( 1, absint( $r['quantity'] ?? 1 ) ), 'label' => $name, 'desc' => $desc, 'badge' => 'yes' === ( $o['enable_highlight'] ?? '' ) && is_string( $o['highlight_text'] ?? null ) ? $o['highlight_text'] : '', 'default' => empty( $flow['offers'] ) ? 1 : 0 ) + $disc( $r, 'dtype', 'dval' );
		}
		foreach ( (array) get_post_meta( $found[0], 'wcf-order-bumps', true ) as $r ) {
			$pid = is_array( $r ) ? absint( $r['product'] ?? 0 ) : 0;
			if ( $pid && empty( $flow['bump_product'] ) && wc_get_product( $pid ) ) {
				$flow = array( 'bump_product' => $pid, 'bump_text' => wp_strip_all_tags( is_string( $r['desc_text'] ?? null ) ? $r['desc_text'] : '' ) ) + $disc( $r, 'bump_dtype', 'bump_dval' ) + $flow;
			}
		}
	}

	/**
	 * Copies the pictures of a design from the other site into the media library, so the page does not depend on that site.
	 * Attachment numbers of another site would show a wrong picture here, so they never stay.
	 */
	public static function pictures( $els, &$left ) {
		static $done = array();
		static $start = 0;
		$start = $start ? $start : time();
		foreach ( $els as $k => $v ) {
			if ( ! is_array( $v ) ) {
				continue;
			}
			$url = $v['url'] ?? '';
			if ( ! array_key_exists( 'id', $v ) || ! is_string( $url ) || ! preg_match( '/^https?:\/\/[^?#]+\.(jpe?g|png|webp|gif|avif)$/i', $url ) ) {
				$els[ $k ] = self::pictures( $v, $left );
				continue;
			}
			if ( ! isset( $done[ $url ] ) ) {
				$own = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
				$new = $own ? array( 'id' => attachment_url_to_postid( $url ), 'url' => $url ) : null;
				if ( ! $own && current_user_can( 'upload_files' ) && time() - $start < 60 && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->templates_manager ) ) {
					$new = \Elementor\Plugin::$instance->templates_manager->get_import_images_instance()->import( array( 'id' => absint( $v['id'] ), 'url' => $url ) );
				}
				if ( empty( $new['url'] ) || ( ! $own && empty( $new['id'] ) ) ) {
					$new = array( 'id' => '', 'url' => $url );
					$left++;
				}
				$done[ $url ] = array( 'id' => $new['id'] ? $new['id'] : '', 'url' => $new['url'] );
			}
			$els[ $k ] = array_merge( $v, $done[ $url ] );
		}
		return $els;
	}

	/** Returns array( title, flow, steps, notes ). */
	public static function convert( $data ) {
		$by    = array();
		$notes = array();
		foreach ( $data['steps'] as $s ) {
			if ( is_array( $s ) && is_string( $s['type'] ?? null ) ) {
				$by[ $s['type'] ][] = $s;
			}
		}
		$seen = array();
		$main = $by['checkout'][0] ?? array( 'title' => $data['title'] ?? '', 'meta' => array() );
		$land = $by['landing'] ?? array();
		if ( $land ) {
			$notes[] = 'The landing page and the checkout of CartFlows are now one page, with the order form below.';
		}
		$steps  = array( 'checkout' => self::step( array_merge( $land, array( $main ) ), 'amarco_checkout', '[amarcheckout id="0"]', $seen ) );
		$bangla = (bool) preg_match( '/[\x{0980}-\x{09FF}]/u', wp_json_encode( $steps['checkout'], JSON_UNESCAPED_UNICODE ) );
		$form   = $seen['form'] ?? array();
		$flow   = array(
			'offers'    => array(),
			'mode'      => 'multiple-selection' === self::text( $main, 'wcf-product-options' ) ? 'multi' : 'single',
			'coupon_on' => self::yes( $main, 'wcf-show-coupon-field' ),
			'gmap'      => self::yes( $main, 'wcf-google-autoaddress' ),
			'btn_lock'  => self::yes( $main, 'wcf-checkout-place-order-button-lock' ),
			'tab_anim'  => self::yes( $main, 'wcf-animate-browser-tab' ),
		);
		foreach ( array( 'qty' => 'wcf-enable-product-quantity', 'btn_total' => 'wcf-checkout-place-order-button-price-display', 'images' => 'wcf-order-review-show-product-images' ) as $k => $m ) {
			if ( '' !== self::text( $main, $m ) ) {
				$flow[ $k ] = self::yes( $main, $m );
			}
		}
		if ( $form ) {
			$flow['heading'] = ''; // The page around the form has its own.
		}
		$layout = is_string( $form['layout'] ?? null ) && '' !== $form['layout'] ? $form['layout'] : self::text( $main, 'wcf-checkout-layout' );
		if ( false !== strpos( $layout, 'one-column' ) ) {
			$flow['layout'] = 'one';
		}
		$coupon = self::meta( $main, 'wcf-checkout-discount-coupon' );
		if ( is_array( $coupon ) && is_string( $coupon[0] ?? null ) ) {
			$flow['coupon_auto'] = $coupon[0];
		}
		$btn = self::text( $main, 'wcf-checkout-place-order-button-text' );
		if ( '' !== $btn && ( ! $bangla || preg_match( '/[^\x00-\x7F]/', $btn ) ) ) {
			$flow['button'] = $btn;
		}
		$accent = self::color( $form['global_primary_color'] ?? self::text( $main, 'wcf-primary-color' ) );
		$bg     = self::color( $form['btn_background_color_color'] ?? self::text( $main, 'wcf-submit-bg-color' ) );
		$ink    = self::color( $form['btn_text_color'] ?? '' );
		if ( $accent ) {
			$flow['accent'] = $accent;
		}
		if ( $bg && $bg !== $accent ) {
			$flow['btn_bg'] = $bg;
		}
		$bg = $bg ? $bg : $accent;
		if ( $ink ) {
			$flow['btn_color'] = $ink;
		} elseif ( $bg && wc_hex_is_light( $bg ) ) {
			$flow['btn_color'] = '#1c211d'; // White on a light button cannot be read.
		}
		$fields = self::fields( $main, $bangla );
		if ( $fields ) {
			$flow['fields'] = $fields;
		}
		foreach ( WC_Shipping_Zones::get_zones() as $z ) {
			if ( ! empty( $z['shipping_methods'] ) ) {
				$flow['own_ship'] = 0; // CartFlows shows the charges of WooCommerce, so this flow does too.
			}
		}
		$flow['co_css'] = trim( self::text( array( 'meta' => $data['flow_meta'] ?? array() ), 'wcf-flow-custom-css' ) . "\n" . self::text( $main, 'wcf-step-custom-css' ) );
		$flow['co_js']  = trim( self::text( array( 'meta' => $data['flow_meta'] ?? array() ), 'wcf-flow-custom-js' ) . "\n" . self::text( $main, 'wcf-step-custom-js' ) );
		if ( '' !== self::text( $main, 'wcf-custom-script' ) . self::text( array( 'meta' => $data['flow_meta'] ?? array() ), 'wcf-flow-custom-script' ) ) {
			$notes[] = 'Custom scripts of CartFlows were not taken over. Add tracking codes under Settings instead.';
		}

		$end = $by['thankyou'][0] ?? null;
		if ( $end ) {
			$got  = array();
			$steps['thankyou'] = self::step( array( $end ), 'amarco_thankyou', '[amarcheckout_thankyou]', $got );
			if ( self::yes( $end, 'wcf-show-tq-redirect-section' ) && '' !== self::text( $end, 'wcf-tq-redirect-link' ) ) {
				$flow['ty_redirect'] = 1;
				$flow['thanks_url']  = self::text( $end, 'wcf-tq-redirect-link' );
			}
		}
		if ( array_intersect( array( 'upsell', 'downsell', 'optin' ), array_keys( $by ) ) ) {
			$notes[] = 'Upsell, downsell and opt-in steps were not taken over. Choose an upsell product under Upsell.';
		}
		self::products( $data, $main, $flow );
		$notes[] = $flow['offers'] ? 'Products were read from the CartFlows flow on this site.' : '<b>CartFlows does not put products in its file.</b> Choose the products and prices below.';
		return array( 'title' => $data['title'] ?? '', 'flow' => $flow, 'steps' => $steps, 'notes' => $notes );
	}
}
