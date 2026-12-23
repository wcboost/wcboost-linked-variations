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
	 * Products in the current WordPress import: ID in the file => ID on this site.
	 *
	 * @var int[]
	 */
	protected $imported_products = [];

	/**
	 * Groups created by the current WordPress import: group ID => product IDs as in the file.
	 *
	 * Null until the group's meta has been read.
	 *
	 * @var array
	 */
	protected $imported_groups = [];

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
		add_action( 'wp_import_insert_post', [ $this, 'on_import_post' ], 10, 3 );
		add_filter( 'wp_import_existing_post', [ $this, 'on_import_existing_post' ], 999, 2 );
		add_action( 'import_end', [ $this, 'on_import_end' ] );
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
	 * Remember the new ID of an imported product or group.
	 *
	 * @param int|\WP_Error $post_id     New post ID.
	 * @param int           $original_id Post ID in the import file.
	 * @param array         $postdata    Post data.
	 */
	public function on_import_post( $post_id, $original_id, $postdata ) {
		if ( ! $post_id || is_wp_error( $post_id ) || empty( $postdata['post_type'] ) ) {
			return;
		}

		if ( 'product' === $postdata['post_type'] ) {
			$this->imported_products[ absint( $original_id ) ] = absint( $post_id );
		} elseif ( Post_Type::POST_TYPE === $postdata['post_type'] ) {
			$this->imported_groups[ absint( $post_id ) ] = null;
		}
	}

	/**
	 * Remember products the importer skips because this site already has them.
	 *
	 * @param int   $post_exists Existing post ID, 0 if there is none.
	 * @param array $post        Post in the import file.
	 * @return int Unchanged.
	 */
	public function on_import_existing_post( $post_exists, $post ) {
		if ( $post_exists && ! empty( $post['post_id'] ) && 'product' === get_post_type( $post_exists ) && 'product' === $post['post_type'] ) {
			$this->imported_products[ absint( $post['post_id'] ) ] = absint( $post_exists );
		}

		return $post_exists;
	}

	/**
	 * Point imported groups to the imported products, then rebuild the index.
	 *
	 * A product gets a new ID when its old one is taken on this site, so the
	 * IDs saved in the group can belong to unrelated products. WP-CLI can
	 * import several files in one request, with a group and its products in
	 * different files, so the list is always mapped from the IDs in the file.
	 */
	public function on_import_end() {
		foreach ( $this->imported_groups as $group_id => $file_ids ) {
			$group = Group::get( $group_id );

			if ( ! $group ) {
				continue;
			}

			if ( null === $file_ids ) {
				$file_ids                           = $group->get_product_ids();
				$this->imported_groups[ $group_id ] = $file_ids;
			}

			$product_ids = [];

			foreach ( $file_ids as $file_id ) {
				$product_ids[] = isset( $this->imported_products[ $file_id ] ) ? $this->imported_products[ $file_id ] : $file_id;
			}

			update_post_meta( $group_id, Group::META_PRODUCTS, array_values( array_unique( $product_ids ) ) );
		}

		$this->rebuild_index();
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
