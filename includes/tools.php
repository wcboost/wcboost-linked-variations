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
	 * Posts in the current WordPress import: ID in the file => ID on this site.
	 *
	 * @var int[]
	 */
	protected $imported_ids = [];

	/**
	 * Post IDs saved in the meta of posts this import created: post ID => meta key => value in the file.
	 *
	 * @var array
	 */
	protected $imported_meta = [];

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
		add_action( 'import_post_meta', [ $this, 'on_import_post_meta' ], 10, 3 );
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
	 * Post types whose IDs the plugin saves in post meta.
	 *
	 * @return string[]
	 */
	protected static function referenced_post_types() {
		return [ 'product', 'product_variation', Post_Type::POST_TYPE ];
	}

	/**
	 * Remember the new ID of an imported post.
	 *
	 * @param int|\WP_Error $post_id     New post ID.
	 * @param int           $original_id Post ID in the import file.
	 * @param array         $postdata    Post data.
	 */
	public function on_import_post( $post_id, $original_id, $postdata ) {
		if ( ! $post_id || is_wp_error( $post_id ) || empty( $postdata['post_type'] ) ) {
			return;
		}

		if ( in_array( $postdata['post_type'], self::referenced_post_types(), true ) ) {
			$this->imported_ids[ absint( $original_id ) ] = absint( $post_id );
			$this->imported_meta[ absint( $post_id ) ]    = [];
		}
	}

	/**
	 * Remember posts the importer skips because this site already has them.
	 *
	 * @param int   $post_exists Existing post ID, 0 if there is none.
	 * @param array $post        Post in the import file.
	 * @return int Unchanged.
	 */
	public function on_import_existing_post( $post_exists, $post ) {
		if ( $post_exists && ! empty( $post['post_id'] ) && get_post_type( $post_exists ) === $post['post_type'] && in_array( $post['post_type'], self::referenced_post_types(), true ) ) {
			$this->imported_ids[ absint( $post['post_id'] ) ] = absint( $post_exists );
		}

		return $post_exists;
	}

	/**
	 * Remember the post IDs saved in an imported post's meta.
	 *
	 * Posts that were already on this site are left alone.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Meta value in the import file.
	 */
	public function on_import_post_meta( $post_id, $key, $value ) {
		$keys = [ Group::META_PRODUCTS, Converter::META_CONVERTED_TO, Converter::META_REDIRECT_TO, Converter::META_CONVERTED_FROM ];

		if ( isset( $this->imported_meta[ $post_id ] ) && in_array( $key, $keys, true ) ) {
			$this->imported_meta[ $post_id ][ $key ] = $value;
		}
	}

	/**
	 * Point imported groups and converted products to the imported posts, then rebuild the index.
	 *
	 * A post gets a new ID when its old one is taken on this site, so the IDs
	 * saved in meta can belong to unrelated posts. WP-CLI can import several
	 * files in one request, with a group and its products in different files,
	 * so the values are always mapped from the IDs in the file.
	 */
	public function on_import_end() {
		foreach ( $this->imported_meta as $post_id => $meta ) {
			foreach ( $meta as $key => $value ) {
				if ( is_array( $value ) ) {
					$new_value = array_values( array_unique( array_map( [ $this, 'map_imported_id' ], $value ) ) );
				} else {
					$new_value = $this->map_imported_id( $value );
				}

				update_post_meta( $post_id, $key, $new_value );
			}
		}

		$this->rebuild_index();
	}

	/**
	 * The ID on this site of a post in the import file.
	 *
	 * @param int $file_id Post ID in the file.
	 * @return int The same ID when the post was not in the import.
	 */
	protected function map_imported_id( $file_id ) {
		$file_id = absint( $file_id );

		return isset( $this->imported_ids[ $file_id ] ) ? $this->imported_ids[ $file_id ] : $file_id;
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
