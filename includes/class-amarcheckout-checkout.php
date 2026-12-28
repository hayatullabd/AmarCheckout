<?php
defined( 'ABSPATH' ) || exit;

/** Storefront form and its AJAX endpoints. */
class AmarCheckout_Checkout {

	public static function init() {
		add_action( 'wp_ajax_amarco_confirm', array( __CLASS__, 'ajax_confirm' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 5 );
		add_shortcode( 'amarcheckout', function ( $a ) {
			return AmarCheckout_Checkout::render( absint( is_array( $a ) && isset( $a['id'] ) ? $a['id'] : 0 ) );
		} );
		foreach ( array( 'ping', 'lead', 'order', 'upsell', 'coupon', 'rates' ) as $a ) {
			add_action( "wp_ajax_amarco_$a", array( __CLASS__, "ajax_$a" ) );
			add_action( "wp_ajax_nopriv_amarco_$a", array( __CLASS__, "ajax_$a" ) );
		}
		add_action( 'template_redirect', array( __CLASS__, 'preview' ), -1 );
		add_filter( 'woocommerce_email_order_meta_fields', function ( $f, $admin, $order ) {
			foreach ( (array) $order->get_meta( '_amarco_fields' ) as $i => $x ) {
				// Hidden answers are notes for the shop, not for the customer.
				if ( is_array( $x ) && ( $x['email'] ?? 1 ) && ( $admin || empty( $x['hidden'] ) ) ) {
					$f[ 'amarco_' . $i ] = array( 'label' => esc_html( $x[0] ), 'value' => esc_html( $x[1] ) );
				}
			}
			return $f;
		}, 10, 3 );
	}

	public static function assets() {
		wp_register_style( 'amarco', AMARCHECKOUT_URL . 'assets/front.css', array(), AMARCHECKOUT_VERSION );
		wp_register_script( 'amarco-ty', AMARCHECKOUT_URL . 'assets/thankyou.js', array(), AMARCHECKOUT_VERSION, true );
		wp_register_script( 'amarco', AMARCHECKOUT_URL . 'assets/front.js', array(), AMARCHECKOUT_VERSION, true );
	}

	private static $flow = null;

	public static function messages() {
		return AmarCheckout_Flow::all_texts( self::$flow );
	}

	public static function gateway_title( $gw, $texts ) {
		return 'cod' === $gw->id ? $texts['cod'] : wp_strip_all_tags( $gw->get_title() );
	}

	/** Gateways this flow may use. COD works even when it is off for the normal checkout. */
	public static function gateways( $flow ) {
		$out = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gw ) {
			if ( in_array( $id, $flow['gateways'], true ) && ( 'cod' === $id || 'yes' === $gw->enabled ) ) {
				$out[ $id ] = $gw;
			}
		}
		return $out;
	}

	public static function districts() {
		$c = WC()->countries->get_base_country();
		$s = WC()->countries->get_states( $c );
		return is_array( $s ) ? $s : array();
	}

	/** Names Google may use for a district, per WooCommerce code: old English spellings and Bangla. */
	private static function district_names() {
		$out = array();
		foreach ( self::districts() as $code => $name ) {
			$out[ $code ] = array( trim( html_entity_decode( $name ) ) );
		}
		$also = array(
			'BD-01' => 'বান্দরবান', 'BD-02' => 'বরগুনা', 'BD-03' => 'Bogra|বগুড়া', 'BD-04' => 'ব্রাহ্মণবাড়িয়া', 'BD-05' => 'বাগেরহাট', 'BD-06' => 'Barisal|বরিশাল', 'BD-07' => 'ভোলা', 'BD-08' => 'Comilla|কুমিল্লা',
			'BD-09' => 'চাঁদপুর', 'BD-10' => 'Chittagong|চট্টগ্রাম', 'BD-11' => 'Coxs Bazar|কক্সবাজার', 'BD-12' => 'চুয়াডাঙ্গা', 'BD-13' => 'ঢাকা', 'BD-14' => 'দিনাজপুর', 'BD-15' => 'ফরিদপুর', 'BD-16' => 'ফেনী',
			'BD-17' => 'গোপালগঞ্জ', 'BD-18' => 'গাজীপুর', 'BD-19' => 'গাইবান্ধা', 'BD-20' => 'Hobiganj|হবিগঞ্জ', 'BD-21' => 'জামালপুর', 'BD-22' => 'Jessore|যশোর', 'BD-23' => 'Jhenaidaha|ঝিনাইদহ', 'BD-24' => 'Jaipurhat|জয়পুরহাট',
			'BD-25' => 'Jhalokathi|Jhalakathi|ঝালকাঠি', 'BD-26' => 'কিশোরগঞ্জ', 'BD-27' => 'খুলনা', 'BD-28' => 'কুড়িগ্রাম', 'BD-29' => 'Khagrachari|খাগড়াছড়ি', 'BD-30' => 'কুষ্টিয়া', 'BD-31' => 'লক্ষ্মীপুর', 'BD-32' => 'লালমনিরহাট',
			'BD-33' => 'মানিকগঞ্জ', 'BD-34' => 'ময়মনসিংহ', 'BD-35' => 'মুন্সিগঞ্জ|মুন্সীগঞ্জ', 'BD-36' => 'মাদারীপুর', 'BD-37' => 'মাগুরা', 'BD-38' => 'Maulvibazar|Moulavibazar|মৌলভীবাজার', 'BD-39' => 'মেহেরপুর', 'BD-40' => 'নারায়ণগঞ্জ',
			'BD-41' => 'Netrokona|নেত্রকোনা|নেত্রকোণা', 'BD-42' => 'Narsinghdi|নরসিংদী', 'BD-43' => 'নড়াইল', 'BD-44' => 'নাটোর', 'BD-45' => 'Chapai Nawabganj|Chapainawabganj|চাঁপাইনবাবগঞ্জ', 'BD-46' => 'নীলফামারী', 'BD-47' => 'নোয়াখালী', 'BD-48' => 'নওগাঁ',
			'BD-49' => 'পাবনা', 'BD-50' => 'Perojpur|পিরোজপুর', 'BD-51' => 'পটুয়াখালী', 'BD-52' => 'পঞ্চগড়', 'BD-53' => 'রাজবাড়ী', 'BD-54' => 'রাজশাহী', 'BD-55' => 'রংপুর', 'BD-56' => 'রাঙ্গামাটি|রাঙামাটি',
			'BD-57' => 'শেরপুর', 'BD-58' => 'সাতক্ষীরা', 'BD-59' => 'Sirajgonj|সিরাজগঞ্জ', 'BD-60' => 'সিলেট', 'BD-61' => 'সুনামগঞ্জ', 'BD-62' => 'শরীয়তপুর', 'BD-63' => 'টাঙ্গাইল', 'BD-64' => 'ঠাকুরগাঁও',
		);
		foreach ( $also as $code => $names ) {
			if ( isset( $out[ $code ] ) ) {
				$out[ $code ] = array_merge( $out[ $code ], explode( '|', $names ) );
			}
		}
		return $out;
	}

	private static function admin_note( $text ) {
		return current_user_can( AmarCheckout_Settings::CAP ) ? '<p style="padding:12px;border:1px dashed #b32d2e;color:#b32d2e">AmarCheckout: ' . esc_html( $text ) . ' (only admins see this)</p>' : '';
	}

