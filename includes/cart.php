<?php
/**
 * WooCommerce cart: a price from the widget becomes cart lines.
 *
 * The widget hands the page a signed reference. The page posts it here, this
 * server fetches the price from Quotagon with the secret key, and the lines
 * carry that price. The browser never sends an amount. Lines of one price job
 * are priced together (shared start fee, quantity discounts), so a changed
 * quantity or a removed line prices the rest of the job again.
 *
 * All lines use one hidden product, "3D print"; its tax class, shipping class
 * and picture are the merchant's to set.
 *
 * @package QuotagonInstantQuote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const QUOTAGON_IQ_PRODUCT_OPTION = 'quotagon_iq_product';

add_action( 'before_woocommerce_init', 'quotagon_iq_declare_woo_features' );
add_action( 'woocommerce_loaded', 'quotagon_iq_cart_hooks' );

/**
 * Works with order tables (HPOS) and the cart and checkout blocks.
 */
function quotagon_iq_declare_woo_features() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', QUOTAGON_IQ_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', QUOTAGON_IQ_FILE, true );
	}
}

/**
 * Cart hooks; only with WooCommerce.
 */
function quotagon_iq_cart_hooks() {
	add_action( 'wc_ajax_quotagon_iq_add', 'quotagon_iq_ajax_add' );

	add_filter( 'woocommerce_is_purchasable', 'quotagon_iq_is_purchasable', 99, 2 );
	add_filter( 'woocommerce_cart_item_is_purchasable', 'quotagon_iq_cart_item_is_purchasable', 10, 3 );
	add_filter( 'woocommerce_get_cart_item_from_session', 'quotagon_iq_restore_item', 10, 2 );
	add_filter( 'woocommerce_add_cart_item', 'quotagon_iq_dress_item' );
	add_action( 'woocommerce_before_calculate_totals', 'quotagon_iq_before_totals', 5 );

	add_action( 'woocommerce_check_cart_items', 'quotagon_iq_check_cart' );
	add_action( 'woocommerce_store_api_cart_errors', 'quotagon_iq_store_api_errors' );

	add_filter( 'woocommerce_coupon_is_valid_for_product', 'quotagon_iq_coupon_for_product', 99, 2 );
	add_filter( 'woocommerce_coupon_get_items_to_apply', 'quotagon_iq_coupon_items', 99 );

	add_filter( 'woocommerce_get_item_data', 'quotagon_iq_item_data', 10, 2 );
	add_filter( 'woocommerce_cart_item_permalink', 'quotagon_iq_item_permalink', 10, 2 );
	add_filter( 'woocommerce_quantity_input_args', 'quotagon_iq_quantity_args', 10, 2 );
	add_filter( 'woocommerce_store_api_product_quantity_maximum', 'quotagon_iq_quantity_maximum', 10, 2 );

	add_action( 'template_redirect', 'quotagon_iq_hide_product_page' );
	add_filter( 'wp_sitemaps_posts_query_args', 'quotagon_iq_sitemap_args', 10, 2 );
}

/**
 * The hidden product's id, or 0 when there is none (yet).
 *
 * @return int
 */
function quotagon_iq_product_id() {
	return absint( get_option( QUOTAGON_IQ_PRODUCT_OPTION, 0 ) );
}

/**
 * The hidden product, made when it is missing.
 *
 * @return int Product id, or 0.
 */
function quotagon_iq_ensure_product() {
	$id      = quotagon_iq_product_id();
	$product = $id ? wc_get_product( $id ) : null;
	if ( $product && 'publish' === $product->get_status() ) {
		return $id;
	}
	$product = new WC_Product_Simple();
	$product->set_name( __( '3D print', 'quotagon-instant-quote' ) );
	$product->set_status( 'publish' );
	$product->set_catalog_visibility( 'hidden' );
	$product->set_reviews_allowed( false );
	$id = (int) $product->save();
	update_option( QUOTAGON_IQ_PRODUCT_OPTION, $id, true );
	return $id;
}

/**
 * The Quotagon data of a cart item, or null.
 *
 * @param mixed $item Cart item.
 * @return array|null
 */
function quotagon_iq_item( $item ) {
	return is_array( $item ) && isset( $item['quotagon'] ) && is_array( $item['quotagon'] ) && ! empty( $item['quotagon']['price_id'] ) ? $item['quotagon'] : null;
}

