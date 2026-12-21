<?php
/**
 * Test data for the end-to-end tests. Run with: wp eval-file tests/e2e/setup.php
 *
 * Creates a "Color" attribute, two products (red and blue) and a published
 * group linking them.
 *
 * @package WCBoost\LinkedVariations\Tests
 */

use WCBoost\LinkedVariations\Group;
use WCBoost\LinkedVariations\Post_Type;

$wcboost_lv_taxonomy = 'pa_color';

if ( ! wc_attribute_taxonomy_id_by_name( $wcboost_lv_taxonomy ) ) {
	wc_create_attribute(
		[
			'name' => 'Color',
			'slug' => 'color',
		]
	);
}

if ( ! taxonomy_exists( $wcboost_lv_taxonomy ) ) {
	register_taxonomy( $wcboost_lv_taxonomy, [ 'product' ], [ 'hierarchical' => false ] );
}

$wcboost_lv_products = [];

foreach ( [ 'Red', 'Blue' ] as $wcboost_lv_color ) {
	$wcboost_lv_term = term_exists( $wcboost_lv_color, $wcboost_lv_taxonomy );
	$wcboost_lv_term = $wcboost_lv_term ? $wcboost_lv_term : wp_insert_term( $wcboost_lv_color, $wcboost_lv_taxonomy );

	$wcboost_lv_attribute = new WC_Product_Attribute();
	$wcboost_lv_attribute->set_id( wc_attribute_taxonomy_id_by_name( $wcboost_lv_taxonomy ) );
	$wcboost_lv_attribute->set_name( $wcboost_lv_taxonomy );
	$wcboost_lv_attribute->set_options( [ (int) $wcboost_lv_term['term_id'] ] );
	$wcboost_lv_attribute->set_visible( true );

	$wcboost_lv_product = new WC_Product_Simple();
	$wcboost_lv_product->set_name( 'E2E Shirt ' . $wcboost_lv_color );
	$wcboost_lv_product->set_slug( 'e2e-shirt-' . strtolower( $wcboost_lv_color ) );
	$wcboost_lv_product->set_status( 'publish' );
	$wcboost_lv_product->set_regular_price( '20' );
	$wcboost_lv_product->set_attributes( [ $wcboost_lv_attribute ] );
	$wcboost_lv_id = $wcboost_lv_product->save();

	wp_set_object_terms( $wcboost_lv_id, [ (int) $wcboost_lv_term['term_id'] ], $wcboost_lv_taxonomy );

	$wcboost_lv_products[] = $wcboost_lv_id;
}

$wcboost_lv_group_id = wp_insert_post(
	[
		'post_type'   => Post_Type::POST_TYPE,
		'post_status' => 'publish',
		'post_title'  => 'E2E Shirts',
	]
);

$wcboost_lv_group = Group::get( $wcboost_lv_group_id );
$wcboost_lv_group->set_attributes( [ [ 'taxonomy' => $wcboost_lv_taxonomy ] ] );
$wcboost_lv_group->set_product_ids( $wcboost_lv_products );

WP_CLI::success( 'Created group ' . $wcboost_lv_group_id . ' with products ' . implode( ', ', $wcboost_lv_products ) );
