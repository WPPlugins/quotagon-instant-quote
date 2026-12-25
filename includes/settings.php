<?php
/**
 * Settings, Quotagon: workshop slug, app origin, default language, the
 * WooCommerce product page option and a server-side connection test.
 *
 * @package QuotagonInstantQuote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const QUOTAGON_IQ_PAGE = 'quotagon-instant-quote';

add_action( 'admin_init', 'quotagon_iq_register_settings' );
add_action( 'admin_menu', 'quotagon_iq_add_settings_page' );
add_action( 'admin_post_quotagon_iq_test', 'quotagon_iq_handle_test' );
add_action( 'add_option_' . QUOTAGON_IQ_SECRET_OPTION, 'quotagon_iq_secret_saved' );
add_action( 'update_option_' . QUOTAGON_IQ_SECRET_OPTION, 'quotagon_iq_secret_saved' );
add_action( 'delete_option_' . QUOTAGON_IQ_SECRET_OPTION, 'quotagon_iq_secret_saved' );

/**
 * Registers the option with its sanitize callback.
 */
function quotagon_iq_register_settings() {
	register_setting(
		'quotagon_iq',
		QUOTAGON_IQ_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'quotagon_iq_sanitize_settings',
			'default'           => array(),
			'show_in_rest'      => false,
		)
	);
	register_setting(
		'quotagon_iq',
		QUOTAGON_IQ_SECRET_OPTION,
		array(
			'type'              => 'string',
			'sanitize_callback' => 'quotagon_iq_sanitize_secret',
			'show_in_rest'      => false,
		)
	);
}

/**
 * The secret key: an empty field keeps the saved one, the checkbox removes
 * it. The saved key is never shown again.
 *
 * @param mixed $input Submitted {key, remove}, or a key.
 * @return string
 */
function quotagon_iq_sanitize_secret( $input ) {
	$old = quotagon_iq_clean_secret( get_option( QUOTAGON_IQ_SECRET_OPTION, '' ) );
	if ( is_string( $input ) && '' !== $input ) {
		return quotagon_iq_clean_secret( $input );
	}
	if ( ! is_array( $input ) ) {
		return $old;
	}
	if ( ! empty( $input['remove'] ) ) {
		return '';
	}
	$raw = isset( $input['key'] ) ? trim( sanitize_text_field( wp_unslash( $input['key'] ) ) ) : '';
	if ( '' === $raw ) {
		return $old;
	}
	$key = quotagon_iq_clean_secret( $raw );
	if ( '' === $key ) {
		add_settings_error( QUOTAGON_IQ_SECRET_OPTION, 'secret', __( 'That is not a Quotagon key for the cart. Create a cart key (cart_live_) in the Quotagon dashboard, API keys. A secret key (sk_live_) works too.', 'quotagon-instant-quote' ) );
		return $old;
	}
	return $key;
}

/**
 * A new key: ask Quotagon about its workshop at once.
 */
function quotagon_iq_secret_saved() {
	if ( '' === quotagon_iq_secret() ) {
		delete_option( QUOTAGON_IQ_STORE_OPTION );
		return;
	}
	quotagon_iq_refresh_store();
}

/**
 * Cleans the submitted settings. A value that does not validate keeps the
 * saved one and shows an error.
 *
 * @param mixed $input Submitted values.
 * @return array
 */
