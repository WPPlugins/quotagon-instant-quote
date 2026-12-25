<?php
/**
 * The store cart's connection to Quotagon: the workshop's API key and
 * requests made by this server with it. The key never reaches a browser. Best
 * is a cart key (cart_live_...): it only prices carts and reports orders, so a
 * broken-into shop does not open the workshop's inbox.
 *
 * @package QuotagonInstantQuote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const QUOTAGON_IQ_SECRET_OPTION = 'quotagon_iq_secret';
const QUOTAGON_IQ_STORE_OPTION  = 'quotagon_iq_store';

/**
 * A cart key or a secret key as Quotagon issues them, or ''.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function quotagon_iq_clean_secret( $value ) {
	$key = is_string( $value ) ? trim( $value ) : '';
	return preg_match( '/^(?:sk|cart)_(?:live|test)_[A-Za-z0-9_-]{16,200}$/', $key ) ? $key : '';
}

/**
 * The secret key: QUOTAGON_IQ_SECRET_KEY in wp-config.php wins over the
 * saved one.
 *
 * @return string
 */
function quotagon_iq_secret() {
	if ( defined( 'QUOTAGON_IQ_SECRET_KEY' ) ) {
		return quotagon_iq_clean_secret( QUOTAGON_IQ_SECRET_KEY );
	}
	return quotagon_iq_clean_secret( get_option( QUOTAGON_IQ_SECRET_OPTION, '' ) );
}

/**
 * Whether the key in use is a test key.
 *
 * @return bool
 */
function quotagon_iq_is_test_key() {
	return 1 === preg_match( '/^(?:sk|cart)_test_/', quotagon_iq_secret() );
}

/**
 * One request to the Quotagon API with the secret key.
 *
 * @param string     $method  GET or POST.
 * @param string     $path    Path under /v1, for example /store/prices.
 * @param array|null $body    JSON body.
 * @param int        $timeout Seconds.
 * @return array|WP_Error The decoded answer, or an error whose code is the
 *                        API's error code and whose data holds status and details.
 */
function quotagon_iq_request( $method, $path, $body = null, $timeout = 10 ) {
	$key = quotagon_iq_secret();
	if ( '' === $key ) {
		return new WP_Error( 'no_key', __( 'No Quotagon key is saved.', 'quotagon-instant-quote' ) );
	}
	$args = array(
		'method'      => $method,
		'timeout'     => $timeout,
		'redirection' => 0,
		'headers'     => array(
			'Accept'        => 'application/json',
			'Authorization' => 'Bearer ' . $key,
		),
	);
	if ( null !== $body ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = wp_json_encode( $body );
	}
	$res = wp_remote_request( quotagon_iq_api_origin() . '/v1' . $path, $args );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'unreachable', $res->get_error_message(), array( 'status' => 0 ) );
	}
	$status = (int) wp_remote_retrieve_response_code( $res );
	$data   = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $status >= 200 && $status < 300 && is_array( $data ) ) {
		return $data;
	}
	$error           = is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) ? $data['error'] : array();
	$error['status'] = $status;
	$message         = isset( $error['message'] ) ? sanitize_text_field( (string) $error['message'] ) : 'HTTP ' . $status;
	return new WP_Error( isset( $error['code'] ) ? sanitize_key( $error['code'] ) : 'http_error', $message, $error );
}

/**
 * Asks Quotagon about the workshop behind the key and keeps the answer, so
 * that public pages never wait for it.
 *
 * @return array|WP_Error
 */
function quotagon_iq_refresh_store() {
	$info = quotagon_iq_request( 'GET', '/store' );
	if ( is_wp_error( $info ) ) {
		$data = $info->get_error_data();
		// A wrong or revoked key switches the cart off; a network problem does not.
		if ( isset( $data['status'] ) && in_array( $data['status'], array( 401, 403 ), true ) ) {
			delete_option( QUOTAGON_IQ_STORE_OPTION );
		}
		return $info;
	}
	$store = array(
		'slug'         => isset( $info['workshop']['slug'] ) ? quotagon_iq_clean_slug( $info['workshop']['slug'] ) : '',
		'name'         => isset( $info['workshop']['name'] ) ? sanitize_text_field( (string) $info['workshop']['name'] ) : '',
		'currency'     => isset( $info['currency'] ) ? strtoupper( sanitize_text_field( (string) $info['currency'] ) ) : '',
		'vat_percent'  => isset( $info['vat_percent'] ) && is_numeric( $info['vat_percent'] ) ? (float) $info['vat_percent'] : null,
		'max_quantity' => isset( $info['max_quantity'] ) ? max( 1, absint( $info['max_quantity'] ) ) : 500,
		'store_cart'   => ! empty( $info['store_cart'] ),
		'keeps_files'  => ! isset( $info['keeps_files'] ) || ! empty( $info['keeps_files'] ),
		'key_kind'     => isset( $info['key_kind'] ) ? sanitize_key( $info['key_kind'] ) : '',
		'checked'      => time(),
	);
	update_option( QUOTAGON_IQ_STORE_OPTION, $store, true );
	return $store;
}

