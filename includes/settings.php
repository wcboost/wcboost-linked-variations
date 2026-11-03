<?php
/**
 * Plugin settings, in WooCommerce > Settings > Products > Linked variations.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Settings class.
 */
class Settings {

	const SECTION = 'wcboost_linked_variations';
	const PREFIX  = 'wcboost_linked_variations_';

	/**
	 * Instance.
	 *
	 * @var Settings
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Settings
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
		add_filter( 'woocommerce_get_sections_products', [ $this, 'add_section' ] );
		add_filter( 'woocommerce_get_settings_products', [ $this, 'get_settings' ], 10, 2 );
		add_action( 'woocommerce_update_options_products_' . self::SECTION, [ Cache::instance(), 'flush_all' ] );
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public function defaults() {
		return [
			'position'           => 'after_price',
			'fallback'           => 'closest',
			'show_label'         => 'yes',
			'hide_hidden'        => 'yes',
			'hide_out_of_stock'  => 'no',
			'hide_unpurchasable' => 'no',
			'nofollow'           => 'no',
			'link_target'        => 'same',
			'tooltip'            => 'no',
			'use_swatches'       => 'yes',
			'archive_position'   => 'none',
			'archive_attributes' => 'first',
			'archive_limit'      => 5,
			'archive_link'       => 'same',
		];
	}

	/**
	 * Get an option.
	 *
	 * @param string $name Option name without prefix.
	 * @return mixed
	 */
	public function get( $name ) {
		$defaults = $this->defaults();
		$default  = isset( $defaults[ $name ] ) ? $defaults[ $name ] : '';
		$value    = get_option( self::PREFIX . $name, $default );

		return apply_filters( 'wcboost_linked_variations_setting_' . $name, $value );
	}

	/**
	 * Register the section.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public function add_section( $sections ) {
		$sections[ self::SECTION ] = __( 'Linked variations', 'wcboost-linked-variations' );

		return $sections;
	}

	/**
	 * Settings fields.
	 *
	 * @param array  $settings Settings.
	 * @param string $section  Current section.
	 * @return array
	 */
	public function get_settings( $settings, $section = '' ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}

		$defaults = $this->defaults();
		$fields   = [
			[
				'title' => __( 'Linked variations', 'wcboost-linked-variations' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: %s: link to the groups screen */
					__( 'Display settings for linked products. Manage groups in <a href="%s">Products &rsaquo; Linked Variations</a>.', 'wcboost-linked-variations' ),
					esc_url( admin_url( 'edit.php?post_type=' . Post_Type::POST_TYPE ) )
				),
				'id'    => self::PREFIX . 'options',
			],
			[
				'title'    => __( 'Position', 'wcboost-linked-variations' ),
				'desc'     => __( 'Where the selector appears on the product page. Use the shortcode [wcboost_linked_variations] or the "Linked Variations" block for custom placement.', 'wcboost-linked-variations' ),
				'id'       => self::PREFIX . 'position',
				'type'     => 'select',
				'class'    => 'wc-enhanced-select',
				'default'  => $defaults['position'],
				'desc_tip' => true,
				'options'  => [
					'before_title'       => __( 'Before the title', 'wcboost-linked-variations' ),
					'after_title'        => __( 'After the title', 'wcboost-linked-variations' ),
					'after_price'        => __( 'After the price', 'wcboost-linked-variations' ),
					'before_add_to_cart' => __( 'Before the add to cart button', 'wcboost-linked-variations' ),
					'after_add_to_cart'  => __( 'After the add to cart button', 'wcboost-linked-variations' ),
					'after_meta'         => __( 'After the product meta', 'wcboost-linked-variations' ),
					'none'               => __( 'Manual (shortcode or block only)', 'wcboost-linked-variations' ),
				],
			],
			[
				'title'    => __( 'Missing combinations', 'wcboost-linked-variations' ),
				'desc'     => __( 'What to do with an option when no product matches it together with the current selection of the other attributes.', 'wcboost-linked-variations' ),
				'id'       => self::PREFIX . 'fallback',
				'type'     => 'select',
				'class'    => 'wc-enhanced-select',
				'default'  => $defaults['fallback'],
				'desc_tip' => true,
				'options'  => [
					'closest' => __( 'Link to the closest matching product', 'wcboost-linked-variations' ),
					'disable' => __( 'Show the option as unavailable', 'wcboost-linked-variations' ),
					'hide'    => __( 'Hide the option', 'wcboost-linked-variations' ),
				],
			],
			[
				'title'   => __( 'Selected value', 'wcboost-linked-variations' ),
				'desc'    => __( 'Show the selected value next to the attribute name', 'wcboost-linked-variations' ),
				'id'      => self::PREFIX . 'show_label',
				'type'    => 'checkbox',
				'default' => $defaults['show_label'],
			],
			[
				'title'         => __( 'Exclude products', 'wcboost-linked-variations' ),
				'desc'          => __( 'Hidden products (catalog visibility "Hidden" or password protected)', 'wcboost-linked-variations' ),
				'id'            => self::PREFIX . 'hide_hidden',
				'type'          => 'checkbox',
				'default'       => $defaults['hide_hidden'],
				'checkboxgroup' => 'start',
			],
			[
				'desc'          => __( 'Out of stock products', 'wcboost-linked-variations' ),
				'id'            => self::PREFIX . 'hide_out_of_stock',
				'type'          => 'checkbox',
				'default'       => $defaults['hide_out_of_stock'],
				'checkboxgroup' => '',
			],
			[
				'desc'          => __( 'Products that cannot be purchased', 'wcboost-linked-variations' ),
				'id'            => self::PREFIX . 'hide_unpurchasable',
				'type'          => 'checkbox',
				'default'       => $defaults['hide_unpurchasable'],
				'checkboxgroup' => 'end',
			],
			[
				'title'    => __( 'Open links in', 'wcboost-linked-variations' ),
				'id'       => self::PREFIX . 'link_target',
				'type'     => 'select',
				'class'    => 'wc-enhanced-select',
				'default'  => $defaults['link_target'],
				'options'  => [
					'same' => __( 'The same tab', 'wcboost-linked-variations' ),
					'new'  => __( 'A new tab', 'wcboost-linked-variations' ),
				],
			],
			[
				'title'   => __( 'Tooltip', 'wcboost-linked-variations' ),
				'desc'    => __( 'Show the linked product\'s name, price and stock when hovering an option', 'wcboost-linked-variations' ),
				'id'      => self::PREFIX . 'tooltip',
				'type'    => 'checkbox',
				'default' => $defaults['tooltip'],
			],
			[
				'title'   => __( 'Nofollow links', 'wcboost-linked-variations' ),
				'desc'    => __( 'Add rel="nofollow" to links between linked products', 'wcboost-linked-variations' ),
				'id'      => self::PREFIX . 'nofollow',
				'type'    => 'checkbox',
				'default' => $defaults['nofollow'],
			],
		];

