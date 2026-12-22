<?php
/**
 * Pantalla de administración de CuotaFlow registrada como submenú de Zamy.Labs.
 * Incluye configuración API, toggles de visibilidad, selector de íconos vía WP Media Library y CSS custom.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ZamyLabs_CF_Admin {
    const MENU_SLUG = 'zamylabs-cuotaflow';

    public static function init(): void {
        add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 20 );
        add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
        add_action( 'wp_ajax_zamylabs_cf_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
        add_action( 'wp_ajax_zamylabs_cf_flush_cache', array( __CLASS__, 'ajax_flush_cache' ) );

        add_filter( 'zamylabs_suite_registered_plugins', function ( array $plugins ): array {
            $plugins[] = array(
                'name'        => 'CuotaFlow — Mercado Pago',
                'slug'        => self::MENU_SLUG,
                'description' => 'Simulador de cuotas y medios de pago en la ficha de producto de WooCommerce.',
            );
            return $plugins;
        } );
    }

    public static function register_submenu(): void {
        add_submenu_page(
            ZamyLabs_Suite_Menu::PARENT_SLUG,
            'CuotaFlow — Simulador Mercado Pago',
            'CuotaFlow',
            'manage_woocommerce',
            self::MENU_SLUG,
            array( __CLASS__, 'render_page' )
        );
    }

    public static function register_settings(): void {
        register_setting(
            'zamylabs_cf_group',
            ZAMYLABS_CF_OPTION_KEY,
            array(
                'type'              => 'array',
                'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
            )
        );
    }

    public static function sanitize_settings( $input ): array {
        $defaults = zamylabs_cf_default_settings();
        $in       = is_array( $input ) ? $input : array();

        $custom_icons = array();
        if ( ! empty( $in['custom_icons'] ) && is_array( $in['custom_icons'] ) ) {
            foreach ( $in['custom_icons'] as $method_id => $url ) {
                $clean_url = esc_url_raw( trim( (string) $url ) );
                if ( '' !== $clean_url ) {
                    $custom_icons[ sanitize_key( $method_id ) ] = $clean_url;
                }
            }
        }

        return array(
            'enabled'            => ! empty( $in['enabled'] ),
            'country'            => sanitize_text_field( $in['country'] ?? $defaults['country'] ),
            'environment'        => in_array( $in['environment'] ?? '', array( 'production', 'sandbox' ), true ) ? $in['environment'] : 'production',
            'auth_mode'          => in_array( $in['auth_mode'] ?? '', array( 'credentials', 'official_plugin' ), true ) ? $in['auth_mode'] : 'credentials',
            'public_key'         => sanitize_text_field( $in['public_key'] ?? '' ),
            'access_token'       => sanitize_text_field( $in['access_token'] ?? '' ),
            'cache_hours'        => max( 1, min( 72, absint( $in['cache_hours'] ?? 12 ) ) ),
            'auto_display'       => ! empty( $in['auto_display'] ),
            'hook_priority'      => absint( $in['hook_priority'] ?? 15 ),
            'support_variations' => ! empty( $in['support_variations'] ),
            'show_mini_icons'    => ! empty( $in['show_mini_icons'] ),
            'max_mini_icons'     => max( 1, min( 10, absint( $in['max_mini_icons'] ?? 5 ) ) ),
            'max_installments'   => max( 1, min( 24, absint( $in['max_installments'] ?? 12 ) ) ),
            'show_zero_interest' => ! empty( $in['show_zero_interest'] ),
            'show_legal_rates'   => ! empty( $in['show_legal_rates'] ),
            'show_debit'         => ! empty( $in['show_debit'] ),
            'show_cash_wallet'   => ! empty( $in['show_cash_wallet'] ),
            'preset'             => sanitize_key( $in['preset'] ?? 'minimal' ),
            'accent_color'       => sanitize_hex_color( $in['accent_color'] ?? '#0073E6' ) ?: '#0073E6',
            'border_radius'      => max( 0, min( 24, absint( $in['border_radius'] ?? 8 ) ) ),
            'button_label'       => sanitize_text_field( $in['button_label'] ?? $defaults['button_label'] ),
            'summary_template'   => sanitize_text_field( $in['summary_template'] ?? $defaults['summary_template'] ),
            'modal_title'        => sanitize_text_field( $in['modal_title'] ?? $defaults['modal_title'] ),
            'custom_css'         => wp_strip_all_tags( (string) ( $in['custom_css'] ?? '' ) ),
            'enabled_methods'    => isset( $in['enabled_methods'] ) && is_array( $in['enabled_methods'] )
                ? array_values( array_map( 'sanitize_key', $in['enabled_methods'] ) )
                : $defaults['enabled_methods'],
            'custom_icons'       => $custom_icons,
        );
    }

    public static function enqueue_assets( string $hook_suffix ): void {
        if ( false === strpos( $hook_suffix, self::MENU_SLUG ) ) {
            return;
        }

        wp_enqueue_media();
        wp_enqueue_script(
            'zamylabs-cf-admin',
            ZAMYLABS_CF_URL . 'assets/js/cuotaflow-admin.js',
            array( 'jquery' ),
            ZAMYLABS_CF_VERSION,
            true
        );
        wp_localize_script( 'zamylabs-cf-admin', 'ZamyLabsCFAdmin', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'zamylabs_cf_admin_nonce' ),
        ) );
    }

    public static function ajax_test_connection(): void {
        check_ajax_referer( 'zamylabs_cf_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => 'Permisos insuficientes.' ), 403 );
        }

        $methods = ZamyLabs_CF_MP_Client::get_payment_methods( true );
        if ( is_wp_error( $methods ) ) {
            wp_send_json_error( array( 'message' => $methods->get_error_message() ) );
        }

        wp_send_json_success( array(
            'message' => sprintf( 'Conexión verificada. Se sincronizaron %d medios de pago desde Mercado Pago.', count( $methods ) ),
            'count'   => count( $methods ),
        ) );
    }

    public static function ajax_flush_cache(): void {
        check_ajax_referer( 'zamylabs_cf_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => 'Permisos insuficientes.' ), 403 );
        }
        ZamyLabs_CF_MP_Client::flush_cache();
        wp_send_json_success( array( 'message' => 'Caché de cuotas y medios de pago limpiada.' ) );
    }

    public static function render_page(): void {
        $s       = zamylabs_cf_get_settings();
        $methods = ZamyLabs_CF_MP_Client::get_payment_methods( false );
        ?>
        <div class="wrap">
            <h1>CuotaFlow — Simulador Mercado Pago <span style="font-size:13px;font-weight:400;color:#646970;">por Zamy.Labs</span></h1>
            <p>Shortcode disponible para diseñadores: <code>[zamylabs_cuotaflow]</code></p>

            <form method="post" action="options.php">
                <?php settings_fields( 'zamylabs_cf_group' ); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th>Estado del plugin</th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?> />
                                Activar simulador de cuotas CuotaFlow
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th>Modo de autenticación</th>
                        <td>
                            <select name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[auth_mode]">
                                <option value="credentials" <?php selected( $s['auth_mode'], 'credentials' ); ?>>Credenciales propias (Access Token)</option>
                                <option value="official_plugin" <?php selected( $s['auth_mode'], 'official_plugin' ); ?>>Reutilizar credenciales del plugin oficial de Mercado Pago</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>Access Token de Mercado Pago</th>
                        <td>
                            <input type="password" class="regular-text" name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[access_token]" value="<?php echo esc_attr( $s['access_token'] ); ?>" placeholder="APP_USR-..." />
                            <p class="description">Se utiliza exclusivamente desde el servidor PHP; nunca se expone al navegador del cliente.</p>
                            <p style="margin-top:8px;">
                                <button type="button" class="button" id="zl-cf-test-btn">Probar conexión y sincronizar</button>
                                <button type="button" class="button" id="zl-cf-flush-btn">Limpiar caché</button>
                                <span id="zl-cf-status-msg" style="margin-left:10px;font-weight:500;"></span>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th>Mostrar en página de producto</th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[auto_display]" value="1" <?php checked( $s['auto_display'] ); ?> />
                                Insertar automáticamente en <code>woocommerce_single_product_summary</code>
                            </label>
                            <br /><br />
                            Prioridad del hook:
                            <select name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[hook_priority]">
                                <option value="15" <?php selected( (int) $s['hook_priority'], 15 ); ?>>15 — Debajo del precio</option>
                                <option value="25" <?php selected( (int) $s['hook_priority'], 25 ); ?>>25 — Debajo de la descripción corta</option>
                                <option value="35" <?php selected( (int) $s['hook_priority'], 35 ); ?>>35 — Debajo de Añadir al carrito</option>
                                <option value="45" <?php selected( (int) $s['hook_priority'], 45 ); ?>>45 — Al final del resumen</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>Estilo predeterminado</th>
                        <td>
                            <select name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[preset]">
                                <option value="minimal" <?php selected( $s['preset'], 'minimal' ); ?>>Editorial Minimal</option>
                                <option value="mercadopago" <?php selected( $s['preset'], 'mercadopago' ); ?>>Mercado Pago Clásico</option>
                                <option value="fintech_dark" <?php selected( $s['preset'], 'fintech_dark' ); ?>>Fintech Oscuro</option>
                                <option value="boutique_line" <?php selected( $s['preset'], 'boutique_line' ); ?>>Boutique Borde Fino</option>
                            </select>
                            <input type="color" name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>" style="margin-left:8px;vertical-align:middle;" />
                        </td>
                    </tr>
                    <tr>
                        <th>Texto del botón y título del modal</th>
                        <td>
                            <input type="text" class="regular-text" name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[button_label]" value="<?php echo esc_attr( $s['button_label'] ); ?>" />
                            <br /><br />
                            <input type="text" class="regular-text" name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[modal_title]" value="<?php echo esc_attr( $s['modal_title'] ); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th>CSS Personalizado</th>
                        <td>
                            <textarea rows="7" class="large-text code" name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[custom_css]"><?php echo esc_textarea( $s['custom_css'] ); ?></textarea>
                            <p class="description">Clases disponibles: <code>.zl-cf-widget</code>, <code>.zl-cf-trigger</code>, <code>.zl-cf-modal</code>, <code>.zl-cf-card-item</code>, <code>.zl-cf-zero-interest</code>.</p>
                        </td>
                    </tr>
                    <?php if ( is_array( $methods ) && ! empty( $methods ) ) : ?>
                    <tr>
                        <th>Íconos personalizados de tarjetas</th>
                        <td>
                            <p class="description" style="margin-bottom:10px;">Si dejás el campo vacío, CuotaFlow utiliza el <code>secure_thumbnail</code> oficial provisto por la API de Mercado Pago.</p>
                            <?php foreach ( array_slice( $methods, 0, 12 ) as $pm ) :
                                $pm_id  = sanitize_key( $pm['id'] ?? '' );
                                $pm_img = $s['custom_icons'][ $pm_id ] ?? '';
                                ?>
                                <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                                    <img src="<?php echo esc_url( $pm_img ?: ( $pm['secure_thumbnail'] ?? '' ) ); ?>" alt="" style="height:22px;width:38px;object-fit:contain;background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:2px;" />
                                    <strong style="min-width:130px;"><?php echo esc_html( $pm['name'] ?? $pm_id ); ?></strong>
                                    <input type="url" class="regular-text zl-cf-icon-input" name="<?php echo esc_attr( ZAMYLABS_CF_OPTION_KEY ); ?>[custom_icons][<?php echo esc_attr( $pm_id ); ?>]" value="<?php echo esc_attr( $pm_img ); ?>" placeholder="URL ícono personalizado (opcional)" />
                                    <button type="button" class="button zl-cf-media-pick">Subir / Elegir</button>
                                </div>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                </table>
                <?php submit_button( 'Guardar configuración de CuotaFlow' ); ?>
            </form>
        </div>
        <?php
    }
}
