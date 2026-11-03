<?php
/**
 * WooCommerce product CSV import/export columns.
 *
 * Two columns travel with each product:
 * - "Linked variations group": the group name (or #ID).
 * - "Linked variations attributes": the group's linking attributes, comma-separated.
 *
 * Attribute values themselves are already in WooCommerce's own "Attribute N"
 * columns, so a full export can rebuild every group on another site.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations\Compatibility;

use WCBoost\LinkedVariations\Attributes;
use WCBoost\LinkedVariations\Group;
use WCBoost\LinkedVariations\Post_Type;
use WCBoost\LinkedVariations\Store;

defined( 'ABSPATH' ) || exit;

/**
 * CSV class.
 */
class CSV {

	const COLUMN_GROUP      = 'wcboost_lv_group';
	const COLUMN_ATTRIBUTES = 'wcboost_lv_attributes';

	/**
	 * Instance.
	 *
	 * @var CSV
	 */
	protected static $instance = null;

	/**
	 * Groups found or created during this request: name => ID.
	 *
	 * @var array
	 */
	protected $groups = [];

	/**
	 * Main instance.
	 *
	 * @return CSV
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
		// Export.
		add_filter( 'woocommerce_product_export_column_names', [ $this, 'columns' ] );
		add_filter( 'woocommerce_product_export_product_default_columns', [ $this, 'columns' ] );
		add_filter( 'woocommerce_product_export_product_column_' . self::COLUMN_GROUP, [ $this, 'export_group' ], 10, 2 );
		add_filter( 'woocommerce_product_export_product_column_' . self::COLUMN_ATTRIBUTES, [ $this, 'export_attributes' ], 10, 2 );

		// Import.
		add_filter( 'woocommerce_csv_product_import_mapping_options', [ $this, 'mapping_options' ] );
		add_filter( 'woocommerce_csv_product_import_mapping_default_columns', [ $this, 'default_mapping' ] );
		add_action( 'woocommerce_product_import_inserted_product_object', [ $this, 'import' ], 10, 2 );
	}

	/**
	 * Column labels.
	 *
	 * @return array
	 */
	protected function labels() {
		return [
			self::COLUMN_GROUP      => __( 'Linked variations group', 'wcboost-linked-variations' ),
			self::COLUMN_ATTRIBUTES => __( 'Linked variations attributes', 'wcboost-linked-variations' ),
		];
	}

	/**
	 * Add export columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function columns( $columns ) {
		return array_merge( $columns, $this->labels() );
	}

	/**
	 * Group of the product, as its name.
	 *
	 * @param mixed       $value   Value.
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public function export_group( $value, $product ) {
		$group = $this->product_group( $product );

		if ( ! $group ) {
			return '';
		}

		// Names are what people edit in a spreadsheet; fall back to #ID when a group has no name.
		return '' !== $group->get_name() ? $group->get_name() : '#' . $group->get_id();
	}

	/**
	 * Linking attributes of the product's group.
	 *
	 * @param mixed       $value   Value.
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public function export_attributes( $value, $product ) {
		$group = $this->product_group( $product );

		return $group ? implode( ', ', array_map( 'wc_attribute_label', $group->get_taxonomies() ) ) : '';
	}

	/**
	 * Group of a product.
	 *
	 * @param \WC_Product $product Product.
	 * @return Group|null
	 */
	protected function product_group( $product ) {
		$group_id = $product instanceof \WC_Product ? Store::get_group_id( $product->get_id() ) : 0;

		return $group_id ? Group::get( $group_id ) : null;
	}

	/**
	 * Import mapping options.
	 *
	 * @param array $options Options.
	 * @return array
	 */
	public function mapping_options( $options ) {
		return array_merge( $options, $this->labels() );
	}

	/**
	 * Auto-map our column headers.
	 *
	 * @param array $columns Header => key.
	 * @return array
	 */
	public function default_mapping( $columns ) {
		return array_merge( $columns, array_flip( $this->labels() ) );
	}

	/**
	 * Add an imported product to its group, creating the group when needed.
	 *
	 * An empty group cell leaves the product's current membership alone.
	 *
	 * @param \WC_Product $product Product.
	 * @param array       $data    Parsed row.
	 */
	public function import( $product, $data ) {
		if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) || empty( $data[ self::COLUMN_GROUP ] ) ) {
			return;
		}

		$name     = trim( (string) $data[ self::COLUMN_GROUP ] );
		$group_id = $this->find_or_create_group( $name );

		if ( ! $group_id ) {
			return;
		}

		$group = Group::get( $group_id );

		// Linking attributes are set once, when the group has none yet.
		if ( ! $group->get_attributes() && ! empty( $data[ self::COLUMN_ATTRIBUTES ] ) ) {
			$attributes = [];

			foreach ( array_filter( array_map( 'trim', explode( ',', $data[ self::COLUMN_ATTRIBUTES ] ) ) ) as $label ) {
				$taxonomy = Attributes::find_by_label( $label );

				if ( ! $taxonomy && current_user_can( 'manage_product_terms' ) ) {
					$taxonomy = Attributes::ensure_attribute( $label );
				}

				if ( $taxonomy && ! is_wp_error( $taxonomy ) ) {
					$attributes[] = [
						'taxonomy' => $taxonomy,
						'display'  => 'auto',
					];
				}
			}

			$group->set_attributes( $attributes );
		}

		$product_id = $product->get_id();
		$current    = Store::get_group_id( $product_id );

		if ( $current === $group_id ) {
			return;
		}

		// The file is explicit: move the product out of its previous group.
		if ( $current ) {
			$previous = Group::get( $current );

			if ( $previous ) {
				$previous->set_product_ids( array_diff( $previous->get_product_ids(), [ $product_id ] ) );
			}
		}

		$ids   = $group->get_product_ids();
		$ids[] = $product_id;

		$group->set_product_ids( $ids );
	}

	/**
	 * Find a group by "#ID" or exact name, or create a published one.
	 *
	 * @param string $name Group name or #ID.
	 * @return int
	 */
	protected function find_or_create_group( $name ) {
		if ( isset( $this->groups[ $name ] ) ) {
			return $this->groups[ $name ];
		}

		$group_id = 0;

		if ( preg_match( '/^#(\d+)$/', $name, $matches ) && Group::get( (int) $matches[1] ) ) {
			$group_id = (int) $matches[1];
		}

		if ( ! $group_id ) {
			$found = get_posts(
				[
					'post_type'              => Post_Type::POST_TYPE,
					'post_status'            => [ 'publish', 'draft', 'pending', 'private', 'future' ],
					'title'                  => $name,
					'posts_per_page'         => 1,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				]
			);

			$group_id = $found ? (int) $found[0] : 0;
		}

		if ( ! $group_id && current_user_can( 'publish_products' ) ) {
			$created  = wp_insert_post(
				[
					'post_type'   => Post_Type::POST_TYPE,
					'post_title'  => $name,
					'post_status' => 'publish',
				],
				true
			);
			$group_id = is_wp_error( $created ) ? 0 : (int) $created;
		}

		$this->groups[ $name ] = $group_id;

		return $group_id;
	}
}
