<?php
/**
 * Plugin Name:       Zamy.Labs CuotaFlow — Simulador de Cuotas Mercado Pago
 * Plugin URI:        https://zamylabs.com/cuotaflow
 * Description:       Simulador profesional de cuotas y medios de pago de Mercado Pago exclusivo para la página de producto de WooCommerce. Convive sin conflictos con el plugin oficial de Mercado Pago en carrito y checkout.
 * Version:           1.0.0
 * Author:            Zamy.Labs
 * Author URI:        https://zamylabs.com
 * Text Domain:       zamylabs-cuotaflow
 * Domain Path:       /languages
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.6
 * License:           GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ZAMYLABS_CF_VERSION', '1.0.0' );
define( 'ZAMYLABS_CF_FILE', __FILE__ );
define( 'ZAMYLABS_CF_BASENAME', plugin_basename( __FILE__ ) );
define( 'ZAMYLABS_CF_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZAMYLABS_CF_URL', plugin_dir_url( __FILE__ ) );
define( 'ZAMYLABS_CF_OPTION_KEY', 'zamylabs_cuotaflow_settings' );

// Declarar compatibilidad oficial con WooCommerce HPOS (High-Performance Order Storage)
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
    }
} );

require_once ZAMYLABS_CF_DIR . 'includes/class-zamylabs-menu.php';
require_once ZAMYLABS_CF_DIR . 'includes/class-mp-client.php';
require_once ZAMYLABS_CF_DIR . 'includes/class-admin.php';
require_once ZAMYLABS_CF_DIR . 'includes/class-frontend.php';

/**
 * Valores iniciales exportados desde Zamy.Labs CuotaFlow Studio.
 */
function zamylabs_cf_default_settings(): array {
    return array(
        'enabled'            => true,
        'country'            => 'ARS',
        'environment'        => 'production',
        'auth_mode'          => 'credentials',
        'public_key'         => '',
        'access_token'       => '',
        'cache_hours'        => 12,
        'auto_display'       => true,
        'hook_priority'      => 15,
        'support_variations' => true,
        'show_mini_icons'    => true,
        'max_mini_icons'     => 5,
        'max_installments'   => 12,
        'show_zero_interest' => true,
        'show_legal_rates'   => true,
        'show_debit'         => true,
        'show_cash_wallet'   => true,
        'preset'             => 'mercadopago',
        'accent_color'       => '#009EE3',
        'border_radius'      => 6,
        'button_label'       => 'Ver medios de pago y cuotas',
        'summary_template'   => 'Hasta {max_sin_interes} cuotas sin interés de {valor_cuota}',
        'modal_title'        => 'Medios de pago y cuotas',
        'custom_css'         => '/* Ejemplo de CSS personalizado de CuotaFlow
.zl-cf-trigger {
  letter-spacing: -0.01em;
}
.zl-cf-zero-interest {
  font-weight: 700;
}
*/',
        'enabled_methods'    => array( 'visa', 'master', 'amex', 'naranja', 'cabal', 'elo', 'debvisa', 'debmaster', 'account_money', 'rapipago', 'pagofacil', 'oxxo', 'pix' ),
        'custom_names'       => array(),
        'custom_icons'       => array(
        // 'visa' => 'https://tusitio.com/wp-content/uploads/visa-custom.svg',
        ),
    );
}

function zamylabs_cf_get_settings(): array {
    $saved = get_option( ZAMYLABS_CF_OPTION_KEY, array() );
    return wp_parse_args( is_array( $saved ) ? $saved : array(), zamylabs_cf_default_settings() );
}

// Enlaces rápidos en la tabla de Plugins de WordPress
add_filter( 'plugin_action_links_' . ZAMYLABS_CF_BASENAME, function ( array $links ): array {
    $settings_url = admin_url( 'admin.php?page=' . ZamyLabs_CF_Admin::MENU_SLUG );
    $help_url     = admin_url( 'admin.php?page=' . ZamyLabs_CF_Admin::MENU_SLUG . '#help' );
    $custom       = array(
        '<a href="' . esc_url( $settings_url ) . '"><strong>Configuración</strong></a>',
        '<a href="' . esc_url( $help_url ) . '">Ayuda y Manual</a>',
    );
    return array_merge( $custom, $links );
} );

add_action( 'plugins_loaded', function () {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-warning"><p><strong>Zamy.Labs CuotaFlow</strong> requiere WooCommerce activo para mostrar el simulador de cuotas en la ficha de producto.</p></div>';
        } );
        return;
    }

    ZamyLabs_Suite_Menu::init();
    ZamyLabs_CF_Admin::init();
    ZamyLabs_CF_Frontend::init();
} );