	public static function render( $id, $over = array(), $flow = null ) {
		$flow = $flow ? $flow : AmarCheckout_Flow::live( $id );
		if ( ! $flow ) {
			return self::admin_note( 'select a published flow.' );
		}
		$flow   = $over + $flow;
		$offers = AmarCheckout_Flow::offers( $flow );
		if ( ! $offers ) {
			return self::admin_note( 'this flow has no usable product. Add a simple product or one variation.' );
		}
		self::assets();
		wp_enqueue_style( 'amarco' );
		wp_enqueue_script( 'amarco' );

		self::$flow = $flow;
		$t          = self::messages();
		// Hidden answers are added on the server, so the page does not give them away.
		$fields     = array_values( array_filter( self::fields( $flow ), function ( $f ) { return 'hidden' !== $f['type']; } ) );

		$bump     = AmarCheckout_Flow::extra( $flow, 'bump' );
		$gateways = self::gateways( $flow );
		$multi    = 'multi' === $flow['mode'];
		$uid      = 'amarco-' . $id . '-' . wp_unique_id();

		// Only offers in stock can be preselected; single mode always starts with one.
		$usable   = array_keys( array_filter( $offers, function ( $o ) { return $o['in_stock']; } ) );
		$selected = array_values( array_filter( $usable, function ( $i ) use ( $offers ) { return $offers[ $i ]['default']; } ) );
		if ( ! $selected ) {
			$selected = array_slice( $usable, 0, 1 );
		}
		if ( ! $multi ) {
			$selected = array_slice( $selected, 0, 1 );
		}

		// WooCommerce charges depend on the basket, so the script asks again after every change.
		if ( $flow['own_ship'] ) {
			$areas = self::areas( $flow );
		} else {
			$start = self::basket( $flow, $offers, array_fill_keys( $selected, 1 ) );
			$areas = self::areas( $flow, $start[0], $start[1] );
		}

		$data = array(
			'id'       => $id,
			'ajax'     => admin_url( 'admin-ajax.php' ),
			'multi'    => $multi,
			'bdPhone'  => (bool) $flow['bd_phone'],
			'capture'  => (bool) $flow['capture'],
			'remember' => (bool) $flow['remember'],
			'freeMin'  => ! $flow['own_ship'] || '' === $flow['free_min'] ? null : (float) $flow['free_min'],
			'offers'   => array_map( function ( $o ) use ( $flow ) { return array( 'name' => $o['name'], 'amount' => $o['amount'], 'free' => (bool) $o['free_ship'], 'n' => 'pieces' === $flow['deal_count'] ? (int) $o['qty'] : 1, 'item' => AmarCheckout_Pixels::offer_item( $o ) ); }, $offers ),
			'deals'    => array_map( function ( $r ) { return array( 'by' => $r['by'], 'min' => (float) $r['min'], 'type' => $r['type'], 'val' => (float) $r['val'] ); }, AmarCheckout_Flow::deals( $flow ) ),
			'dealTip'  => $flow['deal_note'] && ( $flow['qty'] || $multi ),
			'dealMix'  => (bool) $flow['deal_coupon'],
			'bump'     => $bump ? array( 'name' => $bump['name'], 'amount' => $bump['amount'] ) : null,
			'woo'      => ! $flow['own_ship'],
			'freeList' => (bool) $flow['free_areas'],
			'money'    => array(
				'format' => get_woocommerce_price_format(),
				'symbol' => html_entity_decode( get_woocommerce_currency_symbol() ),
				'dec'    => wc_get_price_decimals(),
				'point'  => wc_get_price_decimal_separator(),
				'sep'    => wc_get_price_thousand_separator(),
			),
			'button'   => $flow['button'],
			'msg'      => $t,
			'auto'     => $flow['coupon_auto'],
			'tabText'  => $flow['tab_anim'] ? $t['tab'] : '',
			'btnTotal' => (bool) $flow['btn_total'],
			'fields'   => array_map( function ( $f ) { return array( 'n' => $f['name'], 'type' => $f['type'], 'label' => $f['label'], 'req' => (bool) $f['req'], 'def' => AmarCheckout_Flow::start( $f ), 'min' => $f['min'], 'max' => $f['max'] ); }, $fields ),
		);
		$key = $flow['gmap'] ? AmarCheckout_Settings::get( 'gmap' ) : '';
		if ( $key ) {
			$data['maps'] = array( 'key' => $key, 'country' => strtolower( WC()->countries->get_base_country() ), 'districts' => (object) ( array_filter( $fields, function ( $f ) { return 'district' === $f['type']; } ) ? self::district_names() : array() ) );
		}
		$data['offers'] = (object) $data['offers'];

		ob_start();
		?>
		<div class="amarco<?php echo 'one' === $flow['layout'] ? ' of-single' : ''; ?>" id="<?php echo esc_attr( $uid ); ?>" style="<?php echo esc_attr( AmarCheckout_Flow::style( $flow ) ); ?>" data-amarco="<?php echo esc_attr( wp_json_encode( $data ) ); ?>">
		<form class="of-form" novalidate>
			<?php if ( $flow['heading'] ) : ?><h2 class="of-heading"><?php echo esc_html( $flow['heading'] ); ?></h2><?php endif; ?>
			<?php if ( $flow['subheading'] ) : ?><p class="of-sub"><?php echo nl2br( esc_html( $flow['subheading'] ) ); ?></p><?php endif; ?>
			<div class="of-offers" role="group" aria-label="প্যাকেজ">
			<?php foreach ( $offers as $i => $o ) : $in = $o['in_stock']; ?>
				<div class="of-offer<?php echo ( $in ? '' : ' of-out' ) . ( $o['badge'] && 'name' !== $flow['badge_pos'] ? ' of-tagged' : '' ) . ( $flow['images'] ? '' : ' of-noimg' ); ?>">
					<label class="of-pick">
						<input type="<?php echo $multi ? 'checkbox' : 'radio'; ?>" name="offer[]" value="<?php echo (int) $i; ?>" aria-describedby="<?php echo esc_attr( "$uid-p$i" ); ?>" <?php checked( in_array( $i, $selected, true ) ); disabled( ! $in ); ?>>
						<?php echo ! $flow['images'] ? '' : $o['obj']->get_image( 'woocommerce_gallery_thumbnail', array( 'class' => 'of-img', 'alt' => '' ) ); // phpcs:ignore ?>
						<span class="of-info">
							<span class="of-name"><?php echo esc_html( $o['name'] ); ?></span>
							<?php if ( $o['badge'] ) : ?><span class="of-badge of-at-<?php echo esc_attr( $flow['badge_pos'] ); ?>"><?php echo esc_html( $o['badge'] ); ?></span><?php endif; ?>
							<?php if ( ! empty( $o['desc'] ) ) : ?><span class="of-desc"><?php echo nl2br( esc_html( $o['desc'] ) ); ?></span><?php endif; ?>
							<?php if ( ! $in ) : ?><span class="of-stock"><?php echo esc_html( $t['soldout'] ); ?></span><?php endif; ?>
						</span>
					</label>
					<div class="of-buy">
						<span class="of-price" id="<?php echo esc_attr( "$uid-p$i" ); ?>">
							<?php if ( '' !== $o['compare'] && (float) $o['compare'] > $o['amount'] ) : ?><del><?php echo esc_html( AmarCheckout_Flow::money( $o['compare'] ) ); ?></del><?php endif; ?>
							<strong><?php echo esc_html( AmarCheckout_Flow::money( $o['amount'] ) ); ?></strong>
						</span>
						<?php if ( $flow['qty'] && $in ) : ?>
						<div class="of-qty">
							<button type="button" data-step="-1" aria-label="কমান">&minus;</button>
							<input type="text" inputmode="numeric" name="qty[<?php echo (int) $i; ?>]" value="1" readonly aria-label="পরিমাণ">
							<button type="button" data-step="1" aria-label="বাড়ান">+</button>
						</div>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
			</div>
			<?php if ( AmarCheckout_Flow::deals( $flow ) ) : ?><div class="of-deal" role="status" hidden></div><?php endif; ?>
			<div class="of-cols">
				<div class="of-main">
					<?php
					echo '<div class="of-fields">';
					foreach ( $fields as $f ) {
						self::field( $uid, $f );
					}
					echo '</div>';
					?>
					<p class="of-hp" aria-hidden="true"><label>Website <input type="text" name="of_website" tabindex="-1" autocomplete="off"></label></p>
					<?php if ( $areas || ! $flow['own_ship'] ) : ?>
					<fieldset class="of-set of-areas"<?php echo $areas ? '' : ' hidden'; ?>><legend><?php echo esc_html( $t['delivery'] ); ?></legend>
						<p class="of-free" hidden><?php echo esc_html( $t['free_line'] ); ?></p>
						<?php foreach ( (array) $areas as $s ) : ?>
						<label class="of-row"><input type="radio" name="shipping" value="<?php echo esc_attr( $s['id'] ); ?>" data-cost="<?php echo esc_attr( $s['cost'] ); ?>" <?php checked( $s['on'] ); ?>><span><?php echo esc_html( $s['label'] ); ?></span><b><?php echo esc_html( $s['cost'] > 0 ? AmarCheckout_Flow::money( $s['cost'] ) : $t['free'] ); ?></b></label>
						<?php endforeach; ?>
					</fieldset>
					<?php endif; ?>
				</div>
				<div class="of-side">
					<?php if ( $bump ) : ?>
					<label class="of-bump"><input type="checkbox" name="bump" value="1">
						<span><b><?php echo esc_html( $flow['bump_title'] ); ?></b>
						<span><?php echo esc_html( $bump['name'] ); ?> &middot; <?php if ( $bump['amount'] < $bump['base'] ) : ?><del><?php echo esc_html( AmarCheckout_Flow::money( $bump['base'] ) ); ?></del> <?php endif; ?><?php echo esc_html( AmarCheckout_Flow::money( $bump['amount'] ) ); ?></span>
						<?php if ( $flow['bump_text'] ) : ?><small><?php echo nl2br( esc_html( $flow['bump_text'] ) ); ?></small><?php endif; ?></span>
					</label>
					<?php endif; ?>
					<?php if ( $flow['coupon_on'] ) : ?><details class="of-fold of-cfold"><summary><?php echo esc_html( $t['coupon_ask'] ); ?></summary><div class="of-coupon"><input type="text" class="of-code" aria-label="<?php echo esc_attr( $t['coupon'] ); ?>" placeholder="<?php echo esc_attr( $t['coupon'] ); ?>" autocomplete="off"><button type="button"><?php echo esc_html( $t['coupon_btn'] ); ?></button><small role="status"></small></div></details><?php endif; ?>
					<div class="of-summary" aria-live="polite"<?php echo $flow['summary'] ? '' : ' hidden'; ?>></div>
					<fieldset class="of-set of-pay<?php echo count( $gateways ) < 2 && ! ( $gateways && reset( $gateways )->has_fields ) ? ' of-one' : ''; ?>"><legend><?php echo esc_html( $t['pay'] ); ?></legend>
						<?php $first = true; foreach ( $gateways as $gid => $gw ) : ?>
						<label class="of-row"><input type="radio" name="payment_method" value="<?php echo esc_attr( $gid ); ?>" <?php checked( $first ); ?>><span><?php echo esc_html( self::gateway_title( $gw, $t ) ); ?></span></label>
						<?php if ( $gw->has_fields ) : ?><div class="of-gwf" data-gw="<?php echo esc_attr( $gid ); ?>"><?php $gw->payment_fields(); ?></div><?php endif; ?>
						<?php $first = false; endforeach; ?>
					</fieldset>
					<p class="of-error" role="alert" hidden></p>
					<button type="submit" class="of-btn<?php echo $flow['btn_lock'] ? ' of-lock' : ''; ?>"<?php echo $usable ? '' : ' disabled'; ?>><?php echo esc_html( $flow['button'] ); ?></button>
					<?php if ( $flow['btn_note'] ) : ?><p class="of-note"><?php echo nl2br( esc_html( $flow['btn_note'] ) ); ?></p><?php endif; ?>
				</div>
			</div>
			<noscript><p class="of-error">অর্ডার করতে ব্রাউজারে JavaScript চালু করুন।</p></noscript>
		</form>
		<?php if ( $flow['sticky'] && $usable ) : ?><div class="of-sticky" hidden><button type="button" class="of-btn"><?php echo esc_html( $flow['button'] ); ?></button></div><?php endif; ?>
		</div>
		<?php
		// Collapse whitespace between tags so wpautop cannot inject stray paragraphs.
		return preg_replace( '/>\s*\n\s*</', '><', ob_get_clean() );
	}