/**
 * Asks again in the background when the kept answer is over a day old, so a
 * currency, a plan or a limit the workshop changed reaches this shop by itself.
 */
function quotagon_iq_keep_fresh() {
	$store = quotagon_iq_store();
	if ( ( ! isset( $store['checked'] ) || $store['checked'] < time() - DAY_IN_SECONDS ) && function_exists( 'as_enqueue_async_action' ) ) {
		as_enqueue_async_action( 'quotagon_iq_refresh', array(), 'quotagon', true );
	}
}
add_action( 'quotagon_iq_refresh', 'quotagon_iq_refresh_store', 10, 0 );

/**
 * The address a request came from, as the web server saw it, or ''. A header a
 * visitor can write, such as X-Forwarded-For, is never read. A site behind a
 * proxy that hides the visitor's address can name it with the filter.
 *
 * @return string
 */
function quotagon_iq_visitor_address() {
	$from = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	/**
	 * Filters the visitor's address that the request limit counts by. Return
	 * only what your own proxy sets, never a header it passes on unchecked.
	 *
	 * @param string $from The address that called the web server.
	 */
	$named = apply_filters( 'quotagon_iq_visitor_address', $from );
	$named = is_string( $named ) ? filter_var( $named, FILTER_VALIDATE_IP ) : false;
	return $named ? $named : (string) filter_var( $from, FILTER_VALIDATE_IP );
}

/**
 * Counts one request of this visitor and says whether that was too many. The
 * shop's key has one allowance for all its visitors, so one of them must not
 * use it up. There is one counter per address, and past the limit nothing is
 * written any more.
 *
 * @param string $what What is counted.
 * @param int    $max  Most in ten minutes from one address.
 * @return bool
 */
function quotagon_iq_over_limit( $what, $max ) {
	$from = quotagon_iq_visitor_address();
	if ( '' === $from ) {
		return false;
	}
	// One connection owns a whole IPv6 /64, so that counts as one address.
	$bytes = (string) inet_pton( $from );
	$name  = 'quotagon_iq_n_' . md5( $what . '|' . ( 16 === strlen( $bytes ) && 0 !== strpos( $bytes, str_repeat( "\0", 10 ) . "\xff\xff" ) ? substr( $bytes, 0, 8 ) : $bytes ) );
	$seen  = get_transient( $name );
	$seen  = is_array( $seen ) && $seen['until'] > time() ? $seen : array(
		'n'     => 0,
		'until' => time() + 10 * MINUTE_IN_SECONDS,
	);
	if ( $seen['n'] >= $max ) {
		return true;
	}
	++$seen['n'];
	set_transient( $name, $seen, max( 1, $seen['until'] - time() ) );
	return false;
}

/**
 * The kept answer, or an empty array.
 *
 * @return array
 */
function quotagon_iq_store() {
	$store = get_option( QUOTAGON_IQ_STORE_OPTION, array() );
	return is_array( $store ) ? $store : array();
}

/**
 * Why the cart button cannot show, as a sentence for the shop manager, or ''.
 *
 * @return string
 */
function quotagon_iq_cart_problem() {
	if ( ! quotagon_iq_woo_active() ) {
		return __( 'WooCommerce is not active.', 'quotagon-instant-quote' );
	}
	if ( '' === quotagon_iq_secret() ) {
		return __( 'Paste a key from the Quotagon dashboard, API keys.', 'quotagon-instant-quote' );
	}
	$store = quotagon_iq_store();
	if ( empty( $store['currency'] ) ) {
		return __( 'Quotagon has not confirmed the key yet. Click Test connection.', 'quotagon-instant-quote' );
	}
	if ( empty( $store['store_cart'] ) ) {
		return __( 'The workshop\'s Quotagon plan has no store cart. It comes with every paid plan.', 'quotagon-instant-quote' );
	}
	if ( isset( $store['keeps_files'] ) && ! $store['keeps_files'] && ! quotagon_iq_is_test_key() ) {
		return __( 'The workshop has no file vault yet, so the files of an order would be deleted before you can print them. Create it in the Quotagon dashboard under File vault, then click Test connection.', 'quotagon-instant-quote' );
	}
	$settings = quotagon_iq_settings();
	if ( $store['slug'] !== $settings['slug'] ) {
		/* translators: 1: slug the key belongs to, 2: slug in the settings. */
		return sprintf( __( 'The key belongs to the workshop "%1$s", the widget shows "%2$s". Use a key of the same workshop.', 'quotagon-instant-quote' ), $store['slug'], $settings['slug'] );
	}
	if ( get_woocommerce_currency() !== $store['currency'] ) {
		/* translators: 1: store currency, 2: workshop currency. */
		return sprintf( __( 'This store sells in %1$s, the workshop prices in %2$s. Prices are not converted: use the same currency in both.', 'quotagon-instant-quote' ), get_woocommerce_currency(), $store['currency'] );
	}
	return '';
}

