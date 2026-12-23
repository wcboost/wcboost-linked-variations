<?php
/**
 * Variable product conversion tests.
 *
 * @package WCBoost\LinkedVariations\Tests
 */

namespace WCBoost\LinkedVariations\Tests;

use WCBoost\LinkedVariations\Converter;
use WCBoost\LinkedVariations\Group;
use WCBoost\LinkedVariations\Store;

/**
 * Converter tests.
 */
class Test_Converter extends Unit_Test_Case {

	/**
	 * Create a published variable product with one variation per size.
	 *
	 * @param array $variations Size slug (empty for "Any size") => regular price.
	 * @return int Variable product ID.
	 */
	protected function create_variable_product( $variations ) {
		$terms = $this->create_attribute( 'size', [ 'S', 'M', 'L' ] );

		$attribute = new \WC_Product_Attribute();
		$attribute->set_id( wc_attribute_taxonomy_id_by_name( 'pa_size' ) );
		$attribute->set_name( 'pa_size' );
		$attribute->set_options( array_values( $terms ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$product = new \WC_Product_Variable();
		$product->set_name( 'Shirt' );
		$product->set_status( 'publish' );
		$product->set_attributes( [ $attribute ] );
		$product->set_default_attributes( [ 'pa_size' => 'm' ] );
		$parent_id = $product->save();

		wp_set_object_terms( $parent_id, array_values( $terms ), 'pa_size' );

		foreach ( $variations as $slug => $price ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $parent_id );
			$variation->set_attributes( [ 'pa_size' => $slug ] );
			$variation->set_regular_price( $price );
			$variation->set_sku( 'SHIRT-' . ( $slug ? strtoupper( $slug ) : 'ANY' ) );
			$variation->save();
		}

		\WC_Product_Variable::sync( $parent_id );

		return $parent_id;
	}

	/**
	 * Each variation becomes a linked simple product; the variable product becomes a redirecting draft.
	 */
	public function test_convert_variable_product() {
		$parent_id = $this->create_variable_product(
			[
				's' => '10',
				'm' => '12',
				'l' => '14',
			]
		);

		$result = Converter::convert( $parent_id );

		$this->assertIsArray( $result );
		$this->assertCount( 3, $result['product_ids'] );
		$this->assertSame( [], $result['skipped'] );

		$group = Group::get( $result['group_id'] );
		$this->assertSame( 'publish', get_post_status( $group->get_id() ) );
		$this->assertSame( [ 'pa_size' ], $group->get_taxonomies() );
		$this->assertSame( $result['product_ids'], $group->get_product_ids() );

		list( $small, $medium ) = array_map( 'wc_get_product', $result['product_ids'] );

		$this->assertSame( 'simple', $small->get_type() );
		$this->assertSame( '10', $small->get_regular_price() );
		$this->assertSame( 'SHIRT-S', $small->get_sku() );
		$this->assertSame( 'S', $small->get_attribute( 'pa_size' ) );
		$this->assertSame( $group->get_id(), Store::get_group_id( $small->get_id() ) );

		$parent = wc_get_product( $parent_id );
		$this->assertSame( 'draft', $parent->get_status() );
		$this->assertSame( $group->get_id(), (int) $parent->get_meta( Converter::META_CONVERTED_TO ) );

		// The old URL redirects to the product matching the default attributes (M).
		$this->assertSame( $medium->get_id(), (int) $parent->get_meta( Converter::META_REDIRECT_TO ) );

		// A second conversion is refused.
		$this->assertNotSame( '', Converter::cannot_convert_reason( $parent ) );
	}

	/**
	 * When fewer than two products can be made, nothing changes and the variations keep their SKUs.
	 */
	public function test_failed_conversion_changes_nothing() {
		$parent_id = $this->create_variable_product(
			[
				's' => '10',
				''  => '11',
			]
		);

		$result = Converter::convert( $parent_id );

		$this->assertWPError( $result );
		$this->assertSame( 'too_few', $result->get_error_code() );

		$parent = wc_get_product( $parent_id );
		$this->assertSame( 'publish', $parent->get_status() );
		$this->assertSame( '', (string) $parent->get_meta( Converter::META_CONVERTED_TO ) );

		$skus = array_map(
			function ( $variation_id ) {
				return wc_get_product( $variation_id )->get_sku();
			},
			$parent->get_children()
		);
		sort( $skus );

		$this->assertSame( [ 'SHIRT-ANY', 'SHIRT-S' ], $skus );
		$this->assertSame( 'product_variation', get_post_type( wc_get_product_id_by_sku( 'SHIRT-S' ) ) );
	}

	/**
	 * When the group cannot be created, the new products are removed and SKUs and GTINs go back.
	 */
	public function test_failed_group_changes_nothing() {
		$parent_id    = $this->create_variable_product(
			[
				's' => '10',
				'm' => '12',
			]
		);
		$variation_id = wc_get_product( $parent_id )->get_children()[0];
		$variation    = wc_get_product( $variation_id );
		$has_gtin     = method_exists( $variation, 'set_global_unique_id' );
		$sku          = $variation->get_sku();

		if ( $has_gtin ) {
			$variation->set_global_unique_id( '4006381333931' );
			$variation->save();
		}

		$before = wp_count_posts( 'product' )->publish;
		$refuse = function ( $maybe_empty, $postarr ) {
			return 'wcboost_lv_group' === $postarr['post_type'] ? true : $maybe_empty;
		};

		add_filter( 'wp_insert_post_empty_content', $refuse, 10, 2 );
		$result = Converter::convert( $parent_id );
		remove_filter( 'wp_insert_post_empty_content', $refuse, 10 );

		$this->assertWPError( $result );
		$this->assertSame( $before, wp_count_posts( 'product' )->publish );
		$this->assertSame( $sku, wc_get_product( $variation_id )->get_sku() );

		if ( $has_gtin ) {
			$this->assertSame( '4006381333931', wc_get_product( $variation_id )->get_global_unique_id() );
		}
	}

	/**
	 * Simple products cannot be converted.
	 */
	public function test_simple_product_cannot_be_converted() {
		$product_id = $this->create_product( 'Plain' );

		$this->assertWPError( Converter::convert( $product_id ) );
	}
}
