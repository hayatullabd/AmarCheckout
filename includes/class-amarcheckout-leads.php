<?php
defined( 'ABSPATH' ) || exit;

/** Incomplete orders: one row per flow + phone. */
class AmarCheckout_Leads {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'amarco_leads';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			flow_id bigint(20) unsigned NOT NULL,
			phone varchar(20) NOT NULL,
			name varchar(191) NOT NULL DEFAULT '',
			address text NOT NULL,
			items text NOT NULL,
			data longtext,
			status varchar(20) NOT NULL DEFAULT 'open',
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY flow_phone (flow_id,phone),
			KEY status (status,updated_at),
			KEY updated (updated_at)
		) " . $wpdb->get_charset_collate() . ';' );
		dbDelta( "CREATE TABLE {$wpdb->prefix}amarco_daily (
			flow_id bigint(20) unsigned NOT NULL,
			day date NOT NULL,
			stat varchar(20) NOT NULL,
			value double NOT NULL DEFAULT 0,
			PRIMARY KEY  (flow_id,day,stat),
			KEY day (day)
		) " . $wpdb->get_charset_collate() . ';' );
		dbDelta( "CREATE TABLE {$wpdb->prefix}amarco_hits (
			k char(32) NOT NULL,
			n int(10) unsigned NOT NULL,
			ends bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (k)
		) " . $wpdb->get_charset_collate() . ';' );
		dbDelta( AmarCheckout_Sales::sql() . ' ' . $wpdb->get_charset_collate() . ';' );
		update_option( 'amarco_db', AMARCHECKOUT_VERSION, true );
	}

	public static function save( $flow_id, $d ) {
		global $wpdb;
		$t   = self::table();
		$old = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE flow_id=%d AND phone=%s", $flow_id, $d['phone'] ) );
		if ( ! $old ) { // Someone sending invented numbers cannot fill the list.
			if ( AmarCheckout_Guard::full( 'lead', 60 ) ) {
				return;
			}
			AmarCheckout_Guard::hit( 'lead', 10 * MINUTE_IN_SECONDS );
		}
		if ( $old && 'converted' !== $old->status ) {
			// An emptied box does not wipe out what was known, or what staff added on the phone.
			$was = json_decode( (string) ( $old->data ?? '' ), true );
			foreach ( $was['v'] ?? array() as $k => $v ) {
				if ( isset( $d['data']['v'][ $k ] ) && '' === $d['data']['v'][ $k ] ) {
					$d['data']['v'][ $k ] = $v;
				}
			}
			$d['name']      = '' === $d['name'] ? $old->name : $d['name'];
			$d['address']   = '' === $d['address'] ? $old->address : $d['address'];
			$d['data']['u'] = $d['data']['u'] ? $d['data']['u'] : ( $was['u'] ?? array() );
		}
		// A late autosave must not reopen a lead that has just ordered. After that, the same number is a new lead.
		$just = gmdate( 'Y-m-d H:i:s', time() - 2 * MINUTE_IN_SECONDS );
		$keep = $wpdb->prepare( "status='converted' AND updated_at > %s", $just );
		$sql  = $wpdb->prepare(
			"INSERT INTO $t (flow_id,phone,name,address,items,data,status,updated_at) VALUES (%d,%s,%s,%s,%s,%s,'open',%s)
			ON DUPLICATE KEY UPDATE
				name = IF($keep, name, VALUES(name)), address = IF($keep, address, VALUES(address)), items = IF($keep, items, VALUES(items)), data = IF($keep, data, VALUES(data)),
				status = IF($keep, status, 'open'), updated_at = IF(status='converted', updated_at, VALUES(updated_at))",
			$flow_id, $d['phone'], mb_substr( $d['name'], 0, 190 ), mb_substr( $d['address'], 0, 1000 ), mb_substr( $d['items'], 0, 1000 ), wp_json_encode( $d['data'] ),
			gmdate( 'Y-m-d H:i:s' )
		);
		if ( false === $wpdb->query( $sql ) ) {
			self::install(); // The table was missing, for example after moving the site.
			$wpdb->query( $sql );
		}
	}

	public static function find( $id ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id=%d', $id ) );
		if ( $r ) {
			$r->data = (string) ( $r->data ?? '' );
		}
		return $r;
	}

	/** Answers by input name. Entries from before version 1.16 only have name, phone and address. */
	public static function answers( $r ) {
		$d = json_decode( (string) ( $r->data ?? '' ), true );
		return array( 'name' => $r->name, 'phone' => $r->phone, 'address' => $r->address ) + (array) ( $d['v'] ?? array() );
	}

	/** Labels of required fields that are still empty. */
	public static function missing( $r, $flow ) {
		$v = self::answers( $r );
		return array_values( array_map( function ( $f ) { return $f['label']; }, array_filter( AmarCheckout_Checkout::fields( $flow ), function ( $f ) use ( $v ) { return $f['req'] && '' === (string) ( $v[ $f['name'] ] ?? '' ); } ) ) );
	}

	public static function taken( $r, $phone ) {
		global $wpdb;
		return $phone !== $r->phone && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE flow_id=%d AND phone=%s AND id<>%d', $r->flow_id, $phone, $r->id ) );
	}

	public static function edit( $id, $d ) {
		global $wpdb;
		$d['name']    = mb_substr( $d['name'], 0, 190 );
		$d['address'] = mb_substr( $d['address'], 0, 1000 );
		$d['items']   = mb_substr( $d['items'], 0, 1000 );
		$d['data']    = wp_json_encode( $d['data'] );
		$wpdb->update( self::table(), $d, array( 'id' => $id ) );
	}

	public static function claim( $id ) {
		global $wpdb;
		return 1 === $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . " SET status='converted', updated_at=%s WHERE id=%d AND status<>'converted'", gmdate( 'Y-m-d H:i:s' ), $id ) );
	}

	/** Back to the list after a failed attempt. */
	public static function release( $r ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => $r->status, 'updated_at' => $r->updated_at ), array( 'id' => $r->id ) );
	}

	public static function convert( $flow_id, $phone ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => 'converted', 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'flow_id' => $flow_id, 'phone' => $phone ) );
	}

	/** Old contact details are not kept for ever. Runs once a day. */
	public static function schedule() {
		if ( ! wp_doing_ajax() && ! wp_next_scheduled( 'amarco_clean' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'amarco_clean' );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( 'amarco_clean' );
	}

	public static function clean() {
		global $wpdb;
		$days = (int) AmarCheckout_Settings::get( 'lead_days' );
		if ( $days > 0 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE updated_at < %s', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		}
	}

	public static function open_count() {
		global $wpdb;
		static $n = null; // Shown twice on our own screens.
		$n = null === $n ? (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status='open'" ) : $n;
		return $n;
	}
}
