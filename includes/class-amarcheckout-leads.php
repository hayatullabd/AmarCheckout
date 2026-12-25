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
			status varchar(20) NOT NULL DEFAULT 'open',
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY flow_phone (flow_id,phone),
			KEY status (status,updated_at)
		) " . $wpdb->get_charset_collate() . ';' );
		dbDelta( "CREATE TABLE {$wpdb->prefix}amarco_daily (
			flow_id bigint(20) unsigned NOT NULL,
			day date NOT NULL,
			stat varchar(20) NOT NULL,
			value double NOT NULL DEFAULT 0,
			PRIMARY KEY  (flow_id,day,stat)
		) " . $wpdb->get_charset_collate() . ';' );
		update_option( 'amarco_db', AMARCHECKOUT_VERSION, true );
	}

	public static function save( $flow_id, $d ) {
		global $wpdb;
		$t = self::table();
		// A late autosave must not reopen a lead that has just ordered. After that, the same number is a new lead.
		$just = gmdate( 'Y-m-d H:i:s', time() - 2 * MINUTE_IN_SECONDS );
		$keep = $wpdb->prepare( "status='converted' AND updated_at > %s", $just );
		$sql  = $wpdb->prepare(
			"INSERT INTO $t (flow_id,phone,name,address,items,status,updated_at) VALUES (%d,%s,%s,%s,%s,'open',%s)
			ON DUPLICATE KEY UPDATE
				name = IF($keep, name, VALUES(name)), address = IF($keep, address, VALUES(address)), items = IF($keep, items, VALUES(items)),
				status = IF($keep, status, 'open'), updated_at = IF(status='converted', updated_at, VALUES(updated_at))",
			$flow_id, $d['phone'], mb_substr( $d['name'], 0, 190 ), mb_substr( $d['address'], 0, 1000 ), mb_substr( $d['items'], 0, 1000 ),
			gmdate( 'Y-m-d H:i:s' )
		);
		if ( false === $wpdb->query( $sql ) ) {
			self::install(); // The table was missing, for example after moving the site.
			$wpdb->query( $sql );
		}
	}

	public static function convert( $flow_id, $phone ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => 'converted', 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'flow_id' => $flow_id, 'phone' => $phone ) );
	}

	/** Old contact details are not kept for ever. Runs once a day. */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'amarco_clean' ) ) {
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
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status='open'" );
	}
}
