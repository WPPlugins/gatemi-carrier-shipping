<?php
/**
 * Plugin Name: Gatemi Carrier Shipping
 * Plugin URI: https://wordpress.org/plugins/gatemi-carrier-shipping/
 * Description: Live USPS shipping rates at checkout with your own USPS account — the cheapest service for the order, quoted straight from apis.usps.com.
 * Author: Gatemi
 * Author URI: https://gatemi.com/
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Text Domain: gatemi-carrier-shipping
 * WC requires at least: 8.0
 * WC tested up to: 11.3
 * Requires Plugins: woocommerce
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * The free edition, distributed on wordpress.org (updates come from
 * wordpress.org — deliberately no Update URI header). The full edition
 * (UPS, FedEx, Australia Post and Canada Post beside USPS, every-rate
 * offering with a service catalog, box packing strategies, markups,
 * insurance and signature services, fallback rates and a rate cache
 * shared across zones) is a separate plugin sold at gatemi.com.
 *
 * The only network calls this plugin makes are to USPS
 * (https://apis.usps.com), with the merchant's own credentials — it
 * never phones gatemi.com or anywhere else.
 *
 * @package Gatemi_Carrier_Shipping
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'GMCSF_VERSION' ) ) {
	return; // Another copy of the plugin is already loaded.
}

define( 'GMCSF_VERSION', '1.0.0' );
define( 'GMCSF_PLUGIN_FILE', __FILE__ );
define( 'GMCSF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once GMCSF_PLUGIN_DIR . 'includes/class-gmcsf-token.php';
require_once GMCSF_PLUGIN_DIR . 'includes/class-gmcsf-usps.php';
require_once GMCSF_PLUGIN_DIR . 'includes/class-gmcsf-admin.php';

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'after_plugin_row_' . plugin_basename( __FILE__ ),
				static function () {
					global $wp_list_table;
					$colspan = is_object( $wp_list_table ) && method_exists( $wp_list_table, 'get_column_count' ) ? (int) $wp_list_table->get_column_count() : 4;
					echo '<tr class="plugin-update-tr active"><td colspan="' . (int) $colspan . '" class="plugin-update colspanchange"><p>';
					esc_html_e( 'Gatemi Carrier Shipping requires WooCommerce to be installed and active.', 'gatemi-carrier-shipping' );
					echo '</p></td></tr>';
				}
			);
			return;
		}
		if ( defined( 'GMCS_VERSION' ) ) {
			add_action(
				'after_plugin_row_' . plugin_basename( __FILE__ ),
				static function () {
					global $wp_list_table;
					$colspan = is_object( $wp_list_table ) && method_exists( $wp_list_table, 'get_column_count' ) ? (int) $wp_list_table->get_column_count() : 4;
					echo '<tr class="plugin-update-tr active"><td colspan="' . (int) $colspan . '" class="plugin-update colspanchange"><p>';
					esc_html_e( 'Gatemi Carrier Shipping is standing down: the full edition (Gatemi Carrier Shipping for WooCommerce) is active and quotes carriers itself. You can deactivate the free edition.', 'gatemi-carrier-shipping' );
					echo '</p></td></tr>';
				}
			);
			return;
		}

		// The method subclass can only exist once WooCommerce's base class does.
		add_action(
			'woocommerce_shipping_init',
			static function () {
				require_once GMCSF_PLUGIN_DIR . 'includes/class-gmcsf-method.php';
			}
		);
		add_filter(
			'woocommerce_shipping_methods',
			static function ( $methods ) {
				$methods['gmcsf_usps'] = 'GMCSF_Method';
				return $methods;
			}
		);

		( new GMCSF_Admin() )->register_hooks();
	},
	20
);

/*
 * Tell WooCommerce this plugin is fine with High-Performance Order Storage
 * and the Cart & Checkout blocks. Without the declaration WooCommerce treats
 * a WooCommerce-aware plugin as *incompatible* with HPOS by default — and
 * HPOS is on for every new shop — so an undeclared plugin earns a red
 * "incompatible with currently enabled features" notice on activation.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', GMCSF_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', GMCSF_PLUGIN_FILE, true );
	}
);