function quotagon_iq_sanitize_settings( $input ) {
	$old   = quotagon_iq_settings();
	$input = is_array( $input ) ? $input : array();
	$out   = $old;

	$raw_slug = isset( $input['slug'] ) ? sanitize_text_field( wp_unslash( $input['slug'] ) ) : '';
	if ( '' === $raw_slug ) {
		$out['slug'] = '';
	} elseif ( '' !== quotagon_iq_clean_slug( $raw_slug ) ) {
		$out['slug'] = quotagon_iq_clean_slug( $raw_slug );
	} else {
		add_settings_error( QUOTAGON_IQ_OPTION, 'slug', __( 'The workshop slug may only use lowercase letters, digits and hyphens. Copy it from the Quotagon dashboard, Embed.', 'quotagon-instant-quote' ) );
	}

	$raw_origin = isset( $input['app_origin'] ) ? sanitize_text_field( wp_unslash( $input['app_origin'] ) ) : '';
	if ( '' === $raw_origin ) {
		$out['app_origin'] = QUOTAGON_IQ_APP_DEFAULT;
	} elseif ( '' !== quotagon_iq_clean_origin( $raw_origin ) ) {
		$out['app_origin'] = quotagon_iq_clean_origin( $raw_origin );
	} else {
		add_settings_error( QUOTAGON_IQ_OPTION, 'app_origin', __( 'The app origin must be an https address without a path, for example https://quotagon.com.', 'quotagon-instant-quote' ) );
	}

	$raw_lang = isset( $input['lang'] ) ? sanitize_text_field( wp_unslash( $input['lang'] ) ) : '';
	if ( '' === $raw_lang || '' !== quotagon_iq_clean_lang( $raw_lang ) ) {
		$out['lang'] = quotagon_iq_clean_lang( $raw_lang );
	} else {
		add_settings_error( QUOTAGON_IQ_OPTION, 'lang', __( 'The language must be a code such as en, sl or de, or empty for the visitor\'s browser language.', 'quotagon-instant-quote' ) );
	}

	$out['woo_enabled']  = ! empty( $input['woo_enabled'] );
	$out['woo_category'] = isset( $input['woo_category'] ) ? absint( $input['woo_category'] ) : 0;
	if ( isset( $input['cart_mode'] ) ) {
		$out['cart_mode'] = in_array( $input['cart_mode'], array( 'add', 'both' ), true ) ? $input['cart_mode'] : 'quote';
		// On the same part of the page: a box that is not ticked is not sent.
		$out['cart_coupons'] = ! empty( $input['cart_coupons'] );
	}

	return $out;
}

/**
 * Settings, Quotagon.
 */
function quotagon_iq_add_settings_page() {
	add_options_page(
		__( 'Quotagon Instant Quote', 'quotagon-instant-quote' ),
		__( 'Quotagon', 'quotagon-instant-quote' ),
		'manage_options',
		QUOTAGON_IQ_PAGE,
		'quotagon_iq_render_settings_page'
	);
}

/**
 * A suggested text for the site's own privacy policy (Settings, Privacy).
 */
function quotagon_iq_privacy_text() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$text = __( 'When you ask for a 3D print price, your files and the details you type into the form go to Quotagon, which calculates the price for us.', 'quotagon-instant-quote' );
	if ( quotagon_iq_woo_active() && 'quote' !== quotagon_iq_settings()['cart_mode'] ) {
		$text .= ' ' . __( 'When you order a 3D print in our shop, your name, company, e-mail address, phone number, order note and the state of the order go there too, so that we can print it.', 'quotagon-instant-quote' );
	}
	wp_add_privacy_policy_content( 'Quotagon Instant Quote', '<p>' . esc_html( $text ) . '</p>' );
}
add_action( 'admin_init', 'quotagon_iq_privacy_text' );

/**
 * Whether WooCommerce is active.
 *
 * @return bool
 */
function quotagon_iq_woo_active() {
	return class_exists( 'WooCommerce' );
}

/**
 * The settings page.
 */
