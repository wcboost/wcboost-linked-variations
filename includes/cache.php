<?php
/**
 * Caching of group data and invalidation.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Cache class.
 *
 * Group data (members, their terms, stock and visibility) is cached in a
 * transient per group. The transient key contains two version numbers:
 * - a per-group version (post meta), changed when one group changes;
 * - a global version (option), changed when something shared by all groups
 *   changes, such as an attribute term.
 * Changing a version makes the old transients unreachable; they expire on their own.
 */
class Cache {

	const GLOBAL_VERSION_OPTION = 'wcboost_linked_variations_cache_version';
	const GROUP_VERSION_META    = '_wcboost_lv_cache_version';

	/**
	 * Instance.
	 *
	 * @var Cache
	 */
	protected static $instance = null;

	/**
	 * Groups already flushed in this request.
	 *
	 * @var array
	 */
	protected $flushed = [];

	/**
	 * Main instance.
	 *
	 * @return Cache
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
		add_action( 'woocommerce_update_product', [ $this, 'flush_product' ] );
		add_action( 'woocommerce_product_set_stock_status', [ $this, 'flush_product' ] );
		add_action( 'woocommerce_product_set_visibility', [ $this, 'flush_product' ] );
		add_action( 'transition_post_status', [ $this, 'on_status_change' ], 10, 3 );
		add_action( 'set_object_terms', [ $this, 'on_set_object_terms' ], 10, 4 );

		add_action( 'edited_term', [ $this, 'on_term_change' ], 10, 3 );
		add_action( 'delete_term', [ $this, 'on_term_change' ], 10, 3 );
		add_action( 'woocommerce_after_set_term_order', [ $this, 'on_term_reorder' ], 10, 3 );
		add_action( 'woocommerce_attribute_updated', [ $this, 'flush_all' ] );
		add_action( 'woocommerce_attribute_deleted', [ $this, 'flush_all' ] );
		add_action( 'update_option_woocommerce_hide_out_of_stock_items', [ $this, 'flush_all' ] );
	}

	/**
	 * Get the cached data of a group.
	 *
	 * @param int $group_id Group ID.
	 * @return array|false False when not cached.
	 */
	public function get( $group_id ) {
		$data = get_transient( $this->key( $group_id ) );

		return is_array( $data ) ? $data : false;
	}

	/**
	 * Cache the data of a group.
	 *
	 * @param int   $group_id Group ID.
	 * @param array $data     Group data.
	 */
	public function set( $group_id, $data ) {
		set_transient( $this->key( $group_id ), $data, DAY_IN_SECONDS );
	}

	/**
	 * Build the transient key.
	 *
	 * @param int $group_id Group ID.
	 * @return string
	 */
	protected function key( $group_id ) {
		$parts = [
			(string) get_option( self::GLOBAL_VERSION_OPTION, '1' ),
			(string) get_post_meta( $group_id, self::GROUP_VERSION_META, true ),
			(string) apply_filters( 'wcboost_linked_variations_cache_context', '' ),
			WCBOOST_LINKED_VARIATIONS_VERSION,
		];

		return 'wcboost_lv_' . $group_id . '_' . md5( implode( '|', $parts ) );
	}

	/**
	 * Invalidate one group.
	 *
	 * Saving a group saves every product in it, and each product save asks to
	 * flush the group again; $flushed keeps that to one write per request.
	 *
	 * @param int $group_id Group ID.
	 */
	public function flush_group( $group_id ) {
		$group_id = absint( $group_id );

		if ( ! $group_id || isset( $this->flushed[ $group_id ] ) ) {
			return;
		}

		$this->flushed[ $group_id ] = true;

		update_post_meta( $group_id, self::GROUP_VERSION_META, uniqid( '', true ) );
	}

	/**
	 * Invalidate every group.
	 */
	public function flush_all() {
		update_option( self::GLOBAL_VERSION_OPTION, uniqid( '', true ), true );
		$this->flushed = [];
	}

	/**
	 * Invalidate the group a product belongs to.
	 *
	 * @param int $product_id Product ID.
	 */
	public function flush_product( $product_id ) {
		if ( ! is_numeric( $product_id ) ) {
			return;
		}

		$group_id = Store::get_group_id( $product_id );

		if ( $group_id ) {
			$this->flush_group( $group_id );
		}
	}

	/**
	 * Product published, drafted, trashed, restored...
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public function on_status_change( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && 'product' === $post->post_type ) {
			$this->flush_product( $post->ID );
		}
	}

	/**
	 * Terms set directly on a product (e.g. via import or quick edit).
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 */
	public function on_set_object_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( 0 === strpos( $taxonomy, 'pa_' ) || 'product_visibility' === $taxonomy ) {
			$this->flush_product( $object_id );
		}
	}

	/**
	 * A term was renamed, reordered or deleted.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public function on_term_change( $term_id, $tt_id, $taxonomy ) {
		if ( 0 === strpos( $taxonomy, 'pa_' ) ) {
			$this->flush_all();
		}
	}

	/**
	 * Terms were drag-sorted in Products > Attributes.
	 *
	 * @param \WP_Term $term     Term.
	 * @param int      $index    New index.
	 * @param string   $taxonomy Taxonomy.
	 */
	public function on_term_reorder( $term, $index, $taxonomy ) {
		if ( 0 === strpos( $taxonomy, 'pa_' ) ) {
			$this->flush_all();
		}
	}
}
