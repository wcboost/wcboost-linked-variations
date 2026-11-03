<?php
/**
 * WPML / WooCommerce Multilingual compatibility.
 *
 * Groups are built from products in the default language. On a translated
 * product page, the product is mapped back to its original to find the group,
 * and every member is mapped to its translation in the current language, so
 * links, titles and term names are all in that language.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations\Compatibility;

defined( 'ABSPATH' ) || exit;

/**
 * WPML class.
 */
class WPML {

	/**
	 * Instance.
	 *
	 * @var WPML
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return WPML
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
		// WPML defines this constant when it loads, before plugins_loaded.
		if ( ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return;
		}

		add_filter( 'wcboost_linked_variations_lookup_product_id', [ $this, 'to_default_language' ] );
		add_filter( 'wcboost_linked_variations_member_product_id', [ $this, 'to_current_language' ] );
		add_filter( 'wcboost_linked_variations_cache_context', [ $this, 'cache_context' ] );
	}

	/**
	 * Map a product to its default-language original.
	 *
	 * @param int $product_id Product ID.
	 * @return int
	 */
	public function to_default_language( $product_id ) {
		$default = apply_filters( 'wpml_default_language', null );

		return (int) apply_filters( 'wpml_object_id', $product_id, 'product', true, $default );
	}

	/**
	 * Map a product to the current language.
	 *
	 * @param int $product_id Product ID.
	 * @return int
	 */
	public function to_current_language( $product_id ) {
		return (int) apply_filters( 'wpml_object_id', $product_id, 'product', true );
	}

	/**
	 * Cache per language.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function cache_context( $context ) {
		return $context . (string) apply_filters( 'wpml_current_language', null );
	}
}
