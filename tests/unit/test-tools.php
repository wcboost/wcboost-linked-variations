<?php
/**
 * Index rebuild tests.
 *
 * @package WCBoost\LinkedVariations\Tests
 */

namespace WCBoost\LinkedVariations\Tests;

use WCBoost\LinkedVariations\Install;
use WCBoost\LinkedVariations\Store;
use WCBoost\LinkedVariations\Tools;

/**
 * Rebuilding the product -> group index from group meta.
 */
class Test_Tools extends Unit_Test_Case {

	/**
	 * Empty the index table, as after a reinstall or an import.
	 */
	protected function empty_index() {
		global $wpdb;

		$wpdb->query( 'DELETE FROM ' . Install::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		wp_cache_flush();
	}

	/**
	 * The rebuild fills the index again from the group meta.
	 */
	public function test_rebuild_restores_index() {
		$a     = $this->create_product( 'A' );
		$b     = $this->create_product( 'B' );
		$group = $this->create_group( [ $b, $a ] );

		$this->empty_index();
		$this->assertSame( 0, Store::get_group_id( $a ) );

		$result = Install::rebuild_index();

		$this->assertSame( 1, $result['groups'] );
		$this->assertSame( 2, $result['products'] );
		$this->assertSame( [], $result['skipped'] );
		$this->assertSame( $group->get_id(), Store::get_group_id( $a ) );
		$this->assertSame( [ $b, $a ], Store::get_product_ids( $group->get_id() ) );
		$this->assertSame( [ $b, $a ], $group->get_product_ids() );
	}

	/**
	 * Activation rebuilds the index too.
	 */
	public function test_activation_rebuilds_index() {
		$a     = $this->create_product( 'A' );
		$group = $this->create_group( [ $a ] );

		$this->empty_index();
		Install::activate();

		$this->assertSame( $group->get_id(), Store::get_group_id( $a ) );
	}

	/**
	 * Trashed groups stay out of the index, drafts are kept.
	 */
	public function test_rebuild_skips_trashed_groups() {
		$a       = $this->create_product( 'A' );
		$b       = $this->create_product( 'B' );
		$trashed = $this->create_group( [ $a ] );
		$draft   = $this->create_group( [ $b ], [], 'draft' );

		wp_trash_post( $trashed->get_id() );
		$this->empty_index();

		Install::rebuild_index();

		$this->assertSame( 0, Store::get_group_id( $a ) );
		$this->assertSame( $draft->get_id(), Store::get_group_id( $b ) );
	}

	/**
	 * A product listed in two groups stays in the older one, and deleted products are dropped.
	 */
	public function test_rebuild_handles_conflicts_and_deleted_products() {
		$a      = $this->create_product( 'A' );
		$b      = $this->create_product( 'B' );
		$c      = $this->create_product( 'C' );
		$first  = $this->create_group( [ $a, $b ] );
		$second = $this->create_group( [ $c ] );

		// Simulate an import where both groups list product B and product C is gone.
		wp_delete_post( $c, true );
		update_post_meta( $second->get_id(), '_wcboost_lv_products', [ $b, $c ] );
		$this->empty_index();

		$result = Install::rebuild_index();

		$this->assertSame( [ $b ], $result['skipped'] );
		$this->assertSame( $first->get_id(), Store::get_group_id( $b ) );
		$this->assertSame( [], Store::get_product_ids( $second->get_id() ) );
	}

	/**
	 * Rows of products no longer in any group are removed.
	 */
	public function test_rebuild_removes_stale_rows() {
		global $wpdb;

		$a = $this->create_product( 'A' );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Install::table(),
			[
				'group_id'   => 999999,
				'product_id' => $a,
				'position'   => 0,
			]
		);
		wp_cache_flush();
		$this->assertSame( 999999, Store::get_group_id( $a ) );

		Install::rebuild_index();

		$this->assertSame( 0, Store::get_group_id( $a ) );
	}

	/**
	 * The tool is listed in WooCommerce > Status > Tools and reports what it did.
	 */
	public function test_status_tool() {
		$a = $this->create_product( 'A' );
		$this->create_group( [ $a ] );
		$this->empty_index();

		$tools = apply_filters( 'woocommerce_debug_tools', [] );

		$this->assertArrayHasKey( Tools::REBUILD_TOOL, $tools );
		$this->assertIsCallable( $tools[ Tools::REBUILD_TOOL ]['callback'] );

		$message = call_user_func( $tools[ Tools::REBUILD_TOOL ]['callback'] );

		$this->assertStringContainsString( '1 groups, 1 products', $message );
		$this->assertNotSame( 0, Store::get_group_id( $a ) );
	}

	/**
	 * The WordPress importer's import_end action rebuilds the index.
	 */
	public function test_import_end_rebuilds_index() {
		$a     = $this->create_product( 'A' );
		$group = $this->create_group( [ $a ] );
		$this->empty_index();

		do_action( 'import_end' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		$this->assertSame( $group->get_id(), Store::get_group_id( $a ) );
	}
}