/**
 * Whether this request is adding priced lines right now. While it is, the
 * product may be bought and the group is not complete yet.
 *
 * @param bool|null $set New state.
 * @return bool
 */
function quotagon_iq_adding( $set = null ) {
	static $adding = false;
	if ( null !== $set ) {
		$adding = (bool) $set;
	}
	return $adding;
}

/**
 * The hidden product is for sale only as a priced line.
 *
 * @param bool       $purchasable WooCommerce's answer.
 * @param WC_Product $product     Product.
 * @return bool
 */
function quotagon_iq_is_purchasable( $purchasable, $product ) {
	if ( ! $product instanceof WC_Product || ! quotagon_iq_product_id() || $product->get_id() !== quotagon_iq_product_id() ) {
		return $purchasable;
	}
	return quotagon_iq_adding() || 'yes' === $product->get_meta( '_quotagon_priced' );
}

/**
 * A saved cart line of ours stays; the product alone never becomes one.
 *
 * @param bool   $purchasable WooCommerce's answer.
 * @param string $key         Cart item key.
 * @param array  $values      Cart item.
 * @return bool
 */
function quotagon_iq_cart_item_is_purchasable( $purchasable, $key, $values ) {
	$product_id = isset( $values['product_id'] ) ? absint( $values['product_id'] ) : 0;
	return $product_id && quotagon_iq_product_id() === $product_id ? null !== quotagon_iq_item( $values ) : $purchasable;
}

/**
 * Whether the store's coupons may lower the price of prints. Off unless the
 * merchant says so: the workshop made the price, and its quote keeps it.
 *
 * @return bool
 */
function quotagon_iq_coupons_allowed() {
	$settings = quotagon_iq_settings();
	/**
	 * Filters whether store coupons apply to 3D prints.
	 *
	 * @param bool $allowed Allowed.
	 */
	return (bool) apply_filters( 'quotagon_iq_allow_coupons', ! empty( $settings['cart_coupons'] ) );
}

/**
 * Whether this is the hidden product.
 *
 * @param mixed $product Product.
 * @return bool
 */
function quotagon_iq_is_print( $product ) {
	return $product instanceof WC_Product && quotagon_iq_product_id() && $product->get_id() === quotagon_iq_product_id();
}

/**
 * Percent and product coupons pass the prints by.
 *
 * @param bool       $valid   WooCommerce's answer.
 * @param WC_Product $product Product.
 * @return bool
 */
function quotagon_iq_coupon_for_product( $valid, $product ) {
	return $valid && ( ! quotagon_iq_is_print( $product ) || quotagon_iq_coupons_allowed() );
}

/**
 * So do coupons for the whole cart: the other products carry them.
 *
 * @param array $items Items a coupon is about to be applied to.
 * @return array
 */
function quotagon_iq_coupon_items( $items ) {
	if ( ! is_array( $items ) || quotagon_iq_coupons_allowed() ) {
		return $items;
	}
	return array_values(
		array_filter(
			$items,
			function ( $item ) {
				return ! isset( $item->product ) || ! quotagon_iq_is_print( $item->product );
			}
		)
	);
}

/**
 * Amounts arrive in hundredths. Net or gross follows the store: prices
 * entered with tax (or a store without taxes) take the gross price, prices
 * entered without tax take the net one and the store adds its own.
 *
 * @param array      $data    Line data.
 * @param WC_Product $product Product of the line.
 * @return int
 */
function quotagon_iq_line_cents( $data, $product ) {
	$net = wc_tax_enabled() && ! wc_prices_include_tax() && 'taxable' === $product->get_tax_status();
	return (int) ( $net ? $data['net_cents'] : $data['gross_cents'] );
}

/**
 * Puts name, price, weight and size of a line on its product object.
 *
 * @param array $item Cart item.
 * @return array
 */
