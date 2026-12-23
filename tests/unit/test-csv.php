<?php
/**
 * CSV import and export column tests.
 *
 * @package WCBoost\LinkedVariations\Tests
 */

namespace WCBoost\LinkedVariations\Tests;

use WCBoost\LinkedVariations\Compatibility\CSV;
use WCBoost\LinkedVariations\Group;
use WCBoost\LinkedVariations\Store;

/**
 * CSV tests.
 */
class Test_CSV extends Unit_Test_Case {

	/**
	 * Run the import hook for one product row.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $group      Group cell.
	 * @param string $attributes Attributes cell.
	 */
	protected function import_row( $product_id, $group, $attributes = '' ) {
		CSV::instance()->import(
			wc_get_product( $product_id ),
			[
				CSV::COLUMN_GROUP      => $group,
				CSV::COLUMN_ATTRIBUTES => $attributes,
			]
		);
	}

	/**
	 * Rows with the same group name end up in one new group, which exports back the same values.
	 */
	public function test_import_creates_group_and_exports_it() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->create_attribute( 'color', [ 'Red', 'Blue' ] );

		$a    = $this->create_product( 'A' );
		$b    = $this->create_product( 'B' );
		$name = 'CSV phones ' . wp_generate_password( 6, false );

		$this->import_row( $a, $name, 'Color' );
		$this->import_row( $b, $name, 'Color' );

		$group_id = Store::get_group_id( $a );
		$group    = Group::get( $group_id );

		$this->assertNotNull( $group );
		$this->assertSame( $name, $group->get_name() );
		$this->assertSame( [ 'pa_color' ], $group->get_taxonomies() );
		$this->assertSame( [ $a, $b ], $group->get_product_ids() );

		$csv = CSV::instance();
		$this->assertSame( $name, $csv->export_group( '', wc_get_product( $b ) ) );
		$this->assertSame( 'Color', $csv->export_attributes( '', wc_get_product( $b ) ) );
		$this->assertSame( '', $csv->export_group( '', wc_get_product( $this->create_product( 'Alone' ) ) ) );
	}

	/**
	 * A row naming another group moves the product; an empty cell leaves it alone.
	 */
	public function test_import_moves_product_between_groups() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$a     = $this->create_product( 'A' );
		$b     = $this->create_product( 'B' );
		$first = $this->create_group( [ $a, $b ] );
		$other = $this->create_group( [] );

		$this->import_row( $a, '#' . $other->get_id() );
		$this->import_row( $b, '' );

		$this->assertSame( $other->get_id(), Store::get_group_id( $a ) );
		$this->assertSame( [ $b ], $first->get_product_ids() );
		$this->assertSame( $first->get_id(), Store::get_group_id( $b ) );
	}

	/**
	 * Users who cannot publish products do not create groups from a file.
	 */
	public function test_import_needs_publish_capability_to_create_groups() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$a = $this->create_product( 'A' );

		$this->import_row( $a, 'Not allowed ' . wp_generate_password( 6, false ) );

		$this->assertSame( 0, Store::get_group_id( $a ) );
	}
}
