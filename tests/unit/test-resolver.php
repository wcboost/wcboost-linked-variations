<?php
/**
 * Selector data tests.
 *
 * @package WCBoost\LinkedVariations\Tests
 */

namespace WCBoost\LinkedVariations\Tests;

use WCBoost\LinkedVariations\Resolver;

/**
 * Resolver tests.
 */
class Test_Resolver extends Unit_Test_Case {

	/**
	 * Each option links to the product that has that term.
	 */
	public function test_resolve_links_products_by_term() {
		$colors = $this->create_attribute( 'color', [ 'Red', 'Blue' ] );
		$red    = $this->create_product( 'Shirt red', [ 'pa_color' => $colors['Red'] ] );
		$blue   = $this->create_product( 'Shirt blue', [ 'pa_color' => $colors['Blue'] ] );
		$group  = $this->create_group( [ $red, $blue ], [ 'pa_color' ] );

		$data = Resolver::resolve( $red );

		$this->assertIsArray( $data );
		$this->assertSame( $group->get_id(), $data['group_id'] );
		$this->assertCount( 1, $data['attributes'] );

		$options = [];
		foreach ( $data['attributes'][0]['options'] as $option ) {
			$options[ $option['term']['name'] ] = $option;
		}

		$this->assertSame( 'current', $options['Red']['status'] );
		$this->assertSame( 'exact', $options['Blue']['status'] );
		$this->assertSame( $blue, $options['Blue']['product_id'] );
		$this->assertSame( get_permalink( $blue ), $options['Blue']['url'] );
	}

	/**
	 * Draft groups and products outside a group have no selector.
	 */
	public function test_resolve_returns_null_without_active_group() {
		$colors = $this->create_attribute( 'color', [ 'Red', 'Blue' ] );
		$red    = $this->create_product( 'Shirt red', [ 'pa_color' => $colors['Red'] ] );
		$blue   = $this->create_product( 'Shirt blue', [ 'pa_color' => $colors['Blue'] ] );
		$alone  = $this->create_product( 'Alone' );

		$this->create_group( [ $red, $blue ], [ 'pa_color' ], 'draft' );

		$this->assertNull( Resolver::resolve( $red ) );
		$this->assertNull( Resolver::resolve( $alone ) );
	}
}