function quotagon_iq_dress_item( $item ) {
	$data = quotagon_iq_item( $item );
	if ( ! $data || ! isset( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
		return $item;
	}
	$product  = $item['data'];
	$quantity = max( 1, (int) $data['quantity'] );
	$price    = (string) ( quotagon_iq_line_cents( $data, $product ) / 100 / $quantity );
	$product->update_meta_data( '_quotagon_priced', 'yes' ); // In memory only; the product is never saved.
	/* translators: %s: file name. */
	$product->set_name( sprintf( __( '3D print: %s', 'quotagon-instant-quote' ), $data['name'] ) );
	$product->set_regular_price( $price );
	$product->set_sale_price( '' );
	$product->set_price( $price );
	if ( $data['weight_g'] > 0 ) {
		$product->set_weight( (string) wc_get_weight( $data['weight_g'], get_option( 'woocommerce_weight_unit' ), 'g' ) );
	}
	if ( 3 === count( $data['size_mm'] ) ) {
		$unit = get_option( 'woocommerce_dimension_unit' );
		$product->set_length( (string) wc_get_dimension( $data['size_mm'][0], $unit, 'mm' ) );
		$product->set_width( (string) wc_get_dimension( $data['size_mm'][1], $unit, 'mm' ) );
		$product->set_height( (string) wc_get_dimension( $data['size_mm'][2], $unit, 'mm' ) );
	}
	return $item;
}

/**
 * Restores a line from the session.
 *
 * @param array $item   Cart item with its product.
 * @param array $values Saved values.
 * @return array
 */
function quotagon_iq_restore_item( $item, $values ) {
	if ( null !== quotagon_iq_item( $values ) ) {
		$item['quotagon'] = $values['quotagon'];
		$item              = quotagon_iq_dress_item( $item );
	}
	return $item;
}

/**
 * Quotagon's price answer as line data by index, or null when it is not one
 * this store can sell.
 *
 * @param mixed $price Answer of POST /v1/store/prices.
 * @return array[]|null
 */
function quotagon_iq_lines_of( $price ) {
	if ( ! is_array( $price ) || empty( $price['price_id'] ) || empty( $price['job_id'] ) || empty( $price['lines'] ) || ! is_array( $price['lines'] ) || empty( $price['expires_at'] ) ) {
		return null;
	}
	$out = array();
	foreach ( $price['lines'] as $l ) {
		if ( ! is_array( $l ) || ! isset( $l['index'], $l['quantity'], $l['net_cents'], $l['gross_cents'] ) || ! is_int( $l['net_cents'] ) || ! is_int( $l['gross_cents'] ) || $l['net_cents'] < 0 || $l['gross_cents'] < $l['net_cents'] || (int) $l['quantity'] < 1 ) {
			return null;
		}
		$size                     = isset( $l['dimensions_mm'] ) && is_array( $l['dimensions_mm'] ) ? array_values( array_filter( $l['dimensions_mm'], 'is_numeric' ) ) : array();
		$out[ (int) $l['index'] ] = array(
			'job_id'      => sanitize_text_field( $price['job_id'] ),
			'price_id'    => sanitize_text_field( $price['price_id'] ),
			'index'       => (int) $l['index'],
			'of'          => count( $price['lines'] ),
			'quantity'    => (int) $l['quantity'],
			'name'        => isset( $l['name'] ) ? sanitize_text_field( (string) $l['name'] ) : '',
			'material'    => isset( $l['material'] ) ? sanitize_text_field( (string) $l['material'] ) : '',
			'colour'      => isset( $l['colour'] ) ? sanitize_text_field( (string) $l['colour'] ) : '',
			'quality'     => isset( $l['quality'] ) ? sanitize_text_field( (string) $l['quality'] ) : '',
			'delivery'    => isset( $price['lead_time'] ) ? sanitize_text_field( (string) $price['lead_time'] ) : '',
			'size_mm'     => 3 === count( $size ) ? array_map( 'floatval', $size ) : array(),
			'weight_g'    => isset( $l['weight_g'] ) && is_numeric( $l['weight_g'] ) ? (float) $l['weight_g'] : 0.0,
			'net_cents'   => $l['net_cents'],
			'gross_cents' => $l['gross_cents'],
			'currency'    => isset( $price['currency'] ) ? strtoupper( sanitize_text_field( (string) $price['currency'] ) ) : '',
			'expires'     => (int) strtotime( (string) $price['expires_at'] ),
			'livemode'    => ! empty( $price['livemode'] ),
			'retry'       => 0,
		);
	}
	return $out;
}

/**
 * What a visitor reads when a price cannot be had.
 *
 * @param WP_Error $error Error of quotagon_iq_request().
 * @return string
 */
function quotagon_iq_error_text( $error ) {
	$data = $error->get_error_data();
	switch ( $error->get_error_code() ) {
		case 'needs_review':
			return __( 'The workshop has to confirm this price first. Please send it as a quote request.', 'quotagon-instant-quote' );
		case 'quantity_over_limit':
			/* translators: %d: largest quantity. */
			return sprintf( __( 'At most %d pieces of one model can be ordered here. Please send a quote request for more.', 'quotagon-instant-quote' ), isset( $data['max_quantity'] ) ? absint( $data['max_quantity'] ) : quotagon_iq_max_quantity() );
		case 'too_many':
			return __( 'That was a lot of changes in a short time. Please wait a few minutes and try again.', 'quotagon-instant-quote' );
		case 'reference_expired':
		case 'price_unavailable':
		case 'job_not_found':
		case 'file_not_stored':
			return __( 'This price is no longer available. Please get a new price for your files.', 'quotagon-instant-quote' );
		default:
			return __( 'The price could not be fetched right now. Please try again in a minute.', 'quotagon-instant-quote' );
	}
}

/**
 * POST ?wc-ajax=quotagon_iq_add {nonce, reference}: adds the priced lines.
 */
function quotagon_iq_ajax_add() {
	// A cached page carries an old nonce: the answer brings a fresh one, which
	// another site cannot read.
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'quotagon_iq_add' ) ) {
		wp_send_json(
			array(
				'ok'    => false,
				'nonce' => wp_create_nonce( 'quotagon_iq_add' ),
			),
			403
		);
	}
	$reference = isset( $_POST['reference'] ) ? sanitize_text_field( wp_unslash( $_POST['reference'] ) ) : '';
	$settings  = quotagon_iq_settings();
	if ( ! preg_match( '/^skc_[\w.-]{20,600}$/', $reference ) || '' === quotagon_iq_cart_mode( $settings['slug'] ) ) {
		wp_send_json( array( 'ok' => false ), 400 );
	}

	if ( quotagon_iq_over_limit( 'add', 60 ) ) {
		wp_send_json(
			array(
				'ok'      => false,
				'message' => quotagon_iq_error_text( new WP_Error( 'too_many', 'too many' ) ),
			),
			429
		);
	}

	$price = quotagon_iq_request( 'POST', '/store/prices', array( 'reference' => $reference ) );
	if ( is_wp_error( $price ) ) {
		if ( 'plan_feature' === $price->get_error_code() ) {
			quotagon_iq_refresh_store();
		}
		wp_send_json(
			array(
				'ok'      => false,
				'message' => quotagon_iq_error_text( $price ),
			)
		);
	}
	$lines = quotagon_iq_lines_of( $price );
	$first = $lines ? reset( $lines ) : null;
	if ( ! $first || get_woocommerce_currency() !== $first['currency'] ) {
		// The workshop sells in another currency since we last asked: the button
		// goes away with the next page, and the shop's settings say why.
		quotagon_iq_refresh_store();
		wp_send_json(
			array(
				'ok'      => false,
				'message' => $first ? __( 'This price is in another currency than this shop. Please send it as a quote request.', 'quotagon-instant-quote' ) : quotagon_iq_error_text( new WP_Error( 'bad_answer', 'unexpected price answer' ) ),
			)
		);
	}
	quotagon_iq_keep_fresh();

	$cart       = WC()->cart;
	$product_id = quotagon_iq_ensure_product();
	$added      = array();
	$notices    = wc_get_notices();
	quotagon_iq_adding( true );
	// The same price added twice replaces its lines instead of doubling them.
	foreach ( $cart->get_cart() as $key => $item ) {
		$data = quotagon_iq_item( $item );
		if ( $data && $data['job_id'] === $first['job_id'] ) {
			$cart->remove_cart_item( $key );
		}
	}
	foreach ( $lines as $line ) {
		try {
			$key = $cart->add_to_cart( $product_id, $line['quantity'], 0, array(), array( 'quotagon' => $line ) );
		} catch ( Exception $e ) {
			$key = false;
		}
		if ( ! $key ) {
			break;
		}
		$added[] = $key;
	}
	if ( count( $added ) !== count( $lines ) ) {
		// Another plugin refused a line: all or nothing.
		foreach ( $added as $key ) {
			$cart->remove_cart_item( $key );
		}
		quotagon_iq_adding( false );
		wc_set_notices( $notices ); // Ours is the answer; others keep theirs.
		wp_send_json( array( 'ok' => false ) );
	}
	quotagon_iq_adding( false );
	$cart->calculate_totals();

	ob_start();
	woocommerce_mini_cart();
	$mini = ob_get_clean();
	wp_send_json(
		array(
			'ok'        => true,
			'cart_url'  => wc_get_cart_url(),
			'redirect'  => 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ),
			// WooCommerce's own filter, so themes refresh their cart icons.
			'fragments' => apply_filters( 'woocommerce_add_to_cart_fragments', array( 'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini . '</div>' ) ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			'cart_hash' => $cart->get_cart_hash(),
		)
	);
}

