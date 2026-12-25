<?php
/**
 * Plugin Name:       Quotagon Instant Quote
 * Plugin URI:        https://quotagon.com/integrations/wordpress
 * Description:       Instant 3D print quotes from real BambuStudio slicing. Adds the Quotagon quote widget with a shortcode, a block, or on WooCommerce product pages, and puts priced prints into the WooCommerce cart.
 * Version:           1.1.3
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Quotagon
 * Author URI:        https://quotagon.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       quotagon-instant-quote
 * Domain Path:       /languages
 *
 * Quotagon Instant Quote is free software: you can redistribute it and/or
 * modify it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or (at your
 * option) any later version.
 *
 * Quotagon Instant Quote is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General
 * Public License for more details.
 *
 * @package QuotagonInstantQuote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'QUOTAGON_IQ_VERSION', '1.1.3' );
define( 'QUOTAGON_IQ_FILE', __FILE__ );
define( 'QUOTAGON_IQ_DIR', plugin_dir_path( __FILE__ ) );

require_once QUOTAGON_IQ_DIR . 'includes/embed.php';
require_once QUOTAGON_IQ_DIR . 'includes/api.php';
require_once QUOTAGON_IQ_DIR . 'includes/settings.php';
require_once QUOTAGON_IQ_DIR . 'includes/block.php';
require_once QUOTAGON_IQ_DIR . 'includes/woocommerce.php';
require_once QUOTAGON_IQ_DIR . 'includes/cart.php';
require_once QUOTAGON_IQ_DIR . 'includes/orders.php';

add_shortcode( 'quotagon_quote', 'quotagon_iq_shortcode' );

/**
 * [quotagon_quote slug="" lang="" height=""]
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function quotagon_iq_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'slug'   => '',
			'lang'   => '',
			'height' => '',
		),
		$atts,
		'quotagon_quote'
	);
	return quotagon_iq_render_embed( $atts );
}

/**
 * Adds a Settings link next to Deactivate on the Plugins screen.
 *
 * @param string[] $links Action links.
 * @return string[]
 */
function quotagon_iq_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=quotagon-instant-quote' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'quotagon-instant-quote' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'quotagon_iq_action_links' );
