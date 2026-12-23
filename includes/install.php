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
		self::rebuild_index();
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

	/**
	 * Rebuild the product -> group index from the groups' post meta.
	 *
	 * The index table is dropped on uninstall and is not part of WXR exports,
	 * so after a reinstall, an import or a site move it can be empty while the
	 * groups still exist. This fills it again from the meta, which is the
	 * source of truth. The meta itself is not changed.
	 *
	 * Trashed groups are left out, like Post_Type::on_trash() does. When two
	 * groups list the same product, the older group keeps it.
	 *
	 * Safe to call before the plugin has fully loaded (on activation).
	 *
	 * @return array {
	 *     @type int   $groups   Number of groups indexed.
	 *     @type int   $products Number of products indexed.
	 *     @type int[] $skipped  Products left out because an older group has them.
	 * }
	 */
	public static function rebuild_index() {
		global $wpdb;

		require_once __DIR__ . '/store.php';
		require_once __DIR__ . '/post-type.php';
		require_once __DIR__ . '/cache.php';
		require_once __DIR__ . '/group.php';

		$table  = self::table();
		$result = [
			'groups'   => 0,
			'products' => 0,
			'skipped'  => [],
		];

		// Forget the old rows, including their entries in a persistent object cache.
		$old_ids = $wpdb->get_col( "SELECT product_id FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( (array) $old_ids as $product_id ) {
			wp_cache_delete( 'product_group_' . absint( $product_id ), Store::CACHE_GROUP );
		}

		$group_ids = get_posts(
			[
				'post_type'        => Post_Type::POST_TYPE,
				'post_status'      => [ 'publish', 'future', 'draft', 'pending', 'private' ],
				'numberposts'      => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'no_found_rows'    => true,
			]
		);

		foreach ( $group_ids as $group_id ) {
			$group = Group::get( $group_id );

			if ( ! $group ) {
				continue;
			}

			// Products deleted while the index was missing are left out.
			$product_ids = $group->get_product_ids();
			_prime_post_caches( $product_ids, false, false );
			$product_ids = array_values(
				array_filter(
					$product_ids,
					function ( $product_id ) {
						return 'product' === get_post_type( $product_id );
					}
				)
			);

			$skipped = Store::set_product_ids( $group_id, $product_ids );

			++$result['groups'];
			$result['products'] += count( $product_ids ) - count( $skipped );
			$result['skipped']   = array_merge( $result['skipped'], $skipped );
		}

		update_option( Cache::GLOBAL_VERSION_OPTION, uniqid( '', true ), true );

		/**
		 * Fires after the product -> group index was rebuilt.
		 *
		 * @param array $result Groups and products indexed, products skipped.
		 */
		do_action( 'wcboost_linked_variations_index_rebuilt', $result );

		return $result;
	}
}
