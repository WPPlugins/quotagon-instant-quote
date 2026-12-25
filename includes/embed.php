<?php
/**
 * The embed snippet: one script tag that Quotagon's embed.js turns into a
 * self-sizing iframe right after itself. embed.js reads data-workshop (the
 * slug), data-lang and data-title, and takes the app origin from its own src.
 *
 * @package QuotagonInstantQuote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const QUOTAGON_IQ_OPTION      = 'quotagon_iq_settings';
const QUOTAGON_IQ_APP_DEFAULT = 'https://quotagon.com';
const QUOTAGON_IQ_API_DEFAULT = 'https://api.quotagon.com';

/**
 * Saved settings merged over the defaults.
 *
 * @return array{slug:string,app_origin:string,lang:string,woo_enabled:bool,woo_category:int,cart_mode:string}
 */
function quotagon_iq_settings() {
	$saved = get_option( QUOTAGON_IQ_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	return array(
		'slug'         => isset( $saved['slug'] ) ? (string) $saved['slug'] : '',
		'app_origin'   => isset( $saved['app_origin'] ) && '' !== $saved['app_origin'] ? (string) $saved['app_origin'] : QUOTAGON_IQ_APP_DEFAULT,
		'lang'         => isset( $saved['lang'] ) ? (string) $saved['lang'] : '',
		'woo_enabled'  => ! empty( $saved['woo_enabled'] ),
		'woo_category' => isset( $saved['woo_category'] ) ? absint( $saved['woo_category'] ) : 0,
		'cart_mode'    => isset( $saved['cart_mode'] ) && in_array( $saved['cart_mode'], array( 'add', 'both' ), true ) ? $saved['cart_mode'] : 'quote',
		'cart_coupons' => ! empty( $saved['cart_coupons'] ),
	);
}

/**
 * A workshop slug as Quotagon issues them (lowercase letters, digits and
 * inner hyphens, at most 64 characters), or '' when it is not one.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function quotagon_iq_clean_slug( $value ) {
	$slug = strtolower( trim( (string) $value ) );
	return preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/', $slug ) ? $slug : '';
}

/**
 * An https origin (scheme, host and optional port, no path), lowercase and
 * without a trailing slash, or '' when it is not one. Plain http is accepted
 * for localhost only, for testing against a local Quotagon.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function quotagon_iq_clean_origin( $value ) {
	$origin = strtolower( rtrim( trim( (string) $value ), '/' ) );
	if ( preg_match( '#^https://[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?(?::\d{1,5})?$#', $origin ) ) {
		return $origin;
	}
	if ( preg_match( '#^http://(?:localhost|127\.0\.0\.1)(?::\d{1,5})?$#', $origin ) ) {
		return $origin;
	}
	return '';
}

/**
 * A language tag such as "en", "sl" or "pt-BR", or '' (the visitor's browser
 * language). embed.js reads at most five characters.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function quotagon_iq_clean_lang( $value ) {
	$lang = trim( (string) $value );
	return preg_match( '/^[a-zA-Z]{2}(?:-[a-zA-Z]{2})?$/', $lang ) ? $lang : '';
}

/**
 * Space reserved for the widget before it loads, in pixels: 0 (none) or
 * 200 to 5000.
 *
 * @param mixed $value Raw value.
 * @return int
 */
function quotagon_iq_clean_height( $value ) {
	$h = absint( $value );
	if ( 0 === $h ) {
		return 0;
	}
	return min( 5000, max( 200, $h ) );
}

/**
 * The API origin used by this server: the admin "Test connection" check and
 * the WooCommerce cart.
 *
 * @return string
 */
function quotagon_iq_api_origin() {
	/**
	 * Filters the Quotagon API origin used by this server.
	 *
	 * @param string $origin Default https://api.quotagon.com.
	 */
	$origin = quotagon_iq_clean_origin( apply_filters( 'quotagon_iq_api_origin', QUOTAGON_IQ_API_DEFAULT ) );
	return '' !== $origin ? $origin : QUOTAGON_IQ_API_DEFAULT;
}

/**
 * The embed markup for one widget. Attributes override the settings; an
 * invalid value falls back to the setting. Without a valid slug it renders
 * nothing for visitors and a short hint for administrators.
 *
 * @param array $atts slug, lang, height (all optional).
 * @return string
 */
function quotagon_iq_render_embed( $atts = array() ) {
	$settings = quotagon_iq_settings();
	$atts     = is_array( $atts ) ? $atts : array();

	$slug = quotagon_iq_clean_slug( isset( $atts['slug'] ) ? $atts['slug'] : '' );
	if ( '' === $slug ) {
		$slug = quotagon_iq_clean_slug( $settings['slug'] );
	}
	if ( '' === $slug ) {
		if ( current_user_can( 'manage_options' ) ) {
			return '<p class="quotagon-quote-missing">' . esc_html__( 'Quotagon: set your workshop slug under Settings, Quotagon, or add slug="your-slug" to the shortcode.', 'quotagon-instant-quote' ) . '</p>';
		}
		return '';
	}

	$origin = quotagon_iq_clean_origin( $settings['app_origin'] );
	if ( '' === $origin ) {
		$origin = QUOTAGON_IQ_APP_DEFAULT;
	}

	$lang = quotagon_iq_clean_lang( isset( $atts['lang'] ) ? $atts['lang'] : '' );
	if ( '' === $lang ) {
		$lang = quotagon_iq_clean_lang( $settings['lang'] );
	}

	$height = quotagon_iq_clean_height( isset( $atts['height'] ) ? $atts['height'] : 0 );

	$script = array(
		'src'            => $origin . '/embed.js',
		'data-workshop'  => $slug,
		'data-title'     => __( 'Instant 3D print quote', 'quotagon-instant-quote' ),
		'async'          => true,
	);
	if ( '' !== $lang ) {
		$script['data-lang'] = $lang;
	}

	$cart = quotagon_iq_cart_mode( $slug );
	if ( '' !== $cart ) {
		$script['data-cart'] = $cart;
		if ( quotagon_iq_is_test_key() ) {
			$script['data-mode'] = 'test';
		}
		quotagon_iq_enqueue_cart_script();
	}

	$style = $height > 0 ? ' style="min-height:' . $height . 'px"' : '';

	// wp_get_script_tag() escapes every attribute value.
	return '<div class="quotagon-quote"' . $style . '>' . trim( wp_get_script_tag( $script ) ) . '</div>';
}

/**
 * The small script that passes "Add to cart" from the widget to this server.
 * Loaded only on pages with the widget and the cart switched on.
 */
function quotagon_iq_enqueue_cart_script() {
	if ( wp_script_is( 'quotagon-iq-cart', 'enqueued' ) ) {
		return;
	}
	wp_enqueue_script( 'quotagon-iq-cart', plugins_url( 'assets/cart.js', QUOTAGON_IQ_FILE ), array(), QUOTAGON_IQ_VERSION, true );
	wp_localize_script(
		'quotagon-iq-cart',
		'quotagonIqCart',
		array(
			'url'   => WC_AJAX::get_endpoint( 'quotagon_iq_add' ),
			'nonce' => wp_create_nonce( 'quotagon_iq_add' ),
		)
	);
}
