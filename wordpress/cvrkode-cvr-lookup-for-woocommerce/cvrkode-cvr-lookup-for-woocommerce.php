<?php
/**
 * Plugin Name:       cvrkode CVR Lookup for WooCommerce
 * Description:       Adds a CVR number field to the WooCommerce checkout. When a Danish customer enters their CVR number, company name and address are filled in from the Danish Central Business Register (CVR) through cvrkode.
 * Version:           1.0.3
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            cvrkode (Rishah ApS)
 * Author URI:        https://cvrkode.dk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cvrkode-cvr-lookup-for-woocommerce
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.4
 */

defined( 'ABSPATH' ) || exit;

define( 'CVRKODE_OPSLAG_VERSION', '1.0.3' );
define( 'CVRKODE_OPSLAG_FIL', __FILE__ );
define( 'CVRKODE_OPSLAG_MAPPE', plugin_dir_path( __FILE__ ) );

require_once CVRKODE_OPSLAG_MAPPE . 'includes/class-cvrkode-noegle.php';
require_once CVRKODE_OPSLAG_MAPPE . 'includes/class-cvrkode-api.php';
require_once CVRKODE_OPSLAG_MAPPE . 'includes/class-cvrkode-vagt.php';
require_once CVRKODE_OPSLAG_MAPPE . 'includes/class-cvrkode-indstillinger.php';
require_once CVRKODE_OPSLAG_MAPPE . 'includes/class-cvrkode-kasse.php';

/*
 * The plugin adds a field to the classic checkout. The block-based checkout is
 * not supported yet, and WooCommerce is told so, so the shop owner sees it on
 * the plugin list instead of finding out from a customer.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CVRKODE_OPSLAG_FIL, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CVRKODE_OPSLAG_FIL, false );
		}
	}
);

add_action(
	'init',
	static function () {
		/*
		 * Translations from translate.wordpress.org load by themselves. The
		 * Danish translation that ships with the plugin is only used as a
		 * fallback, when no language pack has been installed.
		 */
		$domaene = 'cvrkode-cvr-lookup-for-woocommerce';
		if ( ! is_textdomain_loaded( $domaene ) ) {
			$fil = plugin_dir_path( CVRKODE_OPSLAG_FIL ) . 'languages/' . $domaene . '-' . determine_locale() . '.mo';
			if ( is_readable( $fil ) ) {
				load_textdomain( $domaene, $fil );
			}
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		Cvrkode_Indstillinger::start();

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-warning"><p>' . esc_html__( 'cvrkode – CVR lookup needs WooCommerce to be active.', 'cvrkode-cvr-lookup-for-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}

		Cvrkode_Kasse::start();
	}
);

/* Suggested text for the shop's privacy policy (Settings → Privacy). */
add_action(
	'admin_init',
	static function () {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'cvrkode – CVR lookup',
				'<p>' . esc_html__( 'When a customer enters a CVR number at checkout, the number is sent to cvrkode (Rishah ApS, Denmark) to look up the company\'s name and address in the Danish Central Business Register. Only the CVR number is sent. cvrkode does not store the number or the answer. The CVR number is saved on the order.', 'cvrkode-cvr-lookup-for-woocommerce' ) . '</p>'
			);
		}
	}
);
