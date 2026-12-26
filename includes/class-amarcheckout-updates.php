<?php
defined( 'ABSPATH' ) || exit;

/**
 * Updates from GitHub Releases. Every site looks at the same repository, so one release updates them all.
 * A release needs a tag such as v1.13.0 and the file amarcheckout.zip.
 * A new release starts as a pre-release: only sites marked as test site install it. After approval it is the "latest" one for all.
 */
class AmarCheckout_Updates {

	const OPT  = 'amarco_updates';
	const CAP  = 'update_plugins';
	const REPO = 'hayatullabd/AmarCheckout';
	const ZIP  = 'amarcheckout.zip';

	public static function init() {
		add_action( 'admin_post_amarco_update_self', array( __CLASS__, 'update_self' ) );
		add_action( 'amarco_check', array( __CLASS__, 'check' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
		// The host is only a name: WordPress uses it to ask this plugin, never wordpress.org.
		add_filter( 'update_plugins_amarcheckout.update', array( __CLASS__, 'offer' ), 10, 3 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto' ), 20, 2 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'folder' ), 10, 4 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), 10, 2 );
		register_deactivation_hook( AMARCHECKOUT_FILE, array( __CLASS__, 'stop' ) );
	}

	public static function get( $k = '' ) {
		$o = array_merge( array( 'repo' => self::REPO, 'token' => '', 'auto' => 1, 'skip' => '', 'latest' => '', 'checked' => 0, 'early' => 0, 'stable' => '' ), (array) get_option( self::OPT, array() ) );
		return $k ? $o[ $k ] : $o;
	}

	private static function note( $data ) {
		update_option( self::OPT, array_merge( self::get(), $data ), false );
	}

	private static function file() {
		return plugin_basename( AMARCHECKOUT_FILE );
	}

	/* ---------- looking for a release ---------- */

	/** Every hour, at a different minute on each site. */
	public static function schedule() {
		if ( wp_doing_ajax() ) {
			return;
		}
		$on = self::get( 'auto' ) && self::get( 'repo' );
		if ( $on && ! wp_next_scheduled( 'amarco_check' ) ) {
			wp_schedule_event( time() + wp_rand( 60, HOUR_IN_SECONDS ), 'hourly', 'amarco_check' );
		} elseif ( ! $on ) {
			self::stop();
		}
	}

	public static function stop() {
		wp_clear_scheduled_hook( 'amarco_check' );
	}

	public static function check() {
		if ( self::get( 'auto' ) ) {
			self::install();
			if ( ! AmarCheckout_Guard::state() ) {
				AmarCheckout_Guard::scan(); // First look after an update.
			}
		}
	}

	/** Newest release as array( version, package ), or a WP_Error. */
	private static function fetch() {
		$o = self::get();
		if ( ! $o['repo'] ) {
			return new WP_Error( 'off', 'No GitHub repository is set.' );
		}
		$r      = $o['token'] ? self::from_api( $o ) : self::from_page( $o['repo'] );
		$stable = is_wp_error( $r ) ? '' : $r['version'];
		if ( $o['early'] ) {
			$e = $o['token'] ? self::early_api( $o ) : self::early_page( $o['repo'] );
			// Without an answer the site simply stays with what every other site gets.
			if ( $e && ( '' === $stable ? ! in_array( $r->get_error_code(), array( 'net', 'repo', 'api' ), true ) : version_compare( $e['version'], $stable, '>' ) ) ) {
				$r = $e;
			}
		}
		self::note( array( 'checked' => time(), 'latest' => is_wp_error( $r ) ? '' : $r['version'], 'stable' => $stable ) );
		return $r;
	}

	private static function version( $tag ) {
		return preg_match( '/^v?(\d+(?:\.\d+){1,3})$/i', $tag, $m ) ? $m[1] : '';
	}

	/** Public repository: the "latest release" link tells the tag, without a token and without GitHub's API limit. */
	private static function from_page( $repo ) {
		$url = "https://github.com/$repo/releases/latest";
		for ( $i = 0; $i < 3; $i++ ) {
			$r = wp_safe_remote_get( $url, array( 'timeout' => 20, 'redirection' => 0 ) );
			if ( is_wp_error( $r ) ) {
				return new WP_Error( 'net', 'GitHub did not answer. Try again later.' );
			}
			$to = (string) wp_remote_retrieve_header( $r, 'location' );
			if ( 404 === wp_remote_retrieve_response_code( $r ) ) {
				return new WP_Error( 'repo', 'GitHub does not show this repository. Check the name. A private repository needs a token.' );
			}
			if ( preg_match( '#^https://github\.com/([\w.-]+/[\w.-]+)/releases/tag/([^/?]+)$#', $to, $m ) ) {
				$tag = rawurldecode( $m[2] );
				$v   = self::version( $tag );
				return $v ? array( 'version' => $v, 'package' => 'https://github.com/' . $m[1] . '/releases/download/' . rawurlencode( $tag ) . '/' . self::ZIP ) : new WP_Error( 'tag', 'The newest release has the tag ' . $tag . '. Use a tag like v1.13.0.' );
			}
			if ( ! preg_match( '#^https://github\.com/[\w.-]+/[\w.-]+/releases/latest$#', $to ) ) {
				break; // Not a renamed repository.
			}
			$url = $to;
		}
		return new WP_Error( 'none', 'The repository has no release yet.' );
	}

	/** Newest release that may still wait for approval, for a test site. The feed needs no token and has no API limit. */
	private static function early_page( $repo ) {
		$url = "https://github.com/$repo/releases.atom";
		for ( $i = 0; $i < 3; $i++ ) {
			$r = wp_safe_remote_get( $url, array( 'timeout' => 20, 'redirection' => 0 ) );
			if ( is_wp_error( $r ) ) {
				return null;
			}
			if ( 200 === wp_remote_retrieve_response_code( $r ) ) {
				break;
			}
			$url = (string) wp_remote_retrieve_header( $r, 'location' );
			if ( ! preg_match( '#^https://github\.com/[\w.-]+/[\w.-]+/releases\.atom$#', $url ) ) {
				return null; // Not a renamed repository.
			}
		}
		$best = null;
		// Only the link of an entry counts, never a link inside the notes.
		preg_match_all( '#<link rel="alternate"[^<>]* href="https://github\.com/([\w.-]+/[\w.-]+)/releases/tag/([^"/?]+)"#', (string) wp_remote_retrieve_body( $r ), $all, PREG_SET_ORDER );
		foreach ( $all as $m ) {
			$tag = rawurldecode( $m[2] );
			$v   = self::version( $tag );
			if ( $v && ( ! $best || version_compare( $v, $best['version'], '>' ) ) ) {
				$best = array( 'version' => $v, 'package' => 'https://github.com/' . $m[1] . '/releases/download/' . rawurlencode( $tag ) . '/' . self::ZIP );
			}
		}
		return $best;
	}

	private static function early_api( $o ) {
		$r    = wp_safe_remote_get( 'https://api.github.com/repos/' . $o['repo'] . '/releases?per_page=20', array( 'timeout' => 20, 'redirection' => 0, 'headers' => self::headers( 'application/vnd.github+json' ) ) );
		$all  = 200 === wp_remote_retrieve_response_code( $r ) ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
		$best = null;
		foreach ( is_array( $all ) ? $all : array() as $b ) {
			$v = empty( $b['draft'] ) ? self::version( (string) ( $b['tag_name'] ?? '' ) ) : '';
			foreach ( $v ? (array) ( $b['assets'] ?? array() ) : array() as $a ) {
				if ( self::ZIP === ( $a['name'] ?? '' ) && ( ! $best || version_compare( $v, $best['version'], '>' ) ) ) {
					$best = array( 'version' => $v, 'package' => 'https://api.github.com/repos/' . $o['repo'] . '/releases/assets/' . (int) $a['id'] );
				}
			}
		}
		return $best;
	}

	/** Private repository. */
	private static function from_api( $o ) {
		$r = wp_safe_remote_get( 'https://api.github.com/repos/' . $o['repo'] . '/releases/latest', array( 'timeout' => 20, 'redirection' => 0, 'headers' => self::headers( 'application/vnd.github+json' ) ) );
		if ( is_wp_error( $r ) ) {
			return new WP_Error( 'net', 'GitHub did not answer. Try again later.' );
		}
		$c = wp_remote_retrieve_response_code( $r );
		if ( 200 !== $c ) {
			return new WP_Error( 'api', 401 === $c ? 'GitHub refused the token. It may be wrong or expired.' : ( 404 === $c ? 'No release was found. Check the repository name, that the token may read it, and that it has a release.' : 'GitHub answered with error ' . $c . '. Try again later.' ) );
		}
		$b = json_decode( wp_remote_retrieve_body( $r ), true );
		$v = self::version( (string) ( $b['tag_name'] ?? '' ) );
		if ( ! $v ) {
			return new WP_Error( 'tag', 'The newest release needs a tag like v1.13.0.' );
		}
		foreach ( (array) ( $b['assets'] ?? array() ) as $a ) {
			if ( self::ZIP === ( $a['name'] ?? '' ) ) {
				return array( 'version' => $v, 'package' => 'https://api.github.com/repos/' . $o['repo'] . '/releases/assets/' . (int) $a['id'] );
			}
		}
		return new WP_Error( 'zip', 'Release ' . $v . ' has no file named ' . self::ZIP . '.' );
	}

	private static function headers( $accept ) {
		return array( 'Authorization' => 'Bearer ' . self::get( 'token' ), 'Accept' => $accept, 'X-GitHub-Api-Version' => '2022-11-28' );
	}

	/** Private zip: GitHub sends us on to its storage, which must not get the token. */
	public static function download( $reply, $package ) {
		if ( false !== $reply || ! is_string( $package ) || 0 !== strpos( $package, 'https://api.github.com/repos/' . self::get( 'repo' ) . '/releases/assets/' ) || ! self::get( 'token' ) ) {
			return $reply;
		}
		$r  = wp_safe_remote_get( $package, array( 'timeout' => 120, 'redirection' => 0, 'headers' => self::headers( 'application/octet-stream' ) ) );
		$to = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_header( $r, 'location' );
		if ( 0 === strpos( $to, 'https://' ) ) {
			return download_url( $to, 120 );
		}
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			return new WP_Error( 'amarco_zip', 'The zip could not be downloaded from GitHub.' );
		}
		$tmp = wp_tempnam( self::ZIP );
		file_put_contents( $tmp, wp_remote_retrieve_body( $r ) ); // phpcs:ignore
		return $tmp;
	}

	/* ---------- WordPress updates ---------- */

	private static function item( $info ) {
		return array( 'id' => 'amarcheckout.update', 'slug' => 'amarcheckout', 'plugin' => self::file(), 'version' => $info['version'], 'new_version' => $info['version'], 'url' => 'https://github.com/' . self::get( 'repo' ) . '/releases', 'package' => $info['package'], 'icons' => array( '1x' => AMARCHECKOUT_URL . 'assets/icon.png', '2x' => AMARCHECKOUT_URL . 'assets/icon.png' ) );
	}

	public static function offer( $update, $data, $file ) {
		$info = self::file() === $file ? self::fetch() : null;
		return is_array( $info ) ? self::item( $info ) : $update;
	}

	public static function auto( $yes, $item ) {
		if ( ! is_object( $item ) || self::file() !== ( $item->plugin ?? '' ) ) {
			return $yes;
		}
		return self::get( 'auto' ) && self::get( 'skip' ) !== ( $item->new_version ?? '' );
	}

	public static function details( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || 'amarcheckout' !== ( $args->slug ?? '' ) ) {
			return $res;
		}
		$url = 'https://github.com/' . self::get( 'repo' ) . '/releases';
		return (object) array( 'name' => 'AmarCheckout', 'slug' => 'amarcheckout', 'version' => self::get( 'latest' ) ? self::get( 'latest' ) : AMARCHECKOUT_VERSION, 'sections' => array( 'description' => '<p>What changed: <a target="_blank" href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a></p>' ) );
	}

	/** Keeps the folder this site already uses, so the plugin is replaced and not installed twice. */
	public static function folder( $source, $remote, $upgrader, $extra = array() ) {
		global $wp_filesystem;
		$dir = dirname( self::file() );
		if ( is_wp_error( $source ) || self::file() !== ( $extra['plugin'] ?? '' ) ) {
			return $source;
		}
		if ( ! AmarCheckout_Guard::valid_zip( $source ) ) {
			return new WP_Error( 'amarco_files', 'The zip is damaged or was changed, so nothing was installed.' );
		}
		if ( basename( $source ) === $dir || '.' === $dir ) {
			return $source;
		}
		$to = trailingslashit( $remote ) . $dir;
		return $wp_filesystem->move( $source, $to ) ? trailingslashit( $to ) : $source;
	}

	/** Installs the newer version now. Returns array( version, message ). */
	private static function install( $by_hand = false, $again = false ) {
		$info = self::fetch();
		if ( is_wp_error( $info ) ) {
			return array( AMARCHECKOUT_VERSION, $info->get_error_message() );
		}
		if ( ! version_compare( $info['version'], AMARCHECKOUT_VERSION, $again ? '>=' : '>' ) ) {
			return array( AMARCHECKOUT_VERSION, '' );
		}
		if ( ! $by_hand && self::get( 'skip' ) === $info['version'] ) {
			return array( AMARCHECKOUT_VERSION, '' );
		}
		if ( ! wp_is_file_mod_allowed( 'amarcheckout_update' ) ) {
			return array( AMARCHECKOUT_VERSION, 'This server does not allow the update.' );
		}
		foreach ( array( 'file', 'misc', 'plugin', 'update', 'class-wp-upgrader', 'class-wp-automatic-updater' ) as $f ) {
			require_once ABSPATH . "wp-admin/includes/$f.php";
		}
		$lock = 'amarco_update';
		if ( ! WP_Upgrader::create_lock( $lock, 5 * MINUTE_IN_SECONDS ) ) {
			return array( AMARCHECKOUT_VERSION, 'An update is already running.' );
		}
		$item = (object) self::item( $info );
		$list = get_site_transient( 'update_plugins' );
		$list = is_object( $list ) ? $list : (object) array( 'last_checked' => 0 );
		if ( empty( $list->response ) || ! is_array( $list->response ) ) {
			$list->response = array();
		}
		$list->response[ self::file() ] = $item;
		set_site_transient( 'update_plugins', $list );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore
		}
		// As in a background update: the plugin stays active and WordPress can go back when the new version breaks the site.
		add_filter( 'wp_doing_cron', '__return_true' );
		$force = function ( $yes, $i ) { return is_object( $i ) && self::file() === ( $i->plugin ?? '' ) ? true : $yes; };
		add_filter( 'auto_update_plugin', $force, 99, 2 );
		ob_start();
		$done = ( new WP_Automatic_Updater() )->update( 'plugin', $item );
		ob_end_clean();
		remove_filter( 'auto_update_plugin', $force, 99 );
		remove_filter( 'wp_doing_cron', '__return_true' );
		WP_Upgrader::release_lock( $lock );
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset(); // phpcs:ignore
		}
		if ( true === $done || ( is_array( $done ) && $done ) ) {
			$now = get_file_data( AMARCHECKOUT_FILE, array( 'v' => 'Version' ) )['v'];
			if ( $now === $info['version'] ) {
				return array( $now, '' );
			}
			self::note( array( 'skip' => $info['version'] ) );
			return array( $now, 'The zip in release ' . $info['version'] . ' holds version ' . $now . '. Make a new release with the right zip.' );
		}
		if ( is_wp_error( $done ) && false !== strpos( (string) $done->get_error_code(), 'fatal_error' ) ) {
			// A release that breaks this site is not tried again every hour. The next one is.
			self::note( array( 'skip' => $info['version'] ) );
		}
		return array( AMARCHECKOUT_VERSION, is_wp_error( $done ) ? 'Update failed: ' . $done->get_error_message() : 'WordPress on this site does not allow automatic updates. Update it from its Plugins page.' );
	}

	public static function action( $again = false ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=amarco_update_self' . ( $again ? '&again=1' : '' ) ), 'amarco_update_self' );
	}

	public static function update_self() {
		check_admin_referer( 'amarco_update_self' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'You are not allowed to update plugins.' );
		}
		$again       = ! empty( $_GET['again'] );
		list( $v, $m ) = self::install( true, $again );
		if ( '' === $m && ( $again || AMARCHECKOUT_VERSION === $v ) ) {
			AmarCheckout_Guard::scan();
		}
		set_transient( 'amarco_up_' . get_current_user_id(), $m, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=amarcheckout-settings&tab=updates&done=' . ( $m ? 'upfail' : 'updated' ) ) );
		exit;
	}

	/* ---------- settings ---------- */

	public static function save( $in ) {
		if ( ! current_user_can( self::CAP ) ) {
			return 'saved';
		}
		$repo = trim( (string) ( $in['repo'] ?? '' ) );
		$repo = trim( preg_replace( '#^(https?://)?(www\.)?github\.com/|\.git$#i', '', $repo ), '/' );
		if ( '' !== $repo && ! preg_match( '#^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$#', $repo ) ) {
			return 'uprepo';
		}
		$token = preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( $in['token'] ?? '' ) );
		$o     = self::get();
		if ( $repo !== $o['repo'] ) {
			// A saved token is never used for another repository.
			$o['token'] = '';
			$o['skip']  = '';
		}
		$o['token'] = empty( $in['notoken'] ) ? ( $token ? $token : $o['token'] ) : '';
		$o['repo']  = $repo;
		$o['auto']  = empty( $in['auto'] ) ? 0 : 1;
		$o['early'] = empty( $in['early'] ) ? 0 : 1;
		self::note( $o );
		self::schedule();
		if ( ! $repo ) {
			return 'saved';
		}
		$info = self::fetch();
		if ( is_wp_error( $info ) ) {
			set_transient( 'amarco_up_' . get_current_user_id(), 'Saved. ' . $info->get_error_message(), 60 );
			return 'upfail';
		}
		return 'saved';
	}

	public static function notice( $done ) {
		if ( 'uprepo' === $done ) {
			echo '<div class="ac-note" role="alert">Write the repository as owner/name, for example ' . esc_html( self::REPO ) . '.</div>';
		} elseif ( 'updated' === $done ) {
			echo '<div class="ac-note ok" role="status">This site has the newest version.</div>';
		} elseif ( 'upfail' === $done ) {
			$m = get_transient( 'amarco_up_' . get_current_user_id() );
			echo '<div class="ac-note" role="alert">' . esc_html( $m ? $m : 'The update did not work.' ) . '</div>';
		}
	}

	public static function panel() {
		if ( ! current_user_can( self::CAP ) ) {
			echo '<div class="ac-note">Only someone who can update plugins can change this.</div>';
			return;
		}
		$o   = self::get();
		$new = $o['latest'] && version_compare( $o['latest'], AMARCHECKOUT_VERSION, '>' );
		echo '<div class="ac-f"><ul class="ac-zones"><li><span>Installed on this site</span><b>' . esc_html( AMARCHECKOUT_VERSION ) . '</b></li><li><span>Newest on GitHub<small>' . esc_html( $o['checked'] ? 'Checked ' . human_time_diff( $o['checked'] ) . ' ago' : 'Not checked yet' ) . '</small></span><b>' . esc_html( $o['latest'] ? $o['latest'] : '-' ) . '</b></li>';
		$g = AmarCheckout_Guard::state();
		echo '<li><span>Plugin files<small>' . esc_html( $g ? 'Checked ' . human_time_diff( $g['time'] ) . ' ago. Looked at every day for changes by malware.' : 'Not checked yet' ) . '</small></span><b>' . esc_html( $g ? ( $g['bad'] ? count( $g['bad'] ) . ' changed' : 'Original' ) : '-' ) . '</b></li></ul>';
		echo '<a class="ac-btn" href="' . esc_url( self::action() ) . '">' . ( $new ? 'Update now' : 'Check now' ) . '</a></div>';
		if ( $o['early'] && $o['stable'] && version_compare( AMARCHECKOUT_VERSION, $o['stable'], '>' ) ) {
			echo '<div class="ac-note"><b>Version ' . esc_html( AMARCHECKOUT_VERSION ) . ' runs only on your test sites.</b> The others still get ' . esc_html( $o['stable'] ) . '. Place a test order here. When all is well, press Run workflow on GitHub to send it to every site.<br><a class="ac-btn" style="margin-top:10px" target="_blank" rel="noopener" href="' . esc_url( 'https://github.com/' . $o['repo'] . '/actions/workflows/approve.yml' ) . '">Approve on GitHub</a></div>';
		}
		if ( $o['skip'] && $o['skip'] === $o['latest'] && $new ) {
			echo '<div class="ac-note">Version ' . esc_html( $o['skip'] ) . ' did not work on this site, so it is not installed automatically. The next version will be.</div>';
		}
		echo '<div class="ac-f ac-f-switch"><label class="ac-switch"><input type="checkbox" name="set[auto]" value="1" ' . checked( $o['auto'], 1, false ) . '><i></i><span>Install new versions automatically</span></label><small>Looks every hour. Off: the new version shows on the Plugins page and you press Update there.</small></div>';
		echo '<div class="ac-f ac-f-switch"><label class="ac-switch"><input type="checkbox" name="set[early]" value="1" ' . checked( $o['early'], 1, false ) . '><i></i><span>This is my test site</span></label><small>It gets every new version first. Your other sites get it only after you approve it on GitHub. Turn this on for one or two sites, not for all.</small></div>';
		echo '<div class="ac-f"><label for="ac-repo">GitHub repository</label><input type="text" id="ac-repo" name="set[repo]" value="' . esc_attr( $o['repo'] ) . '" placeholder="' . esc_attr( self::REPO ) . '" spellcheck="false" autocomplete="off"><small>Only use your own repository: its releases are installed on this site.</small></div>';
		echo '<div class="ac-f"><label for="ac-token">Token, only for a private repository</label><input type="password" id="ac-token" name="set[token]" value="" placeholder="' . ( $o['token'] ? 'A token is saved. Type a new one to replace it.' : 'Leave empty for a public repository' ) . '" autocomplete="new-password"><small>In GitHub make a fine-grained token for this repository only, with Contents: Read-only.</small></div>';
		if ( $o['token'] ) {
			echo '<div class="ac-f ac-f-switch"><label class="ac-switch"><input type="checkbox" name="set[notoken]" value="1"><i></i><span>Remove the saved token</span></label></div>';
		}
	}
}
