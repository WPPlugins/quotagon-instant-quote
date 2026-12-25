<?php
/**
 * WooCommerce orders with 3D prints: tells Quotagon about them, so the
 * workshop's inbox shows each one as a quote ordered through the store, with
 * its order number, quantities, what was charged, payment, refunds and
 * cancellation. Reports run in the background (Action Scheduler or WP-Cron) and send the
 * order as it is at that moment.
 *
 * @package QuotagonInstantQuote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const QUOTAGON_IQ_REPORT = 'quotagon_iq_report_order';

add_action( 'woocommerce_loaded', 'quotagon_iq_order_hooks' );

/**
 * Order hooks; only with WooCommerce.
 */
function quotagon_iq_order_hooks() {
	add_action( 'woocommerce_checkout_create_order_line_item', 'quotagon_iq_order_line', 10, 3 );
	add_filter( 'woocommerce_hidden_order_itemmeta', 'quotagon_iq_hidden_meta' );
	foreach ( array( 'woocommerce_checkout_order_processed', 'woocommerce_store_api_checkout_order_processed', 'woocommerce_order_status_changed', 'woocommerce_payment_complete', 'woocommerce_order_refunded', 'woocommerce_trash_order', 'woocommerce_untrash_order' ) as $hook ) {
		add_action( $hook, 'quotagon_iq_queue_report', 20, 1 );
	}
	add_action( 'woocommerce_update_order', 'quotagon_iq_order_saved', 20, 1 );
	add_action( 'woocommerce_refund_deleted', 'quotagon_iq_refund_deleted', 20, 2 );
	add_action( QUOTAGON_IQ_REPORT, 'quotagon_iq_report', 10, 2 );
	add_filter( 'woocommerce_order_actions', 'quotagon_iq_order_actions', 10, 2 );
	add_action( 'woocommerce_order_action_' . QUOTAGON_IQ_REPORT, 'quotagon_iq_report_again' );
}

/**
 * Keeps the print's facts and its price id on the order line.
 *
 * @param WC_Order_Item_Product $line   Order line.
 * @param string                $key    Cart item key.
 * @param array                 $values Cart item.
 */
function quotagon_iq_order_line( $line, $key, $values ) {
	$data = quotagon_iq_item( $values );
	if ( ! $data ) {
		return;
	}
	foreach ( quotagon_iq_rows( $data ) as $name => $value ) {
		$line->add_meta_data( $name, $value, true );
	}
	$line->add_meta_data( '_quotagon_price_id', $data['price_id'], true );
	$line->add_meta_data( '_quotagon_index', (string) $data['index'], true );
	$line->add_meta_data( '_quotagon_test', $data['livemode'] ? 'no' : 'yes', true );
}

/**
 * Hides the plugin's own fields on the order screen.
 *
 * @param string[] $keys Hidden keys.
 * @return string[]
 */
function quotagon_iq_hidden_meta( $keys ) {
	$keys[] = '_quotagon_price_id';
	$keys[] = '_quotagon_index';
	$keys[] = '_quotagon_test';
	return $keys;
}

/**
 * The order's print lines by price id.
 *
 * @param WC_Order $order Order.
 * @return array<string,WC_Order_Item_Product[]>
 */
function quotagon_iq_order_prices( $order ) {
	$prices = array();
	foreach ( $order->get_items() as $item ) {
		$price_id = (string) $item->get_meta( '_quotagon_price_id' );
		if ( '' !== $price_id ) {
			$prices[ $price_id ][] = $item;
		}
	}
	return $prices;
}

/**
 * The prices ever attempted for this order: price id => 'yes' for a test
 * price, else 'no'. One whose lines are all gone is told as cancelled.
 *
 * @param WC_Order $order Order.
 * @return array<string,string>
 */
function quotagon_iq_reported_prices( $order ) {
	$known = $order->get_meta( '_quotagon_prices' );
	return is_array( $known ) ? $known : array();
}

/**
 * Queues a report of this order when it has, or had, prints in it.
 *
 * @param int|WC_Order $order_id Order id or the order from the checkout block.
 */
