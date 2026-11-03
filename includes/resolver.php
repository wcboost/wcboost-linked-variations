<?php
/**
 * Resolves which product each attribute option links to.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations;

defined( 'ABSPATH' ) || exit;

/**
 * Resolver class.
 */
class Resolver {

	/**
	 * Get the selector data for a product.
	 *
	 * @param int $product_id Current product ID.
	 * @return array|null Null when the product is not in an active group or has nothing to link to.
	 */
	public static function resolve( $product_id ) {
		$product_id = absint( $product_id );
		$lookup_id  = (int) apply_filters( 'wcboost_linked_variations_lookup_product_id', $product_id );
		$group_id  = Store::get_group_id( $lookup_id );
		$group     = $group_id ? Group::get( $group_id ) : null;

		if ( ! $group || ! $group->is_active() ) {
			return null;
		}

		$data = Cache::instance()->get( $group->get_id() );

		if ( false === $data ) {
			$data = self::build_group_data( $group );
			Cache::instance()->set( $group->get_id(), $data );
		}

		if ( empty( $data['members'][ $product_id ] ) || empty( $data['attributes'] ) ) {
			return null;
		}

		$settings = Settings::instance();
		$fallback = $settings->get( 'fallback' );
		$current  = $data['members'][ $product_id ];
		$members  = [];

		foreach ( $data['members'] as $id => $member ) {
			if ( $id === $product_id || self::is_reachable( $member, $settings ) ) {
				$members[ $id ] = $member;
			}
		}

		if ( count( $members ) < 2 ) {
			return null;
		}

		$taxonomies = wp_list_pluck( $data['attributes'], 'taxonomy' );
		$attributes = [];

		foreach ( $data['attributes'] as $attribute ) {
			$taxonomy     = $attribute['taxonomy'];
			$current_term = isset( $current['terms'][ $taxonomy ] ) ? $current['terms'][ $taxonomy ] : 0;
			$others       = array_diff( $taxonomies, [ $taxonomy ] );
			$options      = [];
			$selected     = '';

			foreach ( $attribute['terms'] as $term ) {
				$option = [
					'term'       => $term,
					'product_id' => 0,
					'url'        => '',
					'title'      => '',
					'image_id'   => 0,
					'status'     => 'disabled',
					'selected'   => false,
				];

				if ( $current_term === $term['id'] ) {
					$target             = $current;
					$option['status']   = 'current';
					$option['selected'] = true;
					$selected           = $term['name'];
				} else {
					list( $target, $exact ) = self::find_target( $members, $current, $taxonomy, $term['id'], $others );

					if ( $target && ! $exact && 'closest' !== $fallback ) {
						$target = null;
					}

					if ( $target ) {
						$option['status'] = $exact ? 'exact' : 'closest';
					} elseif ( 'hide' === $fallback ) {
						continue;
					}
				}

				if ( $target ) {
					$option['product_id'] = $target['id'];
					$option['url']        = $target['url'];
					$option['title']      = $target['title'];
					$option['image_id']   = $target['image_id'];
				} else {
					$option['image_id'] = self::any_image( $data['members'], $taxonomy, $term['id'] );
				}

				$options[] = $option;
			}

			if ( empty( $options ) ) {
				continue;
			}

			$attributes[] = [
				'taxonomy' => $taxonomy,
				'label'    => $attribute['label'],
				'display'  => $attribute['display'],
				'selected' => $selected,
				'options'  => $options,
			];
		}

		if ( empty( $attributes ) ) {
			return null;
		}

		return apply_filters(
			'wcboost_linked_variations_selector_data',
			[
				'group_id'   => $group->get_id(),
				'product_id' => $product_id,
				'attributes' => $attributes,
			],
			$product_id,
			$group
		);
	}

	/**
	 * Find the member to link to for one term.
	 *
	 * Exact match: the member has the term and matches the current product on
	 * every other linking attribute. Otherwise the closest member is the one
	 * matching the most other attributes (ties go to the earlier position).
	 *
	 * @param array    $members  Reachable members.
	 * @param array    $current  Current member.
	 * @param string   $taxonomy Attribute being switched.
	 * @param int      $term_id  Target term.
	 * @param string[] $others   The other linking attributes.
	 * @return array [ member|null, is_exact ]
	 */
	protected static function find_target( $members, $current, $taxonomy, $term_id, $others ) {
		$best       = null;
		$best_score = -1;
		$required   = 0;

		foreach ( $others as $other ) {
			if ( ! empty( $current['terms'][ $other ] ) ) {
				++$required;
			}
		}

		foreach ( $members as $member ) {
			if ( $member['id'] === $current['id'] || empty( $member['terms'][ $taxonomy ] ) || $member['terms'][ $taxonomy ] !== $term_id ) {
				continue;
			}

			$score = 0;

			foreach ( $others as $other ) {
				if ( ! empty( $current['terms'][ $other ] ) && isset( $member['terms'][ $other ] ) && $member['terms'][ $other ] === $current['terms'][ $other ] ) {
					++$score;
				}
			}

			if ( $score > $best_score ) {
				$best       = $member;
				$best_score = $score;
			}

			if ( $score === $required ) {
				break;
			}
		}

		return [ $best, $best && $best_score === $required ];
	}