		if ( Compatibility\Variation_Swatches::is_active() ) {
			$fields[] = [
				'title'   => __( 'Swatches', 'wcboost-linked-variations' ),
				'desc'    => __( 'Use WCBoost Variation Swatches styles for attributes set to "Auto"', 'wcboost-linked-variations' ),
				'id'      => self::PREFIX . 'use_swatches',
				'type'    => 'checkbox',
				'default' => $defaults['use_swatches'],
			];
		}

		$fields[] = [
			'type' => 'sectionend',
			'id'   => self::PREFIX . 'options',
		];

		$fields[] = [
			'title' => __( 'Shop pages', 'wcboost-linked-variations' ),
			'type'  => 'title',
			'desc'  => __( 'Show linked options on product cards in the shop, categories, search results and product blocks.', 'wcboost-linked-variations' ),
			'id'    => self::PREFIX . 'archive_options',
		];

		$fields[] = [
			'title'   => __( 'Position', 'wcboost-linked-variations' ),
			'id'      => self::PREFIX . 'archive_position',
			'type'    => 'select',
			'class'   => 'wc-enhanced-select',
			'default' => $defaults['archive_position'],
			'options' => [
				'none'              => __( 'Do not show on product cards', 'wcboost-linked-variations' ),
				'after_price'       => __( 'Below the price', 'wcboost-linked-variations' ),
				'after_add_to_cart' => __( 'After the add to cart button', 'wcboost-linked-variations' ),
			],
		];

		$fields[] = [
			'title'   => __( 'Attributes', 'wcboost-linked-variations' ),
			'id'      => self::PREFIX . 'archive_attributes',
			'type'    => 'select',
			'class'   => 'wc-enhanced-select',
			'default' => $defaults['archive_attributes'],
			'options' => [
				'first' => __( 'First linking attribute only', 'wcboost-linked-variations' ),
				'all'   => __( 'All linking attributes', 'wcboost-linked-variations' ),
			],
		];

		$fields[] = [
			'title'             => __( 'Options per attribute', 'wcboost-linked-variations' ),
			'desc'              => __( 'Extra options are replaced by a "+N" link to the product. 0 shows all.', 'wcboost-linked-variations' ),
			'desc_tip'          => true,
			'id'                => self::PREFIX . 'archive_limit',
			'type'              => 'number',
			'default'           => $defaults['archive_limit'],
			'css'               => 'width: 80px;',
			'custom_attributes' => [
				'min'  => 0,
				'step' => 1,
			],
		];

		$fields[] = [
			'title'   => __( 'Clicking an option', 'wcboost-linked-variations' ),
			'id'      => self::PREFIX . 'archive_link',
			'type'    => 'select',
			'class'   => 'wc-enhanced-select',
			'default' => $defaults['archive_link'],
			'options' => [
				'same'       => __( 'Opens the product in the same tab', 'wcboost-linked-variations' ),
				'new'        => __( 'Opens the product in a new tab', 'wcboost-linked-variations' ),
				'quick_view' => __( 'Opens a quick view', 'wcboost-linked-variations' ),
			],
		];

		$fields[] = [
			'type' => 'sectionend',
			'id'   => self::PREFIX . 'archive_options',
		];

		return apply_filters( 'wcboost_linked_variations_settings', $fields );
	}
}
