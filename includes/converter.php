<?php
/**
 * Convert a variable product into linked simple products.
 *
 * Each variation becomes a simple product with its own URL, and the
 * variation attributes become the group's linking attributes. The variable
 * product is set to draft (not deleted, so nothing is lost) and its URL
 * redirects to the matching linked product.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Converter class.
 */
class Converter {

	const META_CONVERTED_TO   = '_wcboost_lv_converted_to';
	const META_REDIRECT_TO    = '_wcboost_lv_redirect_to';
	const META_CONVERTED_FROM = '_wcboost_lv_converted_from';
	const MAX_VARIATIONS      = 100;

	/**
	 * Instance.
	 *
	 * @var Converter
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Converter
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'template_redirect', [ $this, 'redirect_converted' ], 5 );
	}

	/**
	 * Why a product cannot be converted.
	 *
	 * @param \WC_Product $product Product.
	 * @return string Empty when it can.
	 */
	public static function cannot_convert_reason( $product ) {
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return __( 'Only variable products can be converted.', 'wcboost-linked-variations' );
		}

		if ( Store::get_group_id( $product->get_id() ) ) {
			return __( 'Remove the product from its linked group first.', 'wcboost-linked-variations' );
		}

		$converted_to = absint( $product->get_meta( self::META_CONVERTED_TO ) );

		if ( $converted_to && Group::get( $converted_to ) && 'trash' !== get_post_status( $converted_to ) ) {
			return sprintf(
				/* translators: %s: group name */
				__( 'Already converted into the group "%s". Delete that group to convert again.', 'wcboost-linked-variations' ),
				get_the_title( $converted_to )
			);
		}

		$count = count( $product->get_children() );

		if ( ! $count ) {
			return __( 'This product has no variations.', 'wcboost-linked-variations' );
		}

		if ( $count > self::MAX_VARIATIONS ) {
			/* translators: %d: maximum number of variations */
			return sprintf( __( 'Products with more than %d variations cannot be converted in one go.', 'wcboost-linked-variations' ), self::MAX_VARIATIONS );
		}

