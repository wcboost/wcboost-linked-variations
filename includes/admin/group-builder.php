<?php
/**
 * The one-screen group builder: pick products, fill the attribute grid, save.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations\Admin;

use WCBoost\LinkedVariations\Attributes;
use WCBoost\LinkedVariations\Group;
use WCBoost\LinkedVariations\Post_Type;
use WCBoost\LinkedVariations\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Group_Builder class.
 */
class Group_Builder {

	const NONCE       = 'wcboost_lv_save_group';
	const AJAX_NONCE  = 'wcboost_lv_builder';
	const MAX_PRODUCT = 200;

	/**
	 * Instance.
	 *
	 * @var Group_Builder
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Group_Builder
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
		add_action( 'add_meta_boxes_' . Post_Type::POST_TYPE, [ $this, 'add_meta_boxes' ] );
		add_action( 'save_post_' . Post_Type::POST_TYPE, [ $this, 'save' ], 10, 2 );
		add_action( 'wp_ajax_wcboost_lv_get_products', [ $this, 'ajax_get_products' ] );
		add_action( 'wp_ajax_wcboost_lv_get_terms', [ $this, 'ajax_get_terms' ] );
		add_action( 'wp_ajax_wcboost_lv_get_products_by_terms', [ $this, 'ajax_get_products_by_terms' ] );
	}

	/**
	 * Register the builder meta box.
	 */
	public function add_meta_boxes() {
		remove_meta_box( 'slugdiv', Post_Type::POST_TYPE, 'normal' );

		add_meta_box(
			'wcboost-lv-builder',
			__( 'Linked products', 'wcboost-linked-variations' ),
			[ $this, 'render' ],
			Post_Type::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render the builder. The UI itself is drawn by assets/js/admin-builder.js from the initial state.
	 *
	 * @param \WP_Post $post Group post.
	 */
	public function render( $post ) {
		$group      = Group::get( $post->ID );
		$attributes = [];

		foreach ( $group->get_attributes() as $attribute ) {
			$attributes[] = [
				'taxonomy' => $attribute['taxonomy'],
				'label'    => taxonomy_exists( $attribute['taxonomy'] ) ? wc_attribute_label( $attribute['taxonomy'] ) : $attribute['taxonomy'],
				'display'  => $attribute['display'],
			];
		}

		$rows      = $this->get_rows( $group->get_product_ids(), $post->ID );
		$suggested = false;

		// Opened from the "Link products" bulk action or a product's "Create a linked group" button.
		if ( 'auto-draft' === $post->post_status && ! empty( $_GET['wcboost_lv_products'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only prefills the form.
			$ids  = array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['wcboost_lv_products'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$rows = $this->get_rows( $ids, $post->ID );

			if ( empty( $attributes ) ) {
				$attributes = $this->suggest_attributes( $rows );
				$suggested  = ! empty( $attributes );
			}
		}

		$state = [
			'groupId'    => $post->ID,
			'attributes' => $attributes,
			'rows'       => $rows,
			'suggested'  => $suggested,
		];

		wp_nonce_field( self::NONCE, 'wcboost_lv_nonce' );

		// Static markup lives here; assets/js/admin-builder.js fills the attribute list, the grid and the issues.
		?>
		<div id="wcboost-lv-builder" class="wcboost-lv-builder" data-state="<?php echo esc_attr( wp_json_encode( $state ) ); ?>">
			<div class="wcboost-lv-builder__section">
				<h3><?php esc_html_e( 'Linking attributes', 'wcboost-linked-variations' ); ?></h3>
				<p class="description"><?php esc_html_e( 'The attributes shoppers switch between, e.g. Color and Storage. Pick an existing global attribute or type a new name; it is created when you save.', 'wcboost-linked-variations' ); ?></p>
				<ul class="wcboost-lv-attributes"></ul>
				<p><button type="button" class="button wcboost-lv-add-attribute"><?php esc_html_e( 'Add attribute', 'wcboost-linked-variations' ); ?></button></p>
				<datalist id="wcboost-lv-attribute-list">
					<?php foreach ( Attributes::get_all() as $global_attribute ) : ?>
						<option value="<?php echo esc_attr( $global_attribute['label'] ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
			</div>

			<div class="wcboost-lv-builder__section">
				<h3><?php esc_html_e( 'Products', 'wcboost-linked-variations' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Fill in one value per attribute for each product. Values are written to the products as global attribute terms when you save, and new terms are created for you.', 'wcboost-linked-variations' ); ?></p>

				<div class="wcboost-lv-toolbar">
					<select class="wc-product-search wcboost-lv-product-search" multiple="multiple" style="width: 100%;" data-action="woocommerce_json_search_products" data-placeholder="<?php esc_attr_e( 'Search for products to add…', 'wcboost-linked-variations' ); ?>"></select>
					<button type="button" class="button wcboost-lv-add-products"><?php esc_html_e( 'Add products', 'wcboost-linked-variations' ); ?></button>
					<span class="wcboost-lv-autofill">
						<button type="button" class="button wcboost-lv-autofill-toggle" aria-haspopup="true" aria-expanded="false">
							<?php esc_html_e( 'Auto-fill empty cells', 'wcboost-linked-variations' ); ?> <span class="dashicons dashicons-arrow-down-alt2"></span>
						</button>
						<span class="wcboost-lv-autofill-menu" hidden>
							<button type="button" class="button-link" data-source="title"><?php esc_html_e( 'From product titles', 'wcboost-linked-variations' ); ?></button>
							<button type="button" class="button-link" data-source="sku"><?php esc_html_e( 'From SKUs', 'wcboost-linked-variations' ); ?></button>
						</span>
					</span>
				</div>

				<details class="wcboost-lv-terms-source">
					<summary><?php esc_html_e( 'Add from categories / tags', 'wcboost-linked-variations' ); ?></summary>
					<div class="wcboost-lv-toolbar">
						<select class="wc-taxonomy-term-search wcboost-lv-category-search" multiple="multiple" style="width: 100%;" data-taxonomy="product_cat" data-return_id="true" data-minimum_input_length="1" data-placeholder="<?php esc_attr_e( 'Categories…', 'wcboost-linked-variations' ); ?>"></select>
						<select class="wc-taxonomy-term-search wcboost-lv-tag-search" multiple="multiple" style="width: 100%;" data-taxonomy="product_tag" data-return_id="true" data-minimum_input_length="1" data-placeholder="<?php esc_attr_e( 'Tags…', 'wcboost-linked-variations' ); ?>"></select>
						<button type="button" class="button wcboost-lv-add-from-terms"><?php esc_html_e( 'Add products', 'wcboost-linked-variations' ); ?></button>
					</div>
					<p class="description"><?php esc_html_e( 'Adds every product that is in one of the chosen categories and has one of the chosen tags.', 'wcboost-linked-variations' ); ?></p>
				</details>

				<div class="wcboost-lv-grid-wrapper"></div>
				<div class="wcboost-lv-datalists"></div>
			</div>

			<div class="wcboost-lv-issues" aria-live="polite"></div>
		</div>
		<input type="hidden" name="wcboost_lv_data" id="wcboost-lv-data" value="" />
		<?php
	}

	/**
	 * Product rows for the grid.
	 *
	 * @param int[] $product_ids Product IDs.
	 * @param int   $group_id    Current group.
	 * @return array[]
	 */
	public function get_rows( $product_ids, $group_id ) {
		$product_ids = array_slice( array_filter( array_map( 'absint', (array) $product_ids ) ), 0, self::MAX_PRODUCT );

		if ( empty( $product_ids ) ) {
			return [];
		}

		_prime_post_caches( $product_ids, false, true );
		update_object_term_cache( $product_ids, 'product' );

		$owners = Store::get_group_ids( $product_ids );
		$types  = wc_get_product_types();
		$rows   = [];

		foreach ( $product_ids as $product_id ) {
			$product = wc_get_product( $product_id );

			if ( ! $product || $product->is_type( 'variation' ) ) {
				continue;
			}

			$other = null;

			if ( isset( $owners[ $product_id ] ) && $owners[ $product_id ] !== (int) $group_id ) {
				$other = [
					'id'    => $owners[ $product_id ],
					'title' => get_the_title( $owners[ $product_id ] ),
					'url'   => get_edit_post_link( $owners[ $product_id ], 'raw' ),
				];
			}

			$image = $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );

			$rows[] = [
				'id'                   => $product_id,
				'title'                => html_entity_decode( $product->get_name() ),
				'sku'                  => $product->get_sku(),
				'image'                => $image,
				'editUrl'              => get_edit_post_link( $product_id, 'raw' ),
				'type'                 => isset( $types[ $product->get_type() ] ) ? $types[ $product->get_type() ] : $product->get_type(),
				'status'               => $product->get_status(),
				'canEdit'              => current_user_can( 'edit_product', $product_id ),
				'terms'                => (object) Attributes::get_product_terms( $product ),
				'variationTaxonomies'  => Attributes::get_variation_taxonomies( $product ),
				'otherGroup'           => $other,
			];
		}

		return $rows;
	}

	/**
	 * Guess linking attributes from products: global attributes every product
	 * has exactly one value for, and whose values differ between products.
	 *
	 * @param array[] $rows Product rows.
	 * @return array[]
	 */
	public function suggest_attributes( $rows ) {
		if ( count( $rows ) < 2 ) {
			return [];
		}

		$candidates = null;

		foreach ( $rows as $row ) {
			$single = [];

			foreach ( (array) $row['terms'] as $taxonomy => $names ) {
				if ( 1 === count( $names ) && ! in_array( $taxonomy, $row['variationTaxonomies'], true ) ) {
					$single[ $taxonomy ] = true;
				}
			}

			$candidates = null === $candidates ? array_keys( $single ) : array_values( array_intersect( $candidates, array_keys( $single ) ) );
		}

		$suggested = [];

		foreach ( (array) $candidates as $taxonomy ) {
			$values = [];

			foreach ( $rows as $row ) {
				$terms    = (array) $row['terms'];
				$values[] = strtolower( $terms[ $taxonomy ][0] );
			}

			if ( count( array_unique( $values ) ) > 1 ) {
				$suggested[] = [
					'taxonomy' => $taxonomy,
					'label'    => wc_attribute_label( $taxonomy ),
					'display'  => 'auto',
				];
			}
		}

		return array_slice( $suggested, 0, 3 );
	}

	/**
	 * AJAX: rows for all products in some categories and/or tags.
	 */
	public function ajax_get_products_by_terms() {
		check_ajax_referer( self::AJAX_NONCE, 'security' );

		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( null, 403 );
		}

		$categories = isset( $_POST['categories'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['categories'] ) ) ) : [];
		$tags       = isset( $_POST['tags'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['tags'] ) ) ) : [];
		$exclude    = isset( $_POST['exclude'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['exclude'] ) ) ) : [];
		$group_id   = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		$limit      = max( 0, self::MAX_PRODUCT - count( $exclude ) );

		if ( ( ! $categories && ! $tags ) || ! $limit ) {
			wp_send_json_success(
				[
					'rows'  => [],
					'total' => 0,
				]
			);
		}

		$tax_query = [ 'relation' => 'AND' ];

		if ( $categories ) {
			$tax_query[] = [
				'taxonomy' => 'product_cat',
				'terms'    => $categories,
			];
		}

		if ( $tags ) {
			$tax_query[] = [
				'taxonomy' => 'product_tag',
				'terms'    => $tags,
			];
		}

		$query = new \WP_Query(
			[
				'post_type'      => 'product',
				'post_status'    => [ 'publish', 'private', 'draft', 'pending', 'future' ],
				'tax_query'      => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'post__not_in'   => $exclude, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
				'posts_per_page' => $limit,
				'orderby'        => [
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				],
				'fields'         => 'ids',
			]
		);

		wp_send_json_success(
			[
				'rows'  => $this->get_rows( $query->posts, $group_id ),
				'total' => (int) $query->found_posts,
			]
		);
	}

	/**
	 * AJAX: product rows for newly picked products.
	 */
	public function ajax_get_products() {
		check_ajax_referer( self::AJAX_NONCE, 'security' );

		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( null, 403 );
		}

		$ids      = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : [];
		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;

		wp_send_json_success( $this->get_rows( $ids, $group_id ) );
	}