function quotagon_iq_queue_report( $order_id ) {
	$order = $order_id instanceof WC_Order ? $order_id : wc_get_order( $order_id );
	if ( $order instanceof WC_Order && ( quotagon_iq_order_prices( $order ) || quotagon_iq_reported_prices( $order ) ) ) {
		quotagon_iq_schedule_report( $order->get_id() );
	}
}

/**
 * Schedule the latest state of the order, using WP-Cron when needed.
 *
 * @param int $order_id Order id.
 * @param int $attempt  Tries so far.
 * @param int $delay    Seconds before a retry.
 */
function quotagon_iq_schedule_report( $order_id, $attempt = 0, $delay = 0 ) {
	$args = array( $order_id, $attempt );
	if ( ! function_exists( 'as_schedule_single_action' ) ) {
		if ( ! wp_next_scheduled( QUOTAGON_IQ_REPORT, $args ) ) {
			wp_schedule_single_event( time() + $delay, QUOTAGON_IQ_REPORT, $args );
		}
		return;
	}
	if ( $delay ) {
		as_schedule_single_action( time() + $delay, QUOTAGON_IQ_REPORT, $args, 'quotagon' );
		return;
	}
	$waiting = as_get_scheduled_actions(
		array(
			'hook'     => QUOTAGON_IQ_REPORT,
			'args'     => $args,
			'group'    => 'quotagon',
			'status'   => ActionScheduler_Store::STATUS_PENDING,
			'per_page' => 1,
		),
		'ids'
	);
	if ( ! $waiting ) {
		as_enqueue_async_action( QUOTAGON_IQ_REPORT, $args, 'quotagon' );
	}
}

/**
 * Whether a report is writing to the order right now.
 *
 * @param bool|null $set New state.
 * @return bool
 */
function quotagon_iq_reporting( $set = null ) {
	static $on = false;
	if ( null !== $set ) {
		$on = (bool) $set;
	}
	return $on;
}

/**
 * An order already reported was saved: somebody may have changed a quantity, a
 * price or the lines. The same state is never sent twice (quotagon_iq_report()).
 *
 * @param int $order_id Order id.
 */
function quotagon_iq_order_saved( $order_id ) {
	$order = quotagon_iq_reporting() ? null : wc_get_order( $order_id );
	if ( $order instanceof WC_Order && ( quotagon_iq_reported_prices( $order ) || $order->get_meta( '_quotagon_reserved' ) ) ) {
		quotagon_iq_queue_report( $order_id );
	}
}

/**
 * What the store sold and charged on these lines: quantity, and the amount the
 * customer pays with tax, after coupons and whatever else changed it.
 *
 * @param string                  $price_id Price id.
 * @param WC_Order_Item_Product[] $items    Lines.
 * @return array[]
 */
function quotagon_iq_sold_lines( $price_id, $items ) {
	$out = array();
	foreach ( $items as $item ) {
		$out[] = array(
			'price_id'    => (string) $price_id,
			'index'       => (int) $item->get_meta( '_quotagon_index' ),
			'quantity'    => (int) $item->get_quantity(),
			'total_cents' => (int) round( 100 * ( (float) $item->get_total() + (float) $item->get_total_tax() ) ),
			'tax_cents'   => (int) round( 100 * (float) $item->get_total_tax() ),
		);
	}
	return $out;
}

/**
 * A deleted refund changes the order too.
 *
 * @param int $refund_id Refund id.
 * @param int $order_id  Order id.
 */
function quotagon_iq_refund_deleted( $refund_id, $order_id ) {
	quotagon_iq_queue_report( $order_id );
}

/**
 * The order's state in Quotagon's words, or '' while the customer has not
 * finished it (then there is nothing to print yet).
 *
 * @param WC_Order $order Order.
 * @return string pending, open, completed, cancelled, refunded or ''.
 */
