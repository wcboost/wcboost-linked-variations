<?php
/**
 * Main plugin class.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/install.php';

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * The single instance of the class.
	 *
	 * @var Plugin
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Plugin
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
	private function __construct() {
		$this->load_files();
		$this->init();
	}

	/**
	 * Load required files.
	 */
	private function load_files() {
		require_once __DIR__ . '/store.php';
		require_once __DIR__ . '/group.php';
		require_once __DIR__ . '/post-type.php';
		require_once __DIR__ . '/attributes.php';
		require_once __DIR__ . '/cache.php';
		require_once __DIR__ . '/resolver.php';
		require_once __DIR__ . '/settings.php';
		require_once __DIR__ . '/frontend.php';
		require_once __DIR__ . '/archive.php';
		require_once __DIR__ . '/quick-view.php';
		require_once __DIR__ . '/converter.php';
		require_once __DIR__ . '/block.php';
		require_once __DIR__ . '/tools.php';
		require_once __DIR__ . '/compatibility/variation-swatches.php';
		require_once __DIR__ . '/compatibility/wpml.php';
		require_once __DIR__ . '/compatibility/csv.php';

		if ( is_admin() ) {
			require_once __DIR__ . '/admin/validator.php';
			require_once __DIR__ . '/admin/group-builder.php';
			require_once __DIR__ . '/admin/admin.php';
			require_once __DIR__ . '/admin/product-screens.php';
		}
	}

	/**
	 * Initialize components.
	 */
	private function init() {
		add_action( 'init', [ $this, 'load_textdomain' ], 0 );
		add_action( 'admin_init', [ Install::class, 'maybe_update' ] );

		Post_Type::instance();
		Cache::instance();
		Settings::instance();
		Frontend::instance();
		Archive::instance();
		Quick_View::instance();
		Converter::instance();
		Block::instance();
		Tools::instance();
		Compatibility\WPML::instance();
		Compatibility\CSV::instance();

		if ( is_admin() ) {
			Admin\Admin::instance();
			Admin\Group_Builder::instance();
			Admin\Product_Screens::instance();
		}
	}

	/**
	 * Load the text domain.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'wcboost-linked-variations', false, dirname( plugin_basename( WCBOOST_LINKED_VARIATIONS_FILE ) ) . '/languages/' );
	}

	/**
	 * Plugin URL helper.
	 *
	 * @param string $path Relative path.
	 * @return string
	 */
	public static function url( $path = '' ) {
		return plugins_url( $path, WCBOOST_LINKED_VARIATIONS_FILE );
	}

	/**
	 * Plugin path helper.
	 *
	 * @param string $path Relative path.
	 * @return string
	 */
	public static function path( $path = '' ) {
		return plugin_dir_path( WCBOOST_LINKED_VARIATIONS_FILE ) . ltrim( $path, '/' );
	}
}
