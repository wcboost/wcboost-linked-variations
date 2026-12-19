<?php
/**
 * Storefront rendering.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend class.
 */
class Frontend {

	/**
	 * Instance.
	 *
	 * @var Frontend
	 */
	protected static $instance = null;

	/**
	 * Products already rendered automatically in this request.
	 *
	 * @var array
	 */
	protected $rendered = [];

	/**
	 * Main instance.
	 *
	 * @return Frontend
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
		add_action( 'init', [ $this, 'register_assets' ] );
		add_action( 'init', [ $this, 'register_shortcode' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'wp', [ $this, 'add_position_hooks' ] );
	}

	/**
	 * Register frontend assets.
	 */
	public function register_assets() {
		$version = WCBOOST_LINKED_VARIATIONS_VERSION;

		wp_register_style( 'wcboost-linked-variations', Plugin::url( 'assets/css/frontend.css' ), [], $version );
		wp_register_script(
			'wcboost-linked-variations',
			Plugin::url( 'assets/js/frontend.js' ),
			[],
			$version,
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
		wp_localize_script(
			'wcboost-linked-variations',
			'wcboostLinkedVariationsParams',
			[
				'quickViewUrl' => class_exists( '\WC_AJAX' ) ? \WC_AJAX::get_endpoint( 'wcboost_lv_quick_view' ) : '',
				'i18n'         => [
					'close'   => __( 'Close', 'wcboost-linked-variations' ),
					'loading' => __( 'Loading…', 'wcboost-linked-variations' ),
					'error'   => __( 'Could not load the product. Opening its page instead…', 'wcboost-linked-variations' ),
				],
			]
		);
	}

	/**
	 * Enqueue on single product pages up front, to avoid a flash of unstyled content.
	 */
	public function enqueue_assets() {
		if ( is_product() ) {
			$this->enqueue();
		}
	}

	/**
	 * Enqueue assets.
	 */
	public function enqueue() {
		wp_enqueue_style( 'wcboost-linked-variations' );
		wp_enqueue_script( 'wcboost-linked-variations' );
		Compatibility\Variation_Swatches::enqueue();
	}

	/**
	 * Register the shortcode.
	 */
	public function register_shortcode() {
		add_shortcode( 'wcboost_linked_variations', [ $this, 'shortcode' ] );
	}

	/**
	 * Hook the selector into the product page at the configured position.
	 */
	public function add_position_hooks() {
		if ( ! is_product() ) {
			return;
		}

		// Classic themes use the summary hook; block themes render the matching block.
		switch ( Settings::instance()->get( 'position' ) ) {
			case 'before_title':
				add_action( 'woocommerce_single_product_summary', [ $this, 'output_auto' ], 4 );
				add_filter( 'render_block_core/post-title', [ $this, 'prepend_to_block' ], 10, 3 );
				break;

			case 'after_title':
				add_action( 'woocommerce_single_product_summary', [ $this, 'output_auto' ], 6 );
				add_filter( 'render_block_core/post-title', [ $this, 'append_to_block' ], 10, 3 );
				break;

			case 'after_price':
				add_action( 'woocommerce_single_product_summary', [ $this, 'output_auto' ], 11 );
				add_filter( 'render_block_woocommerce/product-price', [ $this, 'append_to_block' ], 10, 3 );
				break;

			case 'before_add_to_cart':
				add_action( 'woocommerce_single_product_summary', [ $this, 'output_auto' ], 29 );
				add_filter( 'render_block_woocommerce/add-to-cart-form', [ $this, 'prepend_to_block' ], 10, 3 );
				add_filter( 'render_block_woocommerce/add-to-cart-with-options', [ $this, 'prepend_to_block' ], 10, 3 );
				break;

			case 'after_add_to_cart':
				add_action( 'woocommerce_single_product_summary', [ $this, 'output_auto' ], 31 );
				add_filter( 'render_block_woocommerce/add-to-cart-form', [ $this, 'append_to_block' ], 10, 3 );
				add_filter( 'render_block_woocommerce/add-to-cart-with-options', [ $this, 'append_to_block' ], 10, 3 );
				break;

			case 'after_meta':
				add_action( 'woocommerce_single_product_summary', [ $this, 'output_auto' ], 41 );
				add_filter( 'render_block_woocommerce/product-meta', [ $this, 'append_to_block' ], 10, 3 );
				break;
		}
	}

	/**
	 * Output on the classic product summary hook.
	 */
	public function output_auto() {
		global $product;

		if ( $product instanceof \WC_Product ) {
			echo $this->render_once( $product->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Insert the selector before a block (block themes).
	 *
	 * @param string    $content      Block HTML.
	 * @param array     $parsed_block Parsed block.
	 * @param \WP_Block $instance     Block instance.
	 * @return string
	 */
	public function prepend_to_block( $content, $parsed_block, $instance = null ) {
		return $this->block_html( $instance ) . $content;
	}

	/**
	 * Insert the selector after a block (block themes).
	 *
	 * @param string    $content      Block HTML.
	 * @param array     $parsed_block Parsed block.
	 * @param \WP_Block $instance     Block instance.
	 * @return string
	 */
	public function append_to_block( $content, $parsed_block, $instance = null ) {
		return $content . $this->block_html( $instance );
	}

	/**
	 * Selector HTML for a block, only when the block belongs to the main product
	 * (not related products or other loops on the page).
	 *
	 * @param \WP_Block|null $instance Block instance.
	 * @return string
	 */
	protected function block_html( $instance ) {
		$product_id = get_queried_object_id();

		if ( $instance instanceof \WP_Block && ! empty( $instance->context['postId'] ) && get_queried_object_id() !== (int) $instance->context['postId'] ) {
			return '';
		}

		return $this->render_once( $product_id );
	}

	/**
	 * Render once per product per request (automatic placement only).
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	protected function render_once( $product_id ) {
		if ( isset( $this->rendered[ $product_id ] ) ) {
			return '';
		}

		$this->rendered[ $product_id ] = true;

		return $this->render( $product_id );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts       = shortcode_atts( [ 'product_id' => 0 ], $atts, 'wcboost_linked_variations' );
		$product_id = absint( $atts['product_id'] );

		if ( ! $product_id ) {
			global $product;
			$product_id = $product instanceof \WC_Product ? $product->get_id() : get_the_ID();
		}

		// A manual placement replaces the automatic one.
		$this->rendered[ $product_id ] = true;

		return $this->render( $product_id );
	}

	/**
	 * Render the selector for a product.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type string $context    single|archive|quick-view.
	 *     @type string $class      Extra wrapper class.
	 *     @type string $link       same|new|quick_view.
	 *     @type string $attributes all|first.
	 *     @type int    $limit      Max options per attribute, 0 for all.
	 * }
	 * @return string
	 */
	public function render( $product_id, $args = [] ) {
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return '';
		}

		$data = Resolver::resolve( $product->get_id() );

		if ( empty( $data ) ) {
			return '';
		}

		$settings = Settings::instance();
		$args     = wp_parse_args(
			$args,
			[
				'context'    => 'single',
				'class'      => '',
				'link'       => $settings->get( 'link_target' ),
				'attributes' => 'all',
				'limit'      => 0,
			]
		);
		$compact  = 'single' !== $args['context'];

		if ( 'first' === $args['attributes'] ) {
			$data['attributes'] = array_slice( $data['attributes'], 0, 1 );
		}

		foreach ( $data['attributes'] as $index => &$attribute ) {
			$attribute['display'] = $this->resolve_display( $attribute );

			if ( $compact ) {
				// Cards and quick view have no room for unavailable options or a dropdown.
				$attribute['options'] = array_values(
					array_filter(
						$attribute['options'],
						function ( $option ) {
							return 'disabled' !== $option['status'];
						}
					)
				);

				if ( 'dropdown' === $attribute['display'] ) {
					$attribute['display'] = 'button';
				}
			}

			if ( count( $attribute['options'] ) < ( $compact ? 2 : 1 ) ) {
				unset( $data['attributes'][ $index ] );
			}
		}
		unset( $attribute );

		$data['attributes'] = array_values( $data['attributes'] );

		if ( empty( $data['attributes'] ) ) {
			return '';
		}

		$this->enqueue();

		$classes = [ 'wcboost-linked-variations--' . $args['context'] ];

		if ( $args['class'] ) {
			$classes[] = $args['class'];
		}

		$template_args = [
			'data'       => $data,
			'product'    => $product,
			'context'    => $args['context'],
			'show_label' => ! $compact && wc_string_to_bool( $settings->get( 'show_label' ) ),
			'rel'        => wc_string_to_bool( $settings->get( 'nofollow' ) ) ? 'nofollow' : '',
			'link'       => $args['link'],
			'tooltip'    => wc_string_to_bool( $settings->get( 'tooltip' ) ),
			'limit'      => absint( $args['limit'] ),
			'class'      => implode( ' ', $classes ),
		];

		ob_start();
		wc_get_template( 'single-product/linked-variations.php', $template_args, 'wcboost-linked-variations/', Plugin::path( 'templates/' ) );
		$html = ob_get_clean();

		return apply_filters( 'wcboost_linked_variations_html', $html, $data, $product, $args );
	}

	/**
	 * Turn "auto" (and unsupported styles) into a concrete display style.
	 *
	 * @param array $attribute Attribute data.
	 * @return string button|dropdown|image|swatches
	 */
	protected function resolve_display( $attribute ) {
		$display      = $attribute['display'];
		$has_swatches = Compatibility\Variation_Swatches::is_active();

		if ( 'swatches' === $display && ! $has_swatches ) {
			$display = 'button';
		}

		if ( 'auto' === $display ) {
			$use_swatches = $has_swatches && wc_string_to_bool( Settings::instance()->get( 'use_swatches' ) );
			$display      = $use_swatches && Compatibility\Variation_Swatches::supports( $attribute['taxonomy'] ) ? 'swatches' : 'button';
		}

		return apply_filters( 'wcboost_linked_variations_display', $display, $attribute );
	}

	/**
	 * HTML attributes of an option link.
	 *
	 * @param array  $option Option.
	 * @param string $rel    Rel attribute.
	 * @param string $link   same|new|quick_view.
	 * @return string
	 */
	public static function link_attributes( $option, $rel = '', $link = 'same' ) {
		$attrs = [
			'href'         => esc_url( $option['url'] ),
			'data-product' => absint( $option['product_id'] ),
			'data-match'   => esc_attr( $option['status'] ),
		];
		$rels  = [];

		if ( $option['selected'] ) {
			$attrs['aria-current'] = 'page';
		}

		if ( $rel && ! $option['selected'] ) {
			$rels[] = $rel;
		}

		if ( 'new' === $link && ! $option['selected'] ) {
			$attrs['target'] = '_blank';
			$rels[]          = 'noopener';
		}

		if ( 'quick_view' === $link ) {
			$attrs['data-quick-view'] = '1';
		}

		if ( $rels ) {
			$attrs['rel'] = esc_attr( implode( ' ', $rels ) );
		}

		$html = '';

		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . $name . '="' . $value . '"';
		}

		return $html;
	}

	/**
	 * Tooltip markup for an option.
	 *
	 * @param array $option       Option.
	 * @param bool  $product_info Include the linked product's name, price and stock.
	 * @param bool  $show_name    Include the option name (for image options, which have no visible text).
	 * @return string
	 */
	public static function tooltip( $option, $product_info, $show_name = false ) {
		$lines = [];

		if ( $show_name ) {
			$lines[] = '<span class="wcboost-linked-variations__tooltip-name">' . esc_html( $option['term']['name'] ) . '</span>';
		}

		if ( $product_info ) {
			$target = $option['product_id'] ? wc_get_product( $option['product_id'] ) : null;

			if ( ! $target ) {
				$lines[] = '<span class="wcboost-linked-variations__tooltip-stock">' . esc_html__( 'Unavailable', 'wcboost-linked-variations' ) . '</span>';
			} else {
				$lines[] = '<span class="wcboost-linked-variations__tooltip-title">' . esc_html( $target->get_name() ) . '</span>';

				$price = $target->get_price_html();

				if ( $price ) {
					$lines[] = '<span class="wcboost-linked-variations__tooltip-price">' . wp_kses_post( $price ) . '</span>';
				}

				$availability = $target->get_availability();

				if ( ! empty( $availability['availability'] ) ) {
					$lines[] = '<span class="wcboost-linked-variations__tooltip-stock ' . esc_attr( $availability['class'] ) . '">' . esc_html( wp_strip_all_tags( $availability['availability'] ) ) . '</span>';
				}
			}
		}

		if ( empty( $lines ) ) {
			return '';
		}

		$class = 'wcboost-linked-variations__tooltip' . ( $product_info ? ' wcboost-linked-variations__tooltip--product' : '' );

		return '<span class="' . $class . '" role="tooltip">' . implode( '', $lines ) . '</span>';
	}

	/**
	 * CSS classes of an option.
	 *
	 * @param array $option Option.
	 * @return string
	 */
	public static function option_classes( $option ) {
		$classes = [ 'wcboost-linked-variations__option' ];

		if ( $option['selected'] ) {
			$classes[] = 'is-selected';
		}

		if ( 'disabled' === $option['status'] ) {
			$classes[] = 'is-disabled';
		}

		if ( 'closest' === $option['status'] ) {
			$classes[] = 'is-closest';
		}

		return implode( ' ', $classes );
	}
}
