/* Quotagon Instant Quote: passes the widget's "Add to cart" to this store's
 * own server. The page only hands a signed reference on; the server gets the
 * price. */
( function () {
	'use strict';
	var config = window.quotagonIqCart;
	if ( ! config || ! window.fetch ) {
		return;
	}

	function post( reference, retried ) {
		var body = new URLSearchParams();
		body.set( 'nonce', config.nonce );
		body.set( 'reference', reference );
		return window.fetch( config.url, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( res ) {
			return res.json().then( function ( answer ) {
				// The page came from a cache with an old nonce: once more.
				if ( res.status === 403 && answer.nonce && ! retried ) {
					config.nonce = answer.nonce;
					return post( reference, true );
				}
				return answer;
			} );
		} );
	}

	document.addEventListener( 'quotagon:cart', function ( event ) {
		var detail = event.detail;
		post( detail.reference, false ).then( function ( answer ) {
			detail.respond( { ok: answer.ok === true, cart_url: answer.cart_url, message: answer.message } );
			if ( answer.ok !== true ) {
				return;
			}
			if ( answer.redirect && answer.cart_url ) {
				window.location.href = answer.cart_url;
				return;
			}
			// Classic mini cart, then the mini cart block.
			if ( window.jQuery ) {
				window.jQuery( document.body ).trigger( 'added_to_cart', [ answer.fragments, answer.cart_hash, window.jQuery() ] );
			}
			document.body.dispatchEvent( new CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true, detail: { preserveCartData: false } } ) );
		} ).catch( function () {
			detail.respond( { ok: false } );
		} );
	} );
}() );
