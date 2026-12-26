<?php
defined( 'ABSPATH' ) || exit;

/** Admin actions: create, duplicate, trash, move between sites, incomplete orders. */
class AmarCheckout_Tools {

	public static function init() {
		foreach ( array( 'copy' => 'duplicate', 'export' => 'export', 'import' => 'import', 'lead' => 'lead_action', 'new' => 'create', 'trash' => 'trash' ) as $a => $m ) {
			add_action( 'admin_post_amarco_' . $a, array( __CLASS__, $m ) );
		}
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'order_fields' ) );
	}

	public static function action_url( $action, $id, $extra = '' ) {
		return wp_nonce_url( admin_url( "admin-post.php?action=amarco_$action&id=$id$extra" ), "amarco_$action" );
	}

	/** New flow from the short form: a name and, if chosen, the first product. */
	public static function create() {
		check_admin_referer( 'amarco_new' );
		if ( ! current_user_can( AmarCheckout_Settings::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		$pid   = absint( $_POST['product'] ?? 0 );
		$p     = $pid ? wc_get_product( $pid ) : null;
		$new   = wp_insert_post( array( 'post_type' => 'amarco', 'post_status' => 'publish', 'post_title' => '' !== $title ? $title : ( $p ? wp_strip_all_tags( $p->get_name() ) : 'New flow' ) ) );
		$flow  = AmarCheckout_Flow::get( $new );
		if ( $p ) {
			$flow['offers'] = array( array( 'product' => $pid, 'qty' => 1, 'default' => 1 ) );
		}
		update_post_meta( $new, '_amarco', wp_slash( AmarCheckout_Flow::sanitize( $flow ) ) );
		AmarCheckout_Pages::adopt( $new );
		wp_safe_redirect( AmarCheckout_Admin::url( array( 'flow' => $new, 'tab' => 'products' ) ) );
		exit;
	}

	public static function trash() {
		check_admin_referer( 'amarco_trash' );
		$id = absint( $_GET['id'] ?? 0 );
		if ( ! current_user_can( AmarCheckout_Settings::CAP ) || 'amarco' !== get_post_type( $id ) ) {
			wp_die( 'Not allowed.' );
		}
		if ( ! empty( $_GET['undo'] ) ) {
			wp_untrash_post( $id );
			wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
			AmarCheckout_Pages::trash( $id, true );
			wp_safe_redirect( AmarCheckout_Admin::url() );
		} else {
			wp_trash_post( $id );
			AmarCheckout_Pages::trash( $id );
			wp_safe_redirect( AmarCheckout_Admin::url( array( 'trashed' => $id ) ) );
		}
		exit;
	}

	public static function duplicate() {
		check_admin_referer( 'amarco_copy' );
		$post = get_post( absint( $_GET['id'] ?? 0 ) );
		if ( ! current_user_can( AmarCheckout_Settings::CAP ) || ! $post || 'amarco' !== $post->post_type ) {
			wp_die( 'Not allowed.' );
		}
		$new = wp_insert_post( array( 'post_type' => 'amarco', 'post_status' => 'draft', 'post_title' => $post->post_title . ' (copy)' ) );
		update_post_meta( $new, '_amarco', wp_slash( get_post_meta( $post->ID, '_amarco', true ) ) );
		AmarCheckout_Pages::unpack( $new, AmarCheckout_Pages::pack( $post->ID ), true );
		wp_safe_redirect( AmarCheckout_Admin::url( array( 'flow' => $new ) ) );
		exit;
	}

	/* ---------- move flows between sites ---------- */

	/** Product IDs differ on every site, so products travel as SKU + name. */
	private static function product_ref( $id ) {
		$p = $id ? wc_get_product( $id ) : null;
		return $p ? array( 'sku' => (string) $p->get_sku( 'edit' ), 'name' => wp_strip_all_tags( $p->get_name() ) ) : null;
	}

	private static function find_product( $ref ) {
		if ( ! is_array( $ref ) ) {
			return 0;
		}
		$sku = sanitize_text_field( $ref['sku'] ?? '' );
		$id  = '' !== $sku ? (int) wc_get_product_id_by_sku( $sku ) : 0;
		if ( $id ) {
			return $id;
		}
		$name = sanitize_text_field( $ref['name'] ?? '' );
		$ids  = '' === $name ? array() : get_posts( array( 'post_type' => array( 'product', 'product_variation' ), 'title' => $name, 'post_status' => 'publish', 'numberposts' => 2, 'fields' => 'ids' ) );
		return 1 === count( $ids ) ? (int) $ids[0] : 0; // Never guess between two products with the same name.
	}

	public static function export() {
		check_admin_referer( 'amarco_export' );
		$post = get_post( absint( $_GET['id'] ?? 0 ) );
		if ( ! current_user_can( AmarCheckout_Settings::CAP ) || ! $post || 'amarco' !== $post->post_type ) {
			wp_die( 'Not allowed.' );
		}
		$flow = AmarCheckout_Flow::get( $post->ID );
		unset( $flow['id'] );
		foreach ( $flow['offers'] as $i => $o ) {
			$flow['offers'][ $i ]['product'] = self::product_ref( $o['product'] );
		}
		foreach ( array( 'bump_product', 'up_product' ) as $k ) {
			$flow[ $k ] = self::product_ref( $flow[ $k ] );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="amarcheckout-flow-' . $post->ID . '.json"' );
		echo wp_json_encode( array( 'amarcheckout' => 1, 'title' => $post->post_title, 'flow' => $flow, 'steps' => AmarCheckout_Pages::pack( $post->ID ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}

	public static function import() {
		check_admin_referer( 'amarco_import' );
		if ( ! current_user_can( AmarCheckout_Settings::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		$tmp  = $_FILES['flow_file']['tmp_name'] ?? ''; // phpcs:ignore
		$data = $tmp && is_uploaded_file( $tmp ) && filesize( $tmp ) < 8 * MB_IN_BYTES ? json_decode( file_get_contents( $tmp ), true ) : null; // phpcs:ignore
		$theirs = AmarCheckout_Cartflows::flows( $data );
		if ( $theirs ) {
			self::from_cartflows( $theirs );
		}
		if ( ! is_array( $data ) || empty( $data['amarcheckout'] ) || ! is_array( $data['flow'] ?? null ) ) {
			wp_die( 'This is not an export file of AmarCheckout or CartFlows.', '', array( 'back_link' => true ) );
		}
		$in      = $data['flow'];
		// Files from an older version do not know newer options: those start at their normal value, not off.
		foreach ( AmarCheckout_Flow::schema() as $k => $def ) {
			if ( ! array_key_exists( $k, $in ) ) {
				$in[ $k ] = $def[1];
			}
		}
		$missing = 0;
		$lost    = array();
		$names   = array();
		$in['offers'] = array_values( array_filter( (array) ( $in['offers'] ?? array() ), 'is_array' ) );
		foreach ( $in['offers'] as $i => $o ) {
			$id = self::find_product( $o['product'] ?? null );
			if ( ! $id ) {
				$lost[]      = $i;
				$names[ $i ] = sanitize_text_field( $o['product']['name'] ?? 'Package' );
				$missing++;
			}
			$in['offers'][ $i ]['product'] = $id ? $id : 1; // Placeholder so the row survives sanitising.
		}
		foreach ( array( 'bump_product', 'up_product' ) as $k ) {
			$ref      = is_array( $in[ $k ] ?? null ) ? $in[ $k ] : null;
			$in[ $k ] = self::find_product( $ref );
			$missing += $ref && ! $in[ $k ] ? 1 : 0;
		}
		foreach ( $lost as $i ) {
			if ( empty( $in['offers'][ $i ]['label'] ) ) {
				$in['offers'][ $i ]['label'] = $names[ $i ];
			}
		}
		if ( ! AmarCheckout_Guard::can_code() ) {
			$in['co_js'] = '';
			$in['ty_js'] = '';
		}
		$flow = AmarCheckout_Flow::sanitize( $in );
		foreach ( $lost as $i ) {
			$flow['offers'][ $i ]['product'] = 0;
		}
		// Always a draft: prices and delivery charges must be checked for this site first.
		$new = wp_insert_post( array( 'post_type' => 'amarco', 'post_status' => 'draft', 'post_title' => sanitize_text_field( $data['title'] ?? 'Imported flow' ) ) );
		update_post_meta( $new, '_amarco', wp_slash( $flow ) );
		AmarCheckout_Pages::unpack( $new, is_array( $data['steps'] ?? null ) ? $data['steps'] : array(), AmarCheckout_Guard::can_code() );
		wp_safe_redirect( AmarCheckout_Admin::url( array( 'flow' => $new, 'imported' => $missing + 1, 'tab' => 'products' ) ) );
		exit;
	}

	/** CartFlows can put many flows in one file. Each becomes a draft here. */
	private static function from_cartflows( $list ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore
		}
		$code = AmarCheckout_Guard::can_code();
		foreach ( array_slice( $list, 0, 50 ) as $one ) {
			$d    = AmarCheckout_Cartflows::convert( $one );
			$flow = $d['flow'] + AmarCheckout_Flow::get( 0 );
			$left = 0;
			if ( ! $code ) {
				$flow['co_js'] = '';
				$d['notes'][]  = 'The page design was not imported: only an administrator may do that.';
			} else {
				foreach ( $d['steps'] as $k => $s ) {
					$d['steps'][ $k ]['design'] = AmarCheckout_Cartflows::pictures( $s['design'] ?? array(), $left );
				}
			}
			if ( $left ) {
				$d['notes'][] = $left . ' picture(s) could not be copied and still load from the old site.';
			}
			$title = is_string( $d['title'] ) ? sanitize_text_field( $d['title'] ) : '';
			$new   = wp_insert_post( wp_slash( array( 'post_type' => 'amarco', 'post_status' => 'draft', 'post_title' => '' !== $title ? $title : 'Imported flow' ) ) );
			update_post_meta( $new, '_amarco', wp_slash( AmarCheckout_Flow::sanitize( $flow ) ) );
			AmarCheckout_Pages::unpack( $new, $d['steps'], $code );
			set_transient( 'amarco_note_' . $new, $d['notes'], DAY_IN_SECONDS );
		}
		wp_safe_redirect( 1 === count( $list ) ? AmarCheckout_Admin::url( array( 'flow' => $new, 'tab' => 'products' ) ) : AmarCheckout_Admin::url() );
		exit;
	}

	public static function order_fields( $order ) {
		$rows = $order->get_meta( '_amarco_fields' );
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			echo '<p><strong>' . esc_html( $r[0] ) . ':</strong> ' . nl2br( esc_html( $r[1] ) ) . '</p>';
		}
	}

	public static function lead_action() {
		check_admin_referer( 'amarco_lead' );
		if ( ! current_user_can( AmarCheckout_Settings::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		global $wpdb;
		$id = absint( $_GET['id'] ?? 0 );
		if ( 'delete' === ( $_GET['do'] ?? '' ) ) {
			$wpdb->delete( AmarCheckout_Leads::table(), array( 'id' => $id ) );
		} else {
			$wpdb->update( AmarCheckout_Leads::table(), array( 'status' => 'done' ), array( 'id' => $id, 'status' => 'open' ) ); // Never one that became an order.
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=amarcheckout-leads' ) );
		exit;
	}
}
