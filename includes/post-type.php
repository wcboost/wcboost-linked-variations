<?php
/**
 * Group post type.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Post_Type class.
 */
class Post_Type {

	const POST_TYPE = 'wcboost_lv_group';

	/**
	 * Instance.
	 *
	 * @var Post_Type
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Post_Type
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
		add_action( 'init', [ $this, 'register' ] );

		// Keep the index in sync with the group's lifecycle.
		add_action( 'wp_trash_post', [ $this, 'on_trash' ] );
		add_action( 'untrashed_post', [ $this, 'on_untrash' ] );
		add_action( 'before_delete_post', [ $this, 'on_delete' ] );

		// A product deleted for good leaves its group.
		add_action( 'before_delete_post', [ $this, 'on_delete_product' ] );
	}

	/**
	 * Register the post type.
	 */
	public function register() {
		register_post_type(
			self::POST_TYPE,
			[
				'labels'              => [
					'name'               => __( 'Linked Variations', 'wcboost-linked-variations' ),
					'singular_name'      => __( 'Linked Variations Group', 'wcboost-linked-variations' ),
					'menu_name'          => __( 'Linked Variations', 'wcboost-linked-variations' ),
					'add_new'            => __( 'Add group', 'wcboost-linked-variations' ),
					'add_new_item'       => __( 'Add linked variations group', 'wcboost-linked-variations' ),
					'edit_item'          => __( 'Edit linked variations group', 'wcboost-linked-variations' ),
					'new_item'           => __( 'New group', 'wcboost-linked-variations' ),
					'search_items'       => __( 'Search groups', 'wcboost-linked-variations' ),
					'not_found'          => __( 'No groups found', 'wcboost-linked-variations' ),
					'not_found_in_trash' => __( 'No groups found in trash', 'wcboost-linked-variations' ),
					'all_items'          => __( 'Linked Variations', 'wcboost-linked-variations' ),
				],
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'edit.php?post_type=product',
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'hierarchical'        => false,
				'supports'            => [ 'title' ],
				'capability_type'     => 'product',
				'map_meta_cap'        => true,
				'rewrite'             => false,
				'query_var'           => false,
			]
		);
	}

	/**
	 * Remove a trashed group's products from the index, so they can join another group.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_trash( $post_id ) {
		if ( self::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		Store::delete_group( $post_id );
	}

	/**
	 * Restore the index from meta.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_untrash( $post_id ) {
		$group = self::POST_TYPE === get_post_type( $post_id ) ? Group::get( $post_id ) : null;

		if ( $group ) {
			$group->reindex();
		}
	}

	/**
	 * Clear the index for a deleted group.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_delete( $post_id ) {
		if ( self::POST_TYPE === get_post_type( $post_id ) ) {
			Store::delete_group( $post_id );
		}
	}

	/**
	 * Drop a deleted product from its group.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_delete_product( $post_id ) {
		if ( 'product' !== get_post_type( $post_id ) ) {
			return;
		}

		$group_id = Store::get_group_id( $post_id );
		$group    = $group_id ? Group::get( $group_id ) : null;

		if ( $group ) {
			$group->set_product_ids( array_diff( $group->get_product_ids(), [ (int) $post_id ] ) );
		}
	}
}
