<?php
/**
 * Uninstall.
 *
 * Settings and the index table are always removed. Groups (posts) are only
 * removed when WCBOOST_LINKED_VARIATIONS_REMOVE_ALL_DATA is true, so that
 * reinstalling the plugin brings them back. Attribute terms written to
 * products are product data and are never removed.
 *
 * @package WCBoost\LinkedVariations
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$wcboost_lv_options = [
	'wcboost_linked_variations_db_version',
	'wcboost_linked_variations_cache_version',
	'wcboost_linked_variations_position',
	'wcboost_linked_variations_fallback',
	'wcboost_linked_variations_show_label',
	'wcboost_linked_variations_hide_hidden',
	'wcboost_linked_variations_hide_out_of_stock',
	'wcboost_linked_variations_hide_unpurchasable',
	'wcboost_linked_variations_nofollow',
	'wcboost_linked_variations_link_target',
	'wcboost_linked_variations_tooltip',
	'wcboost_linked_variations_use_swatches',
	'wcboost_linked_variations_archive_position',
	'wcboost_linked_variations_archive_attributes',
	'wcboost_linked_variations_archive_limit',
	'wcboost_linked_variations_archive_link',
];

foreach ( $wcboost_lv_options as $wcboost_lv_option ) {
	delete_option( $wcboost_lv_option );
}

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wcboost_linked_variations" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_wcboost\_lv\_%' OR option_name LIKE '\_transient\_timeout\_wcboost\_lv\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

if ( defined( 'WCBOOST_LINKED_VARIATIONS_REMOVE_ALL_DATA' ) && true === WCBOOST_LINKED_VARIATIONS_REMOVE_ALL_DATA ) {
	$wcboost_lv_groups = get_posts(
		[
			'post_type'   => 'wcboost_lv_group',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
		]
	);

	foreach ( $wcboost_lv_groups as $wcboost_lv_group ) {
		wp_delete_post( $wcboost_lv_group, true );
	}
}