/**
 * Cart lines by price job: job id => cart item key => data.
 *
 * @param WC_Cart $cart Cart.
 * @return array
 */
function quotagon_iq_groups( $cart ) {
	$groups = array();
	foreach ( $cart->get_cart() as $key => $item ) {
		$data = quotagon_iq_item( $item );
		if ( $data ) {
			$groups[ $data['job_id'] ][ $key ] = $data;
		}
	}
	return $groups;
}

/**
 * Whether the lines in the cart are exactly those priced together, in the
 * quantities they were priced in.
 *
 * @param WC_Cart $cart  Cart.
 * @param array   $group Lines of one job.
 * @return bool
 */
function quotagon_iq_group_is_priced( $cart, $group ) {
	$first = reset( $group );
	foreach ( $group as $key => $data ) {
		if ( (int) $cart->cart_contents[ $key ]['quantity'] !== $data['quantity'] || $data['price_id'] !== $first['price_id'] ) {
			return false;
		}
	}
	return count( $group ) === $first['of'];
}

/**
 * Prices one job again for what is in the cart now. After a failure it waits
 * half a minute before it asks again, so a page never hangs twice in a row.
 *
 * @param WC_Cart $cart  Cart.
 * @param string  $job   Job id.
 * @param array   $group Its lines.
 * @return true|WP_Error
 */
