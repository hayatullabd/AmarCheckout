<?php
defined( 'ABSPATH' ) || exit;

/** Steps of a flow (checkout and thank you), all under one base: site.com/page/slug/. */
class AmarCheckout_Pages {

	const TYPE  = 'amarco_step';
	const KINDS = array( 'checkout' => 'Checkout page', 'thankyou' => 'Thank you page' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'flush' ), 99 );
		add_action( 'template_redirect', array( __CLASS__, 'old_link' ), 1 );
		add_filter( 'template_include', array( __CLASS__, 'template' ), 100 );
		add_filter( 'wp_unique_post_slug', array( __CLASS__, 'no_number_slug' ), 10, 4 );
		add_action( 'admin_post_amarco_page', array( __CLASS__, 'open' ) );
		add_filter( 'wp_dropdown_pages', array( __CLASS__, 'home_list' ), 20, 2 );
		add_action( 'pre_get_posts', array( __CLASS__, 'home_query' ), 99 );
		add_filter( 'post_type_link', array( __CLASS__, 'home_link' ), 10, 4 );
		add_action( 'wp_trash_post', array( __CLASS__, 'home_gone' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'home_gone' ) );
		add_action( 'admin_post_amarco_adopt', array( __CLASS__, 'adopt_action' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'bar_link' ), 81 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_link' ), 20, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_link' ), 20, 2 );
		add_action( 'edit_form_after_title', array( __CLASS__, 'classic_link' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'block_link' ) );
	}

	public static function register() {
		$base = AmarCheckout_Settings::get( 'base' );
		if ( 'page' === $base ) {
			// WordPress uses /page/2/ for the second page of the blog. Numbers must keep going there.
			add_rewrite_rule( 'page/([0-9]{1,})/?$', 'index.php?&paged=$matches[1]', 'top' );
		}
		register_post_type( self::TYPE, array(
			'labels'              => array( 'name' => 'Steps', 'singular_name' => 'Step', 'edit_item' => 'Edit Step' ),
			'public'              => true,
			'exclude_from_search' => true,
			'show_in_menu'        => false,
			'show_in_admin_bar'   => false,
			'show_in_rest'        => true,
			'supports'            => array( 'title', 'editor', 'thumbnail', 'revisions', 'custom-fields', 'elementor' ),
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
			'has_archive'         => false,
			'rewrite'             => array( 'slug' => $base, 'with_front' => false, 'feeds' => false, 'pages' => false ),
		) );
	}

	public static function flush() {
		$want = AMARCHECKOUT_VERSION . ':' . AmarCheckout_Settings::get( 'base' );
		if ( get_option( 'amarco_rules' ) !== $want ) {
			flush_rewrite_rules( false );
			update_option( 'amarco_rules', $want, true );
		}
	}

	/** /page/2026/ would be read as blog page 2026. */
	public static function no_number_slug( $slug, $id, $status, $type ) {
		return self::TYPE === $type && ctype_digit( (string) $slug ) ? 'step-' . $slug : $slug;
	}

	public static function template( $file ) {
		if ( is_singular( self::TYPE ) && in_array( (string) get_post_meta( get_the_ID(), '_wp_page_template', true ), array( '', 'default' ), true ) ) {
			return AMARCHECKOUT_DIR . 'includes/step-template.php';
		}
		return $file;
	}

	/* ---------- a flow as the homepage ---------- */

	/** ID of the step that is the homepage, or 0. */
	public static function home() {
		$id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		return $id && self::TYPE === get_post_type( $id ) ? $id : 0;
	}

	/** Adds the live flows to the Homepage list in Settings > Reading and in the Customizer. */
	public static function home_list( $html, $args ) {
		if ( ! in_array( $args['name'] ?? '', array( 'page_on_front', '_customize-dropdown-pages-page_on_front' ), true ) || false === strpos( $html, '</select>' ) ) {
			return $html;
		}
		$now   = (int) ( $args['selected'] ?? 0 );
		$flows = get_posts( array( 'post_type' => 'amarco', 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ) );
		self::prime( $flows );
		$list = array();
		foreach ( $flows as $f ) {
			$p = self::get( $f->ID, 'checkout' );
			if ( $p && self::TYPE === $p->post_type && 'publish' === $p->post_status ) { // Ordinary pages are in the list already.
				$list[ $p->ID ] = '' !== $f->post_title ? $f->post_title : '#' . $f->ID;
			}
		}
		if ( $now && ! isset( $list[ $now ] ) && self::TYPE === get_post_type( $now ) ) {
			$list[ $now ] = get_the_title( $now ) . ' (not live)'; // Otherwise the next save would quietly change the homepage.
		}
		$out = '';
		foreach ( $list as $id => $title ) {
			$out .= '<option value="' . (int) $id . '"' . selected( $now, $id, false ) . '>' . esc_html( $title ) . '</option>';
		}
		return $out ? str_replace( '</select>', '<optgroup label="AmarCheckout">' . $out . '</optgroup></select>', $html ) : $html;
	}

	/** WordPress only looks for ordinary pages when it opens the homepage. */
	public static function home_query( $q ) {
		if ( ! is_admin() && $q->is_main_query() && $q->get( 'page_id' ) && (int) $q->get( 'page_id' ) === self::home() ) {
			$q->set( 'post_type', array( 'page', self::TYPE ) );
		}
	}

	/** The homepage has the site address, like any page there. The slug editor still needs the real pattern. */
	public static function home_link( $url, $post, $leavename = false, $sample = false ) {
		return self::TYPE === $post->post_type && ! $leavename && ! $sample && self::home() === $post->ID ? home_url( '/' ) : $url;
	}

	/** As WordPress does for its own pages: a deleted homepage must not leave the site on a 404. */
	public static function home_gone( $id ) {
		if ( self::home() === (int) $id ) {
			update_option( 'show_on_front', 'posts' );
			update_option( 'page_on_front', 0 );
		}
	}

	public static function has_elementor() {
		return did_action( 'elementor/loaded' ) > 0;
	}

	/** Linked step (or an ordinary page the owner picked), or null when it is gone or in the trash. */
	public static function get( $flow_id, $kind ) {
		$id   = (int) get_post_meta( $flow_id, '_amarco_page_' . $kind, true );
		$page = $id ? get_post( $id ) : null; // get_post( 0 ) would return the page being viewed.
		return $page && in_array( $page->post_type, array( self::TYPE, 'page' ), true ) && 'trash' !== $page->post_status ? $page : null;
	}

	/** Loads the steps of many flows in one query. */
	public static function prime( $flows ) {
		$ids = array();
		foreach ( $flows as $p ) {
			foreach ( self::KINDS as $kind => $label ) {
				$ids[] = (int) get_post_meta( $p->ID, '_amarco_page_' . $kind, true );
			}
		}
		_prime_post_caches( array_filter( $ids ), false, false );
	}

	public static function link( $flow_id, $kind ) {
		return wp_nonce_url( admin_url( "admin-post.php?action=amarco_page&kind=$kind&id=$flow_id" ), 'amarco_page' );
	}

	/** Creates the step when it is missing, then opens the editor. */
	public static function open() {
		check_admin_referer( 'amarco_page' );
		$id   = absint( $_GET['id'] ?? 0 );
		$kind = sanitize_key( $_GET['kind'] ?? '' );
		if ( ! current_user_can( AmarCheckout_Settings::CAP ) || ! current_user_can( 'edit_pages' ) || ! isset( self::KINDS[ $kind ] ) || 'amarco' !== get_post_type( $id ) ) {
			wp_die( 'Not allowed.' );
		}
		$page = self::get( $id, $kind );
		if ( ! $page ) {
			$page = get_post( self::create( $id, $kind ) );
		}
		if ( ! $page || ! current_user_can( 'edit_post', $page->ID ) ) {
			wp_die( 'This page cannot be edited.', '', array( 'back_link' => true ) );
		}
		wp_safe_redirect( admin_url( 'post.php?post=' . $page->ID . '&action=' . ( self::has_elementor() ? 'elementor' : 'edit' ) ) );
		exit;
	}

	private static function attach( $step, $flow_id, $kind ) {
		update_post_meta( $flow_id, '_amarco_page_' . $kind, $step );
		update_post_meta( $step, '_amarco_flow', $flow_id );
		update_post_meta( $step, '_amarco_kind', $kind );
	}

	public static function create( $id, $kind ) {
		$title = get_the_title( $id );
		// A Bangla title would become a very long %E0%A6 link, so those steps start with a short English one.
		$slug  = preg_match( '/[^\x20-\x7E]/', $title ) || '' === trim( $title ) ? 'order-' . $id : $title;
		$page  = wp_insert_post( array(
			'post_name'    => sanitize_title( 'checkout' === $kind ? $slug : $slug . '-thank-you' ),
			'post_type'    => self::TYPE,
			'post_status'  => 'publish',
			'post_title'   => 'checkout' === $kind ? $title : $title . ' - Thank you',
			'post_content' => 'checkout' === $kind ? '[amarcheckout id="' . $id . '"]' : '[amarcheckout_thankyou]',
		) );
		if ( ! $page || is_wp_error( $page ) ) {
			return 0;
		}
		self::attach( $page, $id, $kind );
		if ( self::has_elementor() ) {
			$el  = function ( $type, $extra, $settings = array(), $children = array() ) {
				return array( 'id' => substr( md5( wp_generate_uuid4() ), 0, 7 ), 'elType' => $type, 'settings' => (object) $settings, 'elements' => $children ) + $extra;
			};
			$row = function ( $widgets ) use ( $el ) {
				return $el( 'section', array( 'isInner' => false ), array(), array( $el( 'column', array( 'isInner' => false ), array( '_column_size' => 100, '_inline_size' => null ), $widgets ) ) );
			};
			$data = array();
			if ( 'checkout' === $kind ) {
				$data[] = $row( array( $el( 'widget', array( 'widgetType' => 'heading' ), array( 'title' => $title, 'align' => 'center' ) ) ) );
			}
			$data[] = $row( array( $el( 'widget', array( 'widgetType' => 'checkout' === $kind ? 'amarco_checkout' : 'amarco_thankyou' ), array( 'flow' => (string) $id ) ) ) );
			self::set_design( $page, 'elementor_canvas', $data );
		}
		return $page;
	}

	private static function set_design( $page, $template, $data ) {
		update_post_meta( $page, '_elementor_edit_mode', 'builder' );
		update_post_meta( $page, '_elementor_template_type', 'wp-post' );
		update_post_meta( $page, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.0.0' );
		update_post_meta( $page, '_wp_page_template', $template );
		update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
	}

	/* ---------- names, and the way back from a page to its flow ---------- */

	public static function can_rename( $page ) {
		// The cart, shop or privacy page of the site keeps its name, even when a flow uses it.
		return $page && current_user_can( 'edit_post', $page->ID ) && ( self::TYPE === $page->post_type || ! self::is_special( $page->ID ) );
	}

	/** The link stays as it is: only the name changes. */
	public static function rename( $flow_id, $kind, $name ) {
		$page = self::get( $flow_id, $kind );
		$name = trim( sanitize_text_field( $name ) );
		if ( '' === $name || ! self::can_rename( $page ) ) {
			return '';
		}
		wp_update_post( array( 'ID' => $page->ID, 'post_title' => wp_slash( $name ) ) );
		return get_post( $page->ID )->post_title;
	}

	/** Flow a page belongs to: as a step, or because the order form is on it. 0 when there is none. */
	public static function flow_of( $post ) {
		static $steps = null;
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( self::TYPE, 'page', 'post' ), true ) ) {
			return 0;
		}
		if ( null === $steps ) {
			global $wpdb;
			$steps = array();
			foreach ( $wpdb->get_results( "SELECT m.post_id, m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key IN ('_amarco_page_checkout','_amarco_page_thankyou') AND p.post_type = 'amarco' AND p.post_status <> 'trash'" ) as $r ) {
				$steps[ (int) $r->meta_value ] = (int) $r->post_id;
			}
		}
		$id = $steps[ $post->ID ] ?? 0;
		if ( ! $id && preg_match( '/\[amarcheckout\s[^\]]*id=["\']?(\d+)/', $post->post_content, $m ) ) {
			$id = (int) $m[1];
		}
		if ( ! $id ) {
			$data = (string) get_post_meta( $post->ID, '_elementor_data', true );
			if ( strpos( $data, 'amarco_checkout' ) && preg_match( '/"flow":"?(\d+)/', $data, $m ) ) {
				$id = (int) $m[1];
			}
		}
		return $id && 'amarco' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ? $id : 0;
	}

	/** Address of the flow for people who may open it, or empty. */
	private static function flow_url( $post ) {
		$id = current_user_can( AmarCheckout_Settings::CAP ) ? self::flow_of( $post ) : 0;
		return $id ? AmarCheckout_Admin::url( array( 'flow' => $id ) ) : '';
	}

	public static function bar_link( $bar ) {
		if ( is_admin() ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$post   = $screen && 'post' === $screen->base ? get_post() : null;
		} else {
			$post = is_singular() ? get_queried_object() : null;
		}
		$url = $post ? self::flow_url( $post ) : '';
		if ( $url ) {
			$bar->add_node( array( 'id' => 'amarco-flow', 'title' => 'Edit with AmarCheckout', 'href' => $url ) );
		}
	}

	public static function row_link( $actions, $post ) {
		$url = 'trash' !== $post->post_status ? self::flow_url( $post ) : '';
		return $url ? $actions + array( 'amarco_flow' => '<a href="' . esc_url( $url ) . '">Edit with AmarCheckout</a>' ) : $actions;
	}

	public static function classic_link( $post ) {
		$url = self::flow_url( $post );
		if ( $url ) {
			echo '<p style="margin:14px 0"><a class="button button-large" href="' . esc_url( $url ) . '">Edit with AmarCheckout</a></p>';
		}
	}

	/** The block editor hides the admin bar and has no hook for its top bar, so the button is placed by a small script. */
	public static function block_link() {
		$url = self::flow_url( get_post() );
		if ( $url ) {
			wp_add_inline_script( 'wp-edit-post', '(function(u){function put(){var t=document.querySelector(".editor-header__toolbar,.edit-post-header__toolbar,.edit-post-header-toolbar");if(!t||document.getElementById("amarco-flow-btn")){return;}var a=document.createElement("a");a.id="amarco-flow-btn";a.className="components-button is-secondary is-compact";a.style.cssText="margin:0 8px;white-space:nowrap;flex:none";a.href=u;a.textContent="Edit with AmarCheckout";t.append(a);}wp.domReady(function(){put();wp.data.subscribe(put);});})(' . wp_json_encode( $url ) . ');' );
		}
	}

	/* ---------- copy, export, trash ---------- */

	/** Points the AmarCheckout widgets inside a design at another flow. */
	private static function repoint( $els, $flow_id ) {
		foreach ( $els as $i => $e ) {
			if ( in_array( $e['widgetType'] ?? '', array( 'amarco_checkout', 'amarco_thankyou', 'amarco_button', 'amarco_price' ), true ) ) {
				$els[ $i ]['settings']         = (array) ( $e['settings'] ?? array() );
				$els[ $i ]['settings']['flow'] = (string) $flow_id;
			}
			if ( ! empty( $e['elements'] ) && is_array( $e['elements'] ) ) {
				$els[ $i ]['elements'] = self::repoint( $e['elements'], $flow_id );
			}
		}
		return $els;
	}

	public static function pack( $flow_id ) {
		$out = array();
		foreach ( self::KINDS as $kind => $label ) {
			$p = self::get( $flow_id, $kind );
			if ( $p && self::TYPE === $p->post_type ) {
				$data         = json_decode( (string) get_post_meta( $p->ID, '_elementor_data', true ), true );
				$out[ $kind ] = array( 'title' => $p->post_title, 'slug' => $p->post_name, 'content' => $p->post_content, 'template' => (string) get_post_meta( $p->ID, '_wp_page_template', true ), 'design' => is_array( $data ) ? $data : null );
			}
		}
		return $out;
	}

	public static function unpack( $flow_id, $steps, $trusted ) {
		foreach ( self::KINDS as $kind => $label ) {
			$s = $steps[ $kind ] ?? null;
			if ( ! is_array( $s ) || ! $trusted ) { // Designs can hold scripts.
				self::create( $flow_id, $kind );
				continue;
			}
			$body = preg_replace( '/\[amarcheckout id="\d+"\]/', '[amarcheckout id="' . (int) $flow_id . '"]', is_string( $s['content'] ?? '' ) ? $s['content'] ?? '' : '' );
			$page = wp_insert_post( wp_slash( array( 'post_type' => self::TYPE, 'post_status' => 'publish', 'post_title' => sanitize_text_field( $s['title'] ?? $label ), 'post_name' => sanitize_title( is_string( $s['slug'] ?? '' ) ? $s['slug'] ?? '' : '' ), 'post_content' => $body ) ) );
			self::attach( $page, $flow_id, $kind );
			if ( ! empty( $s['design'] ) && is_array( $s['design'] ) ) {
				$tpl = sanitize_key( $s['template'] ?? '' );
				self::set_design( $page, in_array( $tpl, array( 'elementor_canvas', 'elementor_header_footer' ), true ) ? $tpl : 'default', self::repoint( $s['design'], $flow_id ) );
				if ( ! empty( $s['page'] ) && is_array( $s['page'] ) ) {
					update_post_meta( $page, '_elementor_page_settings', wp_slash( $s['page'] ) );
				}
			}
		}
	}

	public static function trash( $flow_id, $undo = false ) {
		foreach ( self::KINDS as $kind => $label ) {
			$id = (int) get_post_meta( $flow_id, '_amarco_page_' . $kind, true );
			if ( $id && self::TYPE === get_post_type( $id ) ) {
				if ( $undo ) {
					wp_untrash_post( $id );
					wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
				} else {
					wp_trash_post( $id );
				}
			}
		}
	}

	/* ---------- moving older pages under the base ---------- */

	public static function needs_move( $flow_id ) {
		foreach ( self::KINDS as $kind => $label ) {
			$p = self::get( $flow_id, $kind );
			if ( ! $p || ( 'page' === $p->post_type && ! self::is_special( $p->ID ) ) ) {
				return true;
			}
		}
		return false;
	}

	private static function is_special( $id ) {
		$own = array( get_option( 'page_on_front' ), get_option( 'page_for_posts' ), get_option( 'wp_page_for_privacy_policy' ) );
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $k ) {
			$own[] = wc_get_page_id( $k );
		}
		return in_array( (int) $id, array_map( 'intval', $own ), true );
	}

	/** Gives a flow both steps and turns its ordinary pages into steps. Old links keep working. */
	public static function adopt( $flow_id ) {
		foreach ( self::KINDS as $kind => $label ) {
			$p = self::get( $flow_id, $kind );
			if ( ! $p ) {
				self::create( $flow_id, $kind );
			} elseif ( 'page' === $p->post_type && ! self::is_special( $p->ID ) && current_user_can( 'edit_post', $p->ID ) ) {
				self::remember( $p->ID, $p->post_name );
				wp_update_post( array( 'ID' => $p->ID, 'post_type' => self::TYPE, 'post_parent' => 0 ) );
				if ( 'wp-page' === get_post_meta( $p->ID, '_elementor_template_type', true ) ) {
					update_post_meta( $p->ID, '_elementor_template_type', 'wp-post' );
				}
				self::attach( $p->ID, $flow_id, $kind );
			}
		}
	}

	public static function adopt_action() {
		check_admin_referer( 'amarco_adopt' );
		$id = absint( $_GET['id'] ?? 0 );
		if ( ! current_user_can( AmarCheckout_Settings::CAP ) || ! current_user_can( 'edit_pages' ) || 'amarco' !== get_post_type( $id ) ) {
			wp_die( 'Not allowed.' );
		}
		self::adopt( $id );
		wp_safe_redirect( AmarCheckout_Admin::url( array( 'flow' => $id ) ) );
		exit;
	}

	/* ---------- slugs ---------- */

	/** Link of a step split around its slug: array( before, slug, after ). */
	public static function link_parts( $page ) {
		require_once ABSPATH . 'wp-admin/includes/post.php';
		list( $tpl, $slug ) = get_sample_permalink( $page->ID );
		$cut = preg_split( '/%(pagename|postname)%/', $tpl );
		return count( $cut ) === 2 ? array( $cut[0], urldecode( $slug ), $cut[1] ) : null; // Null: the site uses plain ?p= links.
	}

	private static function remember( $id, $slug ) {
		if ( '' !== $slug ) {
			delete_post_meta( $id, '_amarco_old_slug', $slug );
			add_post_meta( $id, '_amarco_old_slug', $slug );
		}
	}

	private static function save_slug( $flow_id, $kind ) {
		$page = self::get( $flow_id, $kind );
		$raw  = $_POST['amarco_slug'][ $kind ] ?? ''; // phpcs:ignore
		$slug = is_string( $raw ) ? sanitize_title( wp_unslash( $raw ) ) : '';
		// The page may have been swapped in the same save: the slug on screen belongs to the old one.
		if ( ! $page || '' === $slug || $slug === $page->post_name || absint( $_POST['amarco_slug_page'][ $kind ] ?? 0 ) !== $page->ID || ! current_user_can( 'edit_post', $page->ID ) ) { // phpcs:ignore
			return;
		}
		wp_update_post( array( 'ID' => $page->ID, 'post_name' => $slug ) );
		$new = get_post( $page->ID )->post_name;
		if ( 'publish' === $page->post_status && $new !== $page->post_name ) {
			self::remember( $page->ID, $page->post_name );
		}
		delete_post_meta( $page->ID, '_amarco_old_slug', $new );
	}

	/** Old links in running ads keep working after a new slug or base, with their utm and fbclid values. */
	public static function old_link() {
		if ( ! is_404() ) {
			return;
		}
		$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		$slug = sanitize_title( urldecode( basename( $path ) ) );
		if ( '' === $slug || strpos( basename( $path ), '.' ) ) { // Missing pictures and scripts are not steps.
			return;
		}
		$q     = array( 'post_type' => array( self::TYPE, 'page' ), 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' );
		$found = get_posts( array( 'post_type' => self::TYPE, 'name' => $slug ) + $q );
		$found = $found ? $found : get_posts( $q + array( 'meta_key' => '_amarco_old_slug', 'meta_value' => $slug ) ); // phpcs:ignore
		if ( $found ) {
			$query = (string) wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_QUERY ); // phpcs:ignore
			wp_safe_redirect( get_permalink( $found[0] ) . ( '' !== $query ? '?' . $query : '' ), 301 );
			exit;
		}
	}

	/** Lets the owner pick a page that already exists. */
	public static function save( $flow_id ) {
		foreach ( self::KINDS as $kind => $label ) {
			if ( isset( $_POST['amarco_page'][ $kind ] ) ) { // phpcs:ignore
				$p   = absint( $_POST['amarco_page'][ $kind ] ); // phpcs:ignore
				$now = self::get( $flow_id, $kind );
				if ( $p && ( ! $now || $now->ID !== $p ) && ( ! in_array( get_post_type( $p ), array( 'page', self::TYPE ), true ) || ! current_user_can( 'edit_post', $p ) ) ) {
					continue; // Not a page this person may use.
				}
				if ( $p ) {
					update_post_meta( $flow_id, '_amarco_page_' . $kind, $p );
				} elseif ( $now ) {
					delete_post_meta( $flow_id, '_amarco_page_' . $kind );
				}
			}
			self::save_slug( $flow_id, $kind );
		}
	}
}