	/**
	 * AJAX: existing term names of an attribute, for autocomplete and auto-fill.
	 */
	public function ajax_get_terms() {
		check_ajax_referer( self::AJAX_NONCE, 'security' );

		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( null, 403 );
		}

		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_title( wp_unslash( $_GET['taxonomy'] ) ) : '';

		if ( ! $taxonomy || ! taxonomy_is_product_attribute( $taxonomy ) ) {
			wp_send_json_success( [] );
		}

		wp_send_json_success( Attributes::get_term_names( $taxonomy ) );
	}

	/**
	 * Save the group: create attributes and terms, write them to products, rebuild the index.
	 *
	 * @param int      $post_id Group ID.
	 * @param \WP_Post $post    Group post.
	 */
	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['wcboost_lv_nonce'], $_POST['wcboost_lv_data'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wcboost_lv_nonce'] ) ), self::NONCE ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$payload = json_decode( wp_unslash( $_POST['wcboost_lv_data'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded JSON, every field is sanitized below.

		if ( ! is_array( $payload ) ) {
			return;
		}

		Admin::instance()->add_notices( $this->save_group( $post_id, $payload ) );
	}

	/**
	 * Apply the builder's data to a group.
	 *
	 * 1. Resolve the linking attributes, creating new global attributes from typed names.
	 * 2. Write one term per attribute to each product, creating new terms as needed.
	 * 3. Save the product list.
	 * 4. Validate the result and report it.
	 *
	 * @param int   $group_id Group ID.
	 * @param array $payload  { attributes: [ { taxonomy, label, display } ], products: [ { id, values: [] } ] }.
	 *                        Each product's values are in the same order as the attributes.
	 * @return array[] Notices: [ type, message ] pairs.
	 */
	public function save_group( $group_id, $payload ) {
		$group = Group::get( $group_id );

		if ( ! $group ) {
			return [];
		}

		$notices          = [];
		$can_manage_terms = current_user_can( 'manage_product_terms' );

		// 1. Attributes. $columns maps each column of the grid to its taxonomy (null when unusable).
		$columns    = [];
		$attributes = [];
		$input      = isset( $payload['attributes'] ) && is_array( $payload['attributes'] ) ? array_values( $payload['attributes'] ) : [];

		foreach ( $input as $index => $attribute ) {
			$taxonomy = isset( $attribute['taxonomy'] ) ? sanitize_title( $attribute['taxonomy'] ) : '';
			$label    = isset( $attribute['label'] ) ? sanitize_text_field( $attribute['label'] ) : '';

			if ( ! $taxonomy || ! taxonomy_is_product_attribute( $taxonomy ) ) {
				$taxonomy = $label ? Attributes::find_by_label( $label ) : '';
			}

			if ( ! $taxonomy && $label ) {
				if ( ! $can_manage_terms ) {
					/* translators: %s: attribute name */
					$notices[] = [ 'error', sprintf( __( 'You are not allowed to create the attribute "%s".', 'wcboost-linked-variations' ), $label ) ];
				} else {
					$created = Attributes::ensure_attribute( $label );

					if ( is_wp_error( $created ) ) {
						/* translators: 1: attribute name, 2: error message */
						$notices[] = [ 'error', sprintf( __( 'Could not create the attribute "%1$s": %2$s', 'wcboost-linked-variations' ), $label, $created->get_error_message() ) ];
					} else {
						$taxonomy = $created;
						/* translators: %s: attribute name */
						$notices[] = [ 'success', sprintf( __( 'Created the global attribute "%s".', 'wcboost-linked-variations' ), $label ) ];
					}
				}
			}

			// An attribute picked twice keeps its first column only.
			if ( ! $taxonomy || in_array( $taxonomy, $columns, true ) ) {
				$columns[ $index ] = null;
				continue;
			}

			$columns[ $index ] = $taxonomy;
			$attributes[]      = [
				'taxonomy' => $taxonomy,
				'display'  => isset( $attribute['display'] ) ? sanitize_key( $attribute['display'] ) : 'auto',
			];
		}

		$group->set_attributes( $attributes );

		// 2. Products. $rows keeps each product's values by taxonomy, for validation.
		$rows        = [];
		$product_ids = [];
		$updated     = 0;
		$new_terms   = 0;
		$input       = isset( $payload['products'] ) && is_array( $payload['products'] ) ? array_slice( array_values( $payload['products'] ), 0, self::MAX_PRODUCT ) : [];
		$owners      = Store::get_group_ids( wp_list_pluck( $input, 'id' ) );

		foreach ( $input as $row ) {
			$product_id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
			$product    = $product_id ? wc_get_product( $product_id ) : null;

			if ( ! $product || $product->is_type( 'variation' ) ) {
				continue;
			}

			$values = [];

			foreach ( $columns as $index => $taxonomy ) {
				if ( $taxonomy ) {
					$values[ $taxonomy ] = isset( $row['values'][ $index ] ) ? trim( sanitize_text_field( (string) $row['values'][ $index ] ) ) : '';
				}
			}

			$rows[] = [
				'product' => $product,
				'values'  => $values,
			];

			// Products in another group are reported by the validator, not added.
			if ( isset( $owners[ $product_id ] ) && $owners[ $product_id ] !== (int) $group_id ) {
				continue;
			}

			$product_ids[] = $product_id;

			if ( ! current_user_can( 'edit_product', $product_id ) ) {
				continue;
			}

			$variation_taxonomies = Attributes::get_variation_taxonomies( $product );
			$terms                = [];

			foreach ( $values as $taxonomy => $value ) {
				if ( '' === $value || in_array( $taxonomy, $variation_taxonomies, true ) ) {
					continue;
				}

				$term_id = Attributes::find_term( $taxonomy, $value );

				if ( ! $term_id ) {
					if ( ! $can_manage_terms ) {
						/* translators: %s: term name */
						$notices[] = [ 'error', sprintf( __( 'You are not allowed to create the term "%s".', 'wcboost-linked-variations' ), $value ) ];
						continue;
					}

					$term_id = Attributes::ensure_term( $taxonomy, $value );

					if ( is_wp_error( $term_id ) ) {
						/* translators: 1: term name, 2: error message */
						$notices[] = [ 'error', sprintf( __( 'Could not create "%1$s": %2$s', 'wcboost-linked-variations' ), $value, $term_id->get_error_message() ) ];
						continue;
					}

					++$new_terms;
				}

				$terms[ $taxonomy ] = $term_id;
			}

			if ( $terms && Attributes::set_product_terms( $product, $terms ) ) {
				++$updated;
			}
		}

		// 3. The product list.
		$group->set_product_ids( $product_ids );

		if ( $updated ) {
			/* translators: %d: number of products */
			$notices[] = [ 'success', sprintf( _n( 'Updated the attributes of %d product.', 'Updated the attributes of %d products.', $updated, 'wcboost-linked-variations' ), $updated ) ];
		}

		if ( $new_terms ) {
			/* translators: %d: number of terms */
			$notices[] = [ 'success', sprintf( _n( 'Created %d new attribute term.', 'Created %d new attribute terms.', $new_terms, 'wcboost-linked-variations' ), $new_terms ) ];
		}

		// 4. Validation.
		return array_merge( $notices, Validator::validate( $group_id, $rows ) );
	}
}
