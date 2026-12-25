<?php
defined( 'ABSPATH' ) || exit;

/** A cart that exists only in memory: it can be read like any WooCommerce cart, but never loads, calculates or saves. */
class AmarCheckout_Track_Cart extends WC_Cart {

	/** @param array $offers Preselected packages of a flow. */
	public function __construct( $offers ) { // The parent would connect this cart to the visitor's session.
		$this->fees_api = new WC_Cart_Fees();
		$sum            = 0;
		$net            = 0;
		foreach ( $offers as $i => $o ) {
			$p   = clone $o['obj'];
			$ex  = (float) wc_get_price_excluding_tax( $p, array( 'qty' => 1, 'price' => $o['amount'] ) );
			$tax = max( 0, $o['amount'] - $ex );
			$key = md5( 'amarco' . $i . '-' . $p->get_id() );
			$p->set_price( $o['amount'] / $o['qty'] );
			$this->cart_contents[ $key ] = array(
				'key'               => $key,
				'product_id'        => $p->get_parent_id() ? $p->get_parent_id() : $p->get_id(),
				'variation_id'      => $p->get_parent_id() ? $p->get_id() : 0,
				'variation'         => $p->is_type( 'variation' ) ? $p->get_variation_attributes() : array(),
				'quantity'          => $o['qty'],
				'data_hash'         => wc_get_cart_item_data_hash( $p ),
				'line_tax_data'     => array( 'subtotal' => array(), 'total' => array() ),
				'line_subtotal'     => $ex,
				'line_subtotal_tax' => $tax,
				'line_total'        => $ex,
				'line_tax'          => $tax,
				'data'              => $p,
			);
			$sum += $o['amount'];
			$net += $ex;
		}
		$this->totals = array_merge( $this->default_totals, array(
			'subtotal'            => $net,
			'subtotal_tax'        => $sum - $net,
			'cart_contents_total' => $net,
			'cart_contents_tax'   => $sum - $net,
			'total_tax'           => $sum - $net,
			'total'               => $sum,
		) );
	}

	public function get_cart() {
		return array_filter( $this->cart_contents );
	}

	public function get_cart_from_session() {}
	public function calculate_totals() {}
	public function calculate_shipping() {
		return array();
	}
	public function set_session() {}
	public function empty_cart( $clear_persistent_cart = true ) {}
	public function check_cart_items() {
		return true;
	}
	public function get_cart_hash() {
		return md5( wp_json_encode( array_keys( $this->cart_contents ) ) . $this->totals['total'] );
	}
}
