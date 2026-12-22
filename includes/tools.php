<?php
/**
 * Maintenance tools: WooCommerce > Status > Tools and imports.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Tools class.
 */
class Tools {

	const REBUILD_TOOL = 'wcboost_linked_variations_rebuild_index';

	/**
	 * Instance.
	 *
	 * @var Tools
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Tools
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
		add_filter( 'woocommerce_debug_tools', [ $this, 'register_tools' ] );

		// The WordPress importer brings groups back without the index table.
		add_action( 'import_end', [ $this, 'rebuild_index' ] );
	}

	/**
	 * Add the "Rebuild linked variations index" tool.
	 *
	 * @param array $tools Tools.
	 * @return array
	 */
	public function register_tools( $tools ) {
		$tools[ self::REBUILD_TOOL ] = [
			'name'     => __( 'Rebuild linked variations index', 'wcboost-linked-variations' ),
			'button'   => __( 'Rebuild index', 'wcboost-linked-variations' ),
			'desc'     => __( 'Rebuild the list of which product belongs to which linked variations group from the saved groups. Use it after moving the site or importing groups, or when the selector no longer shows on product pages.', 'wcboost-linked-variations' ),
			'callback' => [ $this, 'run_rebuild_tool' ],
		];

		return $tools;
	}

	/**
	 * Run the rebuild from the Tools screen.
	 *
	 * @return string Message shown after the tool runs.
	 */
	public function run_rebuild_tool() {
		$result  = $this->rebuild_index();
		$message = sprintf(
			/* translators: 1: number of groups, 2: number of products */
			__( 'Linked variations index rebuilt: %1$d groups, %2$d products.', 'wcboost-linked-variations' ),
			$result['groups'],
			$result['products']
		);

		if ( $result['skipped'] ) {
			$message .= ' ' . sprintf(
				/* translators: %s: comma-separated product IDs */
				__( 'These products are listed in more than one group and were kept in the oldest one: %s.', 'wcboost-linked-variations' ),
				implode( ', ', array_map( 'absint', $result['skipped'] ) )
			);
		}

		return $message;
	}

	/**
	 * Rebuild the index.
	 *
	 * @return array See Install::rebuild_index().
	 */
	public function rebuild_index() {
		return Install::rebuild_index();
	}
}
