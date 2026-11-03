<?php
/**
 * Server-side check of a saved group (the builder also checks live in JS).
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations\Admin;

use WCBoost\LinkedVariations\Store;
use WCBoost\LinkedVariations\Attributes;

defined( 'ABSPATH' ) || exit;

/**
 * Validator class.
 */
class Validator {

	/**
	 * Find problems in a group's grid.
	 *
	 * @param int     $group_id Group ID.
	 * @param array[] $rows     Each row: product (WC_Product), values (taxonomy => value).
	 * @return array[] Issues as [ type, message ] pairs, the same shape as admin notices.
	 */
	public static function validate( $group_id, $rows ) {
		$issues = [];

		if ( empty( $rows[0]['values'] ) ) {
			$issues[] = [ 'error', __( 'Add at least one linking attribute.', 'wcboost-linked-variations' ) ];
		}

		if ( count( $rows ) < 2 ) {
			$issues[] = [ 'warning', __( 'A group needs at least two products to show anything on the storefront.', 'wcboost-linked-variations' ) ];
		}

		$product_ids = [];

		foreach ( $rows as $row ) {
			$product_ids[] = $row['product']->get_id();
		}

		$owners = Store::get_group_ids( $product_ids );
		$combos = []; // Combination of values => name of the first product that has it.

		foreach ( $rows as $row ) {
			$product    = $row['product'];
			$product_id = $product->get_id();
			$name       = $product->get_name();

			if ( isset( $owners[ $product_id ] ) && $owners[ $product_id ] !== (int) $group_id ) {
				$issues[] = [
					'error',
					/* translators: 1: product name, 2: group name */
					sprintf( __( '"%1$s" already belongs to the group "%2$s" and was not added.', 'wcboost-linked-variations' ), $name, get_the_title( $owners[ $product_id ] ) ),
				];
			}

			$variation_taxonomies = Attributes::get_variation_taxonomies( $product );
			$empty                = [];

			foreach ( $row['values'] as $taxonomy => $value ) {
				if ( '' === $value ) {
					$empty[] = wc_attribute_label( $taxonomy );
				}

				if ( in_array( $taxonomy, $variation_taxonomies, true ) ) {
					$issues[] = [
						'error',
						/* translators: 1: product name, 2: attribute name */
						sprintf( __( '"%1$s" uses "%2$s" for its own variations, so it was not changed.', 'wcboost-linked-variations' ), $name, wc_attribute_label( $taxonomy ) ),
					];
				}
			}

			if ( $empty ) {
				$issues[] = [
					'warning',
					/* translators: 1: product name, 2: attribute names */
					sprintf( __( '"%1$s" has no value for %2$s, so it cannot be reached from that attribute.', 'wcboost-linked-variations' ), $name, implode( ', ', $empty ) ),
				];
				continue;
			}

			$combo = strtolower( implode( '|', $row['values'] ) );

			if ( isset( $combos[ $combo ] ) ) {
				$issues[] = [
					'warning',
					/* translators: 1: product name, 2: product name */
					sprintf( __( '"%1$s" has the same values as "%2$s"; only one of them can be reached.', 'wcboost-linked-variations' ), $name, $combos[ $combo ] ),
				];
			} else {
				$combos[ $combo ] = $name;
			}
		}

		return $issues;
	}
}