function quotagon_iq_reprice( $cart, $job, $group ) {
	$first = reset( $group );
	if ( $first['retry'] > time() ) {
		return new WP_Error( 'waiting', 'waiting' );
	}
	if ( quotagon_iq_over_limit( 'reprice', 200 ) ) {
		return new WP_Error( 'too_many', 'too many' );
	}
	$wanted = array();
	foreach ( $group as $key => $data ) {
		$wanted[] = array(
			'index'    => $data['index'],
			'quantity' => (int) $cart->cart_contents[ $key ]['quantity'],
		);
	}
	$price = quotagon_iq_request(
		'POST',
		'/store/prices',
		array(
			'job_id' => $job,
			'lines'  => $wanted,
		),
		8
	);
	$lines = is_wp_error( $price ) ? null : quotagon_iq_lines_of( $price );
	$fits  = is_array( $lines ) && count( $lines ) === count( $group );
	foreach ( $group as $key => $data ) {
		$line = $lines[ $data['index'] ] ?? null;
		$fits = $fits && $line && $line['job_id'] === $job && $line['livemode'] === $data['livemode']
			&& $line['currency'] === $data['currency'] && get_woocommerce_currency() === $line['currency']
			&& $line['expires'] > time() && $line['quantity'] === (int) $cart->cart_contents[ $key ]['quantity'];
	}
	if ( ! $fits ) {
		$error = is_wp_error( $price ) ? $price : new WP_Error( 'bad_answer', 'unexpected price answer' );
		$data  = $error->get_error_data();
		foreach ( array_keys( $group ) as $key ) {
			// Only trouble on the way waits; a plain "no" may be asked again at once.
			$cart->cart_contents[ $key ]['quotagon']['retry'] = empty( $data['status'] ) || $data['status'] >= 429 ? time() + 30 : 0;
		}
		return $error;
	}
	foreach ( $group as $key => $data ) {
		if ( $data === $lines[ $data['index'] ] ) {
			continue;
		}
		$cart->cart_contents[ $key ]['quotagon'] = $lines[ $data['index'] ];
		$cart->cart_contents[ $key ]              = quotagon_iq_dress_item( $cart->cart_contents[ $key ] );
	}
	return true;
}

/**
 * Says something to the customer: in the blocks through the Store API's
 * errors of this request, otherwise as a WooCommerce notice.
 *
 * @param string|null $message Message, or null to read and clear.
 * @param string      $type    Notice type on classic pages.
 * @return string[]
 */
