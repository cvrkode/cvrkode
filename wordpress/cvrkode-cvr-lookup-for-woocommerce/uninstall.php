<?php
/**
 * Removes the saved API key when the plugin is deleted.
 * CVR numbers saved on orders stay: they are part of the shop's order records.
 *
 * @package cvrkode-cvr-lookup-for-woocommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'cvrkode_opslag_noegle' );
