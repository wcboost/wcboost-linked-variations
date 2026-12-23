<?php
/**
 * Base test case for the plugin.
 *
 * @package WCBoost\LinkedVariations\Tests
 */

namespace WCBoost\LinkedVariations\Tests;

use WCBoost\LinkedVariations\Group;
use WCBoost\LinkedVariations\Post_Type;

/**
 * Shared helpers for plugin tests.
 */
abstract class Unit_Test_Case extends \WP_UnitTestCase {

	/**
	 * Create a published simple product.
	 *
	 * @param string $name  Product name.
	 * @param array  $terms Attribute taxonomy => term ID.
	 * @return int Product ID.
	 */
	protected function create_product( $name, $terms = [] ) {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_regular_price( '10' );

		$attributes = [];

		foreach ( $terms as $taxonomy => $term_id ) {
			$attribute = new \WC_Product_Attribute();
			$attribute->set_id( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
			$attribute->set_name( $taxonomy );
			$attribute->set_options( [ $term_id ] );
			$attribute->set_visible( true );
			$attributes[] = $attribute;
		}

		$product->set_attributes( $attributes );
		$product_id = $product->save();

		foreach ( $terms as $taxonomy => $term_id ) {
			wp_set_object_terms( $product_id, [ (int) $term_id ], $taxonomy );
		}

		return $product_id;
	}

	/**
	 * Create a global attribute taxonomy with terms.
	 *
	 * @param string   $name  Attribute name, such as "color".
	 * @param string[] $terms Term names.
	 * @return array Term name => term ID.
	 */
	protected function create_attribute( $name, $terms ) {
		$taxonomy = wc_attribute_taxonomy_name( $name );

		if ( ! wc_attribute_taxonomy_id_by_name( $taxonomy ) ) {
			// An earlier test may have registered the taxonomy; its attribute row was rolled back since.
			if ( taxonomy_exists( $taxonomy ) ) {
				unregister_taxonomy( $taxonomy );
			}

			wc_create_attribute(
				[
					'name' => ucfirst( $name ),
					'slug' => $name,
				]
			);
		}

		if ( ! taxonomy_exists( $taxonomy ) ) {
			register_taxonomy( $taxonomy, [ 'product' ], [ 'hierarchical' => false ] );
		}

		// taxonomy_is_product_attribute() reads this list, which WooCommerce fills on init.
		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			if ( $attribute->attribute_name === $name ) {
				$GLOBALS['wc_product_attributes'][ $taxonomy ] = $attribute; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}

		$ids = [];

		foreach ( $terms as $term ) {
			$existing     = term_exists( $term, $taxonomy );
			$result       = $existing ? $existing : wp_insert_term( $term, $taxonomy );
			$ids[ $term ] = (int) $result['term_id'];
		}

		return $ids;
	}

	/**
	 * Create a linked variations group.
	 *
	 * @param int[]    $product_ids Ordered product IDs.
	 * @param string[] $taxonomies  Linking attribute taxonomies.
	 * @param string   $status      Post status.
	 * @return Group
	 */
	protected function create_group( $product_ids, $taxonomies = [], $status = 'publish' ) {
		$group_id = self::factory()->post->create(
			[
				'post_type'   => Post_Type::POST_TYPE,
				'post_status' => $status,
				'post_title'  => 'Test group',
			]
		);

		$group = Group::get( $group_id );
		$group->set_attributes(
			array_map(
				function ( $taxonomy ) {
					return [ 'taxonomy' => $taxonomy ];
				},
				$taxonomies
			)
		);
		$group->set_product_ids( $product_ids );

		return $group;
	}
}
