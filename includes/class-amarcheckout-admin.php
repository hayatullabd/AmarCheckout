<?php
defined( 'ABSPATH' ) || exit;

/** AmarCheckout's own admin screens. */
class AmarCheckout_Admin {

	const CAP = AmarCheckout_Settings::CAP;

	private static $flow = array();

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'in_admin_header', array( __CLASS__, 'quiet' ), 1000 );
		add_action( 'wp_ajax_amarco_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_amarco_name', array( __CLASS__, 'ajax_name' ) );
		add_action( 'wp_ajax_amarco_status', array( __CLASS__, 'ajax_status' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AMARCHECKOUT_FILE ), function ( $l ) {
			return array( '<a href="' . esc_url( AmarCheckout_Admin::url() ) . '">Flows</a>' ) + $l;
		} );
		if ( get_option( 'amarco_db' ) !== AMARCHECKOUT_VERSION ) {
			AmarCheckout_Leads::install();
		}
	}

	public static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=amarcheckout-flows' ) );
	}

	private static function screen() {
		$p = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? $_GET['page'] : ''; // phpcs:ignore
		return in_array( $p, array( 'amarcheckout', 'amarcheckout-flows', 'amarcheckout-analytics', 'amarcheckout-leads', 'amarcheckout-settings', 'amarcheckout-import' ), true ) ? $p : '';
	}

	public static function menu() {
		$n     = current_user_can( self::CAP ) ? AmarCheckout_Leads::open_count() : 0;
		$badge = $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '';
		add_menu_page( 'AmarCheckout', 'AmarCheckout', self::CAP, 'amarcheckout', array( __CLASS__, 'page' ), self::menu_icon(), 2.1 ); // Right below the WordPress Dashboard, which is 2.
		add_submenu_page( 'amarcheckout', 'AmarCheckout', 'Dashboard', self::CAP, 'amarcheckout', array( __CLASS__, 'page' ) );
		add_submenu_page( 'amarcheckout', 'Flows', 'Flows', self::CAP, 'amarcheckout-flows', array( __CLASS__, 'page' ) );
		add_submenu_page( 'amarcheckout', 'Analytics', 'Analytics', self::CAP, 'amarcheckout-analytics', array( __CLASS__, 'page' ) );
		add_submenu_page( 'amarcheckout', 'Incomplete orders', 'Incomplete orders' . $badge, self::CAP, 'amarcheckout-leads', array( __CLASS__, 'page' ) );
		add_submenu_page( 'amarcheckout', 'Settings', 'Settings', 'manage_options', 'amarcheckout-settings', array( __CLASS__, 'page' ) );
		add_submenu_page( 'amarcheckout', 'Import a flow', 'Import', self::CAP, 'amarcheckout-import', array( __CLASS__, 'page' ) );
	}

	/** Notices of other plugins would break the layout, so they stay on the other screens. */
	public static function quiet() {
		if ( self::screen() ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
			add_filter( 'admin_footer_text', '__return_empty_string', 99 );
			add_filter( 'update_footer', '__return_empty_string', 99 );
		}
	}

	public static function assets() {
		if ( ! self::screen() ) {
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style( 'amarco-admin', AMARCHECKOUT_URL . 'assets/admin.css', array(), AMARCHECKOUT_VERSION );
		wp_enqueue_script( 'amarco-admin', AMARCHECKOUT_URL . 'assets/admin.js', array( 'jquery', 'jquery-ui-sortable', 'wc-enhanced-select' ), AMARCHECKOUT_VERSION, true );
		wp_localize_script( 'amarco-admin', 'amarcoAdmin', array( 'nonce' => wp_create_nonce( 'amarco_admin' ) ) );
	}

	/* ---------- small building blocks ---------- */

	/** The logo in one colour. WordPress paints an SVG given like this in the colours of its own menu icons. */
	private static function menu_icon() {
		return 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" fill-rule="evenodd" d="M11.20 2.00L11.10 1.88L10.85 1.68L10.57 1.53L10.42 1.47L10.11 1.41L9.25 1.40L8.95 1.43L8.52 1.58L8.14 1.84L7.94 2.07L7.79 2.34L3.31 12.22L4.23 11.50L4.95 11.01L5.69 10.56L6.51 10.09L8.17 9.24L9.66 5.96L10.76 8.10L13.74 6.90L11.37 2.27ZM1.51 16.42L2.10 15.89L2.73 15.38L3.37 14.89L4.75 13.98L5.47 13.55L6.99 12.71L12.03 10.12L13.86 9.13L14.80 8.60L16.72 7.44L17.70 6.80L18.69 6.13L19.70 5.40L13.57 7.77L10.43 9.05L8.56 9.89L7.69 10.32L6.86 10.75L6.08 11.19L5.34 11.65L4.65 12.12L4.00 12.61L3.40 13.13L2.84 13.67L2.32 14.24L1.85 14.84L1.42 15.47L1.04 16.14L0.70 16.85L0.40 17.60L0.94 16.99ZM14.99 9.35L12.18 10.88L16.13 18.60L19.72 18.60Z"/></svg>' ); // phpcs:ignore
	}

	public static function icon( $name ) {
		$p = array(
			'steps'   => '<rect x="4" y="3" width="16" height="6" rx="1.5"/><rect x="4" y="15" width="16" height="6" rx="1.5"/><path d="M12 9v6"/>',
			'box'     => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/>',
			'form'    => '<rect x="3" y="4" width="18" height="6" rx="1.5"/><rect x="3" y="14" width="18" height="6" rx="1.5"/><path d="M7 7h4M7 17h7"/>',
			'truck'   => '<path d="M2 6h12v10H2zM14 10h4l4 3.5V16h-8"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
			'brush'   => '<path d="M20 4L10 14M7 13a4 4 0 0 0-3 4c0 2-1 3-1 3s6 1 8-2a3.500 3.500 0 0 0-1-5"/>',
			'plus'    => '<path d="M12 5v14M5 12h14"/>',
			'plusbox' => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M12 8.500v7M8.500 12h7"/>',
			'up'      => '<path d="M4 16l6-6 4 4 6-7M15 7h5v5"/>',
			'check'   => '<circle cx="12" cy="12" r="9"/><path d="M8 12.500l3 3 5-6"/>',
			'text'    => '<path d="M5 6V4h14v2M12 4v16M9 20h6"/>',
			'gear'    => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2.200"/><circle cx="9" cy="17" r="2.200"/>',
			'cart'    => '<path d="M3 4h2.500l2 11h10l2-8H6.500"/><circle cx="9" cy="19" r="1.600"/><circle cx="16" cy="19" r="1.600"/>',
			'eye'     => '<path d="M2 12s3.500-6.500 10-6.500S22 12 22 12s-3.500 6.500-10 6.500S2 12 2 12z"/><circle cx="12" cy="12" r="2.800"/>',
			'pen'     => '<path d="M4 20l1-4L16 5l3 3L8 19zM14 7l3 3"/>',
			'back'    => '<path d="M15 5l-7 7 7 7"/>',
			'grip'    => '<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>',
			'phone'   => '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 18h2"/>',
			'desktop' => '<rect x="3" y="4" width="18" height="12" rx="1.500"/><path d="M9 20h6M12 16v4"/>',
			'dots'    => '<circle cx="12" cy="5" r="1.200"/><circle cx="12" cy="12" r="1.200"/><circle cx="12" cy="19" r="1.200"/>',
			'link'    => '<path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/>',
			'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 20c1-4 4-6 8-6s7 2 8 6"/>',
			'code'    => '<path d="M8 7l-5 5 5 5M16 7l5 5-5 5"/>',
			'grid'    => '<rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><rect x="14" y="14" width="6" height="6" rx="1"/>',
			'cog'     => '<circle cx="12" cy="12" r="3"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.600 5.600l2.200 2.200M16.200 16.200l2.200 2.200M18.400 5.600l-2.200 2.200M7.800 16.200l-2.200 2.200"/>',
			'ring'    => '<circle cx="12" cy="12" r="9"/>',
			'chart'   => '<path d="M4 20V4M4 20h16M8 16v-4M12 16V8M16 16v-6"/>',
			'search'  => '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.500-4.500"/>',
			'import'  => '<path d="M12 4v11M8 11l4 4 4-4M5 20h14"/>',
			'export'  => '<path d="M12 15V4M8 8l4-4 4 4M4 15v4h16v-4"/>',
			'down'    => '<path d="M6 9l6 6 6-6"/>',
		);
		return '<svg class="ac-i" viewBox="0 0 24 24" aria-hidden="true">' . $p[ $name ] . '</svg>';
	}

	private static function switcher( $name, $on, $label, $attr = '' ) {
		return '<label class="ac-switch"><input type="checkbox" value="1"' . ( $name ? ' name="' . esc_attr( $name ) . '"' : '' ) . checked( $on, true, false ) . ' ' . $attr . '><i></i><span>' . esc_html( $label ) . '</span></label>';
	}

	private static function product_select( $name, $id, $hint = 'Search a product' ) {
		$p = $id ? wc_get_product( $id ) : null;
		return '<select class="wc-product-search" style="width:100%" name="' . esc_attr( $name ) . '" data-placeholder="' . esc_attr( $hint ) . '" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">'
			. ( $p ? '<option value="' . (int) $id . '" selected>' . esc_html( wp_strip_all_tags( $p->get_formatted_name() ) ) . '</option>' : '' ) . '</select>';
	}

	/** One setting from the schema. */
	private static function field( $k, $wide = true ) {
		$def   = AmarCheckout_Flow::schema()[ $k ];
		$v     = self::$flow[ $k ];
		$name  = "amarco[$k]";
		$id    = "ac-$k";
		$help  = $def[3] ? '<small>' . esc_html( $def[3] ) . '</small>' : '';
		if ( 'check' === $def[0] ) {
			echo '<div class="ac-f ac-f-switch">' . self::switcher( $name, (bool) $v, $def[2] ) . $help . '</div>'; // phpcs:ignore
			return;
		}
		$base = 'id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"';
		switch ( $def[0] ) {
			case 'css':
			case 'js':
				$lock = 'js' === $def[0] && ! AmarCheckout_Guard::can_code();
				$in   = "<textarea class='ac-codebox' rows='8' spellcheck='false' $base" . ( $lock ? ' readonly' : '' ) . '>' . esc_textarea( $v ) . '</textarea>';
				break;
			case 'textarea':
				$in = "<textarea rows='3' $base>" . esc_textarea( $v ) . '</textarea>';
				break;
			case 'select':
				$in = '<div class="ac-seg" role="radiogroup">';
				foreach ( $def[4] as $ov => $ol ) {
					$in .= '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $ov ) . '" ' . checked( $v, $ov, false ) . '><span>' . esc_html( $ol ) . '</span></label>';
				}
				$in .= '</div>';
				break;
			case 'product':
				$in = self::product_select( $name, $v );
				break;
			case 'color':
				$show = $v ? $v : self::$flow['accent'];
				$in   = '<div class="ac-color"><input type="color" value="' . esc_attr( $show ) . '" aria-label="' . esc_attr( $def[2] ) . '"><input type="text" ' . $base . ' value="' . esc_attr( $v ) . '" maxlength="7" placeholder="' . ( $def[1] ? esc_attr( $def[1] ) : 'Same as main' ) . '"></div>';
				break;
			case 'int':
				$in = isset( $def[4] )
					? '<div class="ac-range"><input type="range" min="' . (int) $def[4][0] . '" max="' . (int) $def[4][1] . '" value="' . (int) $v . '" aria-label="' . esc_attr( $def[2] ) . '"><input type="number" min="' . (int) $def[4][0] . '" max="' . (int) $def[4][1] . "\" $base value='" . (int) $v . "'></div>"
					: "<input type='number' min='0' $base value='" . (int) $v . "'>";
				break;
			case 'num':
				$in = "<input type='number' min='0' step='any' $base value='" . esc_attr( $v ) . "'>";
				break;
			case 'price':
				$in = '<div class="ac-money"><b>' . esc_html( html_entity_decode( get_woocommerce_currency_symbol() ) ) . "</b><input type='number' min='0' step='any' $base value='" . esc_attr( $v ) . "'></div>";
				break;
			default:
				$in = '<input type="' . ( 'url' === $def[0] ? 'url' : 'text' ) . "\" $base value='" . esc_attr( $v ) . "'>";
		}
		echo '<div class="ac-f' . ( $wide ? '' : ' ac-half' ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $def[2] ) . '</label>' . $in . $help . '</div>'; // phpcs:ignore
	}

	private static function card( $title, $hint, $body ) {
		echo '<section class="ac-card"><header><h3>' . esc_html( $title ) . '</h3>' . ( $hint ? '<p>' . esc_html( $hint ) . '</p>' : '' ) . '</header><div class="ac-body">';
		$body();
		echo '</div></section>';
	}

	private static function fields_of( $keys, $half = false ) {
		foreach ( $keys as $k ) {
			self::field( $k, ! $half );
		}
	}

	private static function stat( $label, $value, $title = '' ) {
		return '<div class="ac-stat"' . ( $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . '><span>' . esc_html( $label ) . '</span><b>' . esc_html( $value ) . '</b></div>';
	}

	public static function rate( $part, $all ) {
		return $all > 0 ? round( $part / $all * 100, 1 ) . '%' : '-';
	}

	public static function days() {
		$d = absint( $_GET['days'] ?? 0 ); // phpcs:ignore
		return in_array( $d, array( 1, 7, 30, 90 ), true ) ? $d : 0;
	}

	public static function range_tabs( $base, $now ) {
		$h = '<nav class="ac-ranges" aria-label="Period">';
		foreach ( array( 1 => 'Today', 7 => '7 days', 30 => '30 days', 90 => '90 days', 0 => 'All' ) as $d => $l ) {
			$h .= '<a href="' . esc_url( add_query_arg( 'days', $d, $base ) ) . '"' . ( $now === $d ? ' aria-current="true"' : '' ) . '>' . $l . '</a>';
		}
		return $h . '</nav>';
	}

	/* ---------- frame ---------- */

	public static function page() {
		$screen = self::screen();
		$id     = in_array( $screen, array( 'amarcheckout', 'amarcheckout-flows' ), true ) ? absint( $_GET['flow'] ?? 0 ) : 0; // phpcs:ignore
		$edit   = $id && 'amarco' === get_post_type( $id ) && 'trash' !== get_post_status( $id );
		$on     = $edit || 'amarcheckout-import' === $screen ? 'amarcheckout-flows' : $screen;
		$n      = AmarCheckout_Leads::open_count();
		echo '<div class="ac"><h1 class="screen-reader-text">AmarCheckout</h1><div class="wp-header-end"></div>';
		echo '<header class="ac-top"><a class="ac-logo" href="' . esc_url( admin_url( 'admin.php?page=amarcheckout' ) ) . '">' . '<img src="' . esc_url( AMARCHECKOUT_URL . 'assets/logo.png' ) . '" alt="" width="45" height="32"><span>AmarCheckout</span></a><nav aria-label="AmarCheckout">'; // phpcs:ignore
		$menu = array( 'amarcheckout' => 'Dashboard', 'amarcheckout-flows' => 'Flows', 'amarcheckout-analytics' => 'Analytics', 'amarcheckout-leads' => 'Incomplete orders' ) + ( current_user_can( 'manage_options' ) ? array( 'amarcheckout-settings' => 'Settings' ) : array() );
		foreach ( $menu as $p => $l ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . $p ) ) . '"' . ( $p === $on ? ' aria-current="page"' : '' ) . '>' . str_replace( ' orders', '<i> orders</i>', esc_html( $l ) ) . ( 'amarcheckout-leads' === $p && $n ? '<em>' . (int) $n . '</em>' : '' ) . '</a>';
		}
		echo '</nav><span class="ac-ver">v' . esc_html( AMARCHECKOUT_VERSION ) . '</span></header>';
		AmarCheckout_Guard::notice();
		if ( 'amarcheckout-settings' === $screen ) {
			AmarCheckout_Settings::screen();
		} elseif ( $edit ) {
			self::editor( $id );
		} else {
			echo '<main class="ac-main">';
			switch ( $screen ) {
				case 'amarcheckout-flows':
					self::flows();
					break;
				case 'amarcheckout-analytics':
					AmarCheckout_Reports::analytics();
					break;
				case 'amarcheckout-leads':
					self::leads();
					break;
				case 'amarcheckout-import':
					self::import_page();
					break;
				default:
					AmarCheckout_Reports::dashboard();
			}
			echo '</main>';
			self::new_dialog();
		}
		echo '<div class="ac-toast" role="status" aria-live="polite"></div></div>';
	}

	/* ---------- flow list ---------- */

	public static function new_dialog() {
		?>
		<dialog class="ac-dialog" id="ac-new"><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="amarco_new"><?php wp_nonce_field( 'amarco_new' ); ?>
			<h2>New flow</h2>
			<div class="ac-f"><label for="ac-new-t">Name</label><input type="text" id="ac-new-t" name="title" placeholder="e.g. খেজুর গুড়" autofocus></div>
			<div class="ac-f"><label>Product to sell</label><?php echo self::product_select( 'product', 0 ); // phpcs:ignore ?><small>You can add more packages in the next step.</small></div>
			<footer><button type="button" class="ac-btn" data-close>Cancel</button><button class="ac-btn ac-pri">Create flow</button></footer>
		</form></dialog>
		<?php
	}

	private static function flows() {
		$posts = get_posts( array( 'post_type' => 'amarco', 'numberposts' => 200, 'post_status' => array( 'publish', 'draft' ), 'orderby' => 'modified' ) );
		$gone  = absint( $_GET['trashed'] ?? 0 ); // phpcs:ignore
		if ( $gone && 'trash' === get_post_status( $gone ) ) {
			echo '<div class="ac-note">"' . esc_html( get_the_title( $gone ) ) . '" was moved to the trash. <a href="' . esc_url( AmarCheckout_Tools::action_url( 'trash', $gone, '&undo=1' ) ) . '">Undo</a></div>';
		}
		$in = isset( $_GET['imported'] ) ? get_transient( 'amarco_in_' . get_current_user_id() ) : null; // phpcs:ignore
		if ( is_array( $in ) ) {
			echo '<div class="ac-note" role="status"><b>' . (int) $in['new'] . ' flow(s) imported as drafts.</b> They are at the top of the list. Open each one, check products, prices and delivery charges, then switch it live.' . ( $in['rest'] ? ' ' . (int) $in['rest'] . ' more were left out: import at most 100 at a time.' : '' ) . ( $in['lost'] ? '<br><b>' . (int) $in['lost'] . ' product(s) were not found on this site.</b> The flows that need them say so when you open them.' : '' ) . ( $in['bad'] ? '<br>Not imported: ' . esc_html( implode( ', ', $in['bad'] ) ) : '' ) . '</div>';
		}
		$import = '<a class="ac-btn" href="' . esc_url( admin_url( 'admin.php?page=amarcheckout-import' ) ) . '">' . self::icon( 'import' ) . 'Import</a>';
		if ( ! $posts ) {
			echo '<div class="ac-empty">' . self::icon( 'cart' ) . '<h3>Create your first flow</h3><p>A flow is one product offer: the order form, the extra offers and the thank you page.</p><button type="button" class="ac-btn ac-pri" data-open="ac-new">New flow</button> ' . $import . '</div>'; // phpcs:ignore
			return;
		}
		echo '<section class="ac-card"><div class="ac-tools"><h2>Flows</h2><button type="button" class="ac-btn ac-pri" data-open="ac-new">' . self::icon( 'plus' ) . 'New flow</button><span class="ac-gap"></span>'; // phpcs:ignore
		echo '<select class="ac-filter" aria-label="Status"><option value="">All (' . count( $posts ) . ')</option><option value="publish">Published</option><option value="draft">Draft</option></select><label class="ac-search">' . self::icon( 'search' ) . '<input type="text" placeholder="Search flows" aria-label="Search flows"></label>' . $import . '<a class="ac-btn ac-export" href="' . esc_url( AmarCheckout_Tools::action_url( 'export', 'all' ) ) . '">' . self::icon( 'export' ) . '<span>Export all</span></a></div>'; // phpcs:ignore
		echo '<div class="ac-scroll ac-plain"><table class="ac-table ac-flows"><thead><tr><th><span class="ac-pick"><input type="checkbox" class="ac-all" aria-label="Select all">Name</span></th><th>Last updated</th><th>Live</th><th class="n">Visitors</th><th class="n">Orders</th><th class="n">Sales</th><th class="n">Actions</th></tr></thead><tbody>';
		AmarCheckout_Pages::prime( $posts );
		foreach ( $posts as $p ) {
			$s    = AmarCheckout_Flow::stats( $p->ID ); // Already loaded with the list.
			$f    = AmarCheckout_Flow::get( $p->ID );
			$edit = self::url( array( 'flow' => $p->ID ) );
			$page = AmarCheckout_Pages::get( $p->ID, 'checkout' );
			$n    = 2 + ( $f['up_on'] && $f['up_product'] ? 1 : 0 );
			echo '<tr data-status="' . esc_attr( $p->post_status ) . '" data-name="' . esc_attr( mb_strtolower( $p->post_title ) ) . '"><td><div class="ac-pick"><input type="checkbox" class="ac-one" value="' . (int) $p->ID . '" aria-label="Select ' . esc_attr( $p->post_title ) . '"><div><a class="ac-name" href="' . esc_url( $edit ) . '">' . esc_html( $p->post_title ? $p->post_title : '#' . $p->ID ) . '</a><small>' . (int) $n . ' steps</small></div></div></td>';
			echo '<td>' . esc_html( human_time_diff( get_post_datetime( $p, 'modified' )->getTimestamp() ) ) . ' ago</td><td>' . self::switcher( '', 'publish' === $p->post_status, 'Live', 'class="ac-live" data-id="' . (int) $p->ID . '"' ) . '</td>'; // phpcs:ignore
			echo '<td class="n">' . esc_html( number_format_i18n( $s['views'] ) ) . '</td><td class="n">' . esc_html( number_format_i18n( $s['orders'] ) ) . '</td><td class="n">' . esc_html( AmarCheckout_Flow::money( $s['revenue'] ) ) . '</td><td class="ac-acts">';
			if ( $page && 'publish' === $page->post_status ) {
				echo self::icon_link( 'eye', 'View page', get_permalink( $page ), 'target="_blank"' ); // phpcs:ignore
			}
			echo self::icon_link( 'pen', 'Edit', $edit ) . self::more( $p->ID ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table><p class="ac-noval" hidden>No flow matches.</p></div></section>';
	}

	private static function icon_link( $icon, $label, $url, $attr = '', $class = '' ) {
		return '<a class="ac-ib ' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '" ' . $attr . '>' . self::icon( $icon ) . '</a>';
	}

	private static function more( $id ) {
		return '<details class="ac-menu"><summary aria-label="More actions" title="More">' . self::icon( 'dots' ) . '</summary><div><a href="' . esc_url( AmarCheckout_Tools::action_url( 'copy', $id ) ) . '">Duplicate</a><a href="' . esc_url( AmarCheckout_Tools::action_url( 'export', $id ) ) . '">Export</a><a class="ac-red" href="' . esc_url( AmarCheckout_Tools::action_url( 'trash', $id ) ) . '">Move to trash</a></div></details>';
	}

	/* ---------- editor ---------- */

	/** Menus per step, the way the steps are listed on the flow screen. A string is a single item, an array a group. */
	private static function tabs() {
		return array(
			'checkout' => array( 'Checkout', array(
				array( 'Products', 'box', 'products' ),
				array( 'Offers', 'plusbox', array( 'deals' => 'Quantity Discounts', 'coupon' => 'Coupons', 'bump' => 'Order Bump' ) ),
				array( 'Order Form', 'form', array( 'fields' => 'Fields', 'form' => 'Form Options', 'button' => 'Order Button', 'heading' => 'Texts & Messages' ) ),
				array( 'Delivery & Payment', 'truck', 'delivery' ),
				array( 'Design', 'brush', 'design' ),
				array( 'Link & Custom Code', 'link', 'gen' ),
			) ),
			'upsell'   => array( 'Upsell', array( array( 'Offer', 'up', 'upsell' ) ) ),
			'thankyou' => array( 'Thank You Page', array(
				array( 'Page Options', 'cog', 'thanks' ),
				array( 'Texts', 'form', 'tyadv' ),
				array( 'Link & Custom Code', 'link', 'tygen' ),
			) ),
			'flow'     => array( 'This Flow', array( array( 'Order Rules', 'cart', 'more' ), array( 'Pages & Shortcodes', 'link', 'pages' ), array( 'Test, Copy & Delete', 'cog', 'flowgen' ) ) ),
		);
	}

	/** tab => step it belongs to. */
	private static function tab_steps() {
		$out = array( 'steps' => '' );
		foreach ( self::tabs() as $step => $t ) {
			foreach ( $t[1] as $g ) {
				$out += array_fill_keys( is_array( $g[2] ) ? array_keys( $g[2] ) : array( $g[2] ), $step );
			}
		}
		return $out;
	}

	private static function editor( $id ) {
		$post       = get_post( $id );
		self::$flow = AmarCheckout_Flow::get( $id );
		$tab        = sanitize_key( $_GET['tab'] ?? 'steps' ); // phpcs:ignore
		$all        = self::tab_steps();
		$moved      = array( 'options' => 'products', 'adv' => 'design' ); // Links from before 1.33.0.
		$tab        = $moved[ $tab ] ?? $tab;
		$tab  = isset( $all[ $tab ] ) ? $tab : 'steps';
		$live = 'publish' === $post->post_status;
		$page = AmarCheckout_Pages::get( $id, 'checkout' );
		?>
		<form class="ac-editor home" data-id="<?php echo (int) $id; ?>" data-tab="<?php echo esc_attr( $tab ); ?>" novalidate>
		<header class="ac-bar">
			<nav class="ac-crumb" aria-label="You are here"><a href="<?php echo esc_url( self::url() ); ?>">Flows</a><i>/</i><button type="button" data-tab="steps" class="ac-cname"><?php echo esc_html( $post->post_title ); ?></button><i class="ac-deep">/</i><span class="ac-deep ac-cnow"></span></nav>
			<div class="ac-barrow">
				<button type="button" class="ac-ib ac-deep" data-tab="steps" title="Back to steps" aria-label="Back to steps"><?php echo self::icon( 'back' ); // phpcs:ignore ?></button>
				<label class="ac-titlebox"><input class="ac-title" type="text" name="title" value="<?php echo esc_attr( $post->post_title ); ?>" aria-label="Flow name" placeholder="Flow name"><?php echo self::icon( 'pen' ); // phpcs:ignore ?></label>
				<div class="ac-seg ac-pub"><label><input type="radio" name="live" value="" <?php checked( ! $live ); ?>><span>Draft</span></label><label><input type="radio" name="live" value="1" <?php checked( $live ); ?>><span>Published</span></label></div>
				<span class="ac-gap"></span>
				<span class="ac-state" aria-live="polite">Saved</span>
				<span class="ac-homeonly"><button type="button" class="ac-ib" data-tab="more" title="Flow settings" aria-label="Flow settings"><?php echo self::icon( 'cog' ); // phpcs:ignore ?></button><a class="ac-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=amarcheckout-analytics&only=' . $id ) ); ?>"><?php echo self::icon( 'chart' ); // phpcs:ignore ?>Analytics</a><?php if ( $page && 'publish' === $page->post_status ) : ?><a class="ac-btn" target="_blank" href="<?php echo esc_url( get_permalink( $page ) ); ?>"><?php echo self::icon( 'eye' ); // phpcs:ignore ?>View flow</a><?php endif; ?><?php echo self::more( $id ); // phpcs:ignore ?></span>
				<button type="submit" class="ac-btn ac-pri ac-save">Save Settings</button>
			</div>
		</header>
		<div class="ac-cols">
			<nav class="ac-nav" aria-label="Settings">
				<?php foreach ( self::tabs() as $step => $t ) : ?>
				<div class="ac-navset" data-step="<?php echo esc_attr( $step ); ?>" data-title="<?php echo esc_attr( $t[0] ); ?>" hidden>
					<?php foreach ( $t[1] as $g ) : ?>
						<?php if ( is_array( $g[2] ) ) : ?>
						<details open><summary><?php echo self::icon( $g[1] ) . '<span>' . esc_html( $g[0] ) . '</span>' . self::icon( 'down' ); // phpcs:ignore ?></summary><div>
							<?php foreach ( $g[2] as $k => $l ) : ?><button type="button" data-tab="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></button><?php endforeach; ?>
						</div></details>
						<?php else : ?>
						<button type="button" class="ac-single" data-tab="<?php echo esc_attr( $g[2] ); ?>"><?php echo self::icon( $g[1] ) . esc_html( $g[0] ); // phpcs:ignore ?></button>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				<?php endforeach; ?>
			</nav>
			<div class="ac-panels">
				<?php
				$notes = get_transient( 'amarco_note_' . $post->ID );
				if ( is_array( $notes ) && ! $live ) { // Stays until the flow is published.
					echo '<div class="ac-note ac-import"><b>This flow was imported.</b><ul><li>' . implode( '</li><li>', array_map( 'wp_kses_post', $notes ) ) . '</li><li>Check the delivery charges and the checkout page, then choose Published at the top.</li></ul></div>';
				}
				foreach ( array_keys( $all ) as $k ) {
					echo '<div class="ac-panel" data-panel="' . esc_attr( $k ) . '" hidden>';
					call_user_func( array( __CLASS__, 'panel_' . $k ) );
					echo '</div>';
				}
				?>
			</div>
		</div>
		</form>
		<?php
	}

	/** Small sketch of what a step looks like, in the flow's own colour. */
	private static function thumb( $kind ) {
		$c = esc_attr( self::$flow['btn_bg'] ? self::$flow['btn_bg'] : self::$flow['accent'] );
		$g = '#d8dfda';
		$p = array(
			'checkout' => "<rect x='18' y='10' width='36' height='4' rx='2' fill='#aab5ae'/><rect x='10' y='20' width='52' height='9' rx='2' fill='none' stroke='$c' stroke-width='1.500'/><rect x='10' y='33' width='52' height='6' rx='2' fill='$g'/><rect x='10' y='42' width='52' height='6' rx='2' fill='$g'/><rect x='10' y='53' width='52' height='9' rx='2' fill='$c'/>",
			'upsell'   => "<rect x='8' y='8' width='56' height='56' rx='3' fill='#c3ccc6'/><rect x='16' y='17' width='40' height='38' rx='3' fill='#fff'/><rect x='27' y='21' width='18' height='13' rx='2' fill='$g'/><rect x='21' y='38' width='30' height='3' rx='1.500' fill='#aab5ae'/><rect x='21' y='45' width='30' height='6' rx='2' fill='$c'/>",
			'thankyou' => "<circle cx='36' cy='19' r='8' fill='$c'/><path d='M32 19l3 3 5-6' fill='none' stroke='#fff' stroke-width='1.800'/><rect x='18' y='32' width='36' height='4' rx='2' fill='#aab5ae'/><rect x='12' y='42' width='48' height='4' rx='2' fill='$g'/><rect x='12' y='49' width='48' height='4' rx='2' fill='$g'/><rect x='12' y='56' width='30' height='4' rx='2' fill='$g'/>",
		);
		return '<svg class="ac-thumb" viewBox="0 0 72 72" aria-hidden="true">' . $p[ $kind ] . '</svg>';
	}

	/** With $edit, the page of the step, its name can be changed right on the card. */
	private static function step( $thumb, $kind, $name, $pill, $stats, $actions, $sub = '', $edit = null ) {
		$h = '<h3>' . esc_html( $name ) . '</h3>';
		if ( AmarCheckout_Pages::can_rename( $edit ) ) {
			$h = '<label class="ac-sname"><input type="text" data-step="' . esc_attr( $thumb ) . '" value="' . esc_attr( $edit->post_title ) . '" aria-label="' . esc_attr( $kind . ' step name' ) . '" maxlength="200" autocomplete="off" title="Click to rename">' . self::icon( 'pen' ) . '</label>';
		}
		echo '<article class="ac-step"><div class="ac-steprow">' . self::thumb( $thumb ) . '<div class="ac-who"><div class="ac-kind"><span>' . esc_html( $kind ) . '</span>' . $pill . '</div>' . $h . '</div><div class="ac-stats">' . $stats . '</div><div class="ac-ibs">' . $actions . '</div></div>' . $sub . '</article>'; // phpcs:ignore
	}

	private static function gear( $tab, $label ) {
		return '<button type="button" class="ac-ib" data-tab="' . esc_attr( $tab ) . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '">' . self::icon( 'gear' ) . '</button>';
	}

	private static function go( $tab, $label, $pri = false ) {
		return '<button type="button" class="ac-btn' . ( $pri ? ' ac-pri' : '' ) . '" data-tab="' . esc_attr( $tab ) . '">' . esc_html( $label ) . '</button>';
	}

	private static function page_buttons( $kind, $pri = false ) {
		$id   = self::$flow['id'];
		$page = AmarCheckout_Pages::get( $id, $kind );
		$el   = AmarCheckout_Pages::has_elementor();
		$h    = '';
		if ( $page && 'checkout' === $kind ) {
			$h .= '<a class="ac-btn" target="_blank" href="' . esc_url( 'publish' === $page->post_status ? get_permalink( $page ) : get_preview_post_link( $page ) ) . '">' . self::icon( 'eye' ) . 'View</a>';
		}
		return $h . '<a class="ac-btn ac-savefirst' . ( $pri ? ' ac-pri' : '' ) . '" href="' . esc_url( AmarCheckout_Pages::link( $id, $kind ) ) . '">' . self::icon( 'pen' ) . ( $page ? ( $el ? 'Edit with Elementor' : 'Edit page' ) : ( $el ? 'Design with Elementor' : 'Create page' ) ) . '</a>';
	}

	private static function pill( $text, $on = false ) {
		return '<em class="ac-pill' . ( $on ? ' on' : '' ) . '">' . esc_html( $text ) . '</em>';
	}

	private static function step_link( $page, $tab ) {
		if ( ! $page || 'publish' !== $page->post_status ) {
			return '';
		}
		$url = get_permalink( $page );
		return '<div class="ac-url"><a target="_blank" href="' . esc_url( $url ) . '">' . esc_html( urldecode( preg_replace( '#^https?://#', '', $url ) ) ) . '</a><button type="button" data-tab="' . esc_attr( $tab ) . '">Change slug</button></div>';
	}

	private static function panel_steps() {
		$f      = self::$flow;
		$id     = $f['id'];
		$s      = AmarCheckout_Flow::stats( $id );
		$num    = function ( $n ) { return number_format_i18n( $n ); };
		$offers = AmarCheckout_Flow::offers( $f );
		$lost   = count( $f['offers'] ) - count( $offers );
		$page   = AmarCheckout_Pages::get( $id, 'checkout' );
		$ty     = AmarCheckout_Pages::get( $id, 'thankyou' );
		$bump   = AmarCheckout_Flow::extra( $f, 'bump' );
		$up     = AmarCheckout_Flow::extra( $f, 'up' );
		$edit   = AmarCheckout_Pages::has_elementor() ? 'Edit with Elementor' : 'Edit page';

		$todo = array();
		if ( ! $offers ) {
			$todo[] = array( 'Add a product to sell', self::go( 'products', 'Add package' ) );
		} elseif ( $lost ) {
			$todo[] = array( $lost . ' package(s) have no usable product, so customers do not see them', self::go( 'products', 'Fix' ) );
		}
		if ( ! $page ) {
			$todo[] = array( 'Create the checkout page', self::page_buttons( 'checkout', true ) );
		} elseif ( 'publish' !== $page->post_status ) {
			$todo[] = array( 'Open the checkout page editor and publish the page', self::page_buttons( 'checkout' ) );
		}
		if ( 'publish' !== get_post_status( $id ) ) {
			$todo[] = array( 'This flow is a draft, so the form is hidden. Choose Published at the top', '' );
		}
		if ( ! AmarCheckout_Checkout::gateways( $f ) ) {
			$todo[] = array( 'Choose a payment method', self::go( 'delivery', 'Choose' ) );
		}

		if ( AmarCheckout_Pages::needs_move( $id ) ) {
			echo '<div class="ac-note ac-move"><span>Give every step of this flow the same kind of link: <b>' . esc_html( home_url( '/' . AmarCheckout_Settings::get( 'base' ) . '/your-slug/' ) ) . '</b>. Old links will send visitors to the new ones.</span><a class="ac-btn ac-savefirst" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amarco_adopt&id=' . $id ), 'amarco_adopt' ) ) . '">Update links</a></div>';
		}
		echo '<div class="ac-head"><h2>Steps</h2></div><p class="ac-stale">You have unsaved changes. Save to update the steps.</p>';
		if ( $todo ) {
			echo '<div class="ac-todo"><h3>Before you start selling</h3><ul>';
			foreach ( $todo as $t ) {
				echo '<li><span>' . esc_html( $t[0] ) . '</span>' . $t[1] . '</li>'; // phpcs:ignore
			}
			echo '</ul></div>';
		}

		$view = $page ? self::icon_link( 'eye', 'View page', 'publish' === $page->post_status ? get_permalink( $page ) : get_preview_post_link( $page ), 'target="_blank"' ) : '';
		$sub  = $bump
			? '<div class="ac-sub">' . self::icon( 'plusbox' ) . '<div class="ac-who"><span>Order bump</span><h4>' . esc_html( $bump['name'] ) . '</h4></div><div class="ac-stats">' . self::stat( 'Added', $num( $s['bumps'] ) ) . self::stat( 'Of orders', self::rate( $s['bumps'], $s['orders'] ) ) . '</div><div class="ac-ibs">' . self::gear( 'bump', 'Order bump settings' ) . '</div></div>'
			: '<div class="ac-sub ac-offer">' . self::icon( 'plusbox' ) . '<div class="ac-who"><h4>Order bump</h4><span>Offer one extra item inside the form, added with one tick.</span></div>' . self::go( 'bump', 'Add order bump' ) . '</div>';
		$link = self::step_link( $page, 'gen' );
		self::step( 'checkout', 'Checkout', $page ? get_the_title( $page ) : 'Order form page', $link . ( $page ? ( 'publish' === $page->post_status ? '' : self::pill( 'Page is a draft' ) ) : self::pill( 'No page yet' ) ),
			self::stat( 'Views', $num( $s['views'] ) ) . self::stat( 'Orders', $num( $s['orders'] ) ) . self::stat( 'Conversion', self::rate( $s['orders'], $s['views'] ) ) . self::stat( 'Sales', AmarCheckout_Flow::money( $s['revenue'] ), 'Without cancelled and returned orders' ),
			$view . self::icon_link( 'pen', $edit, AmarCheckout_Pages::link( $id, 'checkout' ), '', 'ac-savefirst' ) . self::gear( 'products', 'Checkout settings' ), $sub, $page );
		if ( $up ) {
			echo '<div class="ac-link"></div>';
			self::step( 'upsell', 'Upsell', $up['name'], '', self::stat( 'Shown', $num( $s['up_shown'] ) ) . self::stat( 'Accepted', $num( $s['upsells'] ) ) . self::stat( 'Rate', self::rate( min( $s['upsells'], $s['up_shown'] ), $s['up_shown'] ) ), self::gear( 'upsell', 'Upsell settings' ) );
			echo '<div class="ac-link"></div>';
		} else {
			echo '<div class="ac-link"><button type="button" data-tab="upsell">' . self::icon( 'plus' ) . 'Add upsell</button></div>'; // phpcs:ignore
		}
		$own = $ty && 'publish' === $ty->post_status;
		self::step( 'thankyou', 'Thank you', $own ? get_the_title( $ty ) : ( $f['ty_on'] ? 'Ready-made page' : 'WooCommerce page' ), $ty && ! $own ? self::pill( 'Page is a draft' ) : self::step_link( $own && $f['ty_on'] ? $ty : null, 'tygen' ),
			self::stat( 'Views', $num( $s['ty_views'] ) ), ( $own ? self::icon_link( 'eye', 'View page', get_permalink( $ty ), 'target="_blank"' ) : '' ) . self::icon_link( 'pen', $edit, AmarCheckout_Pages::link( $id, 'thankyou' ), '', 'ac-savefirst' ) . self::gear( 'thanks', 'Thank you page settings' ), '', $own ? $ty : null );
	}

	private static function offer_row( $i, $o, $open = false ) {
		$o   += array( 'product' => 0, 'label' => '', 'qty' => 1, 'price' => '', 'dtype' => 'none', 'dval' => '', 'compare' => '', 'badge' => '', 'desc' => '', 'free_ship' => 0, 'default' => 0 );
		$n    = "amarco[offers][$i]";
		$p    = $o['product'] ? wc_get_product( $o['product'] ) : null;
		$name = $o['label'] ? $o['label'] : ( $p ? wp_strip_all_tags( $p->get_name() ) : 'New package' );
		$sym  = '<b>' . esc_html( html_entity_decode( get_woocommerce_currency_symbol() ) ) . '</b>';
		$unit = $p ? (float) wc_get_price_to_display( $p ) : 0;
		?>
		<details class="ac-row ac-orow" data-unit="<?php echo esc_attr( $unit ); ?>"<?php echo $open ? ' open' : ''; ?>>
			<summary><span class="ac-grip" title="Drag to reorder"><?php echo self::icon( 'grip' ); // phpcs:ignore ?></span>
				<span class="ac-pimg"><?php echo $p ? $p->get_image( 'woocommerce_gallery_thumbnail', array( 'alt' => '' ) ) : self::icon( 'box' ); // phpcs:ignore ?></span>
				<span class="ac-rname"><b><?php echo esc_html( $name ); ?></b><small><?php echo $p ? esc_html( 'Product price ' . AmarCheckout_Flow::money( wc_get_price_to_display( $p ) ) ) : 'Select a product'; ?></small><small class="ac-pays"></small></span>
				<?php echo self::switcher( $n . '[default]', (bool) $o['default'], 'Selected at start', 'class="ac-default"' ); // phpcs:ignore ?>
				<input type="number" min="1" name="<?php echo esc_attr( $n ); ?>[qty]" value="<?php echo (int) $o['qty']; ?>" aria-label="Pieces">
				<span class="ac-money"><?php echo $sym; // phpcs:ignore ?><input class="ac-rp" type="number" min="0" step="any" name="<?php echo esc_attr( $n ); ?>[price]" value="<?php echo esc_attr( $o['price'] ); ?>" placeholder="<?php echo esc_attr( $p ? (float) wc_get_price_to_display( $p, array( 'qty' => $o['qty'] ) ) : 'Auto' ); ?>" aria-label="Package price"></span>
				<span class="ac-disc"><select name="<?php echo esc_attr( $n ); ?>[dtype]" aria-label="Discount type"><?php foreach ( array( 'none' => 'Original', 'percent' => 'Percentage', 'fixed' => 'Fixed' ) as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['dtype'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select><input type="number" min="0" step="any" name="<?php echo esc_attr( $n ); ?>[dval]" value="<?php echo esc_attr( $o['dval'] ); ?>" aria-label="Discount value"<?php echo 'none' === $o['dtype'] ? ' hidden' : ''; ?>></span>
				<span class="ac-ib"><?php echo self::icon( 'gear' ); // phpcs:ignore ?></span></summary>
			<div class="ac-body">
				<div class="ac-f"><label>Product or variation</label><?php echo self::product_select( $n . '[product]', $o['product'] ); // phpcs:ignore ?></div>
				<div class="ac-f"><label>Package name</label><input class="ac-rn" type="text" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $o['label'] ); ?>" placeholder="Empty = product name"></div>
				<div class="ac-f"><label>Description</label><textarea rows="2" name="<?php echo esc_attr( $n ); ?>[desc]" placeholder="Shown under the name. e.g. ১০০% খাঁটি, কোনো চিনি নেই"><?php echo esc_textarea( $o['desc'] ); ?></textarea></div>
				<div class="ac-f ac-half"><label>Old price (crossed out)</label><div class="ac-money"><?php echo $sym; // phpcs:ignore ?><input type="number" min="0" step="any" name="<?php echo esc_attr( $n ); ?>[compare]" value="<?php echo esc_attr( $o['compare'] ); ?>" placeholder="Auto when there is a discount"></div></div>
				<div class="ac-f ac-half"><label>Badge</label><input type="text" name="<?php echo esc_attr( $n ); ?>[badge]" value="<?php echo esc_attr( $o['badge'] ); ?>" placeholder="e.g. জনপ্রিয়"></div>
				<div class="ac-f ac-inline"><?php echo self::switcher( $n . '[free_ship]', (bool) $o['free_ship'], 'Free delivery' ); // phpcs:ignore ?><button type="button" class="ac-del">Remove</button></div>
			</div>
		</details>
		<?php
	}

	private static function ship_row( $i, $s ) {
		$n = "amarco[shipping][$i]";
		echo '<div class="ac-row ac-flat"><span class="ac-grip" title="Drag to reorder">' . self::icon( 'grip' ) . '</span><input type="text" name="' . esc_attr( $n ) . '[label]" value="' . esc_attr( $s['label'] ) . '" placeholder="Area name" aria-label="Area name"><div class="ac-money"><b>' . esc_html( html_entity_decode( get_woocommerce_currency_symbol() ) ) . '</b><input type="number" min="0" step="any" name="' . esc_attr( $n ) . '[cost]" value="' . esc_attr( $s['cost'] ) . '" aria-label="Charge"></div>' . self::switcher( $n . '[default]', ! empty( $s['default'] ), 'Selected at start', 'class="ac-area"' ) . '<button type="button" class="ac-del">Remove</button></div>'; // phpcs:ignore
	}

	/** Marks a setting that only some field types have. The script shows and hides it when the type changes. */
	private static function only( $type, $types ) {
		return ' data-for="' . esc_attr( $types ) . '"' . ( in_array( $type, explode( ' ', $types ), true ) ? '' : ' hidden' );
	}

	private static function limit_hint( $type ) {
		return '<small' . self::only( $type, 'date datetime' ) . '>today, +3 (days from today) or 2027-01-31</small><small' . self::only( $type, 'time' ) . '>For example 10:00</small>';
	}

	private static function deal_row( $i, $r ) {
		$n    = "amarco[deals][$i]";
		$list = function ( $key, $all, $label ) use ( $n, $r ) {
			$h = '<select class="ac-d' . $key . '" name="' . esc_attr( $n . '[' . $key . ']' ) . '" aria-label="' . esc_attr( $label ) . '">';
			foreach ( $all as $k => $l ) {
				$h .= '<option value="' . esc_attr( $k ) . '" ' . selected( $r[ $key ], $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			return $h . '</select>';
		};
		$sym = html_entity_decode( get_woocommerce_currency_symbol() );
		echo '<div class="ac-row ac-flat ac-deal">' . $list( 'by', array( 'every' => 'For every (quantity)', 'qty' => 'Quantity is at least', 'sum' => "Order value at least" ), 'Condition' ) // phpcs:ignore
			. '<input type="number" min="0" step="any" name="' . esc_attr( $n ) . '[min]" value="' . esc_attr( $r['min'] ) . '" placeholder="2" aria-label="At least">'
			. $list( 'type', array( 'fixed' => "$sym off the order", 'percent' => '% off the products', 'each' => "$sym off each one", 'ship' => 'Free delivery' ), 'Customer gets' ) // phpcs:ignore
			. '<input type="number" min="0" step="any" name="' . esc_attr( $n ) . '[val]" value="' . esc_attr( $r['val'] ) . '" placeholder="100" aria-label="Discount"' . ( 'ship' === $r['type'] ? ' class="ac-noval"' : '' ) . '>'
			. '<button type="button" class="ac-del">Remove</button></div>';
	}

	private static function field_row( $i, $f, $open = false ) {
		$n    = "amarco[fields][$i]";
		$own  = 0 === strpos( $f['key'], 'c_' ) || '__k__' === $f['key'];
		$lock = 'phone' === $f['key'];
		$off  = $lock ? 'disabled' : '';
		$kind = $lock ? 'Always on' : ( $own ? AmarCheckout_Flow::custom_types()[ $f['type'] ] : 'Built-in' );
		?>
		<details class="ac-row ac-frow<?php echo $f['on'] ? '' : ' ac-off'; ?>"<?php echo $open ? ' open' : ''; ?>>
			<summary><span class="ac-grip" title="Drag to reorder"><?php echo self::icon( 'grip' ); // phpcs:ignore ?></span><span class="ac-rname"><b><?php echo esc_html( $f['label'] ? $f['label'] : 'New field' ); ?></b></span><span class="ac-rmeta"><?php echo esc_html( $kind ); ?></span><?php echo self::switcher( $n . '[on]', (bool) $f['on'], 'Show', $off . ' class="ac-on"' ) . self::switcher( $n . '[req]', (bool) $f['req'], 'Required', $off . ' class="ac-req"' ); // phpcs:ignore ?><span class="ac-ib"><?php echo self::icon( 'gear' ); // phpcs:ignore ?></span></summary>
			<div class="ac-body">
				<input type="hidden" name="<?php echo esc_attr( $n ); ?>[key]" value="<?php echo esc_attr( $f['key'] ); ?>">
				<div class="ac-f ac-half"><label>Label</label><input class="ac-rn" type="text" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $f['label'] ); ?>"></div>
				<div class="ac-f ac-half"<?php echo self::only( $f['type'], 'text tel email textarea number select district' ); // phpcs:ignore ?>><label>Placeholder</label><input type="text" name="<?php echo esc_attr( $n ); ?>[ph]" value="<?php echo esc_attr( $f['ph'] ); ?>"></div>
				<?php if ( $own ) : ?>
				<div class="ac-f ac-half"><label>Type</label><select class="ac-type" name="<?php echo esc_attr( $n ); ?>[type]"><?php foreach ( AmarCheckout_Flow::custom_types() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['type'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></div>
				<div class="ac-f ac-half"><label>Field ID</label><input class="ac-fid" type="text" name="<?php echo esc_attr( $n ); ?>[id]" value="<?php echo esc_attr( $f['id'] ); ?>" maxlength="40" spellcheck="false" placeholder="e.g. delivery_time"<?php echo '' === $f['id'] ? ' data-auto="1"' : ''; ?>><small>Saved on the order as <code>_amarco_f_<span><?php echo esc_html( $f['id'] ); ?></span></code>. Keep it the same once orders use it.</small></div>
				<div class="ac-f"<?php echo self::only( $f['type'], 'select radio' ); // phpcs:ignore ?>><label>Choices, one per line</label><textarea rows="3" name="<?php echo esc_attr( $n ); ?>[options]"><?php echo esc_textarea( $f['options'] ); ?></textarea></div>
				<div class="ac-f ac-half"<?php echo self::only( $f['type'], 'text textarea number select radio hidden' ); // phpcs:ignore ?>><label>Default value</label><input type="text" name="<?php echo esc_attr( $n ); ?>[def]" value="<?php echo esc_attr( $f['def'] ); ?>"><small<?php echo self::only( $f['type'], 'select radio' ); // phpcs:ignore ?>>Exactly as one of the choices. Empty = nothing chosen.</small><small<?php echo self::only( $f['type'], 'hidden' ); // phpcs:ignore ?>>Saved with every order. Customers never see it.</small></div>
				<div class="ac-f ac-half"<?php echo self::only( $f['type'], 'number date time datetime' ); // phpcs:ignore ?>><label>Minimum</label><input type="text" name="<?php echo esc_attr( $n ); ?>[min]" value="<?php echo esc_attr( $f['min'] ); ?>"><?php echo self::limit_hint( $f['type'] ); // phpcs:ignore ?></div>
				<div class="ac-f ac-half"<?php echo self::only( $f['type'], 'number date time datetime' ); // phpcs:ignore ?>><label>Maximum</label><input type="text" name="<?php echo esc_attr( $n ); ?>[max]" value="<?php echo esc_attr( $f['max'] ); ?>"><?php echo self::limit_hint( $f['type'] ); // phpcs:ignore ?></div>
				<?php endif; ?>
				<div class="ac-f ac-half"<?php echo self::only( $f['type'], 'text tel email textarea number date time datetime select radio checkbox district' ); // phpcs:ignore ?>><label>Width</label><select name="<?php echo esc_attr( $n ); ?>[width]"><?php foreach ( array( 100 => '100%', 50 => '50%', 33 => '33%' ) as $k => $l ) : ?><option value="<?php echo (int) $k; ?>" <?php selected( (int) $f['width'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></div>
				<div class="ac-f ac-inline">
					<input type="hidden" name="<?php echo esc_attr( $n ); ?>[form]" value="1">
					<?php if ( $own ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $n ); ?>[email]" value="0">
					<?php echo self::switcher( $n . '[email]', (bool) $f['email'], 'Show in email' ); // phpcs:ignore ?>
					<span<?php echo self::only( $f['type'], 'checkbox' ); // phpcs:ignore ?>><?php echo self::switcher( $n . '[tick]', '' !== $f['def'], 'Ticked at start' ); // phpcs:ignore ?></span>
					<?php endif; ?>
					<?php if ( ! $lock ) : ?><span<?php echo self::only( $f['type'], 'text tel email textarea number date time datetime select radio district' ); // phpcs:ignore ?> title="Customers open it with a tap. Only for fields that are not required."><?php echo self::switcher( $n . '[fold]', (bool) $f['fold'], 'Collapsible' ); // phpcs:ignore ?></span><?php endif; ?>
					<?php if ( $own ) : ?><button type="button" class="ac-del">Remove</button><?php endif; ?>
				</div>
			</div>
		</details>
		<?php
	}

	private static function rows( $items, $method, $blank, $add, $head = '' ) {
		echo ( $head ? '<div class="ac-rhead ac-' . esc_attr( $method ) . '">' . wp_kses_post( $head ) . '</div>' : '' ) . '<div class="ac-rows">'; // phpcs:ignore
		foreach ( $items as $i => $x ) {
			self::$method( $i, $x );
		}
		echo '</div><script type="text/html" class="ac-tpl">';
		self::$method( '__i__', $blank, true );
		echo '</script><button type="button" class="ac-btn ac-add">' . self::icon( 'plus' ) . esc_html( $add ) . '</button>'; // phpcs:ignore
	}

	private static function title( $t, $extra = '' ) {
		echo '<div class="ac-head"><h2>' . esc_html( $t ) . '</h2>' . $extra . '</div>'; // phpcs:ignore
	}

	private static function panel_products() {
		if ( wc_tax_enabled() && ! wc_prices_include_tax() ) {
			echo '<div class="ac-note">WooCommerce adds tax on top of prices, so the final order total can be higher than the form total. Use tax-inclusive prices, or turn taxes off.</div>';
		}
		self::card( 'Products', 'Each row is a package customers can pick. Leave the price empty to use the product price. For a variable product, add each variation as its own row.', function () {
			self::rows( self::$flow['offers'], 'offer_row', array(), 'Add product', '<span>Product</span><span>Default</span><span>Pieces</span><span>Price</span><span>Discount</span>' );
		} );
		self::card( 'How customers choose', '', function () {
			self::fields_of( array( 'mode', 'qty', 'images', 'badge_pos' ) );
		} );
	}

	private static function panel_deals() {
		self::card( 'Quantity Discounts', '"For every 2: 200 off" gives 200 at 2, 400 at 4 and 600 at 6. "Quantity is at least 2: 200 off" gives 200 once, however many are ordered. When several rows fit, the customer gets the best one. Free delivery is given on top.', function () {
			self::field( 'deal_on' );
			self::rows( self::$flow['deals'], 'deal_row', array( 'by' => 'every', 'min' => '', 'type' => 'fixed', 'val' => '' ), 'Add discount', '<span>When</span><span>Number</span><span>Customer gets</span><span>Discount</span>' );
			if ( ! self::$flow['qty'] && 'multi' !== self::$flow['mode'] ) {
				echo '<div class="ac-f"><div class="ac-note">Customers of this flow choose one package and cannot change the quantity. Turn on "Let the customer change quantity" under Products, or count pieces.</div></div>';
			}
			self::fields_of( array( 'deal_count', 'deal_note', 'deal_coupon' ) );
		} );
		self::card( 'Texts', '{n} is what is still missing, {gift} what the customer gets, {amount} the discount. The order bump does not count for these discounts.', function () {
			self::texts_of( array( 'deal', 'deal_got', 'deal_qty', 'deal_sum', 'deal_add', 'deal_off', 'deal_ship' ) );
		} );
	}

	private static function panel_coupon() {
		self::card( 'Coupons', 'Make the coupons themselves in WooCommerce, under Marketing.', function () {
			self::fields_of( array( 'coupon_on', 'coupon_auto' ) );
		} );
	}

	private static function panel_bump() {
		self::card( 'Order Bump', 'The customer adds this item with one tick before ordering.', function () {
			self::fields_of( array( 'bump_on', 'bump_product', 'bump_price', 'bump_dtype', 'bump_dval', 'bump_title', 'bump_text' ) );
		} );
	}

	private static function panel_form() {
		self::card( 'Customer details', '', function () {
			self::fields_of( array( 'bd_phone', 'remember', 'gmap' ) );
			if ( self::$flow['gmap'] && ! AmarCheckout_Settings::get( 'gmap' ) ) {
				echo '<div class="ac-f"><div class="ac-note">Address autocomplete is on, but there is no Google API key yet, so customers see the normal address box. <a href="' . esc_url( admin_url( 'admin.php?page=amarcheckout-settings&tab=maps' ) ) . '">Add the key</a></div></div>';
			}
		} );
		self::card( 'Order summary', '', function () {
			self::field( 'summary' );
		} );
	}

	private static function panel_fields() {
		self::card( 'Fields', 'Drag to change the order. Answers to your own fields appear in the order, the order email and the thank you page.', function () {
			self::rows( self::$flow['fields'], 'field_row', array( 'key' => '__k__', 'type' => 'text', 'label' => '', 'ph' => '', 'on' => 1, 'req' => 0, 'options' => '', 'id' => '', 'width' => 100, 'def' => '', 'min' => '', 'max' => '', 'email' => 1, 'fold' => 0 ), 'Add field', '<span>Label</span><span>Type</span><span>Enable</span><span>Required</span>' );
		} );
	}

	/** Text boxes for the wording of one part of the flow. */
	private static function texts_of( $keys ) {
		$all = AmarCheckout_Flow::texts();
		foreach ( $keys as $k ) {
			$t = $all[ $k ];
			printf( '<div class="ac-f"><label for="act-%1$s">%2$s</label><input type="text" id="act-%1$s" name="amarco[texts][%1$s]" value="%3$s" placeholder="%4$s"></div>', esc_attr( $k ), esc_html( ucfirst( trim( str_replace( array( 'Error:', 'Thank you page:' ), '', $t[1] ) ) ) ), esc_attr( self::$flow['texts'][ $k ] ?? $t[0] ), esc_attr( $t[0] ) );
		}
	}

	private static function elementor_note() {
		$page = AmarCheckout_Pages::get( self::$flow['id'], 'checkout' );
		if ( $page && get_post_meta( $page->ID, '_elementor_edit_mode', true ) ) {
			echo '<div class="ac-note">Text and colours you changed on the form widget in Elementor are used on that page instead of these.</div>';
		}
	}

	private static function panel_heading() {
		self::elementor_note();
		self::card( 'Headings', '', function () {
			self::fields_of( array( 'heading', 'subheading' ) );
		} );
		self::card( 'Words in the form', 'Empty a box to go back to the original text.', function () {
			self::texts_of( array( 'delivery', 'pay', 'cod', 'charge', 'total', 'free', 'soldout', 'coupon_ask', 'coupon', 'coupon_btn', 'discount', 'ship_wait' ) );
		} );
		self::card( 'Error messages', '{field} becomes the field label, {limits} the lowest and highest value.', function () {
			self::texts_of( array( 'required', 'range', 'phone', 'email', 'offer', 'shipping', 'ship_none', 'ship_new', 'payment', 'coupon_bad', 'stock', 'changed', 'repeat', 'busy', 'failed', 'network' ) );
		} );
	}

	private static function panel_button() {
		self::elementor_note();
		self::card( 'Order Button', '', function () {
			self::field( 'button' );
			self::texts_of( array( 'sending' ) );
			self::fields_of( array( 'btn_note', 'btn_total', 'btn_lock', 'sticky' ) );
		} );
	}

	/** What WooCommerce charges now, so the owner sees it without leaving the flow. */
	private static function woo_zones() {
		$zones   = WC_Shipping_Zones::get_zones();
		$zones[] = array( 'zone_id' => 0 );
		$rows    = '';
		$local   = false;
		foreach ( $zones as $z ) {
			$zone = new WC_Shipping_Zone( $z['zone_id'] );
			foreach ( $zone->get_shipping_methods( true ) as $m ) {
				$cost  = 'flat_rate' === $m->id || 'local_pickup' === $m->id ? (string) $m->get_option( 'cost' ) : '';
				$cost  = 'free_shipping' === $m->id ? 'Free' : ( is_numeric( $cost ) ? AmarCheckout_Flow::money( $cost ) : ( '' !== $cost ? $cost : ( 'flat_rate' === $m->id || 'local_pickup' === $m->id ? 'Free' : 'Calculated' ) ) );
				$rows .= '<li><span>' . esc_html( $m->get_title() ) . '<small>' . esc_html( $zone->get_zone_name() ) . '</small></span><b>' . esc_html( $cost ) . '</b></li>';
				foreach ( $zone->get_zone_locations() as $l ) {
					$local = $local || in_array( $l->type, array( 'state', 'postcode' ), true );
				}
			}
		}
		$district = array_filter( self::$flow['fields'], function ( $f ) { return 'district' === $f['key'] && $f['on']; } );
		if ( ! $rows || ! wc_shipping_enabled() ) {
			echo '<div class="ac-note">WooCommerce has no active delivery method, so customers pay no delivery charge.</div>';
		} else {
			echo '<ul class="ac-zones">' . $rows . '</ul>'; // phpcs:ignore
			if ( $local && ! $district ) {
				echo '<div class="ac-note">Some WooCommerce zones are for certain districts. Turn on the District field in the Field Editor, otherwise those charges cannot be shown.</div>';
			}
		}
		if ( current_user_can( 'manage_woocommerce' ) ) {
			echo '<a class="ac-btn" target="_blank" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '">Change in WooCommerce</a>';
		}
	}

	private static function panel_delivery() {
		self::card( 'Delivery Charges', '', function () {
			$own = (bool) self::$flow['own_ship'];
			self::field( 'own_ship' );
			echo '<div class="ac-own"' . ( $own ? '' : ' hidden' ) . '><p class="ac-hint">One area is always selected when the page opens. A charge of 0 shows as free. Remove every area if you do not charge for delivery.</p>';
			self::rows( self::$flow['shipping'], 'ship_row', array( 'label' => '', 'cost' => '' ), 'Add area' );
			self::field( 'free_min' );
			echo '</div><div class="ac-woo"' . ( $own ? ' hidden' : '' ) . '>';
			self::woo_zones();
			echo '</div>';
			self::texts_of( array( 'free_line' ) );
			self::field( 'free_areas' );
		} );
		self::card( 'Payment Methods', 'Online methods that open their own payment page can be used. Place a test order first.', function () {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gw ) {
				if ( 'cod' === $id || 'yes' === $gw->enabled ) {
					echo '<div class="ac-f ac-f-switch">' . str_replace( 'value="1"', 'value="' . esc_attr( $id ) . '"', self::switcher( 'amarco[gateways][]', in_array( $id, self::$flow['gateways'], true ), wp_strip_all_tags( $gw->get_method_title() ) ) ) . '</div>'; // phpcs:ignore
				}
			}
		} );
	}

	private static function panel_design() {
		self::elementor_note();
		self::card( 'Colours', '', function () {
			self::fields_of( array( 'accent', 'btn_bg', 'btn_color', 'bg', 'ink', 'line' ), true );
		} );
		self::card( 'Size and layout', '', function () {
			self::fields_of( array( 'layout' ) );
			self::fields_of( array( 'width', 'radius', 'font', 'btn_font' ), true );
		} );
		self::card( 'Browser tab', '', function () {
			self::field( 'tab_anim' );
			self::texts_of( array( 'tab' ) );
		} );
	}

	private static function slug_field( $kind ) {
		$page = AmarCheckout_Pages::get( self::$flow['id'], $kind );
		$p    = $page ? AmarCheckout_Pages::link_parts( $page ) : null;
		echo '<div class="ac-f ac-slugbox" data-kind="' . esc_attr( $kind ) . '"><label for="ac-slug-' . esc_attr( $kind ) . '">Step Slug</label>';
		if ( ! $page ) {
			echo '<small>This step has no page yet. Press Update links on the flow screen to create it.</small>';
		} elseif ( ! $p ) {
			echo '<small>This site uses plain links. In WordPress, open Settings, Permalinks and choose Post name to use your own slug.</small>';
		} else {
			echo '<div class="ac-slugrow"><div class="ac-slug"><span>' . esc_html( $p[0] ) . '</span><input type="text" id="ac-slug-' . esc_attr( $kind ) . '" name="amarco_slug[' . esc_attr( $kind ) . ']" value="' . esc_attr( $p[1] ) . '" spellcheck="false" autocomplete="off"></div><button type="button" class="ac-btn ac-copylink" data-link="' . esc_url( $p[0] . rawurlencode( $p[1] ) . $p[2] ) . '">Copy link</button></div><input type="hidden" name="amarco_slug_page[' . esc_attr( $kind ) . ']" value="' . (int) $page->ID . '"><small>Use short English words, for example khejur-gur. The old link sends visitors to the new one, so running ads keep working.</small>';
		}
		echo '</div>';
	}

	private static function link_and_code( $kind, $x ) {
		self::card( 'Link', '', function () use ( $kind ) {
			self::slug_field( $kind );
		} );
		self::card( 'Custom code', 'Only for this step. Code for every step is under Settings, Custom Code.', function () use ( $x ) {
			self::fields_of( array( $x . '_css', $x . '_js' ) );
		} );
	}

	private static function panel_gen() {
		self::link_and_code( 'checkout', 'co' );
	}

	private static function panel_upsell() {
		self::card( 'Upsell Offer', 'Shown right after the order. One click adds it to the same order. Works with Cash on Delivery.', function () {
			self::fields_of( array( 'up_on', 'up_product', 'up_price', 'up_dtype', 'up_dval', 'up_title', 'up_text' ) );
			self::fields_of( array( 'up_yes', 'up_no' ), true );
		} );
	}

	private static function panel_thanks() {
		self::card( 'What the page shows', '', function () {
			self::fields_of( array( 'ty_on', 'ty_sum', 'ty_info', 'ty_steps', 'ty_anim' ) );
		} );
		self::card( 'Contact buttons', '', function () {
			self::fields_of( array( 'ty_phone', 'ty_whatsapp', 'ty_btn', 'ty_url' ), true );
		} );
		self::card( 'Use another page instead', '', function () {
			self::fields_of( array( 'ty_redirect', 'thanks_url' ) );
		} );
	}

	private static function panel_tyadv() {
		self::card( 'Message', '', function () {
			self::fields_of( array( 'ty_title', 'ty_text' ) );
		} );
		self::card( 'Words on the page', 'Empty a box to go back to the original text.', function () {
			self::texts_of( array( 'ty_number', 'ty_copy', 'ty_copied', 'ty_s1', 'ty_s2', 'ty_s3', 'ty_order', 'ty_who', 'ty_help', 'ty_call', 'ty_wa' ) );
		} );
	}

	private static function panel_tygen() {
		self::link_and_code( 'thankyou', 'ty' );
	}

	private static function panel_more() {
		self::card( 'Order Rules', '', function () {
			self::fields_of( array( 'capture', 'block_hours' ) );
		} );
	}

	private static function panel_pages() {
		$id = self::$flow['id'];
		self::card( 'Pages & Shortcodes', 'A flow has its own steps. If you want to sell from a page you already have, choose it here and add the AmarCheckout widget or the shortcode to it.', function () use ( $id ) {
			foreach ( AmarCheckout_Pages::KINDS as $kind => $label ) {
				$page = AmarCheckout_Pages::get( $id, $kind );
				$own  = $page && AmarCheckout_Pages::TYPE === $page->post_type;
				echo '<div class="ac-f ac-half"><label for="acp-' . esc_attr( $kind ) . '">' . esc_html( $label ) . '</label>';
				$list = wp_dropdown_pages( array( 'echo' => 0, 'name' => "amarco_page[$kind]", 'id' => 'acp-' . $kind, 'selected' => $page ? $page->ID : 0, 'show_option_none' => $own ? 'This flow\'s own step' : 'No page', 'option_none_value' => $own ? $page->ID : '0', 'post_status' => array( 'publish', 'draft', 'private' ) ) ); // phpcs:ignore
				echo ( $list ? $list : '<small>This site has no other pages.</small>' ) . '</div>'; // phpcs:ignore
			}
			echo '<div class="ac-f ac-half"><label>Order form shortcode</label><input type="text" readonly class="ac-copy" value="' . esc_attr( '[amarcheckout id="' . $id . '"]' ) . '"></div><div class="ac-f ac-half"><label>Thank you shortcode</label><input type="text" readonly class="ac-copy" value="[amarcheckout_thankyou]"></div>';
			echo '<div class="ac-f"><small>Set the link of any button on the page to <code>#order</code> to scroll to the form.</small></div>';
		} );
	}

	private static function panel_flowgen() {
		$id = self::$flow['id'];
		self::card( 'Test, Copy & Delete', '', function () use ( $id ) {
			echo '<div class="ac-f ac-inline"><a class="ac-btn" target="_blank" href="' . esc_url( add_query_arg( 'amarco_preview', $id, home_url( '/' ) ) ) . '">Open test form</a><a class="ac-btn" href="' . esc_url( AmarCheckout_Tools::action_url( 'copy', $id ) ) . '">Duplicate</a><a class="ac-btn" href="' . esc_url( AmarCheckout_Tools::action_url( 'export', $id ) ) . '">Export</a><a class="ac-btn ac-red" href="' . esc_url( AmarCheckout_Tools::action_url( 'trash', $id ) ) . '">Move to trash</a></div>';
		} );
	}

	/* ---------- saving ---------- */

	private static function check( $id ) {
		check_ajax_referer( 'amarco_admin', 'nonce' );
		if ( ! current_user_can( self::CAP ) || 'amarco' !== get_post_type( $id ) ) {
			wp_send_json_error();
		}
	}

	public static function ajax_save() {
		$id = absint( $_POST['id'] ?? 0 ); // phpcs:ignore
		self::check( $id );
		// "end" is the last field sent: without it the server cut the form short, and saving would lose settings.
		if ( ! isset( $_POST['amarco'], $_POST['end'] ) ) { // phpcs:ignore
			wp_send_json_error( array( 'message' => 'The server cut the form short (max_input_vars). Nothing was changed.' ) );
		}
		$new = AmarCheckout_Flow::sanitize( wp_unslash( (array) $_POST['amarco'] ) ); // phpcs:ignore
		if ( ! AmarCheckout_Guard::can_code() ) { // Scripts stay as a trusted user left them.
			$old          = AmarCheckout_Flow::get( $id );
			$new['co_js'] = $old['co_js'];
			$new['ty_js'] = $old['ty_js'];
		}
		update_post_meta( $id, '_amarco', wp_slash( $new ) );
		AmarCheckout_Pages::save( $id );
		AmarCheckout_Parts::fresh( $id );
		wp_update_post( array( 'ID' => $id, 'post_title' => wp_slash( sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ) ), 'post_status' => empty( $_POST['live'] ) ? 'draft' : 'publish' ) ); // phpcs:ignore
		self::$flow = AmarCheckout_Flow::get( $id );
		ob_start();
		self::panel_steps();
		$steps = ob_get_clean();
		$slugs = array();
		foreach ( array_keys( AmarCheckout_Pages::KINDS ) as $kind ) {
			ob_start();
			self::slug_field( $kind );
			$slugs[ $kind ] = ob_get_clean();
		}
		wp_send_json_success( array( 'steps' => $steps, 'slugs' => $slugs ) );
	}

	/** Renames a step at once, apart from the unsaved settings of the flow. */
	public static function ajax_name() {
		$id = absint( $_POST['id'] ?? 0 ); // phpcs:ignore
		self::check( $id );
		$kind = sanitize_key( $_POST['kind'] ?? '' ); // phpcs:ignore
		$raw  = $_POST['name'] ?? ''; // phpcs:ignore
		$name = isset( AmarCheckout_Pages::KINDS[ $kind ] ) && is_string( $raw ) ? AmarCheckout_Pages::rename( $id, $kind, wp_unslash( $raw ) ) : '';
		if ( '' === $name ) {
			wp_send_json_error( array( 'message' => 'The name was not changed.' ) );
		}
		wp_send_json_success( array( 'name' => $name ) );
	}

	public static function ajax_status() {
		$id = absint( $_POST['id'] ?? 0 ); // phpcs:ignore
		self::check( $id );
		wp_update_post( array( 'ID' => $id, 'post_status' => empty( $_POST['live'] ) ? 'draft' : 'publish' ) ); // phpcs:ignore
		empty( $_POST['live'] ) || delete_transient( 'amarco_note_' . $id ); // phpcs:ignore
		wp_send_json_success();
	}

	/* ---------- other screens ---------- */

	private static function import_page() {
		echo '<div class="ac-narrow">';
		self::title( 'Import a flow' );
		echo '<section class="ac-card"><div class="ac-body"><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="amarco_import">';
		wp_nonce_field( 'amarco_import' );
		echo '<div class="ac-f"><label for="ac-file">Export files of AmarCheckout or CartFlows</label><input type="file" id="ac-file" name="flow_file[]" accept=".json" multiple required data-max="' . (int) min( wp_max_upload_size(), 32 * MB_IN_BYTES ) . '" data-all="' . (int) wp_convert_hr_to_bytes( ini_get( 'post_max_size' ) ) . '"><small>You can choose several files, and one file can hold many flows. This server accepts files up to ' . esc_html( size_format( min( wp_max_upload_size(), 32 * MB_IN_BYTES ) ) ) . '. Everything arrives as a draft.<br><b>AmarCheckout:</b> on the other site open Flows and press Export all, or tick the flows you want first. Products are matched by SKU, then by exact name.<br><b>CartFlows:</b> open Flows (Funnels in newer versions), the menu beside it, then Export. The page design, pictures, fields and colours come along, and our order form takes the place of theirs. Its file holds no products, so you choose those afterwards.</small></div><div class="ac-f"><button class="ac-btn ac-pri">Import</button></div></form></div></section></div>';
	}

	/** One incomplete order: complete it on the phone, then make the WooCommerce order. */
	private static function lead_form( $r ) {
		$back = admin_url( 'admin.php?page=amarcheckout-leads' );
		$ok   = 'amarco' === get_post_type( $r->flow_id );
		$flow = AmarCheckout_Flow::get( $r->flow_id );
		$offers = $ok ? AmarCheckout_Flow::offers( $flow ) : array();
		$v    = AmarCheckout_Leads::answers( $r );
		$d    = json_decode( $r->data, true );
		$d    = is_array( $d ) ? $d : array();
		$wa   = preg_match( '/^01/', $r->phone ) ? '88' . $r->phone : ltrim( $r->phone, '+' );
		$pick = array();
		foreach ( $d['o'] ?? array() as $o ) {
			$i = isset( $offers[ $o['i'] ] ) && (int) $offers[ $o['i'] ]['product'] === (int) $o['p'] ? $o['i'] : null;
			foreach ( null === $i ? $offers : array() as $k => $x ) { // The rows of the flow were moved since.
				$i = null === $i && (int) $x['product'] === (int) $o['p'] ? $k : $i;
			}
			if ( null !== $i ) {
				$pick[ $i ] = (int) $o['q'];
			}
		}
		foreach ( $d ? array() : $offers as $k => $x ) { // Entry from an older version: only the names were kept.
			if ( preg_match( '/(?:^|, )' . preg_quote( $x['name'], '/' ) . ' x (\\d+)/u', $r->items, $m ) ) {
				$pick[ $k ] = (int) $m[1];
			}
		}
		if ( ! $pick && $offers ) {
			$pick = array( array_key_first( $offers ) => 1 );
		}
		echo '<a class="ac-backlink" href="' . esc_url( $back ) . '">' . self::icon( 'back' ) . 'Incomplete orders</a>'; // phpcs:ignore
		self::title( $r->name ? $r->name : $r->phone, '<div class="ac-acts"><a class="ac-btn" href="tel:' . esc_attr( $r->phone ) . '">Call ' . esc_html( $r->phone ) . '</a><a class="ac-btn" target="_blank" rel="noopener" href="https://wa.me/' . esc_attr( $wa ) . '">WhatsApp</a></div>' );
		if ( 'converted' === $r->status || ! $offers ) {
			echo '<div class="ac-note">' . ( $offers ? 'This entry is already an order.' : 'The flow or its products are gone, so this entry cannot become an order here.' ) . '</div>';
			return;
		}
		$recent = wc_get_orders( array( 'billing_phone' => $r->phone, 'date_created' => '>' . ( time() - 7 * DAY_IN_SECONDS ), 'status' => array( 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed' ), 'limit' => 1 ) );
		if ( $recent ) {
			echo '<div class="ac-note">This number already ordered ' . esc_html( human_time_diff( $recent[0]->get_date_created()->getTimestamp() ) ) . ' ago: <a href="' . esc_url( $recent[0]->get_edit_order_url() ) . '">order #' . esc_html( $recent[0]->get_order_number() ) . '</a>. Check that this is not the same order.</div>';
		}
		$n = 0;
		echo '<form class="ac-lead" data-nonce="' . esc_attr( wp_create_nonce( 'amarco_confirm' ) ) . '" novalidate><input type="hidden" name="lead" value="' . (int) $r->id . '"><section class="ac-card"><header><h3>Customer</h3></header><div class="ac-body">';
		foreach ( AmarCheckout_Checkout::fields( $flow ) as $f ) {
			if ( 'hidden' === $f['type'] ) {
				continue; // Added by itself when the order is made.
			}
			$x    = (string) ( $v[ $f['name'] ] ?? '' );
			$id   = 'ac-l-' . $f['name'];
			$attr = 'id="' . esc_attr( $id ) . '" name="' . esc_attr( $f['name'] ) . '"' . ( $f['req'] ? ' data-req="1"' : '' );
			if ( 'checkbox' === $f['type'] ) {
				echo '<div class="ac-f"><label class="ac-switch"><input type="checkbox" value="1" ' . $attr . checked( $x, '1', false ) . '><i></i><span>' . esc_html( $f['label'] ) . '</span></label></div>'; // phpcs:ignore
				continue;
			}
			echo '<div class="ac-f' . ( 100 === (int) $f['width'] ? '' : ' ac-half' ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . ( $f['req'] ? ' <em class="ac-miss"' . ( '' === $x ? '' : ' hidden' ) . '>Missing</em>' : '' ) . '</label>';
			if ( 'textarea' === $f['type'] ) {
				echo '<textarea rows="2" ' . $attr . '>' . esc_textarea( $x ) . '</textarea>'; // phpcs:ignore
			} elseif ( in_array( $f['type'], array( 'select', 'radio', 'district' ), true ) ) {
				$opts = AmarCheckout_Flow::options( $f );
				$opts = 'district' === $f['type'] ? AmarCheckout_Checkout::districts() : array_combine( $opts, $opts );
				echo '<select ' . $attr . '><option value="">Choose</option>'; // phpcs:ignore
				foreach ( $opts as $ov => $ol ) {
					echo '<option value="' . esc_attr( $ov ) . '" ' . selected( $x, (string) $ov, false ) . '>' . esc_html( html_entity_decode( $ol ) ) . '</option>';
				}
				echo '</select>';
			} else {
				echo '<input type="' . esc_attr( 'datetime' === $f['type'] ? 'datetime-local' : $f['type'] ) . '" ' . ( 'number' === $f['type'] ? 'step="any" ' : '' ) . $attr . ' value="' . esc_attr( $x ) . '">'; // phpcs:ignore
			}
			echo '</div>';
		}
		echo '</div></section><section class="ac-card"><header><h3>Order</h3></header><div class="ac-body"><div class="ac-f"><label>Product</label><ul class="ac-zones ac-pick">';
		foreach ( $offers as $i => $o ) {
			$on = isset( $pick[ $i ] ) && ( 'multi' === $flow['mode'] || 0 === $n++ );
			echo '<li><label><input type="' . ( 'multi' === $flow['mode'] ? 'checkbox' : 'radio' ) . '" name="offer[]" value="' . (int) $i . '" ' . checked( $on, true, false ) . '><span>' . esc_html( $o['name'] ) . '<small>' . esc_html( AmarCheckout_Flow::money( $o['amount'] ) . ( $o['in_stock'] ? '' : ', out of stock' ) ) . '</small></span></label>' . ( $flow['qty'] ? '<input type="number" min="1" max="50" name="qty[' . (int) $i . ']" value="' . (int) ( $pick[ $i ] ?? 1 ) . '" aria-label="Quantity">' : '' ) . '</li>';
		}
		echo '</ul></div>';
		$bump = AmarCheckout_Flow::extra( $flow, 'bump' );
		if ( $bump ) {
			echo '<div class="ac-f">' . self::switcher( 'bump', ! empty( $d['b'] ), 'Add ' . $bump['name'] . ' (' . AmarCheckout_Flow::money( $bump['amount'] ) . ')' ) . '</div>'; // phpcs:ignore
		}
		$code = ! empty( $d['c'] ) ? $d['c'] : $flow['coupon_auto'];
		if ( $flow['coupon_on'] || $code ) {
			echo '<div class="ac-f"><label for="ac-l-coupon">Coupon</label><input type="text" id="ac-l-coupon" name="coupon" value="' . esc_attr( $code ) . '"></div>';
		}
		echo '<div class="ac-f ac-larea" hidden data-on="' . esc_attr( $d['s'] ?? '' ) . '"><label>Delivery</label><ul class="ac-zones ac-pick"></ul></div><div class="ac-f"><p class="ac-lnote" hidden></p><ul class="ac-lsum" aria-live="polite"></ul></div>';
		echo '<p class="ac-lerr" role="alert" hidden></p><div class="ac-lbtns"><button type="button" class="ac-btn ac-pri" data-do="order">Confirm order</button><button type="button" class="ac-btn" data-do="save">Save only</button></div><small class="ac-hint">Makes a cash on delivery order in WooCommerce.</small></div></section></form>';
	}

	private static function leads() {
		global $wpdb;
		$one = AmarCheckout_Leads::find( absint( $_GET['lead'] ?? 0 ) ); // phpcs:ignore
		if ( $one ) {
			self::lead_form( $one );
			return;
		}
		$made = wc_get_order( absint( $_GET['ordered'] ?? 0 ) ); // phpcs:ignore
		if ( $made ) {
			echo '<div class="ac-note ok" role="status">Order <a href="' . esc_url( $made->get_edit_order_url() ) . '">#' . esc_html( $made->get_order_number() ) . '</a> is in WooCommerce.</div>';
		}
		$t     = AmarCheckout_Leads::table();
		$tab   = isset( $_GET['tab'] ) && 'done' === $_GET['tab'] ? 'done' : 'open'; // phpcs:ignore
		$page  = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE status=%s", $tab ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE status=%s ORDER BY updated_at DESC LIMIT 50 OFFSET %d", $tab, ( $page - 1 ) * 50 ) );
		$base  = admin_url( 'admin.php?page=amarcheckout-leads' );
		self::title( 'Incomplete orders', '<nav class="ac-ranges"><a href="' . esc_url( $base ) . '"' . ( 'open' === $tab ? ' aria-current="true"' : '' ) . '>To follow up</a><a href="' . esc_url( $base . '&tab=done' ) . '"' . ( 'done' === $tab ? ' aria-current="true"' : '' ) . '>Handled</a></nav>' );
		$days = (int) AmarCheckout_Settings::get( 'lead_days' );
		if ( $days ) {
			echo '<p class="ac-hint">Entries are deleted by themselves ' . (int) $days . ' days after the customer was last seen. ' . ( current_user_can( 'manage_options' ) ? '<a href="' . esc_url( admin_url( 'admin.php?page=amarcheckout-settings' ) ) . '">Change</a>' : '' ) . '</p>';
		}
		if ( ! $rows ) {
			echo '<div class="ac-empty">' . self::icon( 'phone' ) . '<h3>Nothing here</h3><p>Visitors who type a valid phone number but do not order appear here.</p></div>'; // phpcs:ignore
			return;
		}
		echo '<div class="ac-scroll ac-cards"><table class="ac-table ac-leads"><thead><tr><th>Customer</th><th>Address</th><th>Package</th><th>Last seen</th><th></th></tr></thead><tbody>';
		$flows = array();
		foreach ( $rows as $r ) {
			$flows[ $r->flow_id ] = $flows[ $r->flow_id ] ?? AmarCheckout_Flow::get( $r->flow_id );
			$miss = AmarCheckout_Leads::missing( $r, $flows[ $r->flow_id ] );
			$wa = preg_match( '/^01/', $r->phone ) ? '88' . $r->phone : ltrim( $r->phone, '+' );
			echo '<tr><td><b class="ac-name">' . esc_html( $r->phone ) . '</b><small>' . esc_html( $r->name ) . '</small></td><td>' . esc_html( $r->address ) . ( $miss ? '<em class="ac-miss">Missing: ' . esc_html( implode( ', ', $miss ) ) . '</em>' : '' ) . '</td><td>' . esc_html( $r->items ) . '<small>' . esc_html( get_the_title( $r->flow_id ) ) . '</small></td><td>' . esc_html( human_time_diff( strtotime( $r->updated_at . ' UTC' ) ) ) . ' ago</td><td class="ac-acts"><a class="ac-btn" href="tel:' . esc_attr( $r->phone ) . '">Call</a><a class="ac-btn" target="_blank" rel="noopener" href="https://wa.me/' . esc_attr( $wa ) . '">WhatsApp</a>';
			echo '<a class="ac-btn ac-pri" href="' . esc_url( $base . '&lead=' . $r->id ) . '">Edit &amp; confirm</a><details class="ac-menu"><summary aria-label="More actions" title="More">' . self::icon( 'dots' ) . '</summary><div>' . ( 'open' === $tab ? '<a href="' . esc_url( AmarCheckout_Tools::action_url( 'lead', $r->id, '&do=done' ) ) . '">Mark as handled</a>' : '' ) . '<a class="ac-red" href="' . esc_url( AmarCheckout_Tools::action_url( 'lead', $r->id, '&do=delete' ) ) . '">Delete</a></div></details></td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div><div class="ac-pages">' . wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $page, 'total' => (int) ceil( $total / 50 ) ) ) ) . '</div>';
	}
}
