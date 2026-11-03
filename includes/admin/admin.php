<?php
/**
 * Admin screens: assets, notices, list table columns.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations\Admin;

use WCBoost\LinkedVariations\Attributes;
use WCBoost\LinkedVariations\Group;
use WCBoost\LinkedVariations\Plugin;
use WCBoost\LinkedVariations\Post_Type;
use WCBoost\LinkedVariations\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin class.
 */
class Admin {

	/**
	 * Instance.
	 *
	 * @var Admin
	 */
	protected static $instance = null;

	/**
	 * Main instance.
	 *
	 * @return Admin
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
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
		add_action( 'admin_notices', [ $this, 'print_notices' ] );
		add_filter( 'manage_' . Post_Type::POST_TYPE . '_posts_columns', [ $this, 'columns' ] );
		add_action( 'manage_' . Post_Type::POST_TYPE . '_posts_custom_column', [ $this, 'column_content' ], 10, 2 );
		add_filter( 'post_updated_messages', [ $this, 'updated_messages' ] );
		add_filter( 'enter_title_here', [ $this, 'title_placeholder' ], 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( WCBOOST_LINKED_VARIATIONS_FILE ), [ $this, 'action_links' ] );
		add_filter( 'woocommerce_screen_ids', [ $this, 'screen_ids' ] );
	}

	/**
	 * Let WooCommerce load its admin styles and enhanced selects on our screens.
	 *
	 * @param array $ids Screen IDs.
	 * @return array
	 */
	public function screen_ids( $ids ) {
		$ids[] = Post_Type::POST_TYPE;
		$ids[] = 'edit-' . Post_Type::POST_TYPE;

		return $ids;
	}

	/**
	 * Enqueue admin assets on our screens.
	 */
	public function enqueue_scripts() {
		$screen  = get_current_screen();
		$version = WCBOOST_LINKED_VARIATIONS_VERSION;

		if ( ! $screen ) {
			return;
		}

		// Groups list and product edit screen: styles only.
		if ( in_array( $screen->id, [ 'edit-' . Post_Type::POST_TYPE, 'product' ], true ) ) {
			wp_enqueue_style( 'wcboost-lv-admin', Plugin::url( 'assets/css/admin.css' ), [], $version );
			return;
		}

		if ( Post_Type::POST_TYPE !== $screen->id ) {
			return;
		}

		// Group edit screen: the builder.
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style( 'wcboost-lv-admin', Plugin::url( 'assets/css/admin.css' ), [ 'woocommerce_admin_styles' ], $version );
		wp_enqueue_script( 'wcboost-lv-builder', Plugin::url( 'assets/js/admin-builder.js' ), [ 'jquery', 'jquery-ui-sortable', 'wc-enhanced-select', 'wp-a11y', 'wp-i18n' ], $version, true );
		wp_set_script_translations( 'wcboost-lv-builder', 'wcboost-linked-variations', Plugin::path( 'languages' ) );

		wp_localize_script(
			'wcboost-lv-builder',
			'wcboostLinkedVariations',
			[
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( Group_Builder::AJAX_NONCE ),
				'attributes'    => Attributes::get_all(),
				'displayStyles' => Group::get_display_styles(),
				'canCreate'     => current_user_can( 'manage_product_terms' ),
				'maxProducts'   => Group_Builder::MAX_PRODUCT,
			]
		);
	}

	/**
	 * Queue notices for the next page load.
	 *
	 * @param array[] $notices [ type, message ] pairs.
	 */
	public function add_notices( $notices ) {
		if ( empty( $notices ) ) {
			return;
		}

		set_transient( 'wcboost_lv_notices_' . get_current_user_id(), $notices, MINUTE_IN_SECONDS * 5 );
	}

	/**
	 * Print queued notices on the group screen.
	 */
	public function print_notices() {
		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->id, [ Post_Type::POST_TYPE, 'product' ], true ) ) {
			return;
		}

		$key     = 'wcboost_lv_notices_' . get_current_user_id();
		$notices = get_transient( $key );

		if ( ! is_array( $notices ) ) {
			return;
		}

		delete_transient( $key );

		$grouped = [];

		foreach ( $notices as $notice ) {
			$grouped[ $notice[0] ][] = $notice[1];
		}

		foreach ( [ 'error', 'warning', 'success' ] as $type ) {
			if ( empty( $grouped[ $type ] ) ) {
				continue;
			}

			printf( '<div class="notice notice-%s is-dismissible"><ul>', esc_attr( $type ) );

			foreach ( array_unique( $grouped[ $type ] ) as $message ) {
				echo '<li>' . esc_html( $message ) . '</li>';
			}

			echo '</ul></div>';
		}
	}

	/**
	 * List table columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function columns( $columns ) {
		$date = isset( $columns['date'] ) ? $columns['date'] : '';
		unset( $columns['date'] );

		$columns['wcboost_lv_attributes'] = __( 'Attributes', 'wcboost-linked-variations' );
		$columns['wcboost_lv_products']   = __( 'Products', 'wcboost-linked-variations' );

		if ( $date ) {
			$columns['date'] = $date;
		}

		return $columns;
	}

	/**
	 * List table column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Group ID.
	 */
	public function column_content( $column, $post_id ) {
		$group = Group::get( $post_id );

		if ( ! $group ) {
			return;
		}

		if ( 'wcboost_lv_attributes' === $column ) {
			$labels = array_map( 'wc_attribute_label', $group->get_taxonomies() );
			echo esc_html( $labels ? implode( ', ', $labels ) : '–' );
		}

		if ( 'wcboost_lv_products' === $column ) {
			$ids = $group->get_product_ids();

			echo '<span class="wcboost-lv-thumbs">';

			foreach ( array_slice( $ids, 0, 6 ) as $product_id ) {
				$product = wc_get_product( $product_id );

				if ( $product ) {
					echo wp_kses_post( $product->get_image( [ 32, 32 ], [ 'title' => $product->get_name() ] ) );
				}
			}

			echo '</span> ';
			echo esc_html( count( $ids ) );
		}
	}

	/**
	 * Update messages for the post type.
	 *
	 * @param array $messages Messages.
	 * @return array
	 */
	public function updated_messages( $messages ) {
		$messages[ Post_Type::POST_TYPE ] = [
			0  => '',
			1  => __( 'Group updated.', 'wcboost-linked-variations' ),
			4  => __( 'Group updated.', 'wcboost-linked-variations' ),
			6  => __( 'Group published. Its products now link to each other.', 'wcboost-linked-variations' ),
			7  => __( 'Group saved.', 'wcboost-linked-variations' ),
			8  => __( 'Group submitted.', 'wcboost-linked-variations' ),
			10 => __( 'Group draft updated. Publish it to show the links on the storefront.', 'wcboost-linked-variations' ),
		];

		return $messages;
	}

	/**
	 * Title placeholder.
	 *
	 * @param string   $text Placeholder.
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public function title_placeholder( $text, $post ) {
		return Post_Type::POST_TYPE === $post->post_type ? __( 'Group name, e.g. iPhone 15 range', 'wcboost-linked-variations' ) : $text;
	}

	/**
	 * Plugin action links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'edit.php?post_type=' . Post_Type::POST_TYPE ) ), esc_html__( 'Groups', 'wcboost-linked-variations' ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=wc-settings&tab=products&section=' . Settings::SECTION ) ), esc_html__( 'Settings', 'wcboost-linked-variations' ) )
		);

		return $links;
	}
}
