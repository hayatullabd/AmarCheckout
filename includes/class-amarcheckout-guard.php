<?php
defined( 'ABSPATH' ) || exit;

/** Protection: limits for the public form, and a daily check that nobody changed the plugin's files. */
class AmarCheckout_Guard {

	const OPT = 'amarco_guard';

	public static function init() {
		add_action( 'amarco_clean', array( __CLASS__, 'daily' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/** Who may add JavaScript or finished designs: administrators only, so a stolen shop manager login cannot plant a script on the order form. */
	public static function can_code() {
		return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	}

	/* ---------- limits ---------- */

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'amarco_hits';
	}

	private static function in_range( $ip, $range ) {
		list( $net, $bits ) = explode( '/', $range );
		$a = inet_pton( $ip );
		$b = inet_pton( $net );
		if ( strlen( $a ) !== strlen( $b ) ) {
			return false;
		}
		$full = intdiv( (int) $bits, 8 );
		$rest = $bits % 8;
		return 0 === strncmp( $a, $b, $full ) && ( ! $rest || ( ord( $a[ $full ] ) >> ( 8 - $rest ) ) === ( ord( $b[ $full ] ) >> ( 8 - $rest ) ) );
	}

	/**
	 * Address of the visitor. Headers can be typed by anyone, so they only count when the connection really comes from
	 * Cloudflare or from a proxy on this same server.
	 */
	private static function ip() {
		$ip = $_SERVER['REMOTE_ADDR'] ?? ''; // phpcs:ignore
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$cf = array( '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32' );
		$to = '';
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			$all = explode( ',', (string) ( $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '' ) ); // phpcs:ignore
			$to  = trim( end( $all ) ); // The last one was written by the proxy itself.
			$ip  = filter_var( $to, FILTER_VALIDATE_IP ) ? $to : $ip;
		}
		foreach ( $cf as $range ) {
			if ( self::in_range( $ip, $range ) ) {
				$to = trim( (string) ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '' ) ); // phpcs:ignore
				$ip = filter_var( $to, FILTER_VALIDATE_IP ) ? $to : $ip;
				break;
			}
		}
		// One IPv6 connection owns a whole /64.
		return false !== strpos( $ip, ':' ) ? bin2hex( substr( inet_pton( $ip ), 0, 8 ) ) : $ip;
	}

	/** The address is only kept as a hash. */
	private static function key( $what, $who ) {
		return substr( wp_hash( $what . '|' . ( null === $who ? self::ip() : $who ) ), 0, 32 );
	}

	private static function free( $max ) {
		return $max <= 0 || current_user_can( AmarCheckout_Settings::CAP );
	}

	/** True when the limit was already reached. Counts nothing. A problem with the table never stops a customer. */
	public static function full( $what, $max, $who = null ) {
		global $wpdb;
		if ( self::free( $max ) ) {
			return false;
		}
		$quiet = $wpdb->suppress_errors();
		$n     = $wpdb->get_var( $wpdb->prepare( 'SELECT n FROM ' . self::table() . ' WHERE k=%s AND ends>%d', self::key( $what, $who ), time() ) );
		$wpdb->suppress_errors( $quiet );
		return (int) $n >= $max;
	}

	public static function hit( $what, $seconds, $who = null ) {
		global $wpdb;
		$quiet = $wpdb->suppress_errors();
		$wpdb->query( $wpdb->prepare(
			'INSERT INTO ' . self::table() . ' (k,n,ends) VALUES (%s,1,%d) ON DUPLICATE KEY UPDATE n=IF(ends<=%d,1,n+1), ends=IF(ends<=%d,VALUES(ends),ends)',
			self::key( $what, $who ), time() + $seconds, time(), time()
		) );
		$wpdb->suppress_errors( $quiet );
	}

	/* ---------- file check ---------- */

