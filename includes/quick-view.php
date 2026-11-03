<?php
/**
 * Quick view of a linked product, opened from product cards.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Quick_View class.
 */
class Quick_View {

	/**
	 * Instance.
	 *
	 * @var Quick_View
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Quick_View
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
		// WooCommerce's lightweight AJAX endpoint: /?wc-ajax=wcboost_lv_quick_view.
		add_action( 'wc_ajax_wcboost_lv_quick_view', [ $this, 'ajax' ] );
	}

	/**
	 * Return the quick view HTML of a product.
	 */
	public function ajax() {
		$product_id = isset( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only.
		$product    = $product_id ? wc_get_product( $product_id ) : null;

		if ( ! $this->can_view( $product ) ) {
			wp_send_json_error( null, 404 );
		}

		wp_send_json_success(
			[
				'html'  => $this->render( $product ),
				'title' => $product->get_name(),
				'url'   => $product->get_permalink(),
			]
		);
	}

	/**
	 * Only published, visible, non-protected products. Variations are not shown on their own.
	 *
	 * @param \WC_Product|null|false $product Product.
	 * @return bool
	 */
	public function can_view( $product ) {
		if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) ) {
			return false;
		}

		if ( 'publish' !== $product->get_status() || 'hidden' === $product->get_catalog_visibility() || post_password_required( $product->get_id() ) ) {
			return false;
		}

		return (bool) apply_filters( 'wcboost_linked_variations_quick_view_allowed', true, $product );
	}

	/**
	 * Render the quick view.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public function render( $product ) {
		global $post;

		$previous_post    = $post;
		$previous_product = isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null;

		$post = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		ob_start();
		wc_get_template(
			'quick-view.php',
			[
				'product'  => $product,
				'selector' => Frontend::instance()->render(
					$product->get_id(),
					[
						'context' => 'quick-view',
						'link'    => 'quick_view',
					]
				),
			],
			'wcboost-linked-variations/',
			Plugin::path( 'templates/' )
		);
		$html = ob_get_clean();

		$post = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['product'] = $previous_product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		if ( $previous_post ) {
			setup_postdata( $previous_post );
		}

		return apply_filters( 'wcboost_linked_variations_quick_view_html', $html, $product );
	}
}