function quotagon_iq_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s    = quotagon_iq_settings();
	$name = QUOTAGON_IQ_OPTION;
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Quotagon Instant Quote', 'quotagon-instant-quote' ); ?></h1>
		<?php quotagon_iq_render_test_notice(); ?>
		<p>
			<?php echo esc_html__( 'Show instant 3D print quotes from your Quotagon workshop. Add the widget with the shortcode [quotagon_quote] or the "Quotagon quote" block. Quote requests arrive in your Quotagon quote inbox.', 'quotagon-instant-quote' ); ?>
		</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'quotagon_iq' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="quotagon-iq-slug"><?php echo esc_html__( 'Workshop slug', 'quotagon-instant-quote' ); ?></label></th>
					<td>
						<input type="text" id="quotagon-iq-slug" class="regular-text code" name="<?php echo esc_attr( $name ); ?>[slug]" value="<?php echo esc_attr( $s['slug'] ); ?>" maxlength="64" autocomplete="off" spellcheck="false" />
						<p class="description"><?php echo esc_html__( 'In the Quotagon dashboard, open Embed and copy your workshop slug.', 'quotagon-instant-quote' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="quotagon-iq-origin"><?php echo esc_html__( 'App origin', 'quotagon-instant-quote' ); ?></label></th>
					<td>
						<input type="url" id="quotagon-iq-origin" class="regular-text code" name="<?php echo esc_attr( $name ); ?>[app_origin]" value="<?php echo esc_attr( $s['app_origin'] ); ?>" placeholder="<?php echo esc_attr( QUOTAGON_IQ_APP_DEFAULT ); ?>" />
						<p class="description"><?php echo esc_html__( 'Where the widget is served from. Keep the default unless Quotagon support tells you otherwise.', 'quotagon-instant-quote' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="quotagon-iq-lang"><?php echo esc_html__( 'Default language', 'quotagon-instant-quote' ); ?></label></th>
					<td>
						<input type="text" id="quotagon-iq-lang" class="small-text code" name="<?php echo esc_attr( $name ); ?>[lang]" value="<?php echo esc_attr( $s['lang'] ); ?>" placeholder="en" maxlength="5" />
						<p class="description"><?php echo esc_html__( 'A language code such as en, sl or de. Leave empty to follow each visitor\'s browser language.', 'quotagon-instant-quote' ); ?></p>
					</td>
				</tr>
				<?php if ( quotagon_iq_woo_active() ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html__( 'WooCommerce', 'quotagon-instant-quote' ); ?></th>
					<td>
						<fieldset>
							<label for="quotagon-iq-woo">
								<input type="checkbox" id="quotagon-iq-woo" name="<?php echo esc_attr( $name ); ?>[woo_enabled]" value="1" <?php checked( $s['woo_enabled'] ); ?> />
								<?php echo esc_html__( 'Show on product page', 'quotagon-instant-quote' ); ?>
							</label>
							<p>
								<label for="quotagon-iq-woo-cat"><?php echo esc_html__( 'Products in category', 'quotagon-instant-quote' ); ?></label>
								<?php
								wp_dropdown_categories(
									array(
										'taxonomy'         => 'product_cat',
										'name'             => $name . '[woo_category]',
										'id'               => 'quotagon-iq-woo-cat',
										'selected'         => $s['woo_category'],
										'show_option_all'  => __( 'All products', 'quotagon-instant-quote' ),
										'hide_empty'       => false,
										'hierarchical'     => true,
										'value_field'      => 'term_id',
									)
								);
								?>
							</p>
							<p class="description"><?php echo esc_html__( 'Adds the quote widget below the product description, in the Description tab.', 'quotagon-instant-quote' ); ?></p>
						</fieldset>
					</td>
				</tr>
					<?php quotagon_iq_render_cart_settings( $s ); ?>
				<?php endif; ?>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php echo esc_html__( 'Test connection', 'quotagon-instant-quote' ); ?></h2>
		<p><?php echo esc_html__( 'Checks the saved slug and key with Quotagon and whether this site may show the widget. Save your changes first.', 'quotagon-instant-quote' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="quotagon_iq_test" />
			<?php wp_nonce_field( 'quotagon_iq_test' ); ?>
			<?php submit_button( __( 'Test connection', 'quotagon-instant-quote' ), 'secondary', 'submit', false ); ?>
		</form>

		<h2><?php echo esc_html__( 'Usage', 'quotagon-instant-quote' ); ?></h2>
		<p><code>[quotagon_quote]</code> <?php echo esc_html__( 'uses the settings above.', 'quotagon-instant-quote' ); ?></p>
		<p><code>[quotagon_quote slug="your-slug" lang="de" height="900"]</code> <?php echo esc_html__( 'overrides them for one page. height reserves space in pixels until the widget has loaded; the widget then sizes itself.', 'quotagon-instant-quote' ); ?></p>
	</div>
	<?php
}

/**
 * The origin of this site's front end (scheme, host, port).
 *
 * @return string
 */
function quotagon_iq_site_origin() {
	$parts = wp_parse_url( home_url() );
	if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	$origin = strtolower( $parts['scheme'] . '://' . $parts['host'] );
	if ( ! empty( $parts['port'] ) ) {
		$origin .= ':' . (int) $parts['port'];
	}
	return $origin;
}

/**
 * Runs the connection test against the API and returns a result for the
 * notice: status (success, warning, error) and messages.
 *
 * @param string $slug        Workshop slug.
 * @param string $app_origin  App origin.
 * @param string $api_origin  API origin.
 * @param string $site_origin This site's origin.
 * @return array{status:string,messages:string[]}
 */
function quotagon_iq_test_connection( $slug, $app_origin, $api_origin, $site_origin ) {
	if ( '' === $slug ) {
		return array(
			'status'   => 'error',
			'messages' => array( __( 'Save a workshop slug first.', 'quotagon-instant-quote' ) ),
		);
	}

	$args = array(
		'timeout'     => 10,
		'redirection' => 0,
		'headers'     => array( 'Accept' => 'application/json' ),
	);

	// GET /v1/hosted/{slug}: { publishable_key, frame_ancestors }, no key needed.
	$res = wp_remote_get( $api_origin . '/v1/hosted/' . rawurlencode( $slug ), $args );
	if ( is_wp_error( $res ) ) {
		return array(
			'status'   => 'error',
			/* translators: 1: API address, 2: error message. */
			'messages' => array( sprintf( __( 'Could not reach Quotagon at %1$s: %2$s', 'quotagon-instant-quote' ), $api_origin, $res->get_error_message() ) ),
		);
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	$err  = is_array( $body ) && isset( $body['error']['code'] ) ? (string) $body['error']['code'] : '';

	if ( 404 === $code ) {
		return array(
			'status'   => 'error',
			/* translators: %s: workshop slug. */
			'messages' => array( sprintf( __( 'Quotagon has no active workshop with the slug "%s". Check the slug in the dashboard, Embed.', 'quotagon-instant-quote' ), $slug ) ),
		);
	}
	if ( 403 === $code && 'plan_feature' === $err ) {
		return array(
			'status'   => 'error',
			'messages' => array( __( 'The workshop was found, but its plan has no widget. See Billing in the Quotagon dashboard.', 'quotagon-instant-quote' ) ),
		);
	}
	if ( 200 !== $code || ! is_array( $body ) || empty( $body['publishable_key'] ) || ! is_string( $body['publishable_key'] ) ) {
		return array(
			'status'   => 'error',
			/* translators: %d: HTTP status code. */
			'messages' => array( sprintf( __( 'Quotagon gave an unexpected answer (HTTP %d). Try again in a minute.', 'quotagon-instant-quote' ), $code ) ),
		);
	}

	$ancestors = isset( $body['frame_ancestors'] ) && is_array( $body['frame_ancestors'] ) ? $body['frame_ancestors'] : array();
	$ancestors = array_map(
		function ( $o ) {
			return strtolower( rtrim( (string) $o, '/' ) );
		},
		$ancestors
	);

	// GET /v1/workshop with the publishable key, sent as the widget sends it
	// (from the app origin), for the workshop's name.
	$name = '';
	$wres = wp_remote_get(
		$api_origin . '/v1/workshop',
		array(
			'timeout'     => 10,
			'redirection' => 0,
			'headers'     => array(
				'Accept'        => 'application/json',
				'Authorization' => 'Bearer ' . $body['publishable_key'],
				'Origin'        => $app_origin,
			),
		)
	);
	if ( ! is_wp_error( $wres ) && 200 === (int) wp_remote_retrieve_response_code( $wres ) ) {
		$w = json_decode( wp_remote_retrieve_body( $wres ), true );
		if ( is_array( $w ) && isset( $w['name'] ) && is_string( $w['name'] ) ) {
			$name = $w['name'];
		}
	}

	if ( '' !== $name ) {
		$status = 'success';
		/* translators: 1: workshop name, 2: workshop slug. */
		$messages = array( sprintf( __( 'Connected to "%1$s" (%2$s).', 'quotagon-instant-quote' ), $name, $slug ) );
	} else {
		$status = 'warning';
		/* translators: %s: workshop slug. */
		$messages = array( sprintf( __( 'The workshop "%s" exists and has the widget. Its name could not be read; finish its setup in the Quotagon dashboard.', 'quotagon-instant-quote' ), $slug ) );
	}

	if ( 0 !== strpos( $site_origin, 'https://' ) ) {
		$status     = 'warning';
		$messages[] = __( 'This site does not use https. Browsers show the widget only on https sites listed under Embed, allowed origins.', 'quotagon-instant-quote' );
	} elseif ( ! in_array( $site_origin, $ancestors, true ) ) {
		$status     = 'warning';
		/* translators: %s: this site's address, for example https://www.example.com. */
		$messages[] = sprintf( __( 'Add %s in the Quotagon dashboard under Embed, allowed origins. Until then browsers refuse to show the widget on this site.', 'quotagon-instant-quote' ), $site_origin );
	} else {
		/* translators: %s: this site's address. */
		$messages[] = sprintf( __( '%s is an allowed origin: the widget can show here.', 'quotagon-instant-quote' ), $site_origin );
	}

	return array(
		'status'   => $status,
		'messages' => $messages,
	);
}

/**
 * admin-post.php?action=quotagon_iq_test: runs the test and redirects back.
 */
function quotagon_iq_handle_test() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'quotagon-instant-quote' ), 403 );
	}
	check_admin_referer( 'quotagon_iq_test' );

	$s      = quotagon_iq_settings();
	$origin = quotagon_iq_clean_origin( $s['app_origin'] );
	$result = quotagon_iq_test_connection(
		quotagon_iq_clean_slug( $s['slug'] ),
		'' !== $origin ? $origin : QUOTAGON_IQ_APP_DEFAULT,
		quotagon_iq_api_origin(),
		quotagon_iq_site_origin()
	);
	if ( '' !== quotagon_iq_secret() ) {
		$result = quotagon_iq_test_store( $result );
	}
	set_transient( 'quotagon_iq_test_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );

	wp_safe_redirect( admin_url( 'options-general.php?page=' . QUOTAGON_IQ_PAGE . '&quotagon-tested=1' ) );
	exit;
}

/**
 * Shows the last test result once.
 */
function quotagon_iq_render_test_notice() {
	$key    = 'quotagon_iq_test_' . get_current_user_id();
	$result = get_transient( $key );
	if ( ! is_array( $result ) || empty( $result['messages'] ) ) {
		return;
	}
	delete_transient( $key );
	$status = in_array( $result['status'], array( 'success', 'warning', 'error' ), true ) ? $result['status'] : 'error';
	echo '<div class="notice notice-' . esc_attr( $status ) . '">';
	foreach ( (array) $result['messages'] as $message ) {
		echo '<p>' . esc_html( $message ) . '</p>';
	}
	echo '</div>';
}

/**
 * Adds the secret key and the cart to the connection test's result.
 *
 * @param array $result Result so far.
 * @return array
 */
function quotagon_iq_test_store( $result ) {
	$store = quotagon_iq_refresh_store();
	if ( is_wp_error( $store ) ) {
		$data             = $store->get_error_data();
		$result['status'] = 'error';
		if ( isset( $data['status'] ) && 401 === $data['status'] ) {
			$result['messages'][] = __( 'Quotagon does not accept the key. Create a new cart key in the Quotagon dashboard, API keys.', 'quotagon-instant-quote' );
		} else {
			/* translators: %s: error message. */
			$result['messages'][] = sprintf( __( 'The key could not be checked: %s', 'quotagon-instant-quote' ), $store->get_error_message() );
		}
		return $result;
	}
	if ( ! quotagon_iq_woo_active() || 'quote' === quotagon_iq_settings()['cart_mode'] ) {
		return $result;
	}
	$problem = quotagon_iq_cart_problem();
	if ( '' !== $problem ) {
		$result['status']     = 'error' === $result['status'] ? 'error' : 'warning';
		$result['messages'][] = $problem;
		return $result;
	}
	$result['messages'][] = quotagon_iq_is_test_key()
		? __( 'Add to cart is ready in test mode: only shop managers see the button.', 'quotagon-instant-quote' )
		: __( 'Add to cart is ready.', 'quotagon-instant-quote' );
	foreach ( quotagon_iq_tax_warnings() as $warning ) {
		$result['status']     = 'error' === $result['status'] ? 'error' : 'warning';
		$result['messages'][] = $warning;
	}
	return $result;
}

/**
 * Settings of the WooCommerce cart.
 *
 * @param array $s Settings.
 */
function quotagon_iq_render_cart_settings( $s ) {
	$modes = array(
		'quote' => __( 'Quote requests only', 'quotagon-instant-quote' ),
		'both'  => __( 'Add to cart, with a quote request below it', 'quotagon-instant-quote' ),
		'add'   => __( 'Add to cart only', 'quotagon-instant-quote' ),
	);
	if ( 'quote' !== $s['cart_mode'] ) {
		quotagon_iq_ensure_product();
	}
	$product_link = quotagon_iq_product_id() ? get_edit_post_link( quotagon_iq_product_id() ) : '';
	$has_key      = '' !== quotagon_iq_secret();
	$from_config  = defined( 'QUOTAGON_IQ_SECRET_KEY' );
	$problem      = 'quote' === $s['cart_mode'] ? '' : quotagon_iq_cart_problem();
	?>
	<tr>
		<th scope="row"><?php echo esc_html__( 'Cart', 'quotagon-instant-quote' ); ?></th>
		<td>
			<fieldset>
				<legend class="screen-reader-text"><?php echo esc_html__( 'What the widget offers', 'quotagon-instant-quote' ); ?></legend>
				<?php foreach ( $modes as $value => $label ) : ?>
					<label><input type="radio" name="<?php echo esc_attr( QUOTAGON_IQ_OPTION ); ?>[cart_mode]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $s['cart_mode'], $value ); ?> /> <?php echo esc_html( $label ); ?></label><br />
				<?php endforeach; ?>
			</fieldset>
			<p><label><input type="checkbox" name="<?php echo esc_attr( QUOTAGON_IQ_OPTION ); ?>[cart_coupons]" value="1" <?php checked( $s['cart_coupons'] ); ?> /> <?php echo esc_html__( 'Let coupons of this store lower the price of 3D prints', 'quotagon-instant-quote' ); ?></label></p>
			<?php if ( '' !== $problem ) : ?>
				<p><strong><?php echo esc_html__( 'Add to cart is not shown yet:', 'quotagon-instant-quote' ); ?></strong> <?php echo esc_html( $problem ); ?></p>
			<?php endif; ?>
			<p class="description"><?php echo esc_html__( 'A priced print goes into the WooCommerce cart with its material, colour, quality and size; your checkout, shipping, tax and payment do the rest. A price your workshop has to confirm first always becomes a quote request. Orders show up in your Quotagon inbox with the files to print.', 'quotagon-instant-quote' ); ?></p>
			<?php if ( $product_link ) : ?>
				<p class="description">
					<a href="<?php echo esc_url( $product_link ); ?>"><?php echo esc_html__( 'Edit the hidden product "3D print"', 'quotagon-instant-quote' ); ?></a>:
					<?php echo esc_html__( 'its tax class, shipping class and picture apply to every print.', 'quotagon-instant-quote' ); ?>
				</p>
			<?php endif; ?>
		</td>
	</tr>
	<tr>
		<th scope="row"><label for="quotagon-iq-secret"><?php echo esc_html__( 'Cart key', 'quotagon-instant-quote' ); ?></label></th>
		<td>
			<?php if ( $from_config ) : ?>
				<p><?php echo esc_html__( 'Set as QUOTAGON_IQ_SECRET_KEY in wp-config.php.', 'quotagon-instant-quote' ); ?></p>
			<?php else : ?>
				<input type="password" id="quotagon-iq-secret" class="regular-text code" name="<?php echo esc_attr( QUOTAGON_IQ_SECRET_OPTION ); ?>[key]" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr( $has_key ? __( 'Saved. Paste a new key to replace it.', 'quotagon-instant-quote' ) : 'cart_live_...' ); ?>" />
				<?php if ( $has_key ) : ?>
					<p><label><input type="checkbox" name="<?php echo esc_attr( QUOTAGON_IQ_SECRET_OPTION ); ?>[remove]" value="1" /> <?php echo esc_html__( 'Remove the saved key', 'quotagon-instant-quote' ); ?></label></p>
				<?php endif; ?>
			<?php endif; ?>
			<p class="description"><?php echo esc_html__( 'Needed for the cart only. Create a cart key in the Quotagon dashboard, API keys: it prices carts and reports orders, and reads nothing. It stays on this server: with it the server fetches each price, so a visitor cannot change one. With a test key (cart_test_) only shop managers see the button.', 'quotagon-instant-quote' ); ?></p>
		</td>
	</tr>
	<?php
}
