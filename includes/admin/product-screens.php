<?php
/**
 * Start linking from where the merchant is: the Products list and the product edit screen.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations\Admin;

use WCBoost\LinkedVariations\Converter;
use WCBoost\LinkedVariations\Group;
use WCBoost\LinkedVariations\Post_Type;
use WCBoost\LinkedVariations\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Product_Screens class.
 */
class Product_Screens {

	const BULK_ACTION = 'wcboost_lv_link';

	/**
	 * Instance.
	 *
	 * @var Product_Screens
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Product_Screens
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
		// Products list.
		add_filter( 'bulk_actions-edit-product', [ $this, 'bulk_actions' ] );
		add_filter( 'handle_bulk_actions-edit-product', [ $this, 'handle_bulk_action' ], 10, 3 );
		add_filter( 'post_row_actions', [ $this, 'row_actions' ], 10, 2 );
		add_action( 'load-edit.php', [ $this, 'prime_list' ] );

		// Product edit screen.
		add_action( 'add_meta_boxes_product', [ $this, 'add_meta_box' ] );
		add_action( 'admin_post_wcboost_lv_remove', [ $this, 'handle_remove' ] );
		add_action( 'admin_post_wcboost_lv_convert', [ $this, 'handle_convert' ] );
	}

	/**
	 * URL of a new group prefilled with products.
	 *
	 * @param int[] $product_ids Product IDs.
	 * @return string
	 */
	public static function new_group_url( $product_ids ) {
		return add_query_arg(
			[
				'post_type'           => Post_Type::POST_TYPE,
				'wcboost_lv_products' => implode( ',', array_map( 'absint', (array) $product_ids ) ),
			],
			admin_url( 'post-new.php' )
		);
	}

	/**
	 * Add "Link products" to the bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public function bulk_actions( $actions ) {
		if ( current_user_can( 'edit_products' ) ) {
			$actions[ self::BULK_ACTION ] = __( 'Link products', 'wcboost-linked-variations' );
		}

		return $actions;
	}

	/**
	 * Open a new group with the selected products.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $ids      Product IDs.
	 * @return string
	 */
	public function handle_bulk_action( $redirect, $action, $ids ) {
		if ( self::BULK_ACTION !== $action || ! current_user_can( 'edit_products' ) ) {
			return $redirect;
		}

		return self::new_group_url( array_slice( $ids, 0, Group_Builder::MAX_PRODUCT ) );
	}

	/**
	 * Load group lookups for the whole list at once (used by row actions).
	 */
	public function prime_list() {
		$screen = get_current_screen();

		if ( $screen && 'edit-product' === $screen->id ) {
			add_filter(
				'the_posts',
				function ( $posts ) {
					Store::prime( wp_list_pluck( (array) $posts, 'ID' ) );
					return $posts;
				}
			);
		}
	}

