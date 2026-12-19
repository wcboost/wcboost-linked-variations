<?php
/**
 * Plugin loading and install tests.
 *
 * @package WCBoost\LinkedVariations\Tests
 */

namespace WCBoost\LinkedVariations\Tests;

use WCBoost\LinkedVariations\Install;
use WCBoost\LinkedVariations\Plugin;
use WCBoost\LinkedVariations\Post_Type;

/**
 * Plugin bootstrap tests.
 */
class Test_Plugin extends Unit_Test_Case {

	/**
	 * The plugin boots once WooCommerce is loaded.
	 */
	public function test_plugin_is_loaded() {
		$this->assertTrue( defined( 'WCBOOST_LINKED_VARIATIONS_VERSION' ) );
		$this->assertInstanceOf( Plugin::class, Plugin::instance() );
	}

	/**
	 * The group post type is registered.
	 */
	public function test_post_type_is_registered() {
		$this->assertTrue( post_type_exists( Post_Type::POST_TYPE ) );
	}

	/**
	 * Activation creates the membership table and stores the DB version.
	 */
	public function test_install_creates_table() {
		global $wpdb;

		Install::activate();

		$table = Install::table();

		$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( Install::DB_VERSION, get_option( Install::DB_VERSION_OPTION ) );
	}
}
