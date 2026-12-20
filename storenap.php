<?php
/**
 * Plugin Name:       StoreNap – Vacation Mode, Holidays & Shipping Dates
 * Description:       Close your shop for vacations, weekly days off and public holidays (by country and region). Block sales or keep selling with a delivery-delay notice, and show customers when their order will ship.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            StoreNap
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       storenap
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package ShopClosures
 */

defined( 'ABSPATH' ) || exit;

define( 'SHOP_CLOSURES_VERSION', '1.0.0' );
define( 'SHOP_CLOSURES_FILE', __FILE__ );
define( 'SHOP_CLOSURES_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHOP_CLOSURES_URL', plugin_dir_url( __FILE__ ) );

require_once SHOP_CLOSURES_DIR . 'includes/class-engine.php';
require_once SHOP_CLOSURES_DIR . 'includes/class-settings.php';
require_once SHOP_CLOSURES_DIR . 'includes/class-holidays.php';
require_once SHOP_CLOSURES_DIR . 'includes/class-frontend.php';
require_once SHOP_CLOSURES_DIR . 'includes/class-woocommerce.php';
if ( is_admin() ) {
	require_once SHOP_CLOSURES_DIR . 'includes/class-admin.php';
}

// Declare compatibility with WooCommerce order storage (HPOS) and the block cart/checkout.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'storenap', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

add_action( 'plugins_loaded', array( 'Shop_Closures_Frontend', 'init' ) );
add_action( 'plugins_loaded', array( 'Shop_Closures_WooCommerce', 'init' ), 20 );
add_action( 'plugins_loaded', array( 'Shop_Closures_Holidays', 'init' ) );
if ( is_admin() ) {
	add_action( 'plugins_loaded', array( 'Shop_Closures_Admin', 'init' ) );
}

register_activation_hook( __FILE__, array( 'Shop_Closures_Holidays', 'schedule' ) );
register_deactivation_hook( __FILE__, array( 'Shop_Closures_Holidays', 'unschedule' ) );

/**
 * Current status for the shop (with admin preview support).
 */
function shop_closures_status() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$settings = Shop_Closures_Settings::get();
	$today    = Shop_Closures_Engine::today_in( Shop_Closures_Settings::timezone() );
	$cache    = Shop_Closures_Engine::get_status( $settings, $today );

	$preview = Shop_Closures_Frontend::preview_state();
	if ( $preview ) {
		$cache = Shop_Closures_Frontend::fake_status( $preview, $settings, $today );
	}
	return $cache;
}

