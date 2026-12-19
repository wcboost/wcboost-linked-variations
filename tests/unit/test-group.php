<?php
/**
 * Group and index tests.
 *
 * @package WCBoost\LinkedVariations\Tests
 */

namespace WCBoost\LinkedVariations\Tests;

use WCBoost\LinkedVariations\Group;
use WCBoost\LinkedVariations\Store;

/**
 * Group membership tests.
 */
class Test_Group extends Unit_Test_Case {

	/**
	 * Products are stored in order and indexed.
	 */
	public function test_set_product_ids_indexes_products() {
		$a     = $this->create_product( 'A' );
		$b     = $this->create_product( 'B' );
		$group = $this->create_group( [ $b, $a, $b ] );

		$this->assertSame( [ $b, $a ], $group->get_product_ids() );
		$this->assertSame( [ $b, $a ], Store::get_product_ids( $group->get_id() ) );
		$this->assertSame( $group->get_id(), Store::get_group_id( $a ) );
	}

	/**
	 * A product already in another group is skipped.
	 */
	public function test_product_in_another_group_is_skipped() {
		$a      = $this->create_product( 'A' );
		$b      = $this->create_product( 'B' );
		$c      = $this->create_product( 'C' );
		$first  = $this->create_group( [ $a, $b ] );
		$second = $this->create_group( [] );

		$skipped = $second->set_product_ids( [ $b, $c ] );

		$this->assertSame( [ $b ], $skipped );
		$this->assertSame( [ $c ], $second->get_product_ids() );
		$this->assertSame( $first->get_id(), Store::get_group_id( $b ) );
	}

	/**
	 * Attributes are sanitized and unknown display styles fall back to auto.
	 */
	public function test_set_attributes_sanitizes() {
		$group = $this->create_group( [] );

		$group->set_attributes(
			[
				[
					'taxonomy' => 'pa_color',
					'display'  => 'nope',
				],
				[ 'taxonomy' => '' ],
				[
					'taxonomy' => 'pa_size',
					'display'  => 'button',
				],
			]
		);

		$this->assertSame(
			[
				[
					'taxonomy' => 'pa_color',
					'display'  => 'auto',
				],
				[
					'taxonomy' => 'pa_size',
					'display'  => 'button',
				],
			],
			$group->get_attributes()
		);
	}

	/**
	 * Trashing a group frees its products, untrashing links them again.
	 */
	public function test_trash_and_untrash_group() {
		$a     = $this->create_product( 'A' );
		$b     = $this->create_product( 'B' );
		$group = $this->create_group( [ $a, $b ] );

		wp_trash_post( $group->get_id() );
		wp_cache_flush();
		$this->assertSame( 0, Store::get_group_id( $a ) );

		wp_untrash_post( $group->get_id() );
		wp_cache_flush();
		$this->assertSame( $group->get_id(), Store::get_group_id( $a ) );
	}

	/**
	 * Group::get() returns null for other post types.
	 */
	public function test_get_rejects_other_post_types() {
		$post_id = self::factory()->post->create();

		$this->assertNull( Group::get( $post_id ) );
	}
}