function quotagon_iq_say( $message = null, $type = 'error' ) {
	static $messages = array();
	if ( null === $message ) {
		$out      = $messages;
		$messages = array();
		return $out;
	}
	if ( WC()->is_store_api_request() ) {
		$messages[] = $message;
	} elseif ( ! wc_has_notice( $message, $type ) ) {
		wc_add_notice( $message, $type );
	}
	return array();
}

/**
 * Before every total: a job whose quantities or lines changed is priced
 * again. When that fails, quantities go back to the last priced ones; a job
 * with a line taken out keeps its old prices and cannot be bought until it is
 * priced (quotagon_iq_cart_errors()).
 *
 * @param WC_Cart $cart Cart.
 */
function quotagon_iq_before_totals( $cart ) {
	if ( quotagon_iq_adding() || ! $cart instanceof WC_Cart ) {
		return;
	}
	foreach ( quotagon_iq_groups( $cart ) as $job => $group ) {
		if ( quotagon_iq_group_is_priced( $cart, $group ) ) {
			continue;
		}
		$done = quotagon_iq_reprice( $cart, $job, $group );
		if ( true === $done ) {
			continue;
		}
		$reverted = false;
		foreach ( $group as $key => $data ) {
			if ( (int) $cart->cart_contents[ $key ]['quantity'] !== $data['quantity'] ) {
				$cart->cart_contents[ $key ]['quantity'] = $data['quantity'];
				$reverted                                = true;
			}
		}
		if ( $reverted ) {
			quotagon_iq_say( quotagon_iq_error_text( $done ) . ' ' . __( 'The quantity was not changed.', 'quotagon-instant-quote' ) );
		}
	}
}

/**
 * The price endpoint checks the current key against each original job's
 * workshop and applies today's sale rules to the actual lines. An unexpired
 * cart alone proves neither. A changed price needs a second checkout attempt.
 *
 * @param WC_Cart $cart Cart.
 * @return array{stop:string[],changed:string[]}
 */
function quotagon_iq_cart_errors( $cart ) {
	$errors  = array();
	$news    = array();
	$changed = false;
	foreach ( quotagon_iq_groups( $cart ) as $job => $group ) {
		$first = reset( $group );
		if ( get_woocommerce_currency() !== $first['currency'] ) {
			/* translators: 1: file name, 2: currency code. */
			$errors[] = sprintf( __( '"%1$s" was priced in %2$s and cannot be bought in another currency. Please remove it.', 'quotagon-instant-quote' ), $first['name'], $first['currency'] );
			continue;
		}
		if ( ! $first['livemode'] || '' === quotagon_iq_secret() || quotagon_iq_is_test_key() ) {
			/* translators: %s: file name. */
			$errors[] = sprintf( __( 'The price of "%s" is no longer valid. Please remove it and get a new price.', 'quotagon-instant-quote' ), $first['name'] );
			continue;
		}
		$done = quotagon_iq_reprice( $cart, $job, $group );
		if ( true !== $done ) {
			/* translators: 1: file name, 2: reason. */
			$errors[] = sprintf( __( '"%1$s": %2$s', 'quotagon-instant-quote' ), $first['name'], quotagon_iq_error_text( $done ) );
			continue;
		}
		// WooCommerce can use either basis. A stable gross total alone can
		// hide a net price increase or a change to an individual line.
		$moved = false;
		$after = 0;
		foreach ( $group as $key => $before ) {
			$line    = $cart->cart_contents[ $key ]['quotagon'];
			$changed = $changed || $line !== $before;
			$moved   = $moved || $line['net_cents'] !== $before['net_cents'] || $line['gross_cents'] !== $before['gross_cents'];
			$after  += $line['gross_cents'];
		}
		if ( $moved ) {
			/* translators: 1: file name, 2: new price. */
			$news[] = sprintf( __( 'The price of "%1$s" had expired and is now %2$s including VAT. Please check your cart and continue.', 'quotagon-instant-quote' ), $first['name'], html_entity_decode( wp_strip_all_tags( wc_price( $after / 100 ) ), ENT_QUOTES, 'UTF-8' ) );
		}
	}
	if ( $changed ) {
		$cart->calculate_totals();
	}
	return array(
		'stop'    => $errors,
		'changed' => $news,
	);
}

/**
 * Classic cart and checkout: errors stop the order.
 */
