<?php
/**
 * Membership index: which product belongs to which group.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Store class. All queries against the membership table live here.
 */
class Store {

	const CACHE_GROUP = 'wcboost_linked_variations';

	/**
	 * Get the group ID of a product.
	 *
	 * @param int $product_id Product ID.
	 * @return int Group ID, 0 if the product is not linked.
	 */
	public static function get_group_id( $product_id ) {
		global $wpdb;

		$product_id = absint( $product_id );

		if ( ! $product_id ) {
			return 0;
		}

		$cached = wp_cache_get( 'product_group_' . $product_id, self::CACHE_GROUP );

		if ( false !== $cached ) {
			return (int) $cached;
		}

		$table    = Install::table();
		$group_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM {$table} WHERE product_id = %d", $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		wp_cache_set( 'product_group_' . $product_id, $group_id, self::CACHE_GROUP );

		return $group_id;
	}

	/**
	 * Get group IDs for many products at once.
	 *
	 * @param int[] $product_ids Product IDs.
	 * @return array product_id => group_id, only for linked products.
	 */
	public static function get_group_ids( $product_ids ) {
		global $wpdb;

		$product_ids = array_filter( array_map( 'absint', (array) $product_ids ) );

		if ( empty( $product_ids ) ) {
			return [];
		}

		$table        = Install::table();
		$placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT product_id, group_id FROM {$table} WHERE product_id IN ({$placeholders})", $product_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		$map = [];

		foreach ( $rows as $row ) {
			$map[ (int) $row->product_id ] = (int) $row->group_id;
		}

		return $map;
	}

	/**
	 * Load the group IDs of many products into the object cache with one query.
	 *
	 * Used before product loops so each card does not run its own lookup.
	 *
	 * @param int[] $product_ids Product IDs.
	 */
	public static function prime( $product_ids ) {
		$missing = [];

		foreach ( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) as $product_id ) {
			if ( false === wp_cache_get( 'product_group_' . $product_id, self::CACHE_GROUP ) ) {
				$missing[] = $product_id;
			}
		}

		if ( empty( $missing ) ) {
			return;
		}

		$map = self::get_group_ids( $missing );

		foreach ( $missing as $product_id ) {
			wp_cache_set( 'product_group_' . $product_id, isset( $map[ $product_id ] ) ? $map[ $product_id ] : 0, self::CACHE_GROUP );
		}
	}

	/**
	 * Get product IDs of a group, in order.
	 *
	 * @param int $group_id Group ID.
	 * @return int[]
	 */
	public static function get_product_ids( $group_id ) {
		global $wpdb;

		$table = Install::table();
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT product_id FROM {$table} WHERE group_id = %d ORDER BY position ASC", $group_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array_map( 'intval', $ids );
	}

	/**
	 * Replace the members of a group.
	 *
	 * Products that already belong to another group are skipped.
	 *
	 * @param int   $group_id    Group ID.
	 * @param int[] $product_ids Ordered product IDs.
	 * @return int[] The product IDs that were skipped because of a conflict.
	 */
	public static function set_product_ids( $group_id, $product_ids ) {
		global $wpdb;

		$table    = Install::table();
		$group_id = absint( $group_id );
		$old_ids  = self::get_product_ids( $group_id );
		$skipped  = [];

		$wpdb->delete( $table, [ 'group_id' => $group_id ], [ '%d' ] );

		$owners   = self::get_group_ids( $product_ids );
		$position = 0;

		foreach ( array_unique( array_map( 'absint', $product_ids ) ) as $product_id ) {
			if ( ! $product_id ) {
				continue;
			}

			if ( isset( $owners[ $product_id ] ) && $owners[ $product_id ] !== $group_id ) {
				$skipped[] = $product_id;
				continue;
			}

			$wpdb->insert(
				$table,
				[
					'group_id'   => $group_id,
					'product_id' => $product_id,
					'position'   => $position++,
				],
				[ '%d', '%d', '%d' ]
			);
		}

		foreach ( array_unique( array_merge( $old_ids, $product_ids ) ) as $product_id ) {
			wp_cache_delete( 'product_group_' . absint( $product_id ), self::CACHE_GROUP );
		}

		return $skipped;
	}

	/**
	 * Remove all members of a group from the index.
	 *
	 * @param int $group_id Group ID.
	 */
	public static function delete_group( $group_id ) {
		global $wpdb;

		$ids = self::get_product_ids( $group_id );

		$wpdb->delete( Install::table(), [ 'group_id' => absint( $group_id ) ], [ '%d' ] );

		foreach ( $ids as $product_id ) {
			wp_cache_delete( 'product_group_' . $product_id, self::CACHE_GROUP );
		}
	}
}