function quotagon_iq_order_state( $order ) {
	$status = $order->get_status();
	if ( in_array( $status, array( 'completed', 'refunded' ), true ) ) {
		return $status;
	}
	if ( in_array( $status, array( 'cancelled', 'trash' ), true ) ) {
		return 'cancelled';
	}
	if ( in_array( $status, array( 'checkout-draft', 'auto-draft' ), true ) ) {
		return '';
	}
	if ( in_array( $status, array( 'pending', 'failed' ), true ) ) {
		if ( ! quotagon_iq_reported_prices( $order ) ) {
			return 'pending' === $status ? 'pending' : '';
		}
		return 'failed' === $status ? 'cancelled' : 'open';
	}
	return 'open';
}

/**
 * Whether the customer has paid. WooCommerce marks cash on delivery orders as
 * paid when they start processing; the money comes with the parcel.
 *
 * @param WC_Order $order Order.
 * @return bool
 */
function quotagon_iq_order_paid( $order ) {
	if ( 'cod' === $order->get_payment_method() ) {
		return 'completed' === $order->get_status();
	}
	return (bool) $order->get_date_paid() && ! in_array( $order->get_status(), array( 'pending', 'on-hold', 'failed', 'cancelled', 'trash' ), true );
}

/**
 * Money refunded on some lines, tax included, in hundredths. A refund given
 * as a bare amount counts when the whole order is one price.
 *
 * @param WC_Order                $order Order.
 * @param WC_Order_Item_Product[] $items Lines.
 * @param bool                    $whole Whether these are all lines.
 * @return int
 */
function quotagon_iq_refunded_cents( $order, $items, $whole ) {
	$sum   = 0.0;
	$total = 0.0;
	foreach ( $items as $item ) {
		$taxes = $item->get_taxes();
		$sum  += (float) $order->get_total_refunded_for_item( $item->get_id() );
		foreach ( array_keys( isset( $taxes['total'] ) ? $taxes['total'] : array() ) as $rate ) {
			$sum += (float) $order->get_tax_refunded_for_item( $item->get_id(), $rate );
		}
		$total += (float) $item->get_total() + (float) $item->get_total_tax();
	}
	if ( 'refunded' === $order->get_status() ) {
		$sum = $total;
	} elseif ( $whole && $sum < 0.005 ) {
		$sum = min( $total, (float) $order->get_total_refunded() );
	}
	return (int) round( $sum * 100 );
}

/**
 * Sends the order as it is now; tries again later when that fails.
 *
 * @param int $order_id Order id.
 * @param int $attempt  Tries so far.
 */
function quotagon_iq_report( $order_id, $attempt = 0 ) {
	global $wpdb;

	// Action Scheduler may run a retry beside a new status change. Serialize
	// only this order, taking a fresh snapshot after acquiring the lock.
	$lock = 'quotagon_' . md5( $wpdb->prefix . '|' . $order_id );
	$held = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
	if ( '0' === (string) $held ) {
		quotagon_iq_schedule_report( $order_id, $attempt, 30 );
		return;
	}
	// NULL is an error. SQLite sites (Studio, Playground) have a stand-in for the
	// lock that answers with another true value than MySQL's 1.
	if ( null === $held ) {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			quotagon_iq_report_failed( $order, new WP_Error( 'order_lock', __( 'Could not lock this order for reporting.', 'quotagon-instant-quote' ) ), (int) $attempt );
		}
		return;
	}
	try {
		quotagon_iq_report_locked( $order_id, $attempt );
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}

/**
 * Sends one revision of an order while holding its lock.
 *
 * @param int $order_id Order id.
 * @param int $attempt  Tries so far.
 */
