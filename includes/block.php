<?php
/**
 * "Linked Variations" block for block themes.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Block class.
 */
class Block {

	/**
	 * Instance.
	 *
	 * @var Block
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Block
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
	}

	/**
	 * Register the block.
	 */
	public function register() {
		register_block_type(
			Plugin::path( 'blocks/linked-variations' ),
			[
				'render_callback' => [ $this, 'render' ],
			]
		);
	}

	/**
	 * Render callback.
	 *
	 * @param array     $attributes Block attributes.
	 * @param string    $content    Inner content.
	 * @param \WP_Block $block      Block instance.
	 * @return string
	 */
	public function render( $attributes, $content, $block ) {
		// The product set in the block settings, or the product the block is placed in.
		$product_id = ! empty( $attributes['productId'] ) ? absint( $attributes['productId'] ) : 0;

		if ( ! $product_id && ! empty( $block->context['postId'] ) ) {
			$product_id = absint( $block->context['postId'] );
		}

		$html = $product_id ? Frontend::instance()->render( $product_id ) : '';

		if ( '' === $html ) {
			return '';
		}

		return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $html );
	}
}
