<?php
/**
 * Cargador compartido del menú padre "Zamy.Labs" en WordPress.
 * Permite que TarifaFlow, CuotaFlow y futuros plugins de la suite aparezcan
 * como submenús desplegables bajo un único ítem "Zamy.Labs" sin duplicarse.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'ZamyLabs_Suite_Menu' ) ) {
    class ZamyLabs_Suite_Menu {
        const PARENT_SLUG = 'zamylabs-suite';

        public static function init(): void {
            // Prioridad 9 para garantizar que el padre exista antes de registrar submenús (prioridad 10+)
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

            // Renombra el primer submenú automático para que no diga "Zamy.Labs" dos veces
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
            <div class="wrap">
                <h1>Zamy.Labs — Suite para WooCommerce</h1>
                <p>Centro unificado de extensiones desarrolladas por <strong>Zamy.Labs</strong>.</p>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;margin-top:20px;max-width:960px;">
                    <?php foreach ( $registered_plugins as $plugin ) : ?>
                        <div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;">
                            <h2 style="margin-top:0;font-size:16px;"><?php echo esc_html( $plugin['name'] ); ?></h2>
                            <p style="color:#50575e;font-size:13px;"><?php echo esc_html( $plugin['description'] ); ?></p>
                            <a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $plugin['slug'] ) ); ?>">
                                Configurar
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php
        }
    }
}
