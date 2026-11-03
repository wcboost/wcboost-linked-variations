<?php
/**
 * Linked options on product cards (shop, categories, search, product blocks).
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Archive class.
 */
class Archive {

	/**
	 * Instance.
	 *
	 * @var Archive
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Archive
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
		add_action( 'wp', [ $this, 'init' ] );
	}

	/**
	 * Hook in when cards are enabled.
	 */
	public function init() {
		if ( is_admin() ) {
			return;
		}

		/*
		 * In the classic loop, the card's title and price sit inside one link
		 * (opened at woocommerce_before_shop_loop_item:10, closed at
		 * woocommerce_after_shop_loop_item:5). Options are links too, so they go
		 * right after that link closes, never inside it.
		 */
		switch ( Settings::instance()->get( 'archive_position' ) ) {
			case 'after_price':
				add_action( 'woocommerce_after_shop_loop_item', [ $this, 'output' ], 7 );
				add_filter( 'render_block_woocommerce/product-price', [ $this, 'append_to_block' ], 10, 3 );
				break;

			case 'after_add_to_cart':
				add_action( 'woocommerce_after_shop_loop_item', [ $this, 'output' ], 15 );
				add_filter( 'render_block_woocommerce/product-button', [ $this, 'append_to_block' ], 10, 3 );
				break;

			default:
				return;
		}

		add_filter( 'the_posts', [ $this, 'prime' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ] );

		// The main query already ran before "wp".
		global $wp_query;

		if ( $wp_query instanceof \WP_Query && ! empty( $wp_query->posts ) ) {
			$this->prime( $wp_query->posts );
		}
	}

	/**
	 * Load assets up front on catalog pages.
	 */
	public function enqueue() {
		if ( is_shop() || is_product_taxonomy() || is_product() || is_search() ) {
			Frontend::instance()->enqueue();
		}
	}

	/**
	 * Prime group lookups for every product query.
	 *
	 * @param \WP_Post[] $posts Posts.
	 * @return \WP_Post[]
	 */
	public function prime( $posts ) {
		$ids = [];

		foreach ( (array) $posts as $post ) {
			if ( $post instanceof \WP_Post && 'product' === $post->post_type ) {
				$ids[] = $post->ID;
			}
		}

		if ( $ids ) {
			Store::prime( $ids );
		}

		return $posts;
	}

	/**
	 * Output in the classic product loop.
	 */
	public function output() {
		global $product;

		if ( $product instanceof \WC_Product ) {
			echo $this->render( $product->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Insert after a block inside a product template (Product Collection, All Products...).
	 *
	 * @param string    $content      Block HTML.
	 * @param array     $parsed_block Parsed block.
	 * @param \WP_Block $instance     Block instance.
	 * @return string
	 */
	public function append_to_block( $content, $parsed_block, $instance = null ) {
		if ( ! $instance instanceof \WP_Block || empty( $instance->context['postId'] ) ) {
			return $content;
		}

		$product_id = (int) $instance->context['postId'];

		// The main product of a single product page is handled by Frontend.
		if ( is_product() && get_queried_object_id() === $product_id ) {
			return $content;
		}

		if ( 'product' !== get_post_type( $product_id ) ) {
			return $content;
		}

		return $content . $this->render( $product_id );
	}

	/**
	 * Render the card selector.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public function render( $product_id ) {
		$settings = Settings::instance();

		return Frontend::instance()->render(
			$product_id,
			apply_filters(
				'wcboost_linked_variations_archive_args',
				[
					'context'    => 'archive',
					'attributes' => $settings->get( 'archive_attributes' ),
					'limit'      => absint( $settings->get( 'archive_limit' ) ),
					'link'       => $settings->get( 'archive_link' ),
				],
				$product_id
			)
		);
	}
}
