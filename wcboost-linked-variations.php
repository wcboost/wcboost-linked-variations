<?php
/**
 * Plugin Name: WCBoost - Linked Variations
 * Description: Link separate products together and show them on the product page as if they were variations. Set up a whole group, attributes included, from one screen.
 * Plugin URI: https://wcboost.com/plugin/woocommerce-linked-variations/
 * Author: WCBoost
 * Version: 1.1.0
 * Author URI: https://wcboost.com/
 *
 * Text Domain: wcboost-linked-variations
 * Domain Path: /languages/
 *
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 * Requires at least: 6.3
 * WC requires at least: 8.0
 * WC tested up to: 11.4
 * License: GPLv3 or later
 *
 * @package WCBoost\LinkedVariations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'WCBOOST_LINKED_VARIATIONS_VERSION', '1.1.0' );
define( 'WCBOOST_LINKED_VARIATIONS_FILE', __FILE__ );

require_once plugin_dir_path( __FILE__ ) . 'includes/plugin.php';

// Declare compatibility with WooCommerce features.
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		// The "Linked variations" box on the product screen is a classic meta box, which the new product editor does not show.
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'product_block_editor', __FILE__, false );
	}
} );

register_activation_hook( __FILE__, [ '\WCBoost\LinkedVariations\Install', 'activate' ] );

add_action( 'plugins_loaded', function () {
	if ( ! function_exists( 'WC' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>';
			esc_html_e( 'WCBoost - Linked Variations requires WooCommerce to be installed and active.', 'wcboost-linked-variations' );
			echo '</p></div>';
		} );
		return;
	}

	\WCBoost\LinkedVariations\Plugin::instance();
} );
