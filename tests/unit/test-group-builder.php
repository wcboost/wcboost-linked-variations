<?php
/**
 * Group builder save tests.
 *
 * @package WCBoost\LinkedVariations\Tests
 */

namespace WCBoost\LinkedVariations\Tests;

use WCBoost\LinkedVariations\Admin\Group_Builder;
use WCBoost\LinkedVariations\Attributes;
use WCBoost\LinkedVariations\Plugin;
use WCBoost\LinkedVariations\Store;

/**
 * Saving the one-screen builder: attributes, terms, product list, permissions.
 */
class Test_Group_Builder extends Unit_Test_Case {

	/**
	 * The admin classes load only in wp-admin; load them for these tests.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once Plugin::path( 'includes/admin/validator.php' );
		require_once Plugin::path( 'includes/admin/admin.php' );
		require_once Plugin::path( 'includes/admin/group-builder.php' );
	}

	/**
	 * Log in a user with a role.
	 *
	 * @param string $role Role.
	 * @return \WP_User
	 */
	protected function log_in( $role ) {
		$user = self::factory()->user->create_and_get( [ 'role' => $role ] );
		wp_set_current_user( $user->ID );

		return $user;
	}

	/**
	 * Notice messages of one type.
	 *
	 * @param array[] $notices [ type, message ] pairs.
	 * @param string  $type    Notice type.
	 * @return string[]
	 */
	protected function messages( $notices, $type ) {
		return array_values(
			array_map(
				function ( $notice ) {
					return $notice[1];
				},
				array_filter(
					$notices,
					function ( $notice ) use ( $type ) {
						return $type === $notice[0];
					}
				)
			)
		);
	}

	/**
	 * Saving writes existing and new terms to the products and saves the product list.
	 */
	public function test_save_writes_terms_and_products() {
		$this->log_in( 'administrator' );
		$this->create_attribute( 'color', [ 'Red' ] );

		$a     = $this->create_product( 'Phone Red' );
		$b     = $this->create_product( 'Phone Blue' );
		$group = $this->create_group( [] );

		$notices = Group_Builder::instance()->save_group(
			$group->get_id(),
			[
				'attributes' => [
					[
						'taxonomy' => 'pa_color',
						'label'    => 'Color',
						'display'  => 'button',
					],
				],
				'products'   => [
					[
						'id'     => $a,
						'values' => [ 'red' ],
					],
					[
						'id'     => $b,
						'values' => [ 'Blue' ],
					],
				],
			]
		);

		$this->assertSame( [], $this->messages( $notices, 'error' ) );
		$this->assertSame(
			[
				[
					'taxonomy' => 'pa_color',
					'display'  => 'button',
				],
			],
			$group->get_attributes()
		);
		$this->assertSame( [ $a, $b ], $group->get_product_ids() );
		$this->assertSame( $group->get_id(), Store::get_group_id( $b ) );

		// "red" reuses the existing "Red" term, "Blue" is created.
		$this->assertSame( 'Red', wc_get_product( $a )->get_attribute( 'pa_color' ) );
		$this->assertSame( 'Blue', wc_get_product( $b )->get_attribute( 'pa_color' ) );
		$this->assertTrue( has_term( 'Blue', 'pa_color', $b ) );
	}

	/**
	 * A typed attribute name that does not exist yet becomes a global attribute.
	 */
	public function test_save_creates_new_attribute() {
		$this->log_in( 'administrator' );

		$a     = $this->create_product( 'Cup Steel' );
		$b     = $this->create_product( 'Cup Glass' );
		$group = $this->create_group( [] );

		Group_Builder::instance()->save_group(
			$group->get_id(),
			[
				'attributes' => [ [ 'label' => 'Material' ] ],
				'products'   => [
					[
						'id'     => $a,
						'values' => [ 'Steel' ],
					],
					[
						'id'     => $b,
						'values' => [ 'Glass' ],
					],
				],
			]
		);

		$taxonomies = $group->get_taxonomies();

		$this->assertCount( 1, $taxonomies );
		$this->assertTrue( taxonomy_is_product_attribute( $taxonomies[0] ) );
		$this->assertSame( 'Steel', wc_get_product( $a )->get_attribute( $taxonomies[0] ) );
	}

	/**
	 * A product that belongs to another group is reported and not added.
	 */
	public function test_save_skips_products_of_other_groups() {
		$this->log_in( 'administrator' );
		$terms = $this->create_attribute( 'color', [ 'Red', 'Blue' ] );

		$a     = $this->create_product( 'A', [ 'pa_color' => $terms['Red'] ] );
		$b     = $this->create_product( 'B', [ 'pa_color' => $terms['Blue'] ] );
		$other = $this->create_group( [ $b ] );
		$group = $this->create_group( [] );

		$notices = Group_Builder::instance()->save_group(
			$group->get_id(),
			[
				'attributes' => [ [ 'taxonomy' => 'pa_color' ] ],
				'products'   => [
					[
						'id'     => $a,
						'values' => [ 'Red' ],
					],
					[
						'id'     => $b,
						'values' => [ 'Blue' ],
					],
				],
			]
		);

		$this->assertSame( [ $a ], $group->get_product_ids() );
		$this->assertSame( $other->get_id(), Store::get_group_id( $b ) );
		$this->assertNotEmpty( $this->messages( $notices, 'error' ) );
	}

	/**
	 * Users who cannot manage product terms cannot create attributes or terms through the builder.
	 */
	public function test_save_respects_term_capability() {
		$user = $this->log_in( 'shop_manager' );
		$user->add_cap( 'manage_product_terms', false );
		wp_set_current_user( $user->ID );
		$this->create_attribute( 'color', [ 'Red' ] );

		$a     = $this->create_product( 'A' );
		$b     = $this->create_product( 'B' );
		$group = $this->create_group( [] );

		$this->assertFalse( current_user_can( 'manage_product_terms' ) );

		$notices = Group_Builder::instance()->save_group(
			$group->get_id(),
			[
				'attributes' => [
					[ 'taxonomy' => 'pa_color' ],
					[ 'label' => 'Finish' ],
				],
				'products'   => [
					[
						'id'     => $a,
						'values' => [ 'Red', 'Matte' ],
					],
					[
						'id'     => $b,
						'values' => [ 'Purple', 'Gloss' ],
					],
				],
			]
		);

		$this->assertCount( 2, $this->messages( $notices, 'error' ) );
		$this->assertSame( [ 'pa_color' ], $group->get_taxonomies() );
		$this->assertSame( 'Red', wc_get_product( $a )->get_attribute( 'pa_color' ) );
		$this->assertEmpty( term_exists( 'Purple', 'pa_color' ) );
		$this->assertSame( '', Attributes::find_by_label( 'Finish' ) );
	}
}