function quotagon_iq_report_locked( $order_id, $attempt ) {
	$order  = wc_get_order( $order_id );
	$prices = $order instanceof WC_Order ? quotagon_iq_order_prices( $order ) : array();
	$known  = $order instanceof WC_Order ? quotagon_iq_reported_prices( $order ) : array();
	$state  = $prices || $known ? quotagon_iq_order_state( $order ) : '';
	if ( '' === $state ) {
		return;
	}
	// Prints somebody took out of the order: theirs is cancelled, the rest goes on.
	foreach ( array_keys( $known ) as $price_id ) {
		if ( ! isset( $prices[ $price_id ] ) ) {
			$prices[ $price_id ] = array();
		}
	}
	$paid_at = $order->get_date_paid();
	$bodies  = array();
	$reserve = 'pending' === $state;
	foreach ( $prices as $price_id => $items ) {
		// Keep the files while payment waits. There is no quote to print yet.
		if ( $reserve ) {
			$bodies[] = array(
				'order_id'  => (string) $order->get_id(),
				'price_ids' => array( (string) $price_id ),
				'status'    => 'pending',
			);
			continue;
		}
		$bodies[] = array(
			'order_id'       => (string) $order->get_id(),
			'order_number'   => (string) $order->get_order_number(),
			'order_url'      => $order->get_edit_order_url(),
			'price_ids'      => array( (string) $price_id ),
			'status'         => $items ? $state : 'cancelled',
			'paid'           => $items && quotagon_iq_order_paid( $order ),
			'paid_at'        => $paid_at ? $paid_at->format( DATE_ATOM ) : null,
			'refunded_cents' => $items ? quotagon_iq_refunded_cents( $order, $items, count( $items ) === count( $order->get_items() ) ) : 0,
			'currency'       => $order->get_currency(),
			'lines'          => quotagon_iq_sold_lines( $price_id, $items ),
			'customer'       => array(
				'name'    => trim( $order->get_formatted_billing_full_name() ),
				'email'   => $order->get_billing_email(),
				'company' => $order->get_billing_company(),
				'phone'   => $order->get_billing_phone(),
				'note'    => $order->get_customer_note(),
				'lang'    => strtolower( substr( get_locale(), 0, 2 ) ),
			),
		);
	}
	$hash     = md5( (string) wp_json_encode( $bodies ) );
	$snapshot = $order->get_meta( '_quotagon_snapshot' );
	$same     = isset( $snapshot['hash'] ) && $hash === $snapshot['hash'];
	$receipt  = $reserve ? '_quotagon_reserved' : '_quotagon_sent';
	if ( $same && (string) $snapshot['revision'] === (string) $order->get_meta( $receipt ) ) {
		return;
	}

	// A test key must not report real orders, nor a live key test ones.
	foreach ( $prices as $price_id => $items ) {
		if ( $items ) {
			$known[ $price_id ] = 'yes' === $items[0]->get_meta( '_quotagon_test' ) ? 'yes' : 'no';
		}
	}
	if ( ( 'yes' === reset( $known ) ) !== quotagon_iq_is_test_key() ) {
		quotagon_iq_order_note( $order, __( 'Quotagon was not told about this order: its prices were made with another kind of API key (test or live) than the one saved now.', 'quotagon-instant-quote' ) );
		return;
	}

	// If any of these requests reaches the workshop, later edits must also
	// report removed prices. Pending reservations alone create no print jobs.
	if ( ! $reserve && $known !== quotagon_iq_reported_prices( $order ) ) {
		$order->update_meta_data( '_quotagon_prices', $known );
	}
	// A timed-out POST may have arrived. Reuse its revision for a retry,
	// but advance even when an edit restores the last acknowledged state.
	if ( ! $same ) {
		$snapshot = array(
			'hash'     => $hash,
			'revision' => (int) ( $snapshot['revision'] ?? 0 ) + 1,
		);
		$order->update_meta_data( '_quotagon_snapshot', $snapshot );
	}
	$order->save_meta_data();

	$error = null;
	foreach ( $bodies as $body ) {
		$id = $body['price_ids'][0];
		if ( isset( $snapshot['ack'][ $id ] ) ) {
			continue;
		}
		$body['revision'] = $snapshot['revision'];
		$answer           = quotagon_iq_request( 'POST', '/store/orders', $body, 20 );
		if ( is_wp_error( $answer ) ) {
			// A refused price must not prevent cancellation of another one.
			// Schedule a single retry if any failure might be temporary.
			if ( ! $error || ! quotagon_iq_report_final( $answer ) ) {
				$error = $answer;
			}
			continue;
		}
		foreach ( isset( $answer['quotes'] ) && is_array( $answer['quotes'] ) ? $answer['quotes'] : array() as $quote ) {
			if ( in_array( $body['status'], array( 'cancelled', 'refunded' ), true ) ) {
				continue;
			}
			if ( isset( $quote['number'] ) ) {
				$snapshot['numbers'][] = sanitize_text_field( (string) $quote['number'] );
			}
			foreach ( (array) ( $quote['store_order']['missing_files'] ?? array() ) as $name ) {
				$snapshot['missing'][] = sanitize_text_field( (string) $name );
			}
		}
		$snapshot['ack'][ $id ] = true;
		$order->update_meta_data( '_quotagon_snapshot', $snapshot );
		$order->save_meta_data();
	}
	if ( $error ) {
		quotagon_iq_report_failed( $order, $error, (int) $attempt );
		return;
	}
	$numbers = $snapshot['numbers'] ?? array();
	$missing = $snapshot['missing'] ?? array();
	$new     = '' === (string) $order->get_meta( '_quotagon_sent' ) && $numbers;
	quotagon_iq_reporting( true );
	unset( $snapshot['ack'], $snapshot['numbers'], $snapshot['missing'] );
	$order->update_meta_data( '_quotagon_snapshot', $snapshot );
	$order->update_meta_data( $receipt, $snapshot['revision'] );
	$order->save_meta_data();
	if ( $new && $missing ) {
		/* translators: %s: missing file names. */
		quotagon_iq_order_note( $order, sprintf( __( 'Quotagon recorded the order. Ask the customer to send these missing files again: %s.', 'quotagon-instant-quote' ), implode( ', ', array_unique( $missing ) ) ) );
	} elseif ( $new ) {
		/* translators: %s: quote numbers. */
		quotagon_iq_order_note( $order, sprintf( __( 'The files to print are in the Quotagon inbox: %s.', 'quotagon-instant-quote' ), implode( ', ', $numbers ) ) );
	}
	quotagon_iq_reporting( false );
}

