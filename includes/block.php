<?php
/**
 * The "Quotagon quote" block: block.json plus a small editor script on the
 * wp.* globals (no build step). The front end is rendered on the server by
 * the same function as the shortcode.
 *
 * @package QuotagonInstantQuote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'quotagon_iq_register_block' );

/**
 * Registers the block from blocks/quote/block.json.
 */
function quotagon_iq_register_block() {
	register_block_type(
		QUOTAGON_IQ_DIR . 'blocks/quote',
		array( 'render_callback' => 'quotagon_iq_render_block' )
	);
	wp_set_script_translations( 'quotagon-quote-editor-script', 'quotagon-instant-quote', QUOTAGON_IQ_DIR . 'languages' );
}

/**
 * Block render callback. The wrapper carries the chosen width (wide or full).
 *
 * @param array $attributes Block attributes (slug, lang, height).
 * @return string
 */
function quotagon_iq_render_block( $attributes ) {
	$attributes = is_array( $attributes ) ? $attributes : array();
	$embed      = quotagon_iq_render_embed(
		array(
			'slug'   => isset( $attributes['slug'] ) ? $attributes['slug'] : '',
			'lang'   => isset( $attributes['lang'] ) ? $attributes['lang'] : '',
			'height' => isset( $attributes['height'] ) ? $attributes['height'] : 0,
		)
	);
	return '' === $embed ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $embed . '</div>';
}