	/** Active fields. Custom ones get their own input name so they cannot clash with gateway fields. */
	public static function fields( $flow ) {
		$out = array();
		foreach ( $flow['fields'] as $f ) {
			if ( ! $f['on'] || ( 'district' === $f['type'] && ! self::districts() ) || ( AmarCheckout_Flow::has_choices( $f['type'] ) && ! AmarCheckout_Flow::options( $f ) ) ) {
				continue;
			}
			$f['name'] = 0 === strpos( $f['key'], 'c_' ) ? 'amarco_' . $f['key'] : $f['key'];
			$out[]     = $f;
		}
		return $out;
	}

	private static function field( $uid, $f ) {
		$id    = $uid . '-' . $f['key'];
		$star  = $f['req'] ? ' <i>*</i>' : '';
		$auto  = array( 'name' => 'name', 'phone' => 'tel', 'address' => 'street-address', 'email' => 'email', 'district' => 'address-level1' );
		$attr  = 'id="' . esc_attr( $id ) . '" name="' . esc_attr( $f['name'] ) . '"' . ( $f['req'] ? ' aria-required="true"' : '' );
		$text  = $attr . ' autocomplete="' . ( $auto[ $f['key'] ] ?? 'off' ) . '" placeholder="' . esc_attr( $f['ph'] ) . '"';
		$width = 50 === (int) $f['width'] ? ' of-half' : ( 33 === (int) $f['width'] ? ' of-third' : '' );
		$class = 'of-field' . $width;
		$start = AmarCheckout_Flow::start( $f );
		if ( $f['fold'] && ! $f['req'] && 'checkbox' !== $f['type'] ) {
			echo '<details class="of-fold' . $width . '"><summary>' . esc_html( $f['label'] ) . '</summary>'; // phpcs:ignore
			self::field( $uid, array( 'fold' => 0, 'width' => 100 ) + $f );
			echo '</details>';
			return;
		}
		if ( 'checkbox' === $f['type'] ) {
			echo '<p class="' . $class . '"><label class="of-tickbox" for="' . esc_attr( $id ) . '"><input type="checkbox" value="1" ' . $attr . checked( $start, '1', false ) . '><span>' . esc_html( $f['label'] ) . $star . '</span></label></p>'; // phpcs:ignore
			return;
		}
		if ( 'radio' === $f['type'] ) {
			echo '<fieldset class="of-set of-choice' . $width . '" role="radiogroup"' . ( $f['req'] ? ' aria-required="true"' : '' ) . '><legend>' . esc_html( $f['label'] ) . $star . '</legend>'; // phpcs:ignore
			foreach ( array_unique( AmarCheckout_Flow::options( $f ) ) as $o ) {
				echo '<label class="of-row"><input type="radio" name="' . esc_attr( $f['name'] ) . '" value="' . esc_attr( $o ) . '"' . checked( $start, $o, false ) . '><span>' . esc_html( $o ) . '</span></label>';
			}
			echo '</fieldset>';
			return;
		}
		echo '<p class="' . $class . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . $star . '</label>'; // phpcs:ignore
		if ( 'textarea' === $f['type'] ) {
			echo '<textarea rows="2" ' . $text . '>' . esc_textarea( $start ) . '</textarea>'; // phpcs:ignore
		} elseif ( in_array( $f['type'], array( 'select', 'district' ), true ) ) {
			$opts = AmarCheckout_Flow::options( $f );
			$opts = 'district' === $f['type'] ? self::districts() : array_combine( $opts, $opts );
			echo '<select ' . $attr . '><option value="">' . esc_html( '' !== $f['ph'] ? $f['ph'] : '---' ) . '</option>'; // phpcs:ignore
			foreach ( $opts as $v => $l ) {
				echo '<option value="' . esc_attr( $v ) . '"' . selected( $start, (string) $v, false ) . '>' . esc_html( html_entity_decode( $l ) ) . '</option>';
			}
			echo '</select>';
		} else {
			// The script sets the limits of dates, because "today" must be right on a cached page too.
			echo '<input type="' . esc_attr( 'datetime' === $f['type'] ? 'datetime-local' : $f['type'] ) . '" ' . ( 'number' === $f['type'] ? 'step="any" ' : '' ) . $text . ( '' === $start ? '' : ' value="' . esc_attr( $start ) . '"' ) . '>'; // phpcs:ignore
		}
		echo '</p>';
	}