/**
 * Whether the request must change before the server will accept it.
 *
 * @param WP_Error $error Reason.
 * @return bool
 */
function quotagon_iq_report_final( $error ) {
	$data = $error->get_error_data();
	return in_array( (int) ( $data['status'] ?? 0 ), array( 400, 404, 409, 422 ), true );
}

/**
 * After a failed report: again in a minute, then less and less often for
 * about two and a half days, then a note on the order.
 *
 * @param WC_Order $order   Order.
 * @param WP_Error $error   Reason.
 * @param int      $attempt Tries so far.
 */
function quotagon_iq_report_failed( $order, $error, $attempt ) {
	$waits = array( MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS, 2 * HOUR_IN_SECONDS, 8 * HOUR_IN_SECONDS, DAY_IN_SECONDS, DAY_IN_SECONDS );
	if ( ! quotagon_iq_report_final( $error ) && isset( $waits[ $attempt ] ) ) {
		quotagon_iq_schedule_report( $order->get_id(), $attempt + 1, $waits[ $attempt ] );
		return;
	}
	/* translators: %s: error message. */
	quotagon_iq_order_note( $order, sprintf( __( 'Quotagon could not be told about this order: %s Fix the cause, then choose "Send to Quotagon again" under Order actions.', 'quotagon-instant-quote' ), $error->get_error_message() ) );
}

/**
 * A private note on the order.
 *
 * @param WC_Order $order Order.
 * @param string   $note  Text.
 */
function quotagon_iq_order_note( $order, $note ) {
	$order->add_order_note( esc_html( $note ) );
}

/**
 * "Send to Quotagon again" under Order actions.
 *
 * @param array         $actions Actions.
 * @param WC_Order|null $order   Order.
 * @return array
 */
function quotagon_iq_order_actions( $actions, $order = null ) {
	if ( $order instanceof WC_Order && ( quotagon_iq_order_prices( $order ) || quotagon_iq_reported_prices( $order ) ) ) {
		$actions[ QUOTAGON_IQ_REPORT ] = __( 'Send to Quotagon again', 'quotagon-instant-quote' );
	}
	return $actions;
}

/**
 * Runs that action. WooCommerce has checked the nonce and the capability.
 *
 * @param WC_Order $order Order.
 */
function quotagon_iq_report_again( $order ) {
	$order->delete_meta_data( '_quotagon_sent' );
	$order->save_meta_data();
	quotagon_iq_queue_report( $order->get_id() );
}
