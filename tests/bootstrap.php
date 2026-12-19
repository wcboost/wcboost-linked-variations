<?php
/**
 * PHPUnit bootstrap file.
 *
 * Loads the WordPress test suite (from the wp-phpunit Composer package),
 * WooCommerce and this plugin, then runs the installers so the membership
 * table exists before the first test.
 *
 * Environment variables:
 * - WP_CORE_DIR: path to a WordPress install (default /tmp/wordpress).
 * - WC_PLUGIN_FILE_PATH: path to woocommerce.php (default {WP_CORE_DIR}/wp-content/plugins/woocommerce/woocommerce.php).
 * - WP_DB_NAME, WP_DB_USER, WP_DB_PASSWORD, WP_DB_HOST: test database.
 *
 * @package WCBoost\LinkedVariations\Tests
 */

$wcboost_lv_root = dirname( __DIR__ );

require_once $wcboost_lv_root . '/vendor/autoload.php';

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv

$wcboost_lv_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $wcboost_lv_tests_dir ) {
	$wcboost_lv_tests_dir = getenv( 'WP_PHPUNIT__DIR' );
}

if ( ! $wcboost_lv_tests_dir || ! file_exists( $wcboost_lv_tests_dir . '/includes/functions.php' ) ) {
	echo 'Could not find the WordPress test library. Run "composer install" first.' . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

require_once $wcboost_lv_tests_dir . '/includes/functions.php';

/**
 * Load WooCommerce and the plugin as must-use plugins.
 */
tests_add_filter(
	'muplugins_loaded',
	function () use ( $wcboost_lv_root ) {
		$wc_file = getenv( 'WC_PLUGIN_FILE_PATH' );

		if ( ! $wc_file ) {
			$wc_file = rtrim( getenv( 'WP_CORE_DIR' ) ? getenv( 'WP_CORE_DIR' ) : '/tmp/wordpress', '/\\' ) . '/wp-content/plugins/woocommerce/woocommerce.php';
		}

		if ( ! file_exists( $wc_file ) ) {
			echo 'WooCommerce not found at ' . $wc_file . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit( 1 );
		}

		require_once $wc_file;
		require_once $wcboost_lv_root . '/wcboost-linked-variations.php';
	}
);

/**
 * Install WooCommerce and the plugin table.
 */
tests_add_filter(
	'setup_theme',
	function () {
		\WC_Install::install();
		\WCBoost\LinkedVariations\Install::activate();

		// Reload capabilities after WooCommerce added its roles.
		$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		wp_roles();

		echo 'Using WordPress ' . get_bloginfo( 'version' ) . ', WooCommerce ' . WC()->version . ', PHP ' . PHP_VERSION . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
);

require $wcboost_lv_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/includes/class-unit-test-case.php';
