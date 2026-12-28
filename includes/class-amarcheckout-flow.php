<?php
defined( 'ABSPATH' ) || exit;

/** Flow storage: settings schema, sanitising, pricing. */
class AmarCheckout_Flow {

	const TYPE = 'amarco';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		$cap = AmarCheckout_Settings::CAP;
		register_post_type( self::TYPE, array(
			'labels'       => array( 'name' => 'Order Flows', 'singular_name' => 'Order Flow' ),
			'public'       => false,
			'show_ui'      => false, // AmarCheckout has its own screens.
			'supports'     => array( 'title' ),
			'map_meta_cap' => false,
			'capabilities' => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts', 'create_posts' ), $cap ),
		) );
	}

	/** key => array( type, default, label, help ) */
	public static function schema() {
		return array(
			'mode'          => array( 'select', 'single', 'Customer can choose', '', array( 'single' => 'One package only', 'multi' => 'Several packages together' ) ),
			'qty'           => array( 'check', 1, 'Let the customer change quantity', '' ),
			'own_ship'      => array( 'check', 1, 'Use the delivery charges of this flow', 'Off: customers see the charges from WooCommerce > Settings > Shipping.' ),
			'free_areas'    => array( 'check', 0, 'Let the customer choose an area even when delivery is free', 'Off: only the text above is shown.' ),
			'badge_pos'     => array( 'select', 'left', 'Badge position', 'The badge text is typed inside each product.', array( 'left' => 'Card top, left', 'right' => 'Card top, right', 'name' => 'Under the name' ) ),
			'free_min'      => array( 'price', '', 'Free delivery above', 'Leave empty to turn off.' ),
			'bd_phone'      => array( 'check', 1, 'Accept only valid Bangladesh mobile numbers', 'Bangla digits and +88 are converted automatically.' ),
			'block_hours'   => array( 'int', 0, 'Block repeat orders from the same phone for (hours)', '0 = off.' ),
			'remember'      => array( 'check', 1, 'Remember customer details', 'Kept only in the customer\'s own browser for 90 days: name, phone, address, district and email fill in by themselves next time. Off: only a page refresh is covered.' ),
			'capture'       => array( 'check', 1, 'Save incomplete orders', 'Stores name, phone and address when a visitor types a valid phone number but does not order.' ),
			'heading'       => array( 'text_empty', 'অর্ডার করতে নিচের ফর্মটি পূরণ করুন', 'Form heading', 'Empty = no heading.' ),
			'subheading'    => array( 'textarea', '', 'Text under the heading', '' ),
			'button'        => array( 'text', 'অর্ডার কনফার্ম করুন', 'Button text', '' ),
			'btn_total'     => array( 'check', 1, 'Show the total inside the button', '' ),
			'btn_note'      => array( 'textarea', '', 'Text under the button', 'For example a delivery time or return promise.' ),
			'accent'        => array( 'color', '#1a7f37', 'Main colour', 'Selected package, delivery area and ticks.' ),
			'btn_bg'        => array( 'color', '', 'Button colour', 'Empty = main colour.' ),
			'btn_color'     => array( 'color', '#ffffff', 'Button text colour', '' ),
			'bg'            => array( 'color', '#ffffff', 'Form background', '' ),
			'ink'           => array( 'color', '#1c211d', 'Text colour', '' ),
			'line'          => array( 'color', '#d5dbd6', 'Border colour', '' ),
			'radius'        => array( 'int', 10, 'Corner roundness (px)', '', array( 0, 30 ) ),
			'font'          => array( 'int', 16, 'Text size (px)', '', array( 14, 22 ) ),
			'btn_font'      => array( 'int', 18, 'Button text size (px)', '', array( 14, 30 ) ),
			'width'         => array( 'int', 920, 'Maximum form width (px)', '', array( 320, 1400 ) ),
			'layout'        => array( 'select', 'auto', 'Layout on computer', 'Phones always use one column.', array( 'auto' => 'Two columns', 'one' => 'One column' ) ),
			'images'        => array( 'check', 1, 'Show product images', '' ),
			'summary'       => array( 'check', 1, 'Show the order summary', '' ),
			'sticky'        => array( 'check', 1, 'Show a fixed order button on mobile', 'It hides when the form is on screen.' ),
			'ty_on'         => array( 'check', 1, 'Enable this step', 'Off = the normal WooCommerce thank you page.' ),
			'ty_title'      => array( 'text', 'ধন্যবাদ! আপনার অর্ডারটি আমরা পেয়েছি', 'Title', '' ),
			'ty_text'       => array( 'textarea', 'খুব শীঘ্রই আমাদের প্রতিনিধি আপনাকে কল করে অর্ডারটি কনফার্ম করবেন।', 'Message', 'Write {name} to show the customer name.' ),
			'ty_phone'      => array( 'text', '', 'Call button number', 'Empty = no call button.' ),
			'ty_whatsapp'   => array( 'text', '', 'WhatsApp button number', 'Empty = no WhatsApp button.' ),
			'ty_btn'        => array( 'text', '', 'Extra button text', 'For example a link to your shop or Facebook page.' ),
			'ty_url'        => array( 'url', '', 'Extra button link', '' ),
			'ty_anim'       => array( 'check', 1, 'Animation and confetti', 'The confetti plays once per order. Visitors who turned animations off on their phone see none.' ),
			'ty_steps'      => array( 'check', 1, 'Show what happens next', 'Three small steps under the message. Change their words under Texts.' ),
			'ty_sum'        => array( 'check', 1, 'Show order overview', '' ),
			'ty_info'       => array( 'check', 1, 'Show customer details', '' ),
			'ty_redirect'   => array( 'check', 0, 'Redirect after purchase', 'Sends Cash on Delivery customers to another page instead.' ),
			'thanks_url'    => array( 'url', '', 'Redirect URL', 'Put the shortcode [amarcheckout_thankyou] on that page to show the order details.' ),
			'coupon_on'     => array( 'check', 0, 'Enable coupon field', 'Customers can use your WooCommerce coupons.' ),
			'gmap'          => array( 'check', 0, 'Enable Google address autocomplete', 'Suggests areas while the customer types the address. Needs an API key in Settings, Address Autocomplete.' ),
			'deal_on'       => array( 'check', 1, 'Use these discounts', '' ),
			'deal_count'    => array( 'select', 'packs', 'What counts as quantity', 'Only matters for packages with more than one piece. Example: one "2 kg combo" with 2 pieces counts as 1 or as 2.', array( 'packs' => 'Packages ordered', 'pieces' => 'Pieces inside the packages' ) ),
			'deal_note'     => array( 'check', 1, 'Tell customers how to get the next discount', 'A short line inside the chosen package, with a button that adds the missing quantity.' ),
			'deal_coupon'   => array( 'check', 1, 'Also give it together with a coupon', 'Off: an order with a coupon gets only the coupon.' ),
			'coupon_auto'   => array( 'text_empty', '', 'Auto apply coupon', 'Type a WooCommerce coupon code. It is applied when the page opens.' ),
			'btn_lock'      => array( 'check', 0, 'Enable lock icon', '' ),
			'tab_anim'      => array( 'check', 0, 'Enable browser tab animation', 'The tab title changes when the visitor moves to another tab.' ),
			'co_css'        => array( 'css', '', 'Custom CSS', 'Only for this step.' ),
			'co_js'         => array( 'js', '', 'Custom JavaScript', 'Only for this step. Without the script tags.' ),
			'ty_css'        => array( 'css', '', 'Custom CSS', 'Only for this step.' ),
			'ty_js'         => array( 'js', '', 'Custom JavaScript', 'Only for this step. Without the script tags.' ),
			'bump_on'       => array( 'check', 1, 'Show the order bump', '' ),
			'bump_product'  => array( 'product', 0, 'Bump product', 'Leave empty to turn off.' ),
			'bump_title'    => array( 'text', 'হ্যাঁ, এটিও আমার অর্ডারে যোগ করুন', 'Bump title', '' ),
			'bump_text'     => array( 'textarea', '', 'Bump description', '' ),
			'bump_price'    => array( 'price', '', 'Bump price', 'Empty = product price.' ),
			'bump_dtype'    => array( 'select', 'none', 'Discount', '', array( 'none' => 'Original', 'percent' => 'Percentage', 'fixed' => 'Fixed amount' ) ),
			'bump_dval'     => array( 'num', '', 'Discount value', 'For example 10 for 10%, or 10 taka with a fixed amount. The old price is shown crossed out.' ),
			'up_on'         => array( 'check', 1, 'Show the upsell', '' ),
			'up_product'    => array( 'product', 0, 'Upsell product', 'Leave empty to turn off. Works with Cash on Delivery orders.' ),
			'up_title'      => array( 'text', 'আপনার অর্ডার কনফার্ম হয়েছে! শুধু আপনার জন্য একটি অফার', 'Upsell title', '' ),
			'up_text'       => array( 'textarea', '', 'Upsell description', '' ),
			'up_price'      => array( 'price', '', 'Upsell price', 'Empty = product price.' ),
			'up_dtype'      => array( 'select', 'none', 'Discount', '', array( 'none' => 'Original', 'percent' => 'Percentage', 'fixed' => 'Fixed amount' ) ),
			'up_dval'       => array( 'num', '', 'Discount value', 'For example 10 for 10%, or 10 taka with a fixed amount. The old price is shown crossed out.' ),
			'up_yes'        => array( 'text', 'হ্যাঁ, অর্ডারে যোগ করুন', 'Accept button', '' ),
			'up_no'         => array( 'text', 'না, ধন্যবাদ', 'Decline button', '' ),
		);
	}

	public static function get( $id ) {
		$saved = get_post_meta( $id, '_amarco', true );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( self::schema() as $key => $def ) {
			$out[ $key ] = array_key_exists( $key, $saved ) ? $saved[ $key ] : $def[1];
		}
		$out['offers']   = isset( $saved['offers'] ) ? $saved['offers'] : array();
		$out['shipping'] = isset( $saved['shipping'] ) ? $saved['shipping'] : array(
			array( 'label' => 'ঢাকার ভিতরে', 'cost' => '70' ),
			array( 'label' => 'ঢাকার বাইরে', 'cost' => '130' ),
		);
		foreach ( $out['shipping'] as $i => $s ) {
			$out['shipping'][ $i ]['default'] = self::first_area( $out['shipping'] ) === $i ? 1 : 0;
		}
		$out['deals']    = isset( $saved['deals'] ) ? $saved['deals'] : array();
		$out['gateways'] = ! empty( $saved['gateways'] ) ? $saved['gateways'] : array( 'cod' );
		if ( ! isset( $saved['ty_redirect'] ) ) {
			$out['ty_redirect'] = '' !== $out['thanks_url'] ? 1 : 0; // Flows saved before the switch existed.
		}
		$out['fields']   = isset( $saved['fields'] ) ? array_map( array( __CLASS__, 'whole_field' ), $saved['fields'] ) : self::first_fields( $saved );
		$out['texts']    = isset( $saved['texts'] ) ? $saved['texts'] : array();
		$out['id']       = (int) $id;
		return $out;
	}

	/** Published flow settings or null. */
	public static function live( $id ) {
		$post = get_post( $id );
		return ( $post && self::TYPE === $post->post_type && 'publish' === $post->post_status ) ? self::get( $id ) : null;
	}

	/** Built-in fields. Phone can be renamed and moved, but never turned off. */
	public static function builtin() {
		return array(
			'name'     => array( 'text', 'আপনার নাম', '', 1, 1 ),
			'phone'    => array( 'tel', 'মোবাইল নম্বর', '01XXXXXXXXX', 1, 1 ),
			'address'  => array( 'textarea', 'সম্পূর্ণ ঠিকানা', 'বাসা, রোড, থানা, জেলা', 1, 1 ),
			'district' => array( 'district', 'জেলা', 'জেলা বেছে নিন', 0, 1 ),
			'email'    => array( 'email', 'ইমেইল (ঐচ্ছিক)', '', 0, 0 ),
			'note'     => array( 'textarea', 'অর্ডার নোট (ঐচ্ছিক)', '', 0, 0 ),
		);
	}

	public static function custom_types() {
		return array( 'text' => 'Short text', 'textarea' => 'Long text', 'number' => 'Number', 'date' => 'Date', 'time' => 'Time', 'datetime' => 'Date and time', 'select' => 'Dropdown list', 'radio' => 'Bullet points (choose one)', 'checkbox' => 'Tick box', 'hidden' => 'Hidden' );
	}

	/** Types whose answer is one of the owner's choices. */
	public static function has_choices( $type ) {
		return in_array( $type, array( 'select', 'radio' ), true );
	}

	/** Fills in what a field saved by an older version does not have yet. */
	public static function whole_field( $f ) {
		return $f + array( 'id' => $f['key'], 'width' => empty( $f['half'] ) ? 100 : 50, 'def' => '', 'min' => '', 'max' => '', 'email' => 1, 'fold' => 0 );
	}

	/** Meta key of one answer on the order. It depends on the field ID only, so a new label breaks no export. */
	public static function meta_key( $id ) {
		return '_amarco_f_' . $id;
	}

	/** A limit as the owner typed it, or empty when it makes no sense for this type. */
	private static function clean_limit( $type, $v ) {
		$v  = strtolower( trim( sanitize_text_field( $v ) ) );
		$ok = array(
			'number'   => '/^-?\d+(\.\d+)?$/',
			'time'     => '/^([01]\d|2[0-3]):[0-5]\d$/',
			'date'     => '/^(today|\+\d{1,3}|\d{4}-\d\d-\d\d)$/',
			'datetime' => '/^(today|\+\d{1,3}|\d{4}-\d\d-\d\d)$/',
		);
		return isset( $ok[ $type ] ) && preg_match( $ok[ $type ], $v ) ? $v : '';
	}

	/** Today's value of a limit: "today" and "+3" (days from today) follow the clock of the site. */
	public static function limit( $f, $which ) {
		$v = $f[ $which ];
		if ( 'today' === $v || '+' === substr( $v, 0, 1 ) ) {
			return current_datetime()->modify( '+' . (int) $v . ' days' )->format( 'Y-m-d' );
		}
		return $v;
	}

	/** Is this answer a real number, date or time? */
	public static function well_formed( $type, $v ) {
		if ( 'number' === $type ) {
			return is_numeric( $v );
		}
		$form = array( 'date' => 'Y-m-d', 'time' => 'H:i', 'datetime' => 'Y-m-d\TH:i' );
		if ( ! isset( $form[ $type ] ) ) {
			return true;
		}
		$d = DateTime::createFromFormat( '!' . $form[ $type ], $v );
		return $d && $d->format( $form[ $type ] ) === $v;
	}

	public static function in_limits( $f, $v ) {
		$min = self::limit( $f, 'min' );
		$max = self::limit( $f, 'max' );
		if ( 'number' === $f['type'] ) {
			return ( '' === $min || (float) $v >= (float) $min ) && ( '' === $max || (float) $v <= (float) $max );
		}
		$v = 'datetime' === $f['type'] ? substr( $v, 0, 10 ) : $v; // Limits are whole days.
		return ( '' === $min || strcmp( $v, $min ) >= 0 ) && ( '' === $max || strcmp( $v, $max ) <= 0 );
	}

	/** The value a field starts with. */
	public static function start( $f ) {
		if ( 'checkbox' === $f['type'] ) {
			return '' === $f['def'] ? '' : '1';
		}
		return self::has_choices( $f['type'] ) && ! in_array( $f['def'], self::options( $f ), true ) ? '' : $f['def'];
	}

	/** Field list for new flows, and for flows saved before the field editor existed. */
	private static function first_fields( $old ) {
		$out = array();
		foreach ( self::builtin() as $k => $b ) {
			$label = ! empty( $old[ 'label_' . $k ] ) ? sanitize_text_field( $old[ 'label_' . $k ] ) : $b[1];
			$out[] = self::whole_field( array( 'key' => $k, 'type' => $b[0], 'label' => $label, 'ph' => $b[2], 'on' => $b[3] || ! empty( $old[ 'show_' . $k ] ) ? 1 : 0, 'req' => $b[4], 'half' => 0, 'options' => '' ) );
		}
		return $out;
	}

	private static function sanitize_fields( $rows ) {
		$built = self::builtin();
		$out   = array();
		$ids   = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$k     = sanitize_key( $r['key'] ?? '' );
			$label = sanitize_text_field( $r['label'] ?? '' );
			if ( isset( $built[ $k ] ) ) {
				$type  = $built[ $k ][0];
				$label = '' === $label ? $built[ $k ][1] : $label;
			} else {
				if ( '' === $label ) {
					continue;
				}
				$k    = preg_match( '/^c_[a-z0-9]{4,20}$/', $k ) ? $k : 'c_' . strtolower( wp_generate_password( 8, false ) );
				$type = isset( self::custom_types()[ $r['type'] ?? '' ] ) ? $r['type'] : 'text';
			}
			if ( isset( $out[ $k ] ) ) {
				continue;
			}
			$own = ! isset( $built[ $k ] );
			$id  = $k;
			if ( $own ) {
				$id = substr( trim( str_replace( '-', '_', sanitize_key( $r['id'] ?? '' ) ), '_' ), 0, 40 );
				$id = '' === $id ? $k : $id;
				for ( $base = $id, $i = 2; isset( $ids[ $id ] ); $i++ ) {
					$id = $base . '_' . $i;
				}
				$ids[ $id ] = 1;
			}
			$width = (int) ( $r['width'] ?? ( empty( $r['half'] ) ? 100 : 50 ) );
			$width = in_array( $width, array( 33, 50 ), true ) ? $width : 100;
			$def   = $own ? ( 'checkbox' === $type ? ( empty( $r[ isset( $r['form'] ) ? 'tick' : 'def' ] ) ? '' : '1' ) : sanitize_text_field( $r['def'] ?? '' ) ) : '';
			$fixed = 'phone' === $k;
			$out[ $k ] = array(
				'key'     => $k,
				'type'    => $type,
				'label'   => $label,
				'ph'      => sanitize_text_field( $r['ph'] ?? '' ),
				'on'      => $fixed || ! empty( $r['on'] ) ? 1 : 0,
				'req'     => $fixed || ( 'hidden' !== $type && ! empty( $r['req'] ) ) ? 1 : 0,
				'half'    => 50 === $width ? 1 : 0, // Read by versions before 1.27.0.
				'id'      => $id,
				'width'   => $width,
				'def'     => $def,
				'min'     => $own ? self::clean_limit( $type, $r['min'] ?? '' ) : '',
				'max'     => $own ? self::clean_limit( $type, $r['max'] ?? '' ) : '',
				'email'   => ! isset( $r['email'] ) || $r['email'] ? 1 : 0,
				'fold'    => $fixed || empty( $r['fold'] ) ? 0 : 1,
				'options' => sanitize_textarea_field( $r['options'] ?? '' ),
			);
		}
		foreach ( self::first_fields( array() ) as $f ) {
			if ( ! isset( $out[ $f['key'] ] ) ) {
				$out[ $f['key'] ] = array( 'on' => 'phone' === $f['key'] ? 1 : 0 ) + $f;
			}
		}
		return array_values( $out );
	}

	public static function options( $field ) {
		return array_values( array_filter( array_map( 'trim', explode( "\n", $field['options'] ) ), 'strlen' ) );
	}

	/** Every other text the customer sees: key => array( default, admin label ). */
	public static function texts() {
		return array(
			'delivery'    => array( 'ডেলিভারি এলাকা', 'Delivery area title' ),
			'pay'         => array( 'পেমেন্ট', 'Payment title' ),
			'cod'         => array( 'ক্যাশ অন ডেলিভারি', 'Cash on delivery name' ),
			'charge'      => array( 'ডেলিভারি চার্জ', 'Delivery charge' ),
			'total'       => array( 'সর্বমোট', 'Total' ),
			'free'        => array( 'ফ্রি', 'Free delivery' ),
			'free_line'   => array( 'ডেলিভারি চার্জ ফ্রি', 'Text when delivery is free' ),
			'soldout'     => array( 'স্টক শেষ', 'Out of stock label' ),
			'sending'     => array( 'অর্ডার পাঠানো হচ্ছে...', 'Button while sending' ),
			'coupon'      => array( 'কুপন কোড', 'Coupon field' ),
			'coupon_ask'  => array( 'কুপন কোড আছে?', 'Link that opens the coupon field' ),
			'coupon_btn'  => array( 'প্রয়োগ করুন', 'Coupon button' ),
			'deal'        => array( 'অফার ছাড়', 'Name of the discount' ),
			'deal_got'    => array( '✓ {gift} পেয়েছেন', 'Message when the discount is reached' ),
			'deal_qty'    => array( 'আর {n}টি নিলে {gift}', 'Message before a quantity discount' ),
			'deal_sum'    => array( 'আর {n} এর পণ্যে {gift}', 'Message before an order value discount' ),
			'deal_add'    => array( '+{n} নিন', 'Button that adds the missing quantity' ),
			'deal_off'    => array( '{amount} ছাড়', 'Gift: money or percentage off' ),
			'deal_ship'   => array( 'ফ্রি ডেলিভারি', 'Gift: free delivery' ),
			'discount'    => array( 'ডিসকাউন্ট', 'Discount' ),
			'tab'         => array( 'অর্ডারটি সম্পূর্ণ করুন!', 'Browser tab text' ),
			'coupon_bad'  => array( 'এই কুপনটি ব্যবহার করা যাচ্ছে না।', 'Error: coupon not valid' ),
			'ty_number'   => array( 'অর্ডার নম্বর', 'Thank you page: order number' ),
			'ty_copy'     => array( 'কপি', 'Thank you page: copy button' ),
			'ty_copied'   => array( 'কপি হয়েছে', 'Thank you page: after copying' ),
			'ty_s1'       => array( 'অর্ডার পেয়েছি', 'Thank you page: step 1' ),
			'ty_s2'       => array( 'কল করে কনফার্ম', 'Thank you page: step 2' ),
			'ty_s3'       => array( 'ডেলিভারি', 'Thank you page: step 3' ),
			'ty_order'    => array( 'অর্ডারের বিবরণ', 'Thank you page: order title' ),
			'ty_who'      => array( 'ডেলিভারির তথ্য', 'Thank you page: customer title' ),
			'ty_help'     => array( 'অর্ডার নিয়ে কোনো প্রশ্ন আছে?', 'Thank you page: help text' ),
			'ty_call'     => array( 'কল করুন', 'Thank you page: call button' ),
			'ty_wa'       => array( 'WhatsApp', 'Thank you page: WhatsApp button' ),
			'offer'       => array( 'অনুগ্রহ করে একটি প্যাকেজ বেছে নিন।', 'Error: no package' ),
			'required'    => array( '"{field}" ঘরটি পূরণ করুন।', 'Error: empty field' ),
			'range'       => array( '"{field}" ঘরে সঠিক মান দিন {limits}।', 'Error: number, date or time not allowed' ),
			'phone'       => array( 'সঠিক মোবাইল নম্বর লিখুন (যেমন 01712345678)।', 'Error: wrong phone' ),
			'email'       => array( 'সঠিক ইমেইল লিখুন।', 'Error: wrong email' ),
			'shipping'    => array( 'ডেলিভারি এলাকা বেছে নিন।', 'Error: no delivery area' ),
			'ship_wait'   => array( 'জেলা বেছে নিলে ডেলিভারি চার্জ দেখা যাবে।', 'Delivery charge: choose a district first' ),
			'ship_none'   => array( 'এই এলাকায় ডেলিভারি দেওয়া যাচ্ছে না।', 'Error: no delivery to this area' ),
			'ship_new'    => array( 'ডেলিভারি চার্জ আপডেট হয়েছে। সর্বমোট দেখে আবার অর্ডার করুন।', 'Error: delivery charge changed' ),
			'payment'     => array( 'পেমেন্ট পদ্ধতি বেছে নিন।', 'Error: no payment method' ),
			'stock'       => array( 'দুঃখিত, এই পণ্যটি এখন স্টকে নেই।', 'Error: out of stock' ),
			'changed'     => array( 'দাম আপডেট হয়েছে। পেজটি রিফ্রেশ করে আবার অর্ডার করুন।', 'Error: price changed' ),
			'repeat'      => array( 'এই নম্বর থেকে ইতিমধ্যে একটি অর্ডার করা হয়েছে। আমরা শীঘ্রই আপনার সাথে যোগাযোগ করব।', 'Error: repeat order' ),
			'many'        => array( 'একসাথে অনেক অর্ডার এসেছে। কিছুক্ষণ পর আবার চেষ্টা করুন।', 'Error: too many orders' ),
			'busy'        => array( 'আপনার অর্ডার প্রসেস হচ্ছে, একটু অপেক্ষা করুন।', 'Error: still processing' ),
			'failed'      => array( 'অর্ডার সম্পন্ন হয়নি। আবার চেষ্টা করুন।', 'Error: order failed' ),
			'network'     => array( 'ইন্টারনেট সংযোগ চেক করে আবার চেষ্টা করুন।', 'Error: no internet' ),
		);
	}

	public static function all_texts( $flow = null ) {
		return apply_filters( 'amarco_messages', ( $flow ? $flow['texts'] : array() ) + array_map( function ( $t ) { return $t[0]; }, self::texts() ) );
	}

	public static function style( $flow ) {
		$v = array( 'accent' => $flow['accent'], 'btn' => $flow['btn_bg'] ? $flow['btn_bg'] : 'var(--of-accent)', 'btn-ink' => $flow['btn_color'], 'bg' => $flow['bg'], 'ink' => $flow['ink'], 'line' => $flow['line'], 'r' => $flow['radius'] . 'px', 'fs' => $flow['font'] . 'px', 'bfs' => $flow['btn_font'] . 'px', 'w' => $flow['width'] . 'px' );
		$o = '';
		foreach ( $v as $k => $x ) {
			$o .= "--of-$k:$x;";
		}
		return $o;
	}

	private static function price( $v ) {
		$v = trim( (string) $v );
		return '' === $v ? '' : (string) max( 0, (float) wc_format_decimal( $v ) );
	}

	/** Rows of plain values: a list where a word belongs would stop PHP. */
	private static function rows( $rows ) {
		return array_map( function ( $r ) { return array_filter( $r, 'is_scalar' ); }, array_filter( is_array( $rows ) ? $rows : array(), 'is_array' ) );
	}

	public static function sanitize( $in ) {
		$out = array();
		foreach ( self::schema() as $key => $def ) {
			$v = isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? $in[ $key ] : '';
			switch ( $def[0] ) {
				case 'check':
					$v = $v ? 1 : 0;
					break;
				case 'int':
					$v = isset( $def[4] ) ? min( $def[4][1], max( $def[4][0], is_numeric( $v ) ? (int) $v : $def[1] ) ) : absint( $v );
					break;
				case 'css':
					$v = wp_strip_all_tags( (string) $v );
					break;
				case 'js':
					$v = trim( (string) $v ); // Saving and importing only let trusted users change it.
					break;
				case 'text_empty':
					$v = sanitize_text_field( $v );
					break;
				case 'product':
					$v = absint( $v );
					break;
				case 'num':
				case 'price':
					$v = self::price( $v );
					break;
				case 'select':
					$v = isset( $def[4][ $v ] ) ? $v : $def[1];
					break;
				case 'color':
					$v = sanitize_hex_color( $v ) ? sanitize_hex_color( $v ) : $def[1];
					break;
				case 'url':
					$v = esc_url_raw( trim( $v ) );
					break;
				case 'textarea':
					$v = sanitize_textarea_field( $v );
					break;
				default:
					$v = sanitize_text_field( $v );
					$v = '' === $v ? $def[1] : $v;
			}
			$out[ $key ] = $v;
		}
		$out['fields'] = isset( $in['fields'] ) && is_array( $in['fields'] ) ? self::sanitize_fields( self::rows( $in['fields'] ) ) : self::first_fields( $in );
		$out['texts']  = array();
		foreach ( self::texts() as $key => $def ) {
			$v = is_array( $in['texts'] ?? null ) ? sanitize_text_field( $in['texts'][ $key ] ?? '' ) : '';
			if ( '' !== $v && $v !== $def[0] ) {
				$out['texts'][ $key ] = $v;
			}
		}
		$out['offers'] = array();
		foreach ( self::rows( $in['offers'] ?? array() ) as $o ) {
			// A named package stays even without a product, so nothing typed is lost.
			if ( empty( $o['product'] ) && '' === trim( $o['label'] ?? '' ) ) {
				continue;
			}
			$out['offers'][] = array(
				'product'   => absint( $o['product'] ?? 0 ),
				'label'     => sanitize_text_field( $o['label'] ?? '' ),
				'qty'       => max( 1, absint( $o['qty'] ?? 1 ) ),
				'price'     => self::price( $o['price'] ?? '' ),
				'dtype'     => in_array( $o['dtype'] ?? '', array( 'percent', 'fixed' ), true ) ? $o['dtype'] : 'none',
				'dval'      => self::price( $o['dval'] ?? '' ),
				'compare'   => self::price( $o['compare'] ?? '' ),
				'badge'     => sanitize_text_field( $o['badge'] ?? '' ),
				'desc'      => sanitize_textarea_field( $o['desc'] ?? '' ),
				'free_ship' => empty( $o['free_ship'] ) ? 0 : 1,
				'default'   => empty( $o['default'] ) ? 0 : 1,
			);
		}
		$out['deals'] = array();
		foreach ( self::rows( $in['deals'] ?? array() ) as $r ) {
			$by   = in_array( $r['by'] ?? '', array( 'sum', 'every' ), true ) ? $r['by'] : 'qty';
			$type = in_array( $r['type'] ?? '', array( 'percent', 'each', 'ship' ), true ) ? $r['type'] : 'fixed';
			$min  = self::price( $r['min'] ?? '' );
			$val  = 'ship' === $type ? '' : self::price( $r['val'] ?? '' );
			if ( '' === $min && '' === $val ) {
				continue;
			}
			$out['deals'][] = array(
				'by'   => $by,
				'min'  => 'sum' !== $by && '' !== $min ? (string) max( 1, (int) $min ) : $min,
				'type' => $type,
				'val'  => 'percent' === $type && '' !== $val ? (string) min( 100, (float) $val ) : $val,
			);
		}
		$out['shipping'] = array();
		foreach ( self::rows( $in['shipping'] ?? array() ) as $s ) {
			$label = sanitize_text_field( $s['label'] ?? '' );
			if ( '' !== $label ) {
				$out['shipping'][] = array( 'label' => $label, 'cost' => self::price( $s['cost'] ?? '' ) ?: '0', 'default' => empty( $s['default'] ) ? 0 : 1 );
			}
		}
		$first = self::first_area( $out['shipping'] );
		foreach ( $out['shipping'] as $i => $s ) {
			$out['shipping'][ $i ]['default'] = $i === $first ? 1 : 0;
		}
		$out['gateways'] = array_values( array_map( 'sanitize_key', isset( $in['gateways'] ) ? array_filter( (array) $in['gateways'], 'is_scalar' ) : array( 'cod' ) ) );
		return $out;
	}

	/** Position of the delivery area that is selected when the page opens. There is always one. */
	public static function first_area( $areas ) {
		foreach ( array_values( $areas ) as $i => $s ) {
			if ( ! empty( $s['default'] ) ) {
				return $i;
			}
		}
		return 0;
	}

	/** Final price of an item: the flow price when set, otherwise the product price. */
	public static function item_price( $product, $price, $qty = 1 ) {
		return '' !== (string) $price ? (float) $price : (float) wc_get_price_to_display( $product, array( 'qty' => $qty ) );
	}

	/** Price after the package, bump or upsell discount. Never below zero. */
	public static function discounted( $base, $type, $value ) {
		$value = (float) $value;
		if ( 'percent' === $type ) {
			$base -= $base * min( 100, $value ) / 100;
		} elseif ( 'fixed' === $type ) {
			$base -= $value;
		}
		return max( 0, round( $base, wc_get_price_decimals() ) );
	}

	/** Offers with a purchasable product, keyed by their row number. */
	public static function offers( $flow ) {
		$out = array();
		// Products of the whole form in one go instead of one by one.
		$ids = array_map( 'intval', array_column( $flow['offers'], 'product' ) );
		foreach ( array( 'bump', 'up' ) as $x ) {
			$ids[] = $flow[ $x . '_on' ] ? (int) $flow[ $x . '_product' ] : 0;
		}
		_prime_post_caches( array_filter( $ids ) );
		foreach ( $flow['offers'] as $i => $o ) {
			$p = wc_get_product( $o['product'] );
			if ( ! $p || ! in_array( $p->get_status(), array( 'publish', 'private' ), true ) || $p->is_type( array( 'variable', 'grouped', 'external' ) ) ) {
				continue;
			}
			$o['obj']      = $p;
			$o['name']     = '' !== $o['label'] ? $o['label'] : wp_strip_all_tags( $p->get_name() );
			$base          = self::item_price( $p, $o['price'], $o['qty'] );
			$o['amount']   = self::discounted( $base, $o['dtype'] ?? 'none', $o['dval'] ?? '' );
			if ( '' === $o['compare'] && $o['amount'] < $base ) {
				$o['compare'] = $base; // The price before the discount, crossed out.
			}
			$o['in_stock'] = $p->is_in_stock() && $p->has_enough_stock( $o['qty'] );
			$out[ $i ]     = $o;
		}
		return $out;
	}

	/** Complete discount rules, or none when discounts are off. */
	public static function deals( $flow ) {
		return ! $flow['deal_on'] ? array() : array_values( array_filter( $flow['deals'], function ( $r ) {
			return (float) $r['min'] > 0 && ( 'ship' === $r['type'] || (float) $r['val'] > 0 );
		} ) );
	}

	/**
	 * Discount and free delivery for a choice of packages (row => quantity). The order bump does not count.
	 * Of all money rules that are met only the best one counts, so rules never add up by accident.
	 * deal() in front.js shows the same numbers: change both together.
	 */
	public static function deal( $flow, $offers, $chosen, $coupon_off, $has_coupon ) {
		$count = 0;
		$sum   = 0;
		foreach ( $chosen as $i => $q ) {
			$count += 'pieces' === $flow['deal_count'] ? $q * $offers[ $i ]['qty'] : $q;
			$sum   += $offers[ $i ]['amount'] * $q;
		}
		$best = 0;
		$free = false;
		foreach ( $has_coupon && ! $flow['deal_coupon'] ? array() : self::deals( $flow ) as $r ) {
			if ( ( 'sum' === $r['by'] ? $sum : $count ) < (float) $r['min'] ) {
				continue;
			}
			if ( 'ship' === $r['type'] ) {
				$free = true;
				continue;
			}
			// "For every 2" counts again at 4, 6 and 8. A percentage grows with the order by itself, and so does money off each one.
			$v    = (float) $r['val'] * ( 'every' === $r['by'] && 'fixed' === $r['type'] ? floor( $count / (float) $r['min'] ) : 1 );
			$best = max( $best, 'percent' === $r['type'] ? $sum * $v / 100 : ( 'each' === $r['type'] ? $v * $count : $v ) );
		}
		$p    = pow( 10, wc_get_price_decimals() );
		$best = floor( $best * $p + 0.5 + 1e-6 ) / $p;
		return array( max( 0, min( $best, $sum - $coupon_off ) ), $free );
	}

	/** Extra item (bump or upsell), or null when off or unavailable. */
	public static function extra( $flow, $prefix ) {
		$p = $flow[ $prefix . '_on' ] && $flow[ $prefix . '_product' ] ? wc_get_product( $flow[ $prefix . '_product' ] ) : null;
		if ( ! $p || $p->is_type( array( 'variable', 'grouped', 'external' ) ) || ! $p->is_in_stock() ) {
			return null;
		}
		$base = self::item_price( $p, $flow[ $prefix . '_price' ] );
		return array( 'obj' => $p, 'name' => wp_strip_all_tags( $p->get_name() ), 'base' => $base, 'amount' => self::discounted( $base, $flow[ $prefix . '_dtype' ], $flow[ $prefix . '_dval' ] ) );
	}

	public static function money( $n ) {
		$n   = (float) $n;
		$dec = floor( $n ) === $n ? 0 : wc_get_price_decimals();
		return sprintf(
			get_woocommerce_price_format(),
			html_entity_decode( get_woocommerce_currency_symbol() ),
			number_format( $n, $dec, wc_get_price_decimal_separator(), wc_get_price_thousand_separator() )
		);
	}

	/** Atomic counter so simultaneous orders are not lost. */
	public static function bump_stat( $id, $key, $by = 1 ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}amarco_daily (flow_id,day,stat,value) VALUES (%d,%s,%s,%f) ON DUPLICATE KEY UPDATE value = value + VALUES(value)", $id, current_time( 'Y-m-d' ), $key, $by ) );
		$key = '_amarco_' . $key;
		$sql = $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = meta_value + %f WHERE post_id = %d AND meta_key = %s", $by, $id, $key );
		if ( $by && ! $wpdb->query( $sql ) ) { // The very first one.
			add_post_meta( $id, $key, 0, true );
			$wpdb->query( $sql );
		}
		wp_cache_delete( $id, 'post_meta' );
	}

	/** Totals of a flow: all time (0) or the last N days including today. */
	public static function stats( $id, $days = 0 ) {
		global $wpdb;
		$out = array_fill_keys( array( 'views', 'orders', 'revenue', 'bumps', 'up_shown', 'upsells', 'ty_views' ), 0.0 );
		if ( $days ) {
			$from = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT stat, SUM(value) v FROM {$wpdb->prefix}amarco_daily WHERE flow_id = %d AND day >= %s GROUP BY stat", $id, $from ) ) as $r ) {
				$out[ $r->stat ] = (float) $r->v;
			}
		} else {
			foreach ( $out as $k => $v ) {
				$out[ $k ] = (float) get_post_meta( $id, '_amarco_' . $k, true );
			}
		}
		$sales = AmarCheckout_Sales::by_flow( $days );
		if ( null !== $sales ) {
			$out['revenue'] = $sales[ $id ] ?? 0.0; // Without cancelled and returned orders.
		}
		return $out;
	}

	/** Totals of all flows for the last N days in one query: flow => numbers. */
	public static function all_stats( $days ) {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT flow_id, stat, SUM(value) v FROM {$wpdb->prefix}amarco_daily WHERE day >= %s GROUP BY flow_id, stat", wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS ) ) ) as $r ) {
			$out[ (int) $r->flow_id ][ $r->stat ] = (float) $r->v;
		}
		$sales = AmarCheckout_Sales::by_flow( $days );
		if ( null !== $sales ) {
			foreach ( array_keys( $out + $sales ) as $id ) {
				$out[ $id ]['revenue'] = $sales[ $id ] ?? 0.0;
			}
		}
		return $out;
	}

	/** List for the Elementor panel. Visitors never see it, so nothing is loaded for them. */
	public static function choices() {
		static $out = null;
		if ( null !== $out || ! is_admin() ) {
			return (array) $out;
		}
		$out = array();
		foreach ( get_posts( array( 'post_type' => self::TYPE, 'numberposts' => 200, 'post_status' => 'publish' ) ) as $p ) {
			$out[ $p->ID ] = $p->post_title ? $p->post_title : '#' . $p->ID;
		}
		return $out;
	}
}
