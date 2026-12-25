<?php
/**
 * WooCommerce: optionally show the widget in the Description tab of products
 * in one category (or all products). Adding to the cart is in cart.php.
 *
 * @package QuotagonInstantQuote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'woocommerce_product_tabs', 'quotagon_iq_product_tabs', 20 );

/**
 * Whether the widget belongs on this product page.
 *
 * @param int $product_id Product id.
 * @return bool
 */
function quotagon_iq_show_on_product( $product_id ) {
	$s = quotagon_iq_settings();
	if ( ! $s['woo_enabled'] || ! $product_id ) {
		return false;
	}
	if ( 0 === $s['woo_category'] ) {
		return true;
	}
	return has_term( $s['woo_category'], 'product_cat', $product_id );
}

/**
 * Appends the widget to the Description tab, or adds a tab of its own when
 * the product has no description (WooCommerce then shows no Description tab).
 *
 * @param array $tabs Product tabs.
 * @return array
 */
function quotagon_iq_product_tabs( $tabs ) {
	if ( ! is_array( $tabs ) || ! function_exists( 'is_product' ) || ! is_product() ) {
		return $tabs;
	}
	$product_id = get_the_ID();
	if ( ! quotagon_iq_show_on_product( $product_id ) ) {
		return $tabs;
	}

	if ( isset( $tabs['description'] ) && is_array( $tabs['description'] ) ) {
		$original                          = isset( $tabs['description']['callback'] ) ? $tabs['description']['callback'] : null;
		$tabs['description']['callback'] = function ( $key, $tab ) use ( $original ) {
			if ( is_callable( $original ) ) {
				call_user_func( $original, $key, $tab );
			}
			// quotagon_iq_render_embed() escapes its output.
			echo quotagon_iq_render_embed(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		};
		return $tabs;
	}

	$tabs['quotagon_quote'] = array(
		'title'    => __( 'Instant quote', 'quotagon-instant-quote' ),
		'priority' => 10,
		'callback' => function () {
			echo quotagon_iq_render_embed(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		},
	);
	return $tabs;
}
