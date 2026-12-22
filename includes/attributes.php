<?php
/**
 * Global attribute helpers: create attributes and terms, write them to products.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Attributes class.
 */
class Attributes {

	/**
	 * All global attributes for the admin UI.
	 *
	 * @return array[] taxonomy, label, type.
	 */
	public static function get_all() {
		$list = [];

		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$taxonomy = wc_attribute_taxonomy_name( $attribute->attribute_name );

			$list[] = [
				'taxonomy' => $taxonomy,
				'label'    => $attribute->attribute_label ? $attribute->attribute_label : $attribute->attribute_name,
				'type'     => $attribute->attribute_type,
			];
		}

		return $list;
	}

	/**
	 * Find a global attribute by its label (case-insensitive) or slug.
	 *
	 * @param string $label Attribute label.
	 * @return string Taxonomy name, empty if not found.
	 */
	public static function find_by_label( $label ) {
		$label = trim( (string) $label );

		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			if ( 0 === strcasecmp( $attribute->attribute_label, $label ) || 0 === strcasecmp( $attribute->attribute_name, $label ) ) {
				return wc_attribute_taxonomy_name( $attribute->attribute_name );
			}
		}

		return '';
	}

	/**
	 * Get an existing attribute taxonomy, or create a new global attribute from a label.
	 *
	 * @param string $label Attribute label (used when creating).
	 * @return string|\WP_Error Taxonomy name.
	 */
	public static function ensure_attribute( $label ) {
		$label = sanitize_text_field( $label );

		if ( '' === $label ) {
			return new \WP_Error( 'empty_attribute', __( 'Attribute name is empty.', 'wcboost-linked-variations' ) );
		}

		$taxonomy = self::find_by_label( $label );

		if ( $taxonomy ) {
			self::maybe_register_taxonomy( $taxonomy, $label );
			return $taxonomy;
		}

		$slug = self::generate_slug( $label );
		$id   = wc_create_attribute(
			[
				'name'         => $label,
				'slug'         => $slug,
				'type'         => 'select',
				'order_by'     => 'menu_order',
				'has_archives' => false,
			]
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$taxonomy = wc_attribute_taxonomy_name( $slug );

		// WooCommerce registers attribute taxonomies on init; register this one now so terms can be added in this request.
		self::maybe_register_taxonomy( $taxonomy, $label );

		return $taxonomy;
	}

	/**
	 * Build a valid attribute slug from a label.
	 *
	 * Non-Latin labels produce percent-encoded slugs, which break in several
	 * places, so fall back to a short ASCII slug for those.
	 *
	 * @param string $label Label.
	 * @return string
	 */
	public static function generate_slug( $label ) {
		$slug = wc_sanitize_taxonomy_name( remove_accents( $label ) );

		if ( '' === $slug || false !== strpos( $slug, '%' ) ) {
			$slug = 'attr-' . substr( md5( $label ), 0, 8 );
		}

		// Attribute slugs are limited to 28 characters.
		$slug = substr( $slug, 0, 28 );
		$base = $slug;
		$i    = 2;

		while ( taxonomy_exists( wc_attribute_taxonomy_name( $slug ) ) || wc_attribute_taxonomy_id_by_name( $slug ) || wc_check_if_attribute_name_is_reserved( $slug ) ) {
			$suffix = '-' . $i;
			++$i;
			$slug = substr( $base, 0, 28 - strlen( $suffix ) ) . $suffix;
		}

		return $slug;
	}

	/**
	 * Register an attribute taxonomy for the current request if needed.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param string $label    Label.
	 */
	protected static function maybe_register_taxonomy( $taxonomy, $label ) {
		global $wc_product_attributes;

		// taxonomy_is_product_attribute() reads this list, which WooCommerce fills on init (newer versions also when an attribute is created).
		if ( ! isset( $wc_product_attributes[ $taxonomy ] ) ) {
			$slug = wc_attribute_taxonomy_slug( $taxonomy );

			foreach ( wc_get_attribute_taxonomies() as $attribute ) {
				if ( $attribute->attribute_name === $slug ) {
					$wc_product_attributes[ $taxonomy ] = $attribute;
					break;
				}
			}
		}

		if ( taxonomy_exists( $taxonomy ) ) {
			return;
		}

		register_taxonomy(
			$taxonomy,
			apply_filters( "woocommerce_taxonomy_objects_{$taxonomy}", [ 'product' ] ),
			[
				'hierarchical' => false,
				'label'        => $label,
				'show_ui'      => false,
				'query_var'    => false,
				'rewrite'      => false,
			]
		);
	}

	/**
	 * Get or create a term by name.
	 *
	 * Matching is by name first (case-insensitive), then by slug, so "red"
	 * typed in the grid reuses an existing "Red" term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Term name.
	 * @return int|\WP_Error Term ID.
	 */
	public static function ensure_term( $taxonomy, $name ) {
		$name = sanitize_text_field( $name );

		if ( '' === $name ) {
			return new \WP_Error( 'empty_term', __( 'Term name is empty.', 'wcboost-linked-variations' ) );
		}

		$term_id = self::find_term( $taxonomy, $name );

		if ( $term_id ) {
			return $term_id;
		}

		$result = wp_insert_term( $name, $taxonomy );

		if ( is_wp_error( $result ) ) {
			if ( 'term_exists' === $result->get_error_code() && $result->get_error_data() ) {
				return (int) $result->get_error_data();
			}

			return $result;
		}

		return (int) $result['term_id'];
	}

	/**
	 * Find a term by name or slug.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Name.
	 * @return int Term ID or 0.
	 */
	public static function find_term( $taxonomy, $name ) {
		$terms = get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'name'       => $name,
				'fields'     => 'ids',
			]
		);

		if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
			return (int) $terms[0];
		}

		$term = get_term_by( 'slug', sanitize_title( $name ), $taxonomy );

		return $term ? (int) $term->term_id : 0;
	}

	/**
	 * Term names of a taxonomy, for autocomplete.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $limit    Max terms.
	 * @return string[]
	 */
	public static function get_term_names( $taxonomy, $limit = 500 ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return [];
		}

		$terms = get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => $limit,
				'fields'     => 'names',
			]
		);

		return is_wp_error( $terms ) ? [] : array_values( array_map( 'html_entity_decode', $terms ) );
	}

	/**
	 * Get the global attribute terms currently assigned to a product.
	 *
	 * @param \WC_Product $product Product.
	 * @return array taxonomy => term names.
	 */
	public static function get_product_terms( $product ) {
		$terms = [];

		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute || ! $attribute->is_taxonomy() ) {
				continue;
			}

			$names = [];

			foreach ( (array) $attribute->get_terms() as $term ) {
				if ( $term instanceof \WP_Term ) {
					$names[] = html_entity_decode( $term->name );
				}
			}

			$terms[ $attribute->get_name() ] = $names;
		}

		return $terms;
	}

	/**
	 * Attribute taxonomies a variable product uses for its variations.
	 *
	 * @param \WC_Product $product Product.
	 * @return string[]
	 */
	public static function get_variation_taxonomies( $product ) {
		$list = [];

		if ( ! $product->is_type( 'variable' ) ) {
			return $list;
		}

		foreach ( $product->get_attributes() as $attribute ) {
			if ( $attribute instanceof \WC_Product_Attribute && $attribute->is_taxonomy() && $attribute->get_variation() ) {
				$list[] = $attribute->get_name();
			}
		}

		return $list;
	}

	/**
	 * Assign exactly one term per attribute to a product, without touching its other attributes.
	 *
	 * @param \WC_Product $product Product.
	 * @param array       $values  taxonomy => term ID.
	 * @return bool Whether the product changed.
	 */
	public static function set_product_terms( $product, $values ) {
		$attributes = $product->get_attributes();
		$changed    = false;

		foreach ( $values as $taxonomy => $term_id ) {
			$term_id = absint( $term_id );
			$key     = sanitize_title( $taxonomy );

			if ( ! $term_id ) {
				continue;
			}

			if ( isset( $attributes[ $key ] ) && $attributes[ $key ] instanceof \WC_Product_Attribute ) {
				$attribute = $attributes[ $key ];

				// Never rewrite an attribute that drives a variable product's variations.
				if ( $product->is_type( 'variable' ) && $attribute->get_variation() ) {
					continue;
				}

				if ( array_map( 'absint', $attribute->get_options() ) === [ $term_id ] ) {
					continue;
				}
			} else {
				$attribute = new \WC_Product_Attribute();
				$attribute->set_id( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
				$attribute->set_name( $taxonomy );
				$attribute->set_visible( true );
				$attribute->set_variation( false );
				$attribute->set_position( count( $attributes ) );
			}

			$attribute->set_options( [ $term_id ] );
			$attributes[ $key ] = $attribute;
			$changed            = true;
		}

		if ( $changed ) {
			$product->set_attributes( $attributes );
			$product->save();
		}

		return $changed;
	}
}