	/**
	 * "Linked group" row action.
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public function row_actions( $actions, $post ) {
		if ( 'product' !== $post->post_type ) {
			return $actions;
		}

		$group_id = Store::get_group_id( $post->ID );

		if ( $group_id && current_user_can( 'edit_post', $group_id ) ) {
			$actions['wcboost_lv'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( get_edit_post_link( $group_id ) ),
				/* translators: %s: group name */
				esc_html( sprintf( __( 'Linked: %s', 'wcboost-linked-variations' ), get_the_title( $group_id ) ) )
			);
		}

		return $actions;
	}

	/**
	 * Register the side meta box.
	 */
	public function add_meta_box() {
		add_meta_box(
			'wcboost-lv-product',
			__( 'Linked variations', 'wcboost-linked-variations' ),
			[ $this, 'render_meta_box' ],
			'product',
			'side',
			'default'
		);
	}

	/**
	 * Render the meta box.
	 *
	 * @param \WP_Post $post Product post.
	 */
	public function render_meta_box( $post ) {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Save the product first to link it with other products.', 'wcboost-linked-variations' ) . '</p>';
			return;
		}

		$product  = wc_get_product( $post->ID );
		$group_id = Store::get_group_id( $post->ID );
		$group    = $group_id ? Group::get( $group_id ) : null;

		echo '<div class="wcboost-lv-product-box">';

		if ( $group ) {
			$this->render_group( $group, $post->ID );
		} else {
			echo '<p>' . esc_html__( 'This product is not linked to other products.', 'wcboost-linked-variations' ) . '</p>';
			printf(
				'<p><a class="button" href="%s">%s</a></p>',
				esc_url( self::new_group_url( [ $post->ID ] ) ),
				esc_html__( 'Create a linked group', 'wcboost-linked-variations' )
			);
		}

		if ( $product && $product->is_type( 'variable' ) && ! $group ) {
			$this->render_convert( $product );
		}

		echo '</div>';
	}

	/**
	 * Group summary: members and their values.
	 *
	 * @param Group $group      Group.
	 * @param int   $product_id Current product.
	 */
	protected function render_group( $group, $product_id ) {
		$taxonomies = $group->get_taxonomies();

		printf(
			'<p>%s <a href="%s"><strong>%s</strong></a>%s</p>',
			esc_html__( 'Linked in', 'wcboost-linked-variations' ),
			esc_url( get_edit_post_link( $group->get_id() ) ),
			esc_html( $group->get_name() ? $group->get_name() : __( '(no title)', 'wcboost-linked-variations' ) ),
			$group->is_active() ? '' : ' <em>(' . esc_html__( 'not published', 'wcboost-linked-variations' ) . ')</em>'
		);

		echo '<table class="wcboost-lv-members widefat striped"><thead><tr><th>' . esc_html__( 'Product', 'wcboost-linked-variations' ) . '</th>';

		foreach ( $taxonomies as $taxonomy ) {
			echo '<th>' . esc_html( wc_attribute_label( $taxonomy ) ) . '</th>';
		}

		echo '</tr></thead><tbody>';

		foreach ( $group->get_product_ids() as $member_id ) {
			$member = wc_get_product( $member_id );

			if ( ! $member ) {
				continue;
			}

			$current = $member_id === (int) $product_id;

			printf(
				'<tr%s><td>%s</td>',
				$current ? ' class="is-current"' : '',
				$current ? '<strong>' . esc_html( $member->get_name() ) . '</strong>' : '<a href="' . esc_url( get_edit_post_link( $member_id ) ) . '">' . esc_html( $member->get_name() ) . '</a>'
			);

			foreach ( $taxonomies as $taxonomy ) {
				$names = wc_get_product_terms( $member_id, $taxonomy, [ 'fields' => 'names' ] );
				echo '<td>' . esc_html( $names ? implode( ', ', $names ) : '–' ) . '</td>';
			}

			echo '</tr>';
		}

		echo '</tbody></table>';

		printf(
			'<p class="wcboost-lv-product-box__actions"><a class="button" href="%s">%s</a> <a class="button-link button-link-delete" href="%s" onclick="return confirm(\'%s\');">%s</a></p>',
			esc_url( get_edit_post_link( $group->get_id() ) ),
			esc_html__( 'Edit group', 'wcboost-linked-variations' ),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wcboost_lv_remove&product_id=' . $product_id ), 'wcboost_lv_remove_' . $product_id ) ),
			esc_js( __( 'Remove this product from the group? Its attributes are kept.', 'wcboost-linked-variations' ) ),
			esc_html__( 'Remove from group', 'wcboost-linked-variations' )
		);
	}

	/**
	 * "Convert to linked products" for variable products.
	 *
	 * @param \WC_Product $product Variable product.
	 */
	protected function render_convert( $product ) {
		echo '<hr><p><strong>' . esc_html__( 'Convert to linked products', 'wcboost-linked-variations' ) . '</strong></p>';
		echo '<p class="description">' . esc_html__( 'Creates one simple product per variation (price, stock, SKU, image and dimensions included), links them in a new group, and sets this variable product to draft. Its URL redirects to the matching new product.', 'wcboost-linked-variations' ) . '</p>';

		$reason = Converter::cannot_convert_reason( $product );

		if ( $reason ) {
			echo '<p><em>' . esc_html( $reason ) . '</em></p>';
			return;
		}

		printf(
			'<p><a class="button" href="%s" onclick="return confirm(\'%s\');">%s</a></p>',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wcboost_lv_convert&product_id=' . $product->get_id() ), 'wcboost_lv_convert_' . $product->get_id() ) ),
			esc_js(
				sprintf(
					/* translators: %d: number of variations */
					_n( 'Create %d linked product from this variation and set this product to draft?', 'Create %d linked products from the variations and set this product to draft?', count( $product->get_children() ), 'wcboost-linked-variations' ),
					count( $product->get_children() )
				)
			),
			esc_html__( 'Convert variations', 'wcboost-linked-variations' )
		);
	}

	/**
	 * Remove a product from its group.
	 */
	public function handle_remove() {
		$product_id = isset( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0;

		check_admin_referer( 'wcboost_lv_remove_' . $product_id );

		$group_id = Store::get_group_id( $product_id );

		if ( ! $group_id || ! current_user_can( 'edit_post', $group_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit this group.', 'wcboost-linked-variations' ) );
		}

		$group = Group::get( $group_id );
		$group->set_product_ids( array_diff( $group->get_product_ids(), [ $product_id ] ) );

		Admin::instance()->add_notices(
			[
				/* translators: %s: group name */
				[ 'success', sprintf( __( 'Removed from the group "%s".', 'wcboost-linked-variations' ), $group->get_name() ) ],
			]
		);

		wp_safe_redirect( get_edit_post_link( $product_id, 'raw' ) );
		exit;
	}

	/**
	 * Convert a variable product.
	 */
	public function handle_convert() {
		$product_id = isset( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0;

		check_admin_referer( 'wcboost_lv_convert_' . $product_id );

		if ( ! current_user_can( 'edit_post', $product_id ) || ! current_user_can( 'publish_products' ) || ! current_user_can( 'manage_product_terms' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to convert this product.', 'wcboost-linked-variations' ) );
		}

		wc_set_time_limit( 300 );

		$result = Converter::convert( $product_id );

		if ( is_wp_error( $result ) ) {
			Admin::instance()->add_notices( [ [ 'error', $result->get_error_message() ] ] );
			wp_safe_redirect( get_edit_post_link( $product_id, 'raw' ) );
			exit;
		}

		$notices = [
			[
				'success',
				sprintf(
					/* translators: %d: number of products */
					_n( 'Created %d linked product. The variable product was set to draft and its URL now redirects here.', 'Created %d linked products. The variable product was set to draft and its URL now redirects to the matching product.', count( $result['product_ids'] ), 'wcboost-linked-variations' ),
					count( $result['product_ids'] )
				),
			],
		];

		foreach ( $result['skipped'] as $message ) {
			$notices[] = [ 'warning', $message ];
		}

		Admin::instance()->add_notices( $notices );

		wp_safe_redirect( get_edit_post_link( $result['group_id'], 'raw' ) );
		exit;
	}
}
