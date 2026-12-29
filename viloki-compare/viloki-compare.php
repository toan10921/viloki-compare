<?php
/**
 * Plugin Name: Viloki Compare
 * Description: Product comparison for WooCommerce: compare button, popup and page.
 * Version: 1.0.0
 * Author: toanngo92
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: viloki-compare
 * Domain Path: /languages
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'VILOKI_COMPARE_VERSION', '1.0.0' );
define( 'VILOKI_COMPARE_FILE', __FILE__ );
define( 'VILOKI_COMPARE_DIR', plugin_dir_path( __FILE__ ) );
define( 'VILOKI_COMPARE_URL', plugin_dir_url( __FILE__ ) );

function viloki_compare_load_textdomain() {
    load_plugin_textdomain( 'viloki-compare', false, dirname( plugin_basename( VILOKI_COMPARE_FILE ) ) . '/languages' );
}
add_action( 'init', 'viloki_compare_load_textdomain' );

/**
 * Why the plugin can't run on this site, or '' when it can.
 */
function viloki_compare_missing_requirement() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        return 'woocommerce';
    }
    // The React code needs the "react-jsx-runtime" script, added in WordPress 6.6
    if ( version_compare( get_bloginfo( 'version' ), '6.6', '<' ) ) {
        return 'wordpress';
    }
    return '';
}

function viloki_compare_requirement_notice() {
    $message = 'woocommerce' === viloki_compare_missing_requirement()
        ? __( 'Viloki Compare requires WooCommerce to be installed and active.', 'viloki-compare' )
        : __( 'Viloki Compare requires WordPress 6.6 or newer.', 'viloki-compare' );

    printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
}

// Boot after all plugins are loaded, so the WooCommerce check doesn't depend on load order
function viloki_compare_init() {
    if ( viloki_compare_missing_requirement() ) {
        add_action( 'admin_notices', 'viloki_compare_requirement_notice' );
        return;
    }

    require_once VILOKI_COMPARE_DIR . 'includes/class-viloki-compare-settings.php';
    require_once VILOKI_COMPARE_DIR . 'includes/class-viloki-compare-storage.php';
    require_once VILOKI_COMPARE_DIR . 'includes/class-viloki-compare-rest.php';
    require_once VILOKI_COMPARE_DIR . 'includes/class-viloki-compare-frontend.php';
    require_once VILOKI_COMPARE_DIR . 'includes/class-viloki-compare-blocks.php';
    require_once VILOKI_COMPARE_DIR . 'includes/class-viloki-compare-admin.php';

    $frontend = new Viloki_Compare_Frontend();
    new Viloki_Compare_REST( new Viloki_Compare_Storage() );
    new Viloki_Compare_Blocks( $frontend );
    new Viloki_Compare_Admin();
}
add_action( 'plugins_loaded', 'viloki_compare_init' );
