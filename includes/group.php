<?php
/**
 * Linked variations group model.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Group class.
 *
 * Settings and the ordered product list are stored in post meta (source of
 * truth); the membership table is an index rebuilt from that meta.
 */
class Group {

	const META_ATTRIBUTES = '_wcboost_lv_attributes';
	const META_PRODUCTS   = '_wcboost_lv_products';

	/**
	 * The group post.
	 *
	 * @var \WP_Post
	 */
	protected $post;

	/**
	 * Constructor.
	 *
	 * @param \WP_Post $post Group post.
	 */
	protected function __construct( \WP_Post $post ) {
		$this->post = $post;
	}

	/**
	 * Get a group by ID.
	 *
	 * @param int $group_id Group ID.
	 * @return Group|null
	 */
	public static function get( $group_id ) {
		$post = get_post( $group_id );

		if ( ! $post || Post_Type::POST_TYPE !== $post->post_type ) {
			return null;
		}

		return new self( $post );
	}

	/**
	 * Group ID.
	 *
	 * @return int
	 */
	public function get_id() {
		return (int) $this->post->ID;
	}

	/**
	 * Group name.
	 *
	 * @return string
	 */
	public function get_name() {
		return get_the_title( $this->post );
	}

	/**
	 * Whether the group should render on the storefront.
	 *
	 * @return bool
	 */
	public function is_active() {
		return 'publish' === $this->post->post_status;
	}

	/**
	 * Display styles a linking attribute can use.
	 *
	 * @return array style => label.
	 */
	public static function get_display_styles() {
		$styles = [
			'auto'     => __( 'Auto', 'wcboost-linked-variations' ),
			'button'   => __( 'Buttons', 'wcboost-linked-variations' ),
			'dropdown' => __( 'Dropdown', 'wcboost-linked-variations' ),
			'image'    => __( 'Product image', 'wcboost-linked-variations' ),
		];

		if ( Compatibility\Variation_Swatches::is_active() ) {
			$styles['swatches'] = __( 'Attribute swatches (WCBoost Variation Swatches)', 'wcboost-linked-variations' );
		}

		return $styles;
	}

	/**
	 * Linking attributes, in display order.
	 *
	 * @return array[] Each item: taxonomy, display.
	 */
	public function get_attributes() {
		$attributes = get_post_meta( $this->get_id(), self::META_ATTRIBUTES, true );

		return is_array( $attributes ) ? $attributes : [];
	}

	/**
	 * Attribute taxonomies only.
	 *
	 * @return string[]
	 */
	public function get_taxonomies() {
		return wp_list_pluck( $this->get_attributes(), 'taxonomy' );
	}

	/**
	 * Save linking attributes.
	 *
	 * @param array[] $attributes Each item: taxonomy, display (optional, "auto" by default).
	 */
	public function set_attributes( $attributes ) {
		$valid_styles = [ 'auto', 'button', 'dropdown', 'image', 'swatches' ];
		$clean        = [];

		foreach ( $attributes as $attribute ) {
			if ( empty( $attribute['taxonomy'] ) ) {
				continue;
			}

			$display = isset( $attribute['display'] ) ? $attribute['display'] : 'auto';

			$clean[] = [
				'taxonomy' => sanitize_title( $attribute['taxonomy'] ),
				'display'  => in_array( $display, $valid_styles, true ) ? $display : 'auto',
			];
		}

		update_post_meta( $this->get_id(), self::META_ATTRIBUTES, $clean );
		Cache::instance()->flush_group( $this->get_id() );
	}

	/**
	 * Ordered product IDs as stored in meta.
	 *
	 * @return int[]
	 */
	public function get_product_ids() {
		$ids = get_post_meta( $this->get_id(), self::META_PRODUCTS, true );

		return is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : [];
	}

	/**
	 * Save the product list and rebuild the index.
	 *
	 * Products that already belong to another group are left out.
	 *
	 * @param int[] $product_ids Ordered product IDs.
	 * @return int[] The product IDs that were left out.
	 */
	public function set_product_ids( $product_ids ) {
		$product_ids = array_values( array_unique( array_filter( array_map( 'absint', $product_ids ) ) ) );
		$skipped     = Store::set_product_ids( $this->get_id(), $product_ids );
		$product_ids = array_values( array_diff( $product_ids, $skipped ) );

		update_post_meta( $this->get_id(), self::META_PRODUCTS, $product_ids );
		Cache::instance()->flush_group( $this->get_id() );

		return $skipped;
	}

	/**
	 * Rebuild the index from meta (used after untrash).
	 *
	 * @return int[] Skipped product IDs.
	 */
	public function reindex() {
		return $this->set_product_ids( $this->get_product_ids() );
	}
}
