<?php
/**
 * Dependencies of editor.js (read by register_block_type).
 *
 * @package QuotagonInstantQuote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n' ),
	'version'      => '1.1.1',
);
