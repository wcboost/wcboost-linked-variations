<?php
/**
 * Integration with WCBoost - Variation Swatches.
 *
 * Linked products are rendered with the merchant's existing swatch settings
 * (attribute type, term colors/images/labels, shape, size, tooltip), so they
 * look identical to real variations.
 *
 * @package WCBoost\LinkedVariations
 */

namespace WCBoost\LinkedVariations\Compatibility;

use WCBoost\LinkedVariations\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Variation_Swatches class.
 */
class Variation_Swatches {

	/**
	 * Whether WCBoost Variation Swatches (free or Pro) is active.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return class_exists( '\WCBoost\VariationSwatches\Swatches' ) && class_exists( '\WCBoost\VariationSwatches\Helper' );
	}

	/**
	 * Enqueue the swatches stylesheet (its JS is not needed: links do the navigation).
	 */
	public static function enqueue() {
		if ( self::is_active() ) {
			wp_enqueue_style( 'wcboost-variation-swatches' );
		}
	}

	/**
	 * Whether an attribute is configured as swatches (or auto-converted to buttons).
	 *
	 * @param string $taxonomy Attribute taxonomy.
	 * @return bool
	 */
	public static function supports( $taxonomy ) {
		if ( ! self::is_active() ) {
			return false;
		}

		$attribute = \WCBoost\VariationSwatches\Helper::get_attribute_taxonomy( $taxonomy );

		if ( $attribute && \WCBoost\VariationSwatches\Helper::is_swatches_type( $attribute->attribute_type ) ) {
			return true;
		}

		return wc_string_to_bool( \WCBoost\VariationSwatches\Helper::get_settings( 'auto_button' ) );
	}

	/**
	 * Render one attribute as swatches.
	 *
	 * @param array       $attribute Attribute data from the resolver.
	 * @param \WC_Product $product   Current product.
	 * @param string      $rel       Rel attribute for links.
	 * @param string      $label_id  ID of the label element.
	 * @param string      $link      same|new|quick_view.
	 * @param bool        $tooltip   Show product info tooltips instead of the swatches tooltip.
	 * @return string
	 */
	public static function render( $attribute, $product, $rel = '', $label_id = '', $link = 'same', $tooltip = false ) {
		if ( ! self::is_active() ) {
			return '';
		}

		$swatches = \WCBoost\VariationSwatches\Swatches::instance();
		$taxonomy = $attribute['taxonomy'];
		$args     = $swatches->get_swatches_args( $product->get_id(), $taxonomy );

		if ( ! \WCBoost\VariationSwatches\Helper::is_swatches_type( $args['swatches_type'] ) ) {
			$args['swatches_type'] = 'button';
		}

		$selected = '';

		foreach ( $attribute['options'] as $option ) {
			if ( $option['selected'] ) {
				$selected = $option['term']['slug'];
			}
		}

		$args = array_merge(
			$args,
			[
				'attribute' => $taxonomy,
				'product'   => $product,
				'selected'  => $selected,
				'options'   => wp_list_pluck( wp_list_pluck( $attribute['options'], 'term' ), 'slug' ),
			]
		);

		$items = '';

		foreach ( $attribute['options'] as $option ) {
			$term = get_term( $option['term']['id'], $taxonomy );

			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}

			$items .= self::linkify( $swatches->get_term_swatches( $term, $args ), $option, $rel, $link, $tooltip );
		}

		if ( '' === $items ) {
			return '';
		}

		$classes = [
			'wcboost-variation-swatches',
			'wcboost-variation-swatches--' . $args['swatches_type'],
			'wcboost-variation-swatches--' . $args['swatches_shape'],
			'wcboost-variation-swatches--invalid-' . \WCBoost\VariationSwatches\Helper::get_settings( 'invalid_display' ),
			'wcboost-linked-variations__swatches',
		];

		if ( $tooltip ) {
			$classes[] = 'wcboost-linked-variations__swatches--product-tooltip';
		} elseif ( ! empty( $args['swatches_tooltip'] ) ) {
			$classes[] = 'wcboost-variation-swatches--has-tooltip';
		}

		return sprintf(
			'<div class="%1$s"><ul class="wcboost-variation-swatches__wrapper" role="list"%2$s>%3$s</ul></div>',
			esc_attr( implode( ' ', $classes ) ),
			$label_id ? ' aria-labelledby="' . esc_attr( $label_id ) . '"' : '',
			$items
		);
	}

	/**
	 * Turn a swatch <li> (built for a variations form) into a link.
	 *
	 * The swatch keeps its look; a stretched <a> inside it does the navigation,
	 * so it works without JavaScript and search engines can follow it.
	 *
	 * @param string $html   Swatch HTML.
	 * @param array  $option Option data.
	 * @param string $rel     Rel attribute.
	 * @param string $link    same|new|quick_view.
	 * @param bool   $tooltip Add the product info tooltip.
	 * @return string
	 */
	protected static function linkify( $html, $option, $rel, $link = 'same', $tooltip = false ) {
		// The <li> no longer acts as a button.
		$html = preg_replace( '/\s(tabindex|role|aria-pressed)="[^"]*"/', '', $html, 3 );

		$extra = ' wcboost-linked-variations__swatch';

		if ( 'disabled' === $option['status'] ) {
			$extra .= ' is-invalid disabled';
		} elseif ( 'closest' === $option['status'] ) {
			$extra .= ' is-closest';
		}

		$html = preg_replace( '/class="wcboost-variation-swatches__item/', 'class="wcboost-variation-swatches__item' . $extra, $html, 1 );

		$extra_html = $tooltip ? Frontend::tooltip( $option, true, true ) : '';

		if ( 'disabled' === $option['status'] ) {
			$html = preg_replace( '/<li\b/', '<li aria-disabled="true"', $html, 1 );
		} else {
			$extra_html .= sprintf(
				'<a class="wcboost-linked-variations__swatch-link"%s aria-label="%s"></a>',
				Frontend::link_attributes( $option, $rel, $link ),
				esc_attr( $option['term']['name'] )
			);
		}

		$position = strrpos( $html, '</li>' );

		return false === $position ? $html : substr_replace( $html, $extra_html . '</li>', $position, 5 );
	}
}