	/* ---------- AJAX ---------- */

	private static function post( $k ) {
		return isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore
	}

	private static function flow_or_die() {
		$flow = AmarCheckout_Flow::live( absint( self::post( 'flow' ) ) );
		if ( ! $flow ) {
			wp_send_json_error( array( 'message' => self::messages()['failed'] ) );
		}
		self::$flow = $flow;
		return $flow;
	}

	/** Cached pages can hold an expired nonce, so the form always asks for a fresh one. */
	private static function check_nonce() {
		if ( ! wp_verify_nonce( self::post( 'nonce' ), 'amarco' ) ) {
			wp_send_json_error( array( 'code' => 'nonce', 'nonce' => wp_create_nonce( 'amarco' ) ) );
		}
	}

	public static function phone( $raw, $bd ) {
		$raw = str_replace( array( '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ), range( 0, 9 ), $raw );
		$n   = preg_replace( '/\D/', '', $raw );
		if ( $bd ) {
			$n = preg_replace( '/^(00)?88(?=01)/', '', $n );
			return preg_match( '/^01[3-9]\d{8}$/', $n ) ? $n : '';
		}
		return strlen( $n ) >= 7 && strlen( $n ) <= 15 ? ( '+' === substr( trim( $raw ), 0, 1 ) ? '+' : '' ) . $n : '';
	}

	public static function ajax_ping() {
		nocache_headers();
		$flow = self::flow_or_die();
		if ( self::post( 'view' ) && ! current_user_can( 'edit_posts' ) ) {
			AmarCheckout_Flow::bump_stat( $flow['id'], 'views' );
		}
		wp_send_json_success( array( 'nonce' => wp_create_nonce( 'amarco' ) ) );
	}

	/** Chosen offers as row => customer quantity. */
	private static function chosen( $flow, $offers ) {
		$picked = isset( $_POST['offer'] ) ? array_unique( array_map( 'absint', (array) $_POST['offer'] ) ) : array(); // phpcs:ignore
		$qty    = isset( $_POST['qty'] ) ? (array) $_POST['qty'] : array(); // phpcs:ignore
		if ( 'multi' !== $flow['mode'] ) {
			$picked = array_slice( $picked, 0, 1 );
		}
		$out = array();
		foreach ( $picked as $i ) {
			if ( isset( $offers[ $i ] ) ) {
				$out[ $i ] = $flow['qty'] && isset( $qty[ $i ] ) && is_scalar( $qty[ $i ] ) ? min( 50, max( 1, absint( $qty[ $i ] ) ) ) : 1;
			}
		}
		return $out;
	}

	public static function ajax_lead() {
		$flow = self::flow_or_die();
		self::check_nonce();
		list( $values, , $all ) = self::read_fields( $flow, false );
		if ( $flow['capture'] && $values['phone'] && ! self::post( 'of_website' ) ) {
			AmarCheckout_Leads::save( $flow['id'], array( 'phone' => $values['phone'], 'name' => $values['name'] ?? '', 'address' => $values['address'] ?? '' ) + self::lead_data( $flow, $all ) );
		}
		wp_send_json_success();
	}

	private static function fail( $key, $field = '' ) {
		wp_send_json_error( array( 'message' => self::messages()[ $key ], 'field' => $field ) );
	}

	private static function out_of_range( $f ) {
		$min  = AmarCheckout_Flow::limit( $f, 'min' );
		$max  = AmarCheckout_Flow::limit( $f, 'max' );
		$both = '' !== $min && '' !== $max ? "($min - $max)" : ( '' !== $min ? "(≥ $min)" : ( '' !== $max ? "(≤ $max)" : '' ) );
		wp_send_json_error( array( 'message' => str_replace( array( '{field}', ' {limits}', '{limits}' ), array( $f['label'], '' === $both ? '' : " $both", $both ), self::messages()['range'] ), 'field' => $f['name'] ) );
	}

	private static function add_line( $order, $product, $qty, $amount ) {
		$net = (float) wc_get_price_excluding_tax( $product, array( 'qty' => 1, 'price' => $amount ) );
		return $order->add_product( $product, $qty, array( 'subtotal' => $net, 'total' => $net ) );
	}

	/**
	 * Posted answers as array( built-in values, own fields for the order, everything by input name ).
	 * With $strict a missing or wrong answer ends the request with a message for that field.
	 */
	private static function read_fields( $flow, $strict = true ) {
		$states = self::districts();
		$values = array( 'phone' => '' );
		$custom = array();
		$all    = array();
		foreach ( self::fields( $flow ) as $f ) {
			$raw = isset( $_POST[ $f['name'] ] ) && is_string( $_POST[ $f['name'] ] ) ? wp_unslash( $_POST[ $f['name'] ] ) : ''; // phpcs:ignore
			$v   = mb_substr( trim( 'textarea' === $f['type'] ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw ) ), 0, 2000 );
			if ( 'hidden' === $f['type'] ) {
				$v = $f['def'];
			} elseif ( 'phone' === $f['key'] ) {
				$v = self::phone( $v, $flow['bd_phone'] );
				if ( ! $v && $strict ) {
					self::fail( 'phone', 'phone' );
				}
			} elseif ( 'district' === $f['type'] && ! isset( $states[ $v ] ) ) {
				$v = '';
			} elseif ( AmarCheckout_Flow::has_choices( $f['type'] ) && ! in_array( $v, AmarCheckout_Flow::options( $f ), true ) ) {
				$v = '';
			} elseif ( 'email' === $f['type'] && '' !== $v && ! is_email( $v ) ) {
				if ( $strict ) {
					self::fail( 'email', $f['name'] );
				}
				$v = '';
			} elseif ( '' !== $v && ! AmarCheckout_Flow::well_formed( $f['type'], $v ) ) {
				if ( $strict ) {
					self::out_of_range( $f );
				}
				$v = '';
			} elseif ( $strict && '' !== $v && ! AmarCheckout_Flow::in_limits( $f, $v ) ) {
				self::out_of_range( $f );
			}
			if ( $strict && $f['req'] && '' === $v ) {
				wp_send_json_error( array( 'message' => str_replace( '{field}', $f['label'], self::messages()['required'] ), 'field' => $f['name'] ) );
			}
			if ( 0 === strpos( $f['key'], 'c_' ) ) {
				if ( '' !== $v ) {
					$shown    = 'checkbox' === $f['type'] ? '✓' : ( 'datetime' === $f['type'] ? str_replace( 'T', ' ', $v ) : $v );
					$custom[] = array( $f['label'], $shown, 'id' => $f['id'], 'raw' => $v, 'email' => $f['email'], 'hidden' => 'hidden' === $f['type'] ? 1 : 0 );
				}
			} else {
				$values[ $f['key'] ] = $v;
			}
			$all[ $f['name'] ] = $v;
		}
		return array( $values, $custom, $all );
	}

	/** Everything about the money, always worked out here. Without $strict, problems are left out instead of ending the request. */
	private static function price( $flow, $offers, $chosen, $district, $strict = true ) {
		list( $lines, $subtotal, $free, $bump ) = self::basket( $flow, $offers, $chosen );
		$need = array();
		foreach ( $lines as $l ) { // Stock is summed per stock-holding product.
			$sid          = $l[0]->get_stock_managed_by_id();
			$need[ $sid ] = ( $need[ $sid ] ?? 0 ) + $l[1];
			if ( $strict && ( ! $l[0]->is_in_stock() || ! $l[0]->has_enough_stock( $need[ $sid ] ) ) ) {
				self::fail( 'stock' );
			}
		}
		$free   = $free || ( $flow['own_ship'] && '' !== $flow['free_min'] && $subtotal >= (float) $flow['free_min'] );
		$code   = self::coupon_code( $flow );
		$coupon = '' !== $code && $lines ? self::discount( $code, $lines ) : null;
		if ( $strict && '' !== $code && ! $coupon ) {
			self::fail( 'coupon_bad' );
		}
		$off   = $coupon ? $coupon['amount'] : 0;
		$deal  = AmarCheckout_Flow::deal( $flow, $offers, $chosen, $off, (bool) $coupon );
		$off  += $deal[0];
		$free  = $free || ( $coupon && $coupon['free'] ) || $deal[1];
		$areas = self::areas( $flow, $lines, $subtotal, $district, $coupon ? $code : '', $off );
		$zone  = null;
		if ( $strict && is_array( $areas ) && ! $areas && ! $flow['own_ship'] ) {
			self::fail( 'ship_none', 'district' );
		}
		foreach ( $areas ? $areas : array() as $s ) {
			$zone = self::post( 'shipping' ) === $s['id'] ? $s : $zone;
		}
		if ( $areas && ! $zone ) {
			if ( $strict ) {
				self::fail( 'shipping', 'shipping' );
			}
			$on   = array_values( array_filter( $areas, function ( $s ) { return $s['on']; } ) );
			$zone = $on ? $on[0] : $areas[0];
		}
		$shipping = $zone && ! $free ? (float) $zone['cost'] : 0;
		return array( 'lines' => $lines, 'subtotal' => $subtotal, 'free' => $free, 'bump' => $bump, 'code' => $code, 'coupon' => $coupon, 'off' => $off, 'deal' => $deal[0], 'areas' => $areas, 'zone' => $zone, 'shipping' => $shipping, 'total' => $subtotal - $off + $shipping );
	}

	/** The WooCommerce order with its products, address and delivery. Payment, totals and status follow. */
	private static function new_order( $flow, $values, $custom, $p, $customer ) {
		$order = wc_create_order( array( 'customer_id' => $customer, 'created_via' => 'amarcheckout' ) );
		if ( is_wp_error( $order ) ) {
			throw new Exception( $order->get_error_message() );
		}
		foreach ( $p['lines'] as $l ) {
			$item_id = self::add_line( $order, $l[0], $l[1], $l[2] );
			if ( '' !== $l[3] && $l[3] !== $l[0]->get_name() ) {
				wc_add_order_item_meta( $item_id, 'Package', $l[3] );
			}
		}
		if ( $p['deal'] > 0 ) {
			// A line of its own: it keeps its name on the order and in emails, and a coupon added later cannot wipe it out.
			$net = 0;
			foreach ( $p['lines'] as $l ) {
				$net += (float) wc_get_price_excluding_tax( $l[0], array( 'qty' => 1, 'price' => $l[2] ) );
			}
			$cut = wc_format_decimal( -1 * $p['deal'] * ( $p['subtotal'] > 0 ? $net / $p['subtotal'] : 1 ) );
			$fee = new WC_Order_Item_Fee();
			$fee->set_props( array( 'name' => self::messages()['deal'], 'amount' => $cut, 'total' => $cut ) );
			$fee->add_meta_data( '_amarco_deal', 1 );
			$order->add_item( $fee );
		}
		$states   = self::districts();
		$district = $values['district'] ?? '';
		$addr     = array(
			'first_name' => $values['name'] ?? '',
			'phone'      => $values['phone'],
			'address_1'  => $values['address'] ?? '',
			'city'       => $district ? html_entity_decode( $states[ $district ] ) : '',
			'state'      => $district,
			'country'    => WC()->countries->get_base_country(),
		);
		$order->set_address( $addr + array( 'email' => $values['email'] ?? '' ), 'billing' );
		$order->set_address( $addr, 'shipping' );
		if ( $p['zone'] ) {
			$ship = new WC_Order_Item_Shipping();
			if ( $p['zone']['rate'] ) {
				$ship->set_shipping_rate( $p['zone']['rate'] );
				$ship->set_instance_id( $p['zone']['rate']->get_instance_id() );
			} else {
				$ship->set_method_id( 'amarco' );
				$ship->set_total( $p['shipping'] );
			}
			if ( $p['free'] ) {
				$ship->set_total( 0 );
				$ship->set_taxes( array( 'total' => array() ) );
			}
			// Areas the customer could not see are not written on the order.
			$ship->set_method_title( $p['free'] && ! $flow['free_areas'] ? self::messages()['free_line'] : $p['zone']['label'] );
			$order->add_item( $ship );
		}
		$order->set_customer_note( $values['note'] ?? '' );
		if ( $custom ) {
			$order->update_meta_data( '_amarco_fields', $custom );
			foreach ( $custom as $x ) {
				$order->update_meta_data( AmarCheckout_Flow::meta_key( $x['id'] ), $x['raw'] );
			}
		}
		return $order;
	}

	private static function total_up( $order, $p ) {
		$order->calculate_totals();
		if ( $p['coupon'] ) {
			$order->save();
			$done = $order->apply_coupon( $p['code'] );
			if ( is_wp_error( $done ) ) {
				throw new Exception( $done->get_error_message() );
			}
		}
	}

	private static function count_order( $flow, $order, $p ) {
		AmarCheckout_Flow::bump_stat( $flow['id'], 'orders' );
		if ( $p['bump'] ) {
			AmarCheckout_Flow::bump_stat( $flow['id'], 'bumps' );
		}
		AmarCheckout_Flow::bump_stat( $flow['id'], 'revenue', (float) $order->get_total() );
	}

	/** What an incomplete order remembers: text for the list and all answers for "Edit & confirm". */
	private static function lead_data( $flow, $all, $utm = null ) {
		$offers = AmarCheckout_Flow::offers( $flow );
		$items  = array();
		$picked = array();
		foreach ( self::chosen( $flow, $offers ) as $i => $q ) {
			$items[]  = $offers[ $i ]['name'] . ' x ' . $q;
			$picked[] = array( 'i' => $i, 'q' => $q, 'p' => (int) $offers[ $i ]['product'] );
		}
		return array(
			'items' => implode( ', ', $items ),
			'data'  => array( 'v' => $all, 'o' => $picked, 's' => mb_substr( self::post( 'shipping' ), 0, 100 ), 'b' => self::post( 'bump' ) ? 1 : 0, 'c' => mb_substr( self::post( 'coupon' ), 0, 100 ), 'u' => null === $utm ? self::utm() : $utm ),
		);
	}

	/** Admin, incomplete orders: recalculate, save, or turn it into a WooCommerce order. */
	public static function ajax_confirm() {
		check_ajax_referer( 'amarco_confirm' );
		if ( ! current_user_can( AmarCheckout_Settings::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed.' ) );
		}
		$say  = function ( $m, $field = '' ) { wp_send_json_error( array( 'message' => $m, 'field' => $field ) ); };
		$lead = AmarCheckout_Leads::find( absint( self::post( 'lead' ) ) );
		if ( ! $lead ) {
			$say( 'This entry was deleted.' );
		}
		if ( AmarCheckout_Flow::TYPE !== get_post_type( $lead->flow_id ) ) {
			$say( 'The flow of this entry was deleted, so it cannot become an order here.' );
		}
		$flow       = AmarCheckout_Flow::get( $lead->flow_id );
		self::$flow = $flow;
		$do         = self::post( 'do' );
		$offers     = AmarCheckout_Flow::offers( $flow );
		$chosen     = self::chosen( $flow, $offers );
		if ( ! $chosen && 'price' !== $do ) {
			$say( 'Choose a product.' );
		}
		list( $values, $custom, $all ) = self::read_fields( $flow, 'order' === $do );
		if ( 'price' === $do ) {
			$p    = self::price( $flow, $offers, $chosen, $values['district'] ?? '', false );
			$t    = self::messages();
			$rows = array_map( function ( $l ) { return array( ( '' !== $l[3] ? $l[3] : wp_strip_all_tags( $l[0]->get_name() ) ) . ' x ' . $l[1], AmarCheckout_Flow::money( $l[2] ) ); }, $p['lines'] );
			if ( $p['deal'] ) {
				$rows[] = array( $t['deal'], '- ' . AmarCheckout_Flow::money( $p['deal'] ) );
			}
			if ( $p['off'] > $p['deal'] ) {
				$rows[] = array( 'Discount (' . strtoupper( $p['code'] ) . ')', '- ' . AmarCheckout_Flow::money( $p['off'] - $p['deal'] ) );
			}
			if ( $p['zone'] ) {
				$rows[] = array( 'Delivery', $p['shipping'] ? AmarCheckout_Flow::money( $p['shipping'] ) : $t['free'] );
			}
			wp_send_json_success( array(
				'rows'  => $rows,
				'total' => AmarCheckout_Flow::money( $p['total'] ),
				'shown' => $p['total'],
				'areas' => array_map( function ( $s ) use ( $p, $t ) { return array( 'id' => $s['id'], 'label' => $s['label'], 'cost' => $p['free'] || ! $s['cost'] ? $t['free'] : AmarCheckout_Flow::money( $s['cost'] ), 'on' => $p['zone'] && $p['zone']['id'] === $s['id'] ); }, (array) $p['areas'] ),
				'note'  => is_array( $p['areas'] ) && ! $p['areas'] ? 'WooCommerce has no delivery charge for this district.' : ( '' !== $p['code'] && ! $p['coupon'] ? 'This coupon cannot be used here.' : '' ),
			) );
		}
		if ( ! $values['phone'] ) {
			self::fail( 'phone', 'phone' );
		}
		if ( AmarCheckout_Leads::taken( $lead, $values['phone'] ) ) {
			$say( 'Another entry of this flow already has this number.', 'phone' );
		}
		$keep = json_decode( $lead->data, true );
		$new  = self::lead_data( $flow, $all, $keep['u'] ?? array() );
		$row  = array( 'phone' => $values['phone'], 'name' => $values['name'] ?? '', 'address' => $values['address'] ?? '', 'items' => $new['items'], 'data' => $new['data'] );
		if ( 'save' === $do ) {
			AmarCheckout_Leads::edit( $lead->id, $row );
			wp_send_json_success( array( 'message' => 'Saved' ) );
		}

		$p = self::price( $flow, $offers, $chosen, $values['district'] ?? '' );
		if ( abs( (float) self::post( 'shown' ) - $p['total'] ) > 0.01 ) {
			$say( 'The total has changed. Check it and press Confirm order again.' );
		}
		AmarCheckout_Leads::edit( $lead->id, $row );
		if ( ! AmarCheckout_Leads::claim( $lead->id ) ) { // Two clicks, or two people, make one order.
			$say( 'This entry is already an order.' );
		}
		$order = null;
		try {
			$order = self::new_order( $flow, $values, $custom, $p, 0 );
			$all_g = WC()->payment_gateways()->payment_gateways();
			$order->set_payment_method( isset( $all_g['cod'] ) ? $all_g['cod'] : 'cod' );
			$order->set_payment_method_title( self::messages()['cod'] );
			$order->update_meta_data( '_amarco_id', $flow['id'] );
			$order->update_meta_data( '_amarco_tracked', 1 ); // The staff member's browser must not send a purchase to the pixel.
			self::attribution( $order, $row['data']['u'] );
			AmarCheckout_Pixels::remember( $order, true );
			self::total_up( $order, $p );
			$order->save();
			$order->add_order_note( 'Confirmed by phone from an incomplete order.', 0, true );
			// Stock, emails and status hooks (SMS, courier) run as for any cash on delivery order.
			$order->update_status( apply_filters( 'woocommerce_cod_process_payment_order_status', $order->has_downloadable_item() ? 'on-hold' : 'processing', $order ), '', true );
		} catch ( Throwable $e ) {
			AmarCheckout_Leads::release( $lead );
			wc_get_logger()->error( 'Confirming failed: ' . $e->getMessage(), array( 'source' => 'amarcheckout' ) );
			if ( $order instanceof WC_Order && $order->get_id() ) {
				$order->delete( true );
			}
			$say( 'The order could not be made: ' . wp_strip_all_tags( $e->getMessage() ) );
		}
		self::count_order( $flow, $order, $p );
		wp_send_json_success( array( 'go' => admin_url( 'admin.php?page=amarcheckout-leads&ordered=' . $order->get_id() ) ) );
	}

	public static function ajax_order() {
		$flow = self::flow_or_die();
		self::check_nonce();
		if ( self::post( 'of_website' ) ) {
			self::fail( 'failed' );
		}

		// One order at a time per phone: two parallel clicks, or a retry on a slow network, cannot both create one.
		global $wpdb;
		$lock = 'amarco_' . md5( $flow['id'] . self::phone( self::post( 'phone' ), $flow['bd_phone'] ) );
		if ( '0' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			self::fail( 'busy' );
		}

		// The same submission sent twice returns the first order. Read inside the lock, so it is always the newest answer.
		$rid = substr( preg_replace( '/[^a-z0-9]/', '', self::post( 'rid' ) ), 0, 40 );
		if ( strlen( $rid ) < 12 ) {
			self::fail( 'failed' );
		}
		$done = get_transient( 'amarco_r_' . $rid );
		if ( $done ) {
			wp_send_json_success( $done );
		}

		$offers = AmarCheckout_Flow::offers( $flow );
		$chosen = self::chosen( $flow, $offers );
		if ( ! $chosen ) {
			self::fail( 'offer' );
		}
		list( $values, $custom ) = self::read_fields( $flow );
		$phone    = $values['phone'];
		$gateways = self::gateways( $flow );
		$method   = self::post( 'payment_method' );
		if ( ! isset( $gateways[ $method ] ) ) {
			self::fail( 'payment' );
		}
		$gateway = $gateways[ $method ];

		$p = self::price( $flow, $offers, $chosen, $values['district'] ?? '' );

		// A cached page may still show an old price: never charge something the customer did not see.
		if ( abs( (float) self::post( 'shown' ) - $p['total'] ) > 0.01 ) {
			self::fail( 'changed' );
		}

		// Invented orders: a person never needs this many, even many customers behind one mobile address.
		if ( AmarCheckout_Guard::full( 'order', (int) AmarCheckout_Settings::get( 'max_orders' ) ) || AmarCheckout_Guard::full( 'phone', 6, $phone ) ) {
			self::fail( 'many' );
		}

		if ( $flow['block_hours'] ) {
			$recent = wc_get_orders( array(
				'billing_phone' => $phone,
				'date_created'  => '>' . ( time() - $flow['block_hours'] * HOUR_IN_SECONDS ),
				'status'        => array( 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed' ),
				'limit'         => 1,
				'return'        => 'ids',
			) );
			if ( $recent ) {
				self::fail( 'repeat' );
			}
		}

		if ( ! $gateway->validate_fields() || wc_notice_count( 'error' ) ) {
			$n = wc_get_notices( 'error' );
			wc_clear_notices();
			wp_send_json_error( array( 'message' => $n ? wp_strip_all_tags( $n[0]['notice'] ) : self::messages()['payment'] ) );
		}

		$order = null;
		try {
			$order = self::new_order( $flow, $values, $custom, $p, get_current_user_id() );
			$order->set_payment_method( $gateway );
			$order->set_payment_method_title( self::gateway_title( $gateway, self::messages() ) );
			$order->set_customer_ip_address( WC_Geolocation::get_ip_address() );
			$order->set_customer_user_agent( wc_get_user_agent() );
			$order->update_meta_data( '_amarco_id', $flow['id'] );
			self::attribution( $order );
			self::total_up( $order, $p );
			$posted = array( 'billing_first_name' => $values['name'] ?? '', 'billing_phone' => $phone, 'billing_email' => $values['email'] ?? '', 'billing_address_1' => $values['address'] ?? '', 'order_comments' => $values['note'] ?? '', 'payment_method' => $method );
			do_action( 'woocommerce_checkout_create_order', $order, $posted );
			$order->save();
			// Same hooks as the normal checkout, so SMS, courier and tracking plugins keep working.
			do_action( 'woocommerce_checkout_update_order_meta', $order->get_id(), $posted );
			do_action( 'woocommerce_checkout_order_created', $order );
			do_action( 'woocommerce_checkout_order_processed', $order->get_id(), $posted, $order );

			if ( $order->get_total() > 0 ) {
				$result = $gateway->process_payment( $order->get_id() );
			} else {
				$order->payment_complete();
				$result = array( 'result' => 'success', 'redirect' => $order->get_checkout_order_received_url() );
			}
			if ( ! is_array( $result ) || 'success' !== ( $result['result'] ?? '' ) ) {
				$n = wc_get_notices( 'error' );
				wc_clear_notices();
				throw new Exception( $n ? wp_strip_all_tags( $n[0]['notice'] ) : '' );
			}
		} catch ( Throwable $e ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			wc_get_logger()->error( 'Order failed: ' . $e->getMessage(), array( 'source' => 'amarcheckout' ) );
			if ( $order instanceof WC_Order && $order->get_id() ) {
				$order->update_status( 'failed', 'AmarCheckout: ' . $e->getMessage() );
			}
			self::fail( 'failed' );
		}

		$order    = wc_get_order( $order->get_id() );
		$redirect = $result['redirect'];
		$is_cod   = 'cod' === $method;
		if ( $is_cod && $flow['ty_redirect'] && $flow['thanks_url'] ) {
			$redirect = add_query_arg( array( 'order_id' => $order->get_id(), 'key' => $order->get_order_key() ), $flow['thanks_url'] );
		}
		$out = array( 'redirect' => $redirect );
		$up  = $is_cod ? AmarCheckout_Flow::extra( $flow, 'up' ) : null;
		if ( $up ) {
			AmarCheckout_Flow::bump_stat( $flow['id'], 'up_shown' );
			$out['upsell'] = self::upsell_data( $flow, $up ) + array(
				'order' => $order->get_id(),
				'key'   => $order->get_order_key(),
			);
		}
		set_transient( 'amarco_r_' . $rid, $out, HOUR_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );

		AmarCheckout_Guard::hit( 'order', 10 * MINUTE_IN_SECONDS );
		AmarCheckout_Guard::hit( 'phone', HOUR_IN_SECONDS, $phone );
		AmarCheckout_Leads::convert( $flow['id'], $phone );
		self::count_order( $flow, $order, $p );
		wp_send_json_success( $out );
	}

	/** Order lines, subtotal, free delivery flag and bump of the posted choice. */
	private static function basket( $flow, $offers, $chosen ) {
		$lines    = array();
		$subtotal = 0;
		$free     = false;
		foreach ( $chosen as $i => $q ) {
			$o         = $offers[ $i ];
			$subtotal += $o['amount'] * $q;
			$free      = $free || $o['free_ship'];
			$lines[]   = array( $o['obj'], $o['qty'] * $q, $o['amount'] * $q, $o['label'] );
		}
		$bump = self::post( 'bump' ) ? AmarCheckout_Flow::extra( $flow, 'bump' ) : null;
		if ( $bump ) {
			$subtotal += $bump['amount'];
			$lines[]   = array( $bump['obj'], 1, $bump['amount'], '' );
		}
		return array( $lines, $subtotal, $free, $bump );
	}

	/** A typed code only counts when the field is on; the automatic one always does. */
	private static function coupon_code( $flow ) {
		$code = wc_format_coupon_code( self::post( 'coupon' ) );
		return '' !== $code && ( $flow['coupon_on'] || wc_format_coupon_code( $flow['coupon_auto'] ) === $code ) ? $code : '';
	}

	/** Discount of a WooCommerce coupon on these lines, or null. After many wrong codes from one place, guessing stops. */
	private static function discount( $code, $lines ) {
		$guess = wc_format_coupon_code( self::$flow['coupon_auto'] ?? '' ) !== $code;
		if ( $guess && AmarCheckout_Guard::full( 'coupon', 60 ) ) {
			return null;
		}
		$d = self::try_coupon( $code, $lines );
		if ( $guess && ! $d ) {
			AmarCheckout_Guard::hit( 'coupon', 10 * MINUTE_IN_SECONDS );
		}
		return $d;
	}

	private static function try_coupon( $code, $lines ) {
		$coupon = new WC_Coupon( $code );
		if ( ! $coupon->get_id() ) {
			return null;
		}
		$items = array();
		foreach ( $lines as $i => $l ) {
			$items[ $i ] = (object) array( 'key' => $i, 'object' => null, 'product' => $l[0], 'quantity' => $l[1], 'price' => wc_add_number_precision_deep( $l[2] ) );
		}
		$d = new WC_Discounts();
		$d->set_items( $items );
		if ( is_wp_error( $d->is_coupon_valid( $coupon ) ) || is_wp_error( $d->apply_coupon( $coupon ) ) ) {
			return null;
		}
		return array( 'amount' => (float) array_sum( $d->get_discounts_by_coupon() ), 'free' => $coupon->get_free_shipping() );
	}

	/**
	 * Delivery choices: the areas of the flow, or the WooCommerce methods for this basket and district.
	 * Null means nothing has to be delivered or no charge is set up; an empty array means no method covers the address.
	 */
	private static function areas( $flow, $lines = array(), $subtotal = 0, $district = '', $code = '', $off = 0 ) {
		$out = array();
		if ( $flow['own_ship'] ) {
			foreach ( $flow['shipping'] as $i => $s ) {
				$out[] = array( 'id' => (string) $i, 'label' => $s['label'], 'cost' => (float) $s['cost'], 'on' => ! empty( $s['default'] ), 'rate' => null );
			}
			return $out ? $out : null;
		}
		$needs = array_filter( $lines, function ( $l ) { return $l[0]->needs_shipping(); } );
		if ( ! $needs || ! wc_shipping_enabled() || ! wc_get_shipping_method_count( true ) ) {
			return null;
		}
		if ( ! WC()->cart || ! WC()->session ) {
			wc_load_cart();
		}
		$left     = $subtotal > 0 ? max( 0, $subtotal - $off ) / $subtotal : 1;
		$contents = array();
		$cost     = 0;
		foreach ( $needs as $i => $l ) {
			$net   = (float) wc_get_price_excluding_tax( $l[0], array( 'qty' => 1, 'price' => $l[2] ) );
			$cost += $net * $left;
			$contents[ 'amarco' . $i ] = array(
				'key'               => 'amarco' . $i,
				'product_id'        => $l[0]->get_parent_id() ? $l[0]->get_parent_id() : $l[0]->get_id(),
				'variation_id'      => $l[0]->get_parent_id() ? $l[0]->get_id() : 0,
				'variation'         => array(),
				'quantity'          => $l[1],
				'data'              => $l[0],
				'line_subtotal'     => $net,
				'line_subtotal_tax' => 0,
				'line_total'        => $net * $left,
				'line_tax'          => 0,
			);
		}
		$states  = self::districts();
		$package = array(
			'contents'        => $contents,
			'contents_cost'   => $cost,
			'cart_subtotal'   => $subtotal,
			'applied_coupons' => '' !== $code ? array( $code ) : array(),
			'user'            => array( 'ID' => get_current_user_id() ),
			'destination'     => array( 'country' => WC()->countries->get_base_country(), 'state' => $district, 'postcode' => '', 'city' => isset( $states[ $district ] ) ? html_entity_decode( $states[ $district ] ) : '', 'address' => '', 'address_1' => '', 'address_2' => '' ),
		);
		// WooCommerce checks its "Free shipping" rules against the cart, which this form does not use.
		$rule = function ( $ok, $pack, $method ) use ( $subtotal, $off, $code ) {
			$has_coupon = '' !== $code && ( new WC_Coupon( $code ) )->get_free_shipping();
			$has_min    = ( 'yes' === $method->ignore_discounts ? $subtotal : $subtotal - $off ) >= (float) $method->min_amount;
			$rules      = array( 'coupon' => $has_coupon, 'min_amount' => $has_min, 'either' => $has_coupon || $has_min, 'both' => $has_coupon && $has_min );
			return $rules[ $method->requires ] ?? $ok;
		};
		add_filter( 'woocommerce_shipping_free_shipping_is_available', $rule, 5, 3 );
		$done = WC()->shipping()->calculate_shipping_for_package( $package, 'amarco' );
		remove_filter( 'woocommerce_shipping_free_shipping_is_available', $rule, 5 );
		foreach ( ! empty( $done['rates'] ) ? $done['rates'] : array() as $id => $r ) {
			$out[] = array( 'id' => (string) $id, 'label' => wp_strip_all_tags( html_entity_decode( $r->get_label() ) ), 'cost' => round( (float) $r->get_cost() + array_sum( array_map( 'floatval', $r->get_taxes() ) ), wc_get_price_decimals() ), 'on' => ! $out, 'rate' => $r );
		}
		return $out;
	}

	public static function ajax_rates() {
		nocache_headers();
		$flow = self::flow_or_die();
		self::check_nonce();
		$offers = AmarCheckout_Flow::offers( $flow );
		$chosen = self::chosen( $flow, $offers );
		list( $lines, $subtotal ) = self::basket( $flow, $offers, $chosen );
		$has      = (bool) array_filter( self::fields( $flow ), function ( $f ) { return 'district' === $f['type']; } );
		$district = $has && isset( self::districts()[ self::post( 'district' ) ] ) ? self::post( 'district' ) : '';
		$code     = $lines ? self::coupon_code( $flow ) : '';
		$coupon   = '' !== $code ? self::discount( $code, $lines ) : null;
		$off      = $coupon ? $coupon['amount'] : 0;
		$off     += AmarCheckout_Flow::deal( $flow, $offers, $chosen, $off, (bool) $coupon )[0];
		$areas    = $lines ? self::areas( $flow, $lines, $subtotal, $district, $coupon ? $code : '', $off ) : null;
		wp_send_json_success( array(
			'rows' => array_map( function ( $s ) { return array( 'id' => $s['id'], 'label' => $s['label'], 'cost' => $s['cost'] ); }, (array) $areas ),
			'note' => is_array( $areas ) && ! $areas ? self::messages()[ $has && '' === $district ? 'ship_wait' : 'ship_none' ] : '',
		) );
	}

	public static function ajax_coupon() {
		$flow = self::flow_or_die();
		self::check_nonce();
		$offers = AmarCheckout_Flow::offers( $flow );
		$basket = self::basket( $flow, $offers, self::chosen( $flow, $offers ) );
		$code   = self::coupon_code( $flow );
		$c      = '' !== $code && $basket[0] ? self::discount( $code, $basket[0] ) : null;
		if ( ! $c ) {
			self::fail( 'coupon_bad' );
		}
		wp_send_json_success( array( 'code' => $code ) + $c );
	}

	private static function upsell_data( $flow, $up ) {
		$was = max( $up['base'], (float) $up['obj']->get_regular_price() );
		return array(
			'title' => $flow['up_title'],
			'text'  => $flow['up_text'],
			'name'  => $up['name'],
			'price' => AmarCheckout_Flow::money( $up['amount'] ),
			'was'   => $up['amount'] < $was ? AmarCheckout_Flow::money( $was ) : '',
			'image' => $up['obj']->get_image_id() ? wp_get_attachment_image_url( $up['obj']->get_image_id(), 'woocommerce_thumbnail' ) : '',
			'yes'   => $flow['up_yes'],
			'no'    => $flow['up_no'],
		);
	}

	private static function utm() {
		$utm = array();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term' ) as $k ) {
			$v = mb_substr( self::post( $k ), 0, 190 );
			if ( '' !== $v ) {
				$utm[ $k ] = $v;
			}
		}
		return $utm;
	}

	/** Shows the ad campaign in WooCommerce's own "Origin" column. */
	private static function attribution( $order, $utm = null ) {
		$utm = null === $utm ? self::utm() : (array) $utm;
		if ( isset( $utm['utm_source'] ) ) {
			$order->update_meta_data( '_wc_order_attribution_source_type', 'utm' );
			foreach ( $utm as $k => $v ) {
				$order->update_meta_data( '_wc_order_attribution_' . $k, $v );
			}
		}
	}

	public static function ajax_upsell() {
		$flow = self::flow_or_die();
		self::check_nonce();
		$order = wc_get_order( absint( self::post( 'order' ) ) );
		$up    = AmarCheckout_Flow::extra( $flow, 'up' );
		if ( ! $order || ! $up || ! hash_equals( $order->get_order_key(), self::post( 'key' ) )
			|| (int) $order->get_meta( '_amarco_id' ) !== $flow['id']
			|| 'cod' !== $order->get_payment_method()
			|| ! $order->has_status( array( 'processing', 'on-hold', 'pending' ) )
			|| $order->get_date_created()->getTimestamp() < time() - HOUR_IN_SECONDS ) {
			self::fail( 'failed' );
		}
		global $wpdb;
		$lock = 'amarco_u_' . $order->get_id();
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );
		$order->read_meta_data( true );
		if ( ! $order->get_meta( '_amarco_upsell' ) ) {
			$before = (float) $order->get_total();
			self::add_line( $order, $up['obj'], 1, $up['amount'] );
			$order->update_meta_data( '_amarco_upsell', $up['obj']->get_id() );
			$order->calculate_totals();
			$order->save();
			wc_reduce_stock_levels( $order->get_id() ); // Skips items that were already reduced.
			$order->add_order_note( 'Upsell accepted: ' . $up['name'] . ' (' . AmarCheckout_Flow::money( $up['amount'] ) . '). The first order email does not include this item.' );
			AmarCheckout_Flow::bump_stat( $flow['id'], 'upsells' );
			AmarCheckout_Flow::bump_stat( $flow['id'], 'revenue', (float) $order->get_total() - $before );
		}
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		wp_send_json_success();
	}

	/**
	 * Bare page for checking a flow before it is placed on a page. Orders placed here are real.
	 */
	public static function preview() {
		if ( empty( $_GET['amarco_preview'] ) || ! current_user_can( AmarCheckout_Settings::CAP ) ) { // phpcs:ignore
			return;
		}
		$id = absint( $_GET['amarco_preview'] ); // phpcs:ignore
		if ( 'amarco' !== get_post_type( $id ) ) {
			return;
		}
		$flow = AmarCheckout_Flow::get( $id );
		add_filter( 'show_admin_bar', '__return_false' );
		$html = self::render( $id, array(), $flow );
		nocache_headers();
		echo '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'; // phpcs:ignore
		wp_head();
		echo '</head><body style="margin:0;padding:20px 14px;background:#f3f4f2">' . $html; // phpcs:ignore
		wp_footer();
		echo '</body></html>';
		exit;
	}
}