		return '';
	}

	/**
	 * Convert.
	 *
	 * @param int $product_id Variable product ID.
	 * @return array|\WP_Error { group_id, product_ids, skipped: string[] }
	 */
	public static function convert( $product_id ) {
		$parent = wc_get_product( $product_id );
		$reason = self::cannot_convert_reason( $parent );

		if ( $reason ) {
			return new \WP_Error( 'cannot_convert', $reason );
		}

		// 1. Linking attributes = the variation attributes. Custom (local) ones become global attributes.
		$linking = []; // attribute key (as stored on variations) => [ taxonomy, local options ].
		$kept    = []; // Non-variation attributes copied to every new product.

		foreach ( $parent->get_attributes() as $key => $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}

			if ( ! $attribute->get_variation() ) {
				$kept[ $key ] = $attribute;
				continue;
			}

			if ( $attribute->is_taxonomy() ) {
				$linking[ $key ] = [
					'taxonomy' => $attribute->get_name(),
					'options'  => [],
				];
				continue;
			}

			$taxonomy = Attributes::ensure_attribute( $attribute->get_name() );

			if ( is_wp_error( $taxonomy ) ) {
				return $taxonomy;
			}

			$linking[ $key ] = [
				'taxonomy' => $taxonomy,
				'options'  => $attribute->get_options(),
			];
		}

		if ( empty( $linking ) ) {
			return new \WP_Error( 'no_attributes', __( 'This product has no attributes used for variations.', 'wcboost-linked-variations' ) );
		}

		// 2. One simple product per variation.
		$product_ids = [];
		$skipped     = [];
		$position    = 0;
		$redirect_to = 0;
		$defaults    = $parent->get_default_attributes();

		foreach ( $parent->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );

			if ( ! $variation instanceof \WC_Product_Variation ) {
				continue;
			}

			$terms   = [];
			$names   = [];
			$values  = $variation->get_attributes( 'edit' );
			$matches = true;

			foreach ( $linking as $key => $config ) {
				$value = isset( $values[ $key ] ) ? (string) $values[ $key ] : '';

				if ( '' === $value ) {
					// "Any …" variations cannot become a single product.
					$skipped[] = sprintf(
						/* translators: 1: variation ID, 2: attribute name */
						__( 'Variation #%1$d was skipped: it is set to "Any %2$s".', 'wcboost-linked-variations' ),
						$variation_id,
						wc_attribute_label( $config['taxonomy'] )
					);
					continue 2;
				}

				$term_id = self::resolve_term( $config, $value );

				if ( is_wp_error( $term_id ) ) {
					/* translators: 1: variation ID, 2: error */
					$skipped[] = sprintf( __( 'Variation #%1$d was skipped: %2$s', 'wcboost-linked-variations' ), $variation_id, $term_id->get_error_message() );
					continue 2;
				}

				$term                          = get_term( $term_id, $config['taxonomy'] );
				$terms[ $config['taxonomy'] ] = $term_id;
				$names[]                       = $term ? $term->name : $value;

				$default = isset( $defaults[ $key ] ) ? (string) $defaults[ $key ] : '';

				if ( $default !== $value && ( ! $term || $default !== $term->slug ) ) {
					$matches = false;
				}
			}

			$new_id = self::create_product( $parent, $variation, $kept, $terms, $names, $position++ );

			if ( is_wp_error( $new_id ) ) {
				/* translators: 1: variation ID, 2: error */
				$skipped[] = sprintf( __( 'Variation #%1$d was skipped: %2$s', 'wcboost-linked-variations' ), $variation_id, $new_id->get_error_message() );
				continue;
			}

			$product_ids[] = $new_id;

			if ( $matches && ! $redirect_to ) {
				$redirect_to = $new_id;
			}
		}

		if ( count( $product_ids ) < 2 ) {
			foreach ( $product_ids as $new_id ) {
				self::undo_product( $new_id );
			}

			return new \WP_Error( 'too_few', __( 'Fewer than two variations could be converted, so nothing was changed.', 'wcboost-linked-variations' ) . ' ' . implode( ' ', $skipped ) );
		}

		// 3. The group.
		$group_id = wp_insert_post(
			[
				'post_type'   => Post_Type::POST_TYPE,
				'post_title'  => $parent->get_name(),
				'post_status' => 'publish' === $parent->get_status() ? 'publish' : 'draft',
			],
			true
		);

		if ( is_wp_error( $group_id ) ) {
			foreach ( $product_ids as $new_id ) {
				self::undo_product( $new_id );
			}

			return $group_id;
		}

		$group = Group::get( $group_id );
		$group->set_attributes(
			array_values(
				array_map(
					function ( $config ) {
						return [
							'taxonomy' => $config['taxonomy'],
							'display'  => 'auto',
						];
					},
					$linking
				)
			)
		);
		$group->set_product_ids( $product_ids );

		// 4. Retire the variable product, keeping it (and its variations) as a draft.
		$redirect_to = $redirect_to ? $redirect_to : $product_ids[0];

		update_post_meta( $parent->get_id(), self::META_CONVERTED_TO, $group_id );
		update_post_meta( $parent->get_id(), self::META_REDIRECT_TO, $redirect_to );

		$parent->set_status( 'draft' );
		$parent->save();

		do_action( 'wcboost_linked_variations_converted', $group_id, $product_ids, $parent );

		return [
			'group_id'    => $group_id,
			'product_ids' => $product_ids,
			'skipped'     => $skipped,
		];
	}

	/**
	 * Term ID for a variation's attribute value.
	 *
	 * @param array  $config Attribute config: taxonomy, options (local attribute options).
	 * @param string $value  Stored value: a term slug for global attributes, a name for local ones.
	 * @return int|\WP_Error
	 */
	protected static function resolve_term( $config, $value ) {
		if ( empty( $config['options'] ) ) {
			$term = get_term_by( 'slug', $value, $config['taxonomy'] );

			return $term ? (int) $term->term_id : new \WP_Error( 'missing_term', __( 'unknown attribute term.', 'wcboost-linked-variations' ) );
		}

		// Local attributes store sanitized values on variations; find the original option text.
		$name = $value;

		foreach ( $config['options'] as $option ) {
			if ( sanitize_title( $option ) === sanitize_title( $value ) ) {
				$name = $option;
				break;
			}
		}

		return Attributes::ensure_term( $config['taxonomy'], $name );
	}

	/**
	 * Create a simple product from a variation.
	 *
	 * @param \WC_Product_Variable  $parent    Variable product.
	 * @param \WC_Product_Variation $variation Variation.
	 * @param array                 $kept      Non-variation attributes of the parent.
	 * @param array                 $terms     taxonomy => term ID.
	 * @param string[]              $names     Term names, for the product name.
	 * @param int                   $position  Menu order.
	 * @return int|\WP_Error
	 */
	protected static function create_product( $parent, $variation, $kept, $terms, $names, $position ) {
		$product = new \WC_Product_Simple();
		$sku     = $variation->get_sku( 'edit' );
		$gtin    = method_exists( $variation, 'get_global_unique_id' ) ? $variation->get_global_unique_id( 'edit' ) : '';

		// SKUs and GTINs are unique: free the variation's before giving them to the new product.
		if ( $sku || $gtin ) {
			$variation->set_props(
				[
					'sku'              => '',
					'global_unique_id' => '',
				]
			);
			$variation->save();
		}

		$result = $product->set_props(
			[
				/* translators: 1: product name, 2: attribute values */
				'name'               => sprintf( _x( '%1$s - %2$s', 'converted product name', 'wcboost-linked-variations' ), $parent->get_name(), implode( ', ', $names ) ),
				'status'             => $parent->get_status(),
				'catalog_visibility' => $parent->get_catalog_visibility(),
				'featured'           => false,
				'description'        => $parent->get_description( 'edit' ),
				'short_description'  => $variation->get_description( 'edit' ) ? $variation->get_description( 'edit' ) : $parent->get_short_description( 'edit' ),
				'sku'                => $sku,
				'global_unique_id'   => $gtin,
				'regular_price'      => $variation->get_regular_price( 'edit' ),
				'sale_price'         => $variation->get_sale_price( 'edit' ),
				'date_on_sale_from'  => $variation->get_date_on_sale_from( 'edit' ),
				'date_on_sale_to'    => $variation->get_date_on_sale_to( 'edit' ),
				'tax_status'         => $parent->get_tax_status( 'edit' ),
				'tax_class'          => $variation->get_tax_class(),
				'manage_stock'       => true === $variation->get_manage_stock(),
				'stock_quantity'     => true === $variation->get_manage_stock() ? $variation->get_stock_quantity( 'edit' ) : null,
				'stock_status'       => $variation->get_stock_status( 'edit' ),
				'backorders'         => $variation->get_backorders(),
				'low_stock_amount'   => $variation->get_low_stock_amount( 'edit' ),
				'sold_individually'  => $parent->get_sold_individually( 'edit' ),
				'weight'             => $variation->get_weight(),
				'length'             => $variation->get_length(),
				'width'              => $variation->get_width(),
				'height'             => $variation->get_height(),
				'shipping_class_id'  => $variation->get_shipping_class_id(),
				'virtual'            => $variation->get_virtual( 'edit' ),
				'downloadable'       => $variation->get_downloadable( 'edit' ),
				'downloads'          => $variation->get_downloads( 'edit' ),
				'download_limit'     => $variation->get_download_limit( 'edit' ),
				'download_expiry'    => $variation->get_download_expiry( 'edit' ),
				'image_id'           => $variation->get_image_id(),
				'gallery_image_ids'  => $parent->get_gallery_image_ids( 'edit' ),
				'category_ids'       => $parent->get_category_ids( 'edit' ),
				'tag_ids'            => $parent->get_tag_ids( 'edit' ),
				'upsell_ids'         => $parent->get_upsell_ids( 'edit' ),
				'cross_sell_ids'     => $parent->get_cross_sell_ids( 'edit' ),
				'purchase_note'      => $variation->get_purchase_note( 'edit' ) ? $variation->get_purchase_note( 'edit' ) : $parent->get_purchase_note( 'edit' ),
				'reviews_allowed'    => $parent->get_reviews_allowed( 'edit' ),
				'menu_order'         => $parent->get_menu_order( 'edit' ) + $position,
			]
		);

		// set_props() collects invalid values instead of throwing; give the identifiers back and stop.
		if ( is_wp_error( $result ) ) {
			self::restore_identifiers( $variation, $sku, $gtin );

			return $result;
		}

		// Attributes: the parent's other attributes, plus one term per linking attribute.
		$attributes = [];
		$index      = 0;

		foreach ( $kept as $key => $attribute ) {
			$copy = clone $attribute;
			$copy->set_variation( false );
			$copy->set_position( $index++ );
			$attributes[ $key ] = $copy;
		}

		foreach ( $terms as $taxonomy => $term_id ) {
			$attribute = new \WC_Product_Attribute();
			$attribute->set_id( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
			$attribute->set_name( $taxonomy );
			$attribute->set_options( [ $term_id ] );
			$attribute->set_visible( true );
			$attribute->set_variation( false );
			$attribute->set_position( $index++ );
			$attributes[ sanitize_title( $taxonomy ) ] = $attribute;
		}

		$product->set_attributes( $attributes );
		$product->update_meta_data( self::META_CONVERTED_FROM, $variation->get_id() );

		$product = apply_filters( 'wcboost_linked_variations_converted_product', $product, $variation, $parent );
		$new_id  = $product->save();

		if ( ! $new_id ) {
			self::restore_identifiers( $variation, $sku, $gtin );

			return new \WP_Error( 'save_failed', __( 'the product could not be saved.', 'wcboost-linked-variations' ) );
		}

		return $new_id;
	}

	/**
	 * Delete a product created by a conversion that was rolled back, and give
	 * its SKU and GTIN back to the variation it came from.
	 *
	 * @param int $product_id Product created by create_product().
	 */
	protected static function undo_product( $product_id ) {
		$product   = wc_get_product( $product_id );
		$variation = $product ? wc_get_product( absint( $product->get_meta( self::META_CONVERTED_FROM ) ) ) : null;
		$sku       = $product ? $product->get_sku( 'edit' ) : '';
		$gtin      = $product && method_exists( $product, 'get_global_unique_id' ) ? $product->get_global_unique_id( 'edit' ) : '';

		wp_delete_post( $product_id, true );

		if ( $variation instanceof \WC_Product_Variation ) {
			self::restore_identifiers( $variation, $sku, $gtin );
		}
	}

	/**
	 * Give a variation its SKU and GTIN back.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @param string                $sku       SKU.
	 * @param string                $gtin      GTIN.
	 */
	protected static function restore_identifiers( $variation, $sku, $gtin ) {
		if ( ! $sku && ! $gtin ) {
			return;
		}

		$variation->set_props(
			[
				'sku'              => $sku,
				'global_unique_id' => $gtin,
			]
		);
		$variation->save();
	}

	/**
	 * Send visitors of a converted (now draft) variable product to the matching linked product.
	 */
	public function redirect_converted() {
		if ( ! is_404() ) {
			return;
		}

		$slug = get_query_var( 'product' );

		if ( ! $slug && 'product' === get_query_var( 'post_type' ) ) {
			$slug = get_query_var( 'name' );
		}

		if ( ! $slug || ! is_string( $slug ) ) {
			return;
		}

		$post = get_page_by_path( $slug, OBJECT, 'product' );

		if ( ! $post || 'publish' === $post->post_status ) {
			return;
		}

		$target = absint( get_post_meta( $post->ID, self::META_REDIRECT_TO, true ) );

		if ( ! $target || 'publish' !== get_post_status( $target ) ) {
			return;
		}

		wp_safe_redirect( get_permalink( $target ), 301, 'WCBoost Linked Variations' );
		exit;
	}
}
