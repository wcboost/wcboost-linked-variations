<?php
/**
 * Linked variations selector: product page, product cards and quick view.
 *
 * This template can be overridden by copying it to yourtheme/wcboost-linked-variations/single-product/linked-variations.php.
 *
 * @package WCBoost\LinkedVariations
 * @version 1.1.0
 *
 * @var array       $data       Selector data: group_id, product_id, attributes.
 * @var \WC_Product $product    Current product.
 * @var string      $context    single|archive|quick-view.
 * @var bool        $show_label Show the selected value next to the attribute name.
 * @var string      $rel        Rel attribute for links.
 * @var string      $link       same|new|quick_view.
 * @var bool        $tooltip    Show product info tooltips.
 * @var int         $limit      Max options per attribute (0 = all).
 * @var string      $class      Extra wrapper classes.
 */

use WCBoost\LinkedVariations\Frontend;
use WCBoost\LinkedVariations\Compatibility\Variation_Swatches;

defined( 'ABSPATH' ) || exit;

$wrapper_class = trim( 'wcboost-linked-variations ' . $class );
?>
<div class="<?php echo esc_attr( $wrapper_class ); ?>" data-group="<?php echo esc_attr( $data['group_id'] ); ?>">
	<?php foreach ( $data['attributes'] as $attribute ) : ?>
		<?php
		$label_id = 'wcboost-lv-' . $context . '-' . $data['product_id'] . '-' . sanitize_html_class( $attribute['taxonomy'] );
		$options  = $attribute['options'];
		$more     = 0;

		if ( $limit && count( $options ) > $limit ) {
			$more    = count( $options ) - $limit;
			$options = array_slice( $options, 0, $limit );
		}
		?>
		<div class="wcboost-linked-variations__attribute wcboost-linked-variations__attribute--<?php echo esc_attr( $attribute['display'] ); ?>" data-attribute="<?php echo esc_attr( $attribute['taxonomy'] ); ?>">
			<div class="wcboost-linked-variations__label<?php echo 'single' === $context ? '' : ' screen-reader-text'; ?>" id="<?php echo esc_attr( $label_id ); ?>">
				<span class="wcboost-linked-variations__name"><?php echo esc_html( $attribute['label'] ); ?></span><?php if ( $show_label && '' !== $attribute['selected'] && 'dropdown' !== $attribute['display'] ) : ?><span class="wcboost-linked-variations__colon">:</span> <span class="wcboost-linked-variations__selected"><?php echo esc_html( $attribute['selected'] ); ?></span><?php endif; ?>
			</div>

			<?php if ( 'dropdown' === $attribute['display'] ) : ?>
				<select class="wcboost-linked-variations__dropdown" aria-labelledby="<?php echo esc_attr( $label_id ); ?>"<?php echo 'new' === $link ? ' data-target="_blank"' : ''; ?>>
					<?php if ( '' === $attribute['selected'] ) : ?>
						<option value="" selected disabled><?php esc_html_e( 'Choose an option', 'wcboost-linked-variations' ); ?></option>
					<?php endif; ?>
					<?php foreach ( $options as $option ) : ?>
						<option value="<?php echo esc_url( $option['url'] ); ?>" <?php selected( $option['selected'] ); ?> <?php disabled( 'disabled' === $option['status'] ); ?>><?php echo esc_html( $option['term']['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<noscript>
					<ul class="wcboost-linked-variations__options">
						<?php foreach ( $options as $option ) : ?>
							<?php if ( $option['url'] ) : ?>
								<li><a class="<?php echo esc_attr( Frontend::option_classes( $option ) ); ?>"<?php echo Frontend::link_attributes( $option, $rel ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $option['term']['name'] ); ?></a></li>
							<?php endif; ?>
						<?php endforeach; ?>
					</ul>
				</noscript>

			<?php elseif ( 'swatches' === $attribute['display'] ) : ?>
				<?php
				$swatch_attribute            = $attribute;
				$swatch_attribute['options'] = $options;
				echo Variation_Swatches::render( $swatch_attribute, $product, $rel, $label_id, $link, $tooltip ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
				<?php if ( $more ) : ?>
					<a class="wcboost-linked-variations__more" href="<?php echo esc_url( $product->get_permalink() ); ?>">
						<?php
						/* translators: %d: number of hidden options */
						echo esc_html( sprintf( __( '+%d', 'wcboost-linked-variations' ), $more ) );
						?>
						<span class="screen-reader-text"><?php esc_html_e( 'more options', 'wcboost-linked-variations' ); ?></span>
					</a>
				<?php endif; ?>

			<?php else : ?>
				<ul class="wcboost-linked-variations__options" role="list" aria-labelledby="<?php echo esc_attr( $label_id ); ?>">
					<?php foreach ( $options as $option ) : ?>
						<li class="wcboost-linked-variations__item">
							<?php if ( 'disabled' === $option['status'] ) : ?>
								<span class="<?php echo esc_attr( Frontend::option_classes( $option ) ); ?>" aria-disabled="true">
							<?php else : ?>
								<a class="<?php echo esc_attr( Frontend::option_classes( $option ) ); ?>"<?php echo Frontend::link_attributes( $option, $rel, $link ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
							<?php endif; ?>

							<?php if ( 'image' === $attribute['display'] ) : ?>
								<?php
								echo $option['image_id'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									? wp_get_attachment_image( $option['image_id'], 'woocommerce_gallery_thumbnail', false, [ 'alt' => $option['term']['name'] ] )
									: wc_placeholder_img( 'woocommerce_gallery_thumbnail', [ 'alt' => $option['term']['name'] ] );
								echo Frontend::tooltip( $option, $tooltip, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								?>
							<?php else : ?>
								<?php echo esc_html( $option['term']['name'] ); ?>
								<?php echo Frontend::tooltip( $option, $tooltip ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php endif; ?>

							<?php echo 'disabled' === $option['status'] ? '</span>' : '</a>'; ?>
						</li>
					<?php endforeach; ?>
					<?php if ( $more ) : ?>
						<li class="wcboost-linked-variations__item wcboost-linked-variations__item--more">
							<a class="wcboost-linked-variations__more" href="<?php echo esc_url( $product->get_permalink() ); ?>">
								<?php
								/* translators: %d: number of hidden options */
								echo esc_html( sprintf( __( '+%d', 'wcboost-linked-variations' ), $more ) );
								?>
								<span class="screen-reader-text"><?php esc_html_e( 'more options', 'wcboost-linked-variations' ); ?></span>
							</a>
						</li>
					<?php endif; ?>
				</ul>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</div>
