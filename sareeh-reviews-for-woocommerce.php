<?php
/**
 * Plugin Name:       Sareeh Reviews for WooCommerce
 * Plugin URI:        https://sareehsy.com/developers/stores
 * Description:       Invite every buyer to leave a verified review of your store on Sareeh after their order is completed, and show your Sareeh rating on your site.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Sareeh
 * Author URI:        https://sareehsy.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sareeh-reviews-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 7.1
 * WC tested up to:   10.4
 */

defined( 'ABSPATH' ) || exit;

define( 'SAREEH_REVIEWS_VERSION', '1.0.0' );
define( 'SAREEH_REVIEWS_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-sareeh-reviews.php';

// Compatible with WooCommerce's order tables (HPOS).
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'Sareeh_Reviews', 'init' ) );
