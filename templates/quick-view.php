<?php
/**
 * Quick view of a linked product.
 *
 * This template can be overridden by copying it to yourtheme/wcboost-linked-variations/quick-view.php.
 *
 * @package WCBoost\LinkedVariations
 * @version 1.1.0
 *
 * @var \WC_Product $product  Product.
 * @var string      $selector Linked variations selector HTML (switches products inside the quick view).
 */

defined( 'ABSPATH' ) || exit;

$can_add = $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock();
?>
<div class="wcboost-lv-quick-view woocommerce">
	<div class="wcboost-lv-quick-view__image">
		<?php echo $product->get_image( 'woocommerce_single' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>

	<div class="wcboost-lv-quick-view__summary product">
		<h2 class="wcboost-lv-quick-view__title product_title">
			<a href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
		</h2>

		<div class="wcboost-lv-quick-view__price price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>

		<?php if ( $product->get_short_description() ) : ?>
			<div class="wcboost-lv-quick-view__description">
				<?php echo wp_kses_post( apply_filters( 'woocommerce_short_description', $product->get_short_description() ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
			</div>
		<?php endif; ?>

		<?php echo $selector; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

		<?php echo wp_kses_post( wc_get_stock_html( $product ) ); ?>

		<div class="wcboost-lv-quick-view__actions">
			<?php if ( $can_add ) : ?>
				<?php woocommerce_simple_add_to_cart(); ?>
			<?php elseif ( ! $product->is_type( 'simple' ) && $product->is_purchasable() ) : ?>
				<a class="button" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( $product->add_to_cart_text() ); ?></a>
			<?php endif; ?>
		</div>

		<a class="wcboost-lv-quick-view__details" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php esc_html_e( 'View full details', 'wcboost-linked-variations' ); ?> &rarr;</a>
	</div>
</div>