	/** Compares a folder with a file list. Returns path => what is wrong. */
	public static function compare( $dir, $list ) {
		$dir  = trailingslashit( $dir );
		$bad  = array();
		$seen = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
			$p = str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) ) );
			if ( isset( $list[ $p ] ) ) {
				$seen[ $p ] = 1;
				if ( ! hash_equals( (string) $list[ $p ], (string) hash_file( 'sha256', $f->getPathname() ) ) ) {
					$bad[ $p ] = 'changed';
				}
			} elseif ( 'checksums.json' !== $p && ( $f->isLink() || preg_match( '/\.(php\d?|phtml|phar|pht|inc|js|html?|svg|cgi|pl|py|sh|so|ico)$|^\.|\/\./i', $p ) || preg_match( '/\.ph(p|tml|ar)\b/i', $p ) ) ) {
				$bad[ $p ] = 'does not belong here';
			}
		}
		foreach ( array_diff_key( $list, $seen ) as $p => $x ) {
			$bad[ $p ] = 'missing';
		}
		return $bad;
	}

	private static function read( $json, $version ) {
		$d = json_decode( (string) $json, true );
		return is_array( $d ) && ( $d['version'] ?? '' ) === $version && ! empty( $d['files'] ) && is_array( $d['files'] ) ? $d['files'] : null;
	}

	/** Before an update is put in place: the zip must be complete and unchanged. */
	public static function valid_zip( $dir ) {
		$dir  = trailingslashit( $dir );
		$main = is_file( $dir . 'amarcheckout.php' ) ? get_file_data( $dir . 'amarcheckout.php', array( 'n' => 'Plugin Name', 'v' => 'Version' ) ) : array( 'n' => '', 'v' => '' );
		$list = is_file( $dir . 'checksums.json' ) ? self::read( file_get_contents( $dir . 'checksums.json' ), $main['v'] ) : null; // phpcs:ignore
		return 'AmarCheckout' === $main['n'] && $list && ! self::compare( $dir, $list );
	}

	public static function scan() {
		// The list on GitHub cannot be changed by something that got into this site. The local copy is the fallback.
		$list = null;
		$far  = false;
		$o    = AmarCheckout_Updates::get();
		if ( $o['repo'] && ! $o['token'] ) {
			$r    = wp_safe_remote_get( 'https://raw.githubusercontent.com/' . $o['repo'] . '/v' . AMARCHECKOUT_VERSION . '/checksums.json', array( 'timeout' => 15, 'redirection' => 0 ) );
			$list = ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) ? self::read( wp_remote_retrieve_body( $r ), AMARCHECKOUT_VERSION ) : null;
			$far  = (bool) $list;
		}
		if ( ! $list && is_file( AMARCHECKOUT_DIR . 'checksums.json' ) ) {
			$list = self::read( file_get_contents( AMARCHECKOUT_DIR . 'checksums.json' ), AMARCHECKOUT_VERSION ); // phpcs:ignore
		}
		$bad = $list ? self::compare( AMARCHECKOUT_DIR, $list ) : array( 'checksums.json' => 'missing' );
		update_option( self::OPT, array( 'time' => time(), 'version' => AMARCHECKOUT_VERSION, 'bad' => array_slice( $bad, 0, 50, true ), 'far' => $far ), false );
		return $bad;
	}

	public static function daily() {
		global $wpdb;
		self::scan();
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE ends<%d', time() ) );
	}

	/** Result for the version that is installed now, or null when it was not checked yet. */
	public static function state() {
		$s = get_option( self::OPT );
		return is_array( $s ) && AMARCHECKOUT_VERSION === ( $s['version'] ?? '' ) ? $s : null;
	}

	public static function notice() {
		$s = current_user_can( AmarCheckout_Updates::CAP ) ? self::state() : null;
		if ( empty( $s['bad'] ) ) {
			return;
		}
		$rows = '';
		foreach ( array_slice( $s['bad'], 0, 8, true ) as $p => $why ) {
			$rows .= '<br><code>' . esc_html( $p ) . '</code> ' . esc_html( $why );
		}
		$own = doing_action( 'admin_notices' ) ? 'notice notice-error' : 'ac-note ac-guard';
		echo '<div class="' . esc_attr( $own ) . '" role="alert"><p><b>Files of AmarCheckout were changed on this site.</b> If you did not do this yourself, someone may have got into the site.' . $rows . '</p><p><a class="' . ( 'ac-note ac-guard' === $own ? 'ac-btn' : 'button button-primary' ) . '" href="' . esc_url( AmarCheckout_Updates::action( true ) ) . '">Put the original files back</a></p></div>'; // phpcs:ignore
	}
}
