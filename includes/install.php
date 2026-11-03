<?php
/**
 * Installation: database table for the product -> group index.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Install class.
 */
class Install {

	const DB_VERSION        = '1.0.0';
	const DB_VERSION_OPTION = 'wcboost_linked_variations_db_version';

	/**
	 * Name of the membership table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'wcboost_linked_variations';
	}

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::create_tables();
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Create or upgrade tables when the stored version is behind.
	 */
	public static function maybe_update() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::activate();
		}
	}

	/**
	 * Create the membership table.
	 *
	 * The table is a lookup index only: the list of products in a group is
	 * also stored in the group's post meta, which is the source of truth and
	 * travels with WXR exports. The UNIQUE key on product_id guarantees a
	 * product never belongs to two groups.
	 */
	public static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
  group_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  position int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (group_id,product_id),
  UNIQUE KEY product_id (product_id)
) {$collate};";

		dbDelta( $sql );
	}
}