/**
 * Sentences for the shop manager about anything that would surprise them, or
 * an empty array: tax, rounding, and a key that can do more than it needs to.
 *
 * @return string[]
 */
function quotagon_iq_tax_warnings() {
	$out   = quotagon_iq_rate_warnings();
	$store = quotagon_iq_store();
	$whole = array( 'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );
	if ( $store && quotagon_iq_woo_active() && wc_get_price_decimals() < 2 && ! in_array( get_woocommerce_currency(), $whole, true ) ) {
		$out[] = __( 'This store keeps prices with fewer than 2 decimals, so WooCommerce rounds the workshop\'s prices and charges a little more or less. Set 2 decimals under WooCommerce, Settings, General.', 'quotagon-instant-quote' );
	}
	if ( isset( $store['key_kind'] ) && 'secret' === $store['key_kind'] ) {
		$out[] = __( 'The saved key is a secret key: it opens the workshop\'s whole Quotagon inbox. A cart key is enough here. Create one in the Quotagon dashboard, API keys, paste it, then revoke the old one.', 'quotagon-instant-quote' );
	}
	return $out;
}

/**
 * The store's tax settings against the workshop's VAT.
 *
 * @return string[]
 */
function quotagon_iq_rate_warnings() {
	$store = quotagon_iq_store();
	if ( ! $store || ! quotagon_iq_woo_active() ) {
		return array();
	}
	$vat = isset( $store['vat_percent'] ) ? (float) $store['vat_percent'] : 0.0;
	if ( ! wc_tax_enabled() ) {
		/* translators: %s: VAT percent. */
		return $vat > 0 ? array( sprintf( __( 'Taxes are switched off in WooCommerce, so prints go into the cart at their full price including the workshop\'s %s%% VAT, shown without a tax line.', 'quotagon-instant-quote' ), wc_format_localized_decimal( $vat ) ) ) : array();
	}
	$product = wc_get_product( quotagon_iq_product_id() );
	$rates   = WC_Tax::get_base_tax_rates( $product ? $product->get_tax_class() : '' );
	$rate    = array_sum( array_map( 'floatval', array_column( $rates, 'rate' ) ) );
	if ( abs( $rate - $vat ) < 0.001 ) {
		return array();
	}
	if ( wc_prices_include_tax() ) {
		/* translators: 1: store tax percent, 2: workshop VAT percent. */
		return array( sprintf( __( 'The store\'s tax rate at its own address is %1$s%%, the workshop\'s VAT is %2$s%%. Customers pay the workshop\'s price including VAT, but the store splits it with its own rate. Set the same rate in both.', 'quotagon-instant-quote' ), wc_format_localized_decimal( $rate ), wc_format_localized_decimal( $vat ) ) );
	}
	/* translators: 1: store tax percent, 2: workshop VAT percent. */
	return array( sprintf( __( 'The store\'s tax rate at its own address is %1$s%%, the workshop\'s VAT is %2$s%%. The store adds its own rate to the workshop\'s price before VAT, so the total differs from the widget. Set the same rate in both.', 'quotagon-instant-quote' ), wc_format_localized_decimal( $rate ), wc_format_localized_decimal( $vat ) ) );
}

/**
 * The widget's cart mode for this visitor: 'add', 'both' or '' (quote
 * requests only). With a test key only shop managers see the button.
 *
 * @param string $slug Workshop slug of the widget.
 * @return string
 */
function quotagon_iq_cart_mode( $slug ) {
	$settings = quotagon_iq_settings();
	if ( ! in_array( $settings['cart_mode'], array( 'add', 'both' ), true ) || $slug !== $settings['slug'] || ! quotagon_iq_woo_active() || '' !== quotagon_iq_cart_problem() ) {
		return '';
	}
	if ( quotagon_iq_is_test_key() && ! current_user_can( 'manage_woocommerce' ) ) {
		return '';
	}
	return $settings['cart_mode'];
}