function quotagon_iq_check_cart() {
	if ( ! WC()->cart || WC()->is_store_api_request() ) {
		return;
	}
	$found = quotagon_iq_cart_errors( WC()->cart );
	foreach ( $found['stop'] as $message ) {
		quotagon_iq_say( $message );
	}
	foreach ( $found['changed'] as $message ) {
		quotagon_iq_say( $message, did_action( 'woocommerce_before_checkout_process' ) ? 'error' : 'notice' );
	}
}

/**
 * Cart and checkout blocks: errors stop the order.
 *
 * @param WP_Error $errors Errors of this cart.
 */
function quotagon_iq_store_api_errors( $errors ) {
	$found = quotagon_iq_cart_errors( WC()->cart );
	foreach ( array_merge( quotagon_iq_say(), $found['stop'], $found['changed'] ) as $i => $message ) {
		$errors->add( 'quotagon_iq_' . $i, $message );
	}
}

/**
 * Material, colour, quality and size under a line, in every cart and checkout.
 *
 * @param array $rows Existing rows.
 * @param array $item Cart item.
 * @return array
 */
function quotagon_iq_item_data( $rows, $item ) {
	$data = quotagon_iq_item( $item );
	if ( $data ) {
		foreach ( quotagon_iq_rows( $data ) as $name => $value ) {
			$rows[] = array(
				'key'   => $name,
				'value' => $value,
			);
		}
	}
	return $rows;
}

/**
 * The same facts for the cart and the order.
 *
 * @param array $data Line data.
 * @return array<string,string>
 */
function quotagon_iq_rows( $data ) {
	$rows = array(
		__( 'Material', 'quotagon-instant-quote' ) => $data['material'],
		__( 'Colour', 'quotagon-instant-quote' )   => $data['colour'],
		__( 'Quality', 'quotagon-instant-quote' )  => $data['quality'],
		__( 'Delivery speed', 'quotagon-instant-quote' ) => isset( $data['delivery'] ) ? $data['delivery'] : '',
	);
	if ( 3 === count( $data['size_mm'] ) ) {
		$size = array();
		foreach ( $data['size_mm'] as $mm ) {
			$size[] = wc_format_localized_decimal( round( $mm, 1 ) );
		}
		$rows[ __( 'Size', 'quotagon-instant-quote' ) ] = implode( ' x ', $size ) . ' mm';
	}
	return array_filter( $rows, 'strlen' );
}

/**
 * No link: the hidden product has no page of its own.
 *
 * @param string $link Link.
 * @param array  $item Cart item.
 * @return string
 */
function quotagon_iq_item_permalink( $link, $item ) {
	return quotagon_iq_item( $item ) ? '' : $link;
}

/**
 * Largest quantity on classic pages.
 *
 * @param array      $args    Input arguments.
 * @param WC_Product $product Product.
 * @return array
 */
function quotagon_iq_quantity_args( $args, $product ) {
	if ( $product instanceof WC_Product && 'yes' === $product->get_meta( '_quotagon_priced' ) ) {
		$args['max_value'] = quotagon_iq_max_quantity();
	}
	return $args;
}

/**
 * Largest quantity in the blocks.
 *
 * @param mixed      $max     Limit.
 * @param WC_Product $product Product.
 * @return mixed
 */
function quotagon_iq_quantity_maximum( $max, $product ) {
	return $product instanceof WC_Product && 'yes' === $product->get_meta( '_quotagon_priced' ) ? quotagon_iq_max_quantity() : $max;
}

/**
 * The workshop's largest quantity of one model.
 *
 * @return int
 */
function quotagon_iq_max_quantity() {
	$store = quotagon_iq_store();
	return isset( $store['max_quantity'] ) ? absint( $store['max_quantity'] ) : 500;
}

/**
 * The hidden product's own page leads to the shop.
 */
function quotagon_iq_hide_product_page() {
	$id = quotagon_iq_product_id();
	if ( $id && is_singular( 'product' ) && get_queried_object_id() === $id && ! current_user_can( 'edit_post', $id ) ) {
		wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
		exit;
	}
}

/**
 * Keeps the hidden product out of the WordPress sitemap.
 *
 * @param array  $args      Query.
 * @param string $post_type Post type.
 * @return array
 */
function quotagon_iq_sitemap_args( $args, $post_type ) {
	if ( 'product' === $post_type && quotagon_iq_product_id() ) {
		$args['post__not_in']   = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
		$args['post__not_in'][] = quotagon_iq_product_id();
	}
	return $args;
}
