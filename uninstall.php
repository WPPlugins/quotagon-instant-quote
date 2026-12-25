<?php
/**
 * Deletes the plugin's options (and per-site copies on multisite) on
 * uninstall. The hidden product stays while orders may point to it; delete it
 * under Products.
 *
 * @package QuotagonInstantQuote
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes the options of the current site.
 */
function quotagon_iq_delete_options() {
	foreach ( array( 'quotagon_iq_settings', 'quotagon_iq_secret', 'quotagon_iq_store', 'quotagon_iq_product' ) as $option ) {
		delete_option( $option );
	}
}

quotagon_iq_delete_options();

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $quotagon_iq_site_id ) {
		switch_to_blog( $quotagon_iq_site_id );
		quotagon_iq_delete_options();
		restore_current_blog();
	}
}
