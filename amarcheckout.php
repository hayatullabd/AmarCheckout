<?php
/**
 * Plugin Name: AmarCheckout
 * Description: One-page order forms for WooCommerce landing pages, with package offers, delivery charges, order bump, upsell and incomplete-order capture.
 * Version: 1.33.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * Update URI: https://amarcheckout.update/
 * License: GPL-2.0-or-later
 * Text Domain: amarcheckout
 */
defined( 'ABSPATH' ) || exit;

define( 'AMARCHECKOUT_VERSION', '1.33.0' );
define( 'AMARCHECKOUT_FILE', __FILE__ );
define( 'AMARCHECKOUT_DIR', plugin_dir_path( __FILE__ ) );
define( 'AMARCHECKOUT_URL', plugin_dir_url( __FILE__ ) );

require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-flow.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-guard.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-leads.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-checkout.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-thankyou.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-settings.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-track.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-pixels.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-sales.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-updates.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-pages.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-cartflows.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-parts.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-tools.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-reports.php';
require AMARCHECKOUT_DIR . 'includes/class-amarcheckout-admin.php';

register_activation_hook( __FILE__, array( 'AmarCheckout_Leads', 'install' ) );
register_deactivation_hook( __FILE__, array( 'AmarCheckout_Leads', 'unschedule' ) );

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

add_action( 'plugins_loaded', function () {
	AmarCheckout_Updates::init(); // Also without WooCommerce, so a site can always be repaired from here.
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>AmarCheckout needs WooCommerce to be installed and active.</p></div>';
		} );
		return;
	}
	AmarCheckout_Flow::init();
	AmarCheckout_Checkout::init();
	AmarCheckout_Thankyou::init();
	AmarCheckout_Settings::init();
	AmarCheckout_Guard::init();
	add_action( 'amarco_clean', array( 'AmarCheckout_Leads', 'clean' ) );
	add_action( 'admin_init', array( 'AmarCheckout_Leads', 'schedule' ) );
	AmarCheckout_Pages::init();
	AmarCheckout_Track::init();
	AmarCheckout_Pixels::init();
	AmarCheckout_Sales::init();
	AmarCheckout_Parts::init();
	if ( is_admin() ) {
		AmarCheckout_Admin::init();
		AmarCheckout_Tools::init();
	}
	add_action( 'elementor/widgets/register', function ( $manager ) {
		require_once AMARCHECKOUT_DIR . 'includes/class-amarcheckout-elementor.php';
		$manager->register( new AmarCheckout_Elementor_Widget() );
		$manager->register( new AmarCheckout_Elementor_Thankyou() );
		$manager->register( new AmarCheckout_Elementor_Button() );
		$manager->register( new AmarCheckout_Elementor_Price() );
	} );
	add_action( 'elementor/elements/categories_registered', function ( $manager ) {
		$manager->add_category( 'amarcheckout', array( 'title' => 'AmarCheckout', 'icon' => 'eicon-cart' ) );
	} );
} );
