<?php
/**
 * Cargador compartido del menú padre "Zamy.Labs" en WordPress.
 * Deja la arquitectura 100% preparada para sumar futuros plugins de la suite Zamy.Labs
 * bajo un mismo menú desplegable sin colisiones ni duplicados.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'ZamyLabs_Suite_Menu' ) ) {
    class ZamyLabs_Suite_Menu {
        const PARENT_SLUG = 'zamylabs-suite';

        public static function init(): void {
            add_action( 'admin_menu', array( __CLASS__, 'register_parent_menu' ), 9 );
        }

        public static function register_parent_menu(): void {
            global $admin_page_hooks;

            if ( isset( $admin_page_hooks[ self::PARENT_SLUG ] ) ) {
                return;
            }

            $svg_icon = 'data:image/svg+xml;base64,' . base64_encode(
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 22 8.5 22 15.5 12 22 2 15.5 2 8.5 12 2"/><polyline points="7.5 10.5 12 13 16.5 10.5"/><line x1="12" y1="22" x2="12" y2="13"/></svg>'
            );

            add_menu_page(
                'Zamy.Labs Suite',
                'Zamy.Labs',
                'manage_woocommerce',
                self::PARENT_SLUG,
                array( __CLASS__, 'render_hub_page' ),
                $svg_icon,
                56
            );

            add_submenu_page(
                self::PARENT_SLUG,
                'Resumen Suite Zamy.Labs',
                'Resumen Suite',
                'manage_woocommerce',
                self::PARENT_SLUG,
                array( __CLASS__, 'render_hub_page' )
            );
        }

        public static function render_hub_page(): void {
            $registered_plugins = apply_filters( 'zamylabs_suite_registered_plugins', array() );
            ?>
            <div class="wrap zl-cf-admin-wrap">
                <div class="zl-cf-header">
                    <div>
                        <div class="zl-cf-kicker">Zamy.Labs · Suite para WooCommerce</div>
                        <h1 class="zl-cf-title">Extensiones instaladas</h1>
                        <p class="zl-cf-subtitle">Panel centralizado de herramientas profesionales desarrolladas por Zamy.Labs.</p>
                    </div>
                </div>
                <div class="zl-cf-hub-grid">
                    <?php foreach ( $registered_plugins as $plugin ) : ?>
                        <div class="zl-cf-card">
                            <h2 class="zl-cf-card-title"><?php echo esc_html( $plugin['name'] ); ?></h2>
                            <p class="zl-cf-card-desc"><?php echo esc_html( $plugin['description'] ); ?></p>
                            <div style="margin-top:16px;">
                                <a class="zl-cf-btn zl-cf-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $plugin['slug'] ) ); ?>">
                                    Abrir configuración
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php
        }
    }
}