	/**
	 * Featured image of any member that has a term (used for unavailable options).
	 *
	 * @param array  $members  All members.
	 * @param string $taxonomy Taxonomy.
	 * @param int    $term_id  Term ID.
	 * @return int
	 */
	protected static function any_image( $members, $taxonomy, $term_id ) {
		foreach ( $members as $member ) {
			if ( isset( $member['terms'][ $taxonomy ] ) && $member['terms'][ $taxonomy ] === $term_id && $member['image_id'] ) {
				return $member['image_id'];
			}
		}

		return 0;
	}

	/**
	 * Whether a member can be linked to under the current settings.
	 *
	 * @param array    $member   Member data.
	 * @param Settings $settings Settings.
	 * @return bool
	 */
	protected static function is_reachable( $member, $settings ) {
		if ( ! $member['visible'] && wc_string_to_bool( $settings->get( 'hide_hidden' ) ) ) {
			return false;
		}

		if ( ! $member['in_stock'] && wc_string_to_bool( $settings->get( 'hide_out_of_stock' ) ) ) {
			return false;
		}

		if ( ! $member['purchasable'] && wc_string_to_bool( $settings->get( 'hide_unpurchasable' ) ) ) {
			return false;
		}

		return (bool) apply_filters( 'wcboost_linked_variations_member_is_reachable', true, $member );
	}

	/**
	 * Build the cacheable data of a group.
	 *
	 * @param Group $group Group.
	 * @return array
	 */
	public static function build_group_data( Group $group ) {
		$attributes  = $group->get_attributes();
		$taxonomies  = wp_list_pluck( $attributes, 'taxonomy' );
		$product_ids = [];

		foreach ( Store::get_product_ids( $group->get_id() ) as $stored_id ) {
			$product_ids[] = (int) apply_filters( 'wcboost_linked_variations_member_product_id', $stored_id );
		}

		$product_ids = array_values( array_unique( array_filter( $product_ids ) ) );

		if ( $product_ids ) {
			_prime_post_caches( $product_ids, false, true );
			update_object_term_cache( $product_ids, 'product' );
		}

		$members = [];
		$used    = array_fill_keys( $taxonomies, [] );

		foreach ( $product_ids as $product_id ) {
			$product = wc_get_product( $product_id );

			if ( ! $product || 'publish' !== $product->get_status() || $product->is_type( 'variation' ) ) {
				continue;
			}

			$terms = [];

			foreach ( $taxonomies as $taxonomy ) {
				if ( ! taxonomy_exists( $taxonomy ) ) {
					continue;
				}

				$assigned = get_the_terms( $product_id, $taxonomy );

				if ( is_array( $assigned ) && ! empty( $assigned ) ) {
					$term_id                         = (int) $assigned[0]->term_id;
					$terms[ $taxonomy ]              = $term_id;
					$used[ $taxonomy ][ $term_id ] = true;
				}
			}

			$members[ $product_id ] = [
				'id'          => $product_id,
				'url'         => get_permalink( $product_id ),
				'title'       => $product->get_name(),
				'image_id'    => (int) $product->get_image_id(),
				'in_stock'    => $product->is_in_stock(),
				'visible'     => 'hidden' !== $product->get_catalog_visibility() && ! post_password_required( $product_id ),
				'purchasable' => $product->is_purchasable(),
				'terms'       => $terms,
			];
		}

		$data_attributes = [];

		foreach ( $attributes as $attribute ) {
			$taxonomy = $attribute['taxonomy'];

			if ( empty( $used[ $taxonomy ] ) ) {
				continue;
			}

			// Default orderby lets WooCommerce apply the attribute's own sort order (custom, name, ID).
			$terms = get_terms(
				[
					'taxonomy'   => $taxonomy,
					'include'    => array_keys( $used[ $taxonomy ] ),
					'hide_empty' => false,
				]
			);

			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}

			$list = [];

			foreach ( $terms as $term ) {
				$list[] = [
					'id'   => (int) $term->term_id,
					'name' => $term->name,
					'slug' => $term->slug,
				];
			}

			$data_attributes[] = [
				'taxonomy' => $taxonomy,
				'label'    => wc_attribute_label( $taxonomy ),
				'display'  => $attribute['display'],
				'terms'    => $list,
			];
		}

		return apply_filters(
			'wcboost_linked_variations_group_data',
			[
				'group_id'   => $group->get_id(),
				'members'    => $members,
				'attributes' => $data_attributes,
			],
			$group
		);
	}
}
