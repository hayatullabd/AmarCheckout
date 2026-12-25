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
		// A late autosave must not reopen a lead that has just ordered.
		$wpdb->query( $wpdb->prepare(
			"INSERT INTO $t (flow_id,phone,name,address,items,status,updated_at) VALUES (%d,%s,%s,%s,%s,'open',%s)
			ON DUPLICATE KEY UPDATE
				status = IF(status='converted' AND updated_at > %s, 'converted', 'open'),
				name = VALUES(name), address = VALUES(address), items = VALUES(items), updated_at = VALUES(updated_at)",
			$flow_id, $d['phone'], mb_substr( $d['name'], 0, 190 ), mb_substr( $d['address'], 0, 1000 ), mb_substr( $d['items'], 0, 1000 ),
			gmdate( 'Y-m-d H:i:s' ), gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS )
		) );
	}

	public static function convert( $flow_id, $phone ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => 'converted', 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'flow_id' => $flow_id, 'phone' => $phone ) );
	}

	public static function open_count() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status='open'" );
	}
}
