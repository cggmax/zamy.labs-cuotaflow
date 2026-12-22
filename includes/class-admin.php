<?php
/**
 * Consola de administración de CuotaFlow con diseño profesional Zamy.Labs:
 * 5 pestañas (Conexión MP, Ubicación y Shortcode, Estilos y CSS, Medios e Íconos, Ayuda y Paso a Paso),
 * vista previa en vivo del widget, selector de medios WP y descarga directa del Manual PDF.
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
                'description' => 'Simulador de cuotas y medios de pago de Mercado Pago en la ficha de producto de WooCommerce.',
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

        $custom_names = array();
        if ( ! empty( $in['custom_names'] ) && is_array( $in['custom_names'] ) ) {
            foreach ( $in['custom_names'] as $method_id => $label ) {
                $clean_label = sanitize_text_field( trim( (string) $label ) );
                if ( '' !== $clean_label ) {
                    $custom_names[ sanitize_key( $method_id ) ] = $clean_label;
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
                : array(),
            'custom_names'       => $custom_names,
            'custom_icons'       => $custom_icons,
        );
    }

    public static function enqueue_assets( string $hook_suffix ): void {
        if ( false === strpos( $hook_suffix, self::MENU_SLUG ) && false === strpos( $hook_suffix, ZamyLabs_Suite_Menu::PARENT_SLUG ) ) {
            return;
        }

        wp_enqueue_media();
        wp_enqueue_style(
            'zamylabs-cf-admin',
            ZAMYLABS_CF_URL . 'assets/css/cuotaflow-admin.css',
            array(),
            ZAMYLABS_CF_VERSION
        );
        wp_enqueue_style(
            'zamylabs-cf-frontend-preview',
            ZAMYLABS_CF_URL . 'assets/css/cuotaflow-frontend.css',
            array(),
            ZAMYLABS_CF_VERSION
        );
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
            'message' => sprintf( 'Conexión verificada. Se sincronizaron %d medios de pago activos desde Mercado Pago.', count( $methods ) ),
            'count'   => count( $methods ),
        ) );
    }

    public static function ajax_flush_cache(): void {
        check_ajax_referer( 'zamylabs_cf_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => 'Permisos insuficientes.' ), 403 );
        }
        ZamyLabs_CF_MP_Client::flush_cache();
        wp_send_json_success( array( 'message' => 'Caché de Transients vaciada. La próxima consulta refrescará las cuotas.' ) );
    }

    public static function render_page(): void {
        $s          = zamylabs_cf_get_settings();
        $opt        = ZAMYLABS_CF_OPTION_KEY;
        $methods    = ZamyLabs_CF_MP_Client::get_payment_methods( false );
        $has_api    = is_array( $methods ) && ! empty( $methods );
        $manual_url = ZAMYLABS_CF_URL . 'docs/manual-usuario-cuotaflow-zamylabs.pdf';
        ?>
        <div class="wrap zl-cf-admin-wrap">
            <!-- Encabezado principal Zamy.Labs -->
            <div class="zl-cf-header">
                <div>
                    <div class="zl-cf-kicker">Zamy.Labs Suite · Simulador de Cuotas Mercado Pago · WooCommerce</div>
                    <h1 class="zl-cf-title">CuotaFlow — Configuración</h1>
                </div>
                <div class="zl-cf-header-actions">
                    <a href="<?php echo esc_url( $manual_url ); ?>" download="manual-usuario-cuotaflow-zamylabs.pdf" class="zl-cf-btn zl-cf-btn-secondary">
                        Descargar Manual PDF
                    </a>
                </div>
            </div>

            <?php settings_errors(); ?>

            <!-- Navegación por pestañas -->
            <nav class="zl-cf-tabs" role="tablist" aria-label="Secciones de CuotaFlow">
                <button type="button" class="zl-cf-tab is-active" data-tab="connection">Conexión MP</button>
                <button type="button" class="zl-cf-tab" data-tab="placement">Ubicación y Shortcode</button>
                <button type="button" class="zl-cf-tab" data-tab="styles">Estilos y CSS</button>
                <button type="button" class="zl-cf-tab" data-tab="methods">Medios e Íconos</button>
                <button type="button" class="zl-cf-tab" data-tab="help">Ayuda y Paso a Paso</button>
            </nav>

            <form method="post" action="options.php" id="zl-cf-settings-form">
                <?php settings_fields( 'zamylabs_cf_group' ); ?>

                <!-- ========================================================= -->
                <!-- TAB 1: CONEXIÓN MP                                        -->
                <!-- ========================================================= -->
                <div class="zl-cf-panel is-active" data-panel="connection">
                    <div class="zl-cf-card zl-cf-flex-between">
                        <div>
                            <h2 class="zl-cf-card-title">Estado general de CuotaFlow</h2>
                            <p class="zl-cf-card-desc">Activá o pausá el simulador en páginas de producto sin afectar el checkout oficial de Mercado Pago.</p>
                        </div>
                        <label class="zl-cf-switch-label">
                            <input type="checkbox" class="zl-cf-switch-input" name="<?php echo esc_attr( $opt ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?> />
                            <span class="zl-cf-switch-track"></span>
                            <span class="zl-cf-switch-text"><?php echo $s['enabled'] ? 'Plugin activo' : 'Plugin pausado'; ?></span>
                        </label>
                    </div>

                    <div class="zl-cf-card">
                        <div class="zl-cf-card-head">
                            <div>
                                <h2 class="zl-cf-card-title">Conexión con Mercado Pago API v1</h2>
                                <p class="zl-cf-card-desc">Consulta directa servidor-a-servidor (<code>wp_remote_get</code>) con caché en WordPress Transients.</p>
                            </div>
                        </div>

                        <div class="zl-cf-grid-2">
                            <div class="zl-cf-field">
                                <label for="zl-cf-country">País / Moneda de la cuenta</label>
                                <select id="zl-cf-country" name="<?php echo esc_attr( $opt ); ?>[country]">
                                    <option value="ARS" <?php selected( $s['country'], 'ARS' ); ?>>Argentina (ARS — MLA)</option>
                                    <option value="MXN" <?php selected( $s['country'], 'MXN' ); ?>>México (MXN — MLM)</option>
                                    <option value="BRL" <?php selected( $s['country'], 'BRL' ); ?>>Brasil (BRL — MLB)</option>
                                    <option value="CLP" <?php selected( $s['country'], 'CLP' ); ?>>Chile (CLP — MLC)</option>
                                    <option value="COP" <?php selected( $s['country'], 'COP' ); ?>>Colombia (COP — MCO)</option>
                                    <option value="UYU" <?php selected( $s['country'], 'UYU' ); ?>>Uruguay (UYU — MLU)</option>
                                    <option value="PEN" <?php selected( $s['country'], 'PEN' ); ?>>Perú (PEN — MPE)</option>
                                </select>
                            </div>

                            <div class="zl-cf-field">
                                <label for="zl-cf-env">Entorno de credenciales</label>
                                <select id="zl-cf-env" name="<?php echo esc_attr( $opt ); ?>[environment]">
                                    <option value="production" <?php selected( $s['environment'], 'production' ); ?>>Producción (condiciones reales)</option>
                                    <option value="sandbox" <?php selected( $s['environment'], 'sandbox' ); ?>>Pruebas / Sandbox</option>
                                </select>
                            </div>
                        </div>

                        <div class="zl-cf-field" style="margin-top:16px;">
                            <label>Origen de credenciales</label>
                            <div class="zl-cf-grid-2">
                                <label class="zl-cf-choice-card">
                                    <input type="radio" name="<?php echo esc_attr( $opt ); ?>[auth_mode]" value="credentials" <?php checked( $s['auth_mode'], 'credentials' ); ?> />
                                    <div>
                                        <strong>Credenciales dedicadas</strong>
                                        <span>Ingresá tu Access Token de Mercado Pago Developers.</span>
                                    </div>
                                </label>
                                <label class="zl-cf-choice-card">
                                    <input type="radio" name="<?php echo esc_attr( $opt ); ?>[auth_mode]" value="official_plugin" <?php checked( $s['auth_mode'], 'official_plugin' ); ?> />
                                    <div>
                                        <strong>Sincronizar con plugin oficial MP</strong>
                                        <span>Reutiliza el token del plugin oficial de WooCommerce.</span>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div class="zl-cf-grid-2 zl-cf-credentials-box" style="margin-top:16px;">
                            <div class="zl-cf-field">
                                <label for="zl-cf-access-token">Access Token (solo servidor PHP)</label>
                                <input id="zl-cf-access-token" type="password" class="zl-cf-mono" name="<?php echo esc_attr( $opt ); ?>[access_token]" value="<?php echo esc_attr( $s['access_token'] ); ?>" placeholder="APP_USR-..." autocomplete="new-password" />
                            </div>
                            <div class="zl-cf-field">
                                <label for="zl-cf-public-key">Public Key (opcional)</label>
                                <input id="zl-cf-public-key" type="text" class="zl-cf-mono" name="<?php echo esc_attr( $opt ); ?>[public_key]" value="<?php echo esc_attr( $s['public_key'] ); ?>" placeholder="APP_USR-..." />
                            </div>
                        </div>

                        <div class="zl-cf-actions-row">
                            <div class="zl-cf-btn-group">
                                <button type="button" class="zl-cf-btn zl-cf-btn-primary" id="zl-cf-test-btn">Probar conexión y sincronizar</button>
                                <button type="button" class="zl-cf-btn zl-cf-btn-secondary" id="zl-cf-flush-btn">Limpiar caché</button>
                            </div>
                            <div class="zl-cf-inline-field">
                                <label for="zl-cf-cache">Caché Transients:</label>
                                <select id="zl-cf-cache" name="<?php echo esc_attr( $opt ); ?>[cache_hours]">
                                    <option value="1" <?php selected( (int) $s['cache_hours'], 1 ); ?>>1 hora</option>
                                    <option value="6" <?php selected( (int) $s['cache_hours'], 6 ); ?>>6 horas</option>
                                    <option value="12" <?php selected( (int) $s['cache_hours'], 12 ); ?>>12 horas</option>
                                    <option value="24" <?php selected( (int) $s['cache_hours'], 24 ); ?>>24 horas</option>
                                </select>
                            </div>
                        </div>

                        <div id="zl-cf-status-msg" class="zl-cf-status-box" style="display:none;"></div>
                    </div>

                    <div class="zl-cf-card">
                        <h2 class="zl-cf-card-title">Reglas de financiación visibles</h2>
                        <div class="zl-cf-grid-2" style="margin-top:12px;">
                            <div class="zl-cf-field">
                                <label for="zl-cf-max-inst">Límite máximo de cuotas visibles</label>
                                <select id="zl-cf-max-inst" name="<?php echo esc_attr( $opt ); ?>[max_installments]">
                                    <?php foreach ( array( 3, 6, 9, 12, 18 ) as $qty ) : ?>
                                        <option value="<?php echo esc_attr( $qty ); ?>" <?php selected( (int) $s['max_installments'], $qty ); ?>>Hasta <?php echo esc_html( $qty ); ?> cuotas</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="zl-cf-checkbox-stack">
                                <label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[show_zero_interest]" value="1" <?php checked( $s['show_zero_interest'] ); ?> /> Destacar mejor plan sin interés en el botón</label>
                                <label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[show_legal_rates]" value="1" <?php checked( $s['show_legal_rates'] ); ?> /> Mostrar tasas legales (CFT / TEA / CAT)</label>
                                <label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[show_debit]" value="1" <?php checked( $s['show_debit'] ); ?> /> Incluir pestaña de tarjetas de débito</label>
                                <label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[show_cash_wallet]" value="1" <?php checked( $s['show_cash_wallet'] ); ?> /> Incluir efectivo y saldo Mercado Pago</label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- TAB 2: UBICACIÓN Y SHORTCODE                              -->
                <!-- ========================================================= -->
                <div class="zl-cf-panel" data-panel="placement">
                    <div class="zl-cf-card">
                        <div class="zl-cf-flex-between zl-cf-divider-bottom">
                            <div>
                                <h2 class="zl-cf-card-title">Inserción automática en página de producto</h2>
                                <p class="zl-cf-card-desc">Si maquetás con Elementor, Divi o Bricks, podés desactivarlo y usar el shortcode donde prefieras.</p>
                            </div>
                            <label class="zl-cf-switch-label">
                                <input type="checkbox" class="zl-cf-switch-input" name="<?php echo esc_attr( $opt ); ?>[auto_display]" value="1" <?php checked( $s['auto_display'] ); ?> />
                                <span class="zl-cf-switch-track"></span>
                            </label>
                        </div>

                        <div class="zl-cf-grid-2" style="margin-top:16px;">
                            <?php
                            $hooks = array(
                                15 => array( 'Debajo del precio (Recomendado)', 'Inmediatamente debajo del importe principal, antes de la descripción corta.' ),
                                25 => array( 'Debajo de la descripción corta', 'Entre el resumen del producto y el botón de compra.' ),
                                35 => array( 'Debajo de "Añadir al carrito"', 'Ubicación secundaria debajo del formulario de compra.' ),
                                45 => array( 'Al final del resumen (debajo de SKU)', 'Bloque discreto al pie de los metadatos del producto.' ),
                            );
                            foreach ( $hooks as $prio => $info ) :
                                ?>
                                <label class="zl-cf-choice-card">
                                    <input type="radio" name="<?php echo esc_attr( $opt ); ?>[hook_priority]" value="<?php echo esc_attr( $prio ); ?>" <?php checked( (int) $s['hook_priority'], $prio ); ?> />
                                    <div>
                                        <strong><?php echo esc_html( $info[0] ); ?></strong>
                                        <span><?php echo esc_html( $info[1] ); ?></span>
                                        <code class="zl-cf-hook-tag">woocommerce_single_product_summary · prioridad <?php echo esc_html( $prio ); ?></code>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>

                        <div class="zl-cf-checkbox-stack" style="margin-top:16px;padding-top:16px;border-top:1px solid #f1f5f9;">
                            <label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[support_variations]" value="1" <?php checked( $s['support_variations'] ); ?> /> Recalcular automáticamente al cambiar variación en productos variables</label>
                            <label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[show_mini_icons]" value="1" <?php checked( $s['show_mini_icons'] ); ?> /> Mostrar tira de mini-logos de tarjetas en el botón</label>
                        </div>
                    </div>

                    <div class="zl-cf-card">
                        <h2 class="zl-cf-card-title">Generador de Shortcode para diseñadores</h2>
                        <p class="zl-cf-card-desc">Pegalo en Gutenberg, Elementor, Divi o mediante <code>do_shortcode()</code> en tu tema.</p>

                        <div class="zl-cf-grid-3" style="margin-top:14px;">
                            <div class="zl-cf-field">
                                <label for="zl-sc-id">ID Producto (opcional)</label>
                                <input id="zl-sc-id" type="text" class="zl-cf-mono" placeholder="Auto (actual)" />
                            </div>
                            <div class="zl-cf-field">
                                <label for="zl-sc-label">Texto del botón (opcional)</label>
                                <input id="zl-sc-label" type="text" placeholder="<?php echo esc_attr( $s['button_label'] ); ?>" />
                            </div>
                            <div class="zl-cf-field">
                                <label for="zl-sc-style">Sobrescribir estilo</label>
                                <select id="zl-sc-style">
                                    <option value="">Usar preset global</option>
                                    <option value="minimal">Editorial Minimal</option>
                                    <option value="mercadopago">Mercado Pago Clásico</option>
                                    <option value="fintech_dark">Fintech Oscuro</option>
                                    <option value="boutique_line">Boutique Borde Fino</option>
                                </select>
                            </div>
                        </div>

                        <div class="zl-cf-code-strip">
                            <code id="zl-sc-output">[zamylabs_cuotaflow]</code>
                            <button type="button" class="zl-cf-btn zl-cf-btn-dark" id="zl-sc-copy">Copiar</button>
                        </div>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- TAB 3: ESTILOS Y CSS PERSONALIZADO                        -->
                <!-- ========================================================= -->
                <div class="zl-cf-panel" data-panel="styles">
                    <div class="zl-cf-styles-layout">
                        <div class="zl-cf-styles-main">
                            <div class="zl-cf-card">
                                <h2 class="zl-cf-card-title">Estilos predeterminados</h2>
                                <div class="zl-cf-grid-2" style="margin-top:12px;">
                                    <?php
                                    $presets = array(
                                        'minimal'       => array( 'Editorial Minimal', 'Superficie limpia con borde fino y contraste sobrio.', '#0073E6', 8 ),
                                        'mercadopago'   => array( 'Mercado Pago Clásico', 'Identidad celeste directa de alta visibilidad.', '#009EE3', 6 ),
                                        'fintech_dark'  => array( 'Fintech Oscuro', 'Botón y modal en pizarra profunda para tiendas premium.', '#38BDF8', 10 ),
                                        'boutique_line' => array( 'Boutique Borde Fino', 'Enlace estructurado sin fondo pesado para moda y diseño.', '#111827', 2 ),
                                    );
                                    foreach ( $presets as $key => $p ) :
                                        ?>
                                        <label class="zl-cf-choice-card zl-cf-preset-card" data-preset="<?php echo esc_attr( $key ); ?>" data-color="<?php echo esc_attr( $p[2] ); ?>" data-radius="<?php echo esc_attr( $p[3] ); ?>">
                                            <input type="radio" name="<?php echo esc_attr( $opt ); ?>[preset]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $s['preset'], $key ); ?> />
                                            <div>
                                                <div class="zl-cf-preset-top">
                                                    <strong><?php echo esc_html( $p[0] ); ?></strong>
                                                    <span class="zl-cf-swatch" style="background:<?php echo esc_attr( $p[2] ); ?>;"></span>
                                                </div>
                                                <span><?php echo esc_html( $p[1] ); ?></span>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="zl-cf-card">
                                <h2 class="zl-cf-card-title">Textos y tokens visuales</h2>
                                <div class="zl-cf-grid-2" style="margin-top:12px;">
                                    <div class="zl-cf-field">
                                        <label for="zl-cf-btn-label">Etiqueta del botón</label>
                                        <input id="zl-cf-btn-label" type="text" name="<?php echo esc_attr( $opt ); ?>[button_label]" value="<?php echo esc_attr( $s['button_label'] ); ?>" />
                                    </div>
                                    <div class="zl-cf-field">
                                        <label for="zl-cf-modal-title">Título del modal</label>
                                        <input id="zl-cf-modal-title" type="text" name="<?php echo esc_attr( $opt ); ?>[modal_title]" value="<?php echo esc_attr( $s['modal_title'] ); ?>" />
                                    </div>
                                </div>
                                <div class="zl-cf-field" style="margin-top:14px;">
                                    <label for="zl-cf-summary-tpl">Plantilla de resumen destacado (<code>{max_sin_interes}</code>, <code>{valor_cuota}</code>)</label>
                                    <input id="zl-cf-summary-tpl" type="text" name="<?php echo esc_attr( $opt ); ?>[summary_template]" value="<?php echo esc_attr( $s['summary_template'] ); ?>" />
                                </div>
                                <div class="zl-cf-grid-2" style="margin-top:14px;">
                                    <div class="zl-cf-field">
                                        <label for="zl-cf-accent">Color principal</label>
                                        <div class="zl-cf-color-row">
                                            <input id="zl-cf-accent-picker" type="color" value="<?php echo esc_attr( $s['accent_color'] ); ?>" />
                                            <input id="zl-cf-accent" type="text" class="zl-cf-mono" name="<?php echo esc_attr( $opt ); ?>[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>" />
                                        </div>
                                    </div>
                                    <div class="zl-cf-field">
                                        <label for="zl-cf-radius">Radio de borde: <span id="zl-cf-radius-val" class="zl-cf-mono"><?php echo esc_html( $s['border_radius'] ); ?>px</span></label>
                                        <input id="zl-cf-radius" type="range" min="0" max="18" name="<?php echo esc_attr( $opt ); ?>[border_radius]" value="<?php echo esc_attr( $s['border_radius'] ); ?>" />
                                    </div>
                                </div>
                            </div>

                            <div class="zl-cf-card">
                                <h2 class="zl-cf-card-title">CSS Personalizado</h2>
                                <p class="zl-cf-card-desc">Hacé clic en un selector para insertarlo y personalizar al detalle el widget o el modal.</p>
                                <div class="zl-cf-snippet-bar">
                                    <button type="button" class="zl-cf-chip" data-css=".zl-cf-widget {&#10;  box-shadow: 0 2px 10px rgba(15, 23, 42, 0.05);&#10;}">+ .zl-cf-widget</button>
                                    <button type="button" class="zl-cf-chip" data-css=".zl-cf-trigger {&#10;  text-transform: uppercase;&#10;  letter-spacing: 0.04em;&#10;}">+ .zl-cf-trigger</button>
                                    <button type="button" class="zl-cf-chip" data-css=".zl-cf-modal {&#10;  border-width: 2px;&#10;}">+ .zl-cf-modal</button>
                                    <button type="button" class="zl-cf-chip" data-css=".zl-cf-zero-interest {&#10;  color: #047857 !important;&#10;}">+ .zl-cf-zero-interest</button>
                                </div>
                                <textarea id="zl-cf-custom-css" rows="8" class="zl-cf-css-editor" name="<?php echo esc_attr( $opt ); ?>[custom_css]"><?php echo esc_textarea( $s['custom_css'] ); ?></textarea>
                            </div>
                        </div>

                        <div class="zl-cf-styles-preview">
                            <div class="zl-cf-card zl-cf-sticky-box">
                                <h3 class="zl-cf-card-title">Vista previa en vivo</h3>
                                <p class="zl-cf-card-desc">Refleja tu preset, color principal, radio de borde y textos.</p>
                                <div class="zl-cf-preview-stage" id="zl-cf-live-preview-stage" style="--zl-cf-accent:<?php echo esc_attr( $s['accent_color'] ); ?>;--zl-cf-radius:<?php echo esc_attr( $s['border_radius'] ); ?>px;">
                                    <div class="zl-cf-widget zl-cf-preset-<?php echo esc_attr( $s['preset'] ); ?>" id="zl-cf-preview-widget">
                                        <div class="zl-cf-widget-top">
                                            <span class="zl-cf-zero-interest" id="zl-cf-preview-summary">Hasta 6 cuotas sin interés de $ 81.650,00</span>
                                            <span class="zl-cf-widget-sub">Con tarjetas seleccionadas a través de Mercado Pago</span>
                                        </div>
                                        <div class="zl-cf-widget-foot">
                                            <span class="zl-cf-trigger" id="zl-cf-preview-btn"><?php echo esc_html( $s['button_label'] ); ?> ›</span>
                                            <span class="zl-cf-mp-brand">Mercado Pago</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- TAB 4: MEDIOS DE PAGO E ÍCONOS                            -->
                <!-- ========================================================= -->
                <div class="zl-cf-panel" data-panel="methods">
                    <div class="zl-cf-card">
                        <h2 class="zl-cf-card-title">Medios de pago sincronizados e íconos personalizados</h2>
                        <p class="zl-cf-card-desc">Por defecto CuotaFlow usa el <code>secure_thumbnail</code> oficial de Mercado Pago. Podés subir un ícono SVG/PNG propio desde tu Biblioteca de Medios de WordPress o restaurar el oficial en cualquier momento.</p>

                        <?php if ( ! $has_api ) : ?>
                            <div class="zl-cf-empty-state">
                                <strong>Todavía no hay medios sincronizados.</strong>
                                <p>Ingresá tu Access Token (o elegí el plugin oficial de Mercado Pago) en la pestaña <strong>Conexión MP</strong> y presioná <em>Probar conexión y sincronizar</em>.</p>
                            </div>
                        <?php else : ?>
                            <div class="zl-cf-table-wrap">
                                <table class="zl-cf-admin-table">
                                    <thead>
                                        <tr>
                                            <th>Activo</th>
                                            <th>Ícono</th>
                                            <th>Nombre visible</th>
                                            <th>URL ícono personalizado (opcional)</th>
                                            <th style="text-align:right;">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $methods as $pm ) :
                                            $pm_id     = sanitize_key( $pm['id'] ?? '' );
                                            $pm_api    = esc_url( $pm['secure_thumbnail'] ?? '' );
                                            $pm_custom = $s['custom_icons'][ $pm_id ] ?? '';
                                            $pm_name   = $s['custom_names'][ $pm_id ] ?? ( $pm['name'] ?? $pm_id );
                                            $is_on     = empty( $s['enabled_methods'] ) || in_array( $pm_id, $s['enabled_methods'], true );
                                            ?>
                                            <tr>
                                                <td>
                                                    <input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[enabled_methods][]" value="<?php echo esc_attr( $pm_id ); ?>" <?php checked( $is_on ); ?> />
                                                </td>
                                                <td>
                                                    <span class="zl-cf-icon-thumb">
                                                        <img src="<?php echo esc_url( $pm_custom ?: $pm_api ); ?>" data-official="<?php echo esc_url( $pm_api ); ?>" alt="<?php echo esc_attr( $pm_name ); ?>" />
                                                    </span>
                                                </td>
                                                <td>
                                                    <input type="text" name="<?php echo esc_attr( $opt ); ?>[custom_names][<?php echo esc_attr( $pm_id ); ?>]" value="<?php echo esc_attr( $pm_name ); ?>" />
                                                    <div class="zl-cf-method-meta"><?php echo esc_html( $pm_id . ' · ' . ( $pm['payment_type_id'] ?? '' ) ); ?></div>
                                                </td>
                                                <td>
                                                    <input type="url" class="zl-cf-mono zl-cf-icon-input" name="<?php echo esc_attr( $opt ); ?>[custom_icons][<?php echo esc_attr( $pm_id ); ?>]" value="<?php echo esc_attr( $pm_custom ); ?>" placeholder="Automático (API Mercado Pago)" />
                                                </td>
                                                <td style="text-align:right;white-space:nowrap;">
                                                    <button type="button" class="zl-cf-btn zl-cf-btn-secondary zl-cf-media-pick">Subir / Elegir</button>
                                                    <button type="button" class="zl-cf-btn zl-cf-btn-ghost zl-cf-icon-reset" title="Restaurar ícono oficial">Restaurar</button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- TAB 5: AYUDA Y GUÍA PASO A PASO                           -->
                <!-- ========================================================= -->
                <div class="zl-cf-panel" data-panel="help">
                    <div class="zl-cf-card zl-cf-flex-between">
                        <div>
                            <h2 class="zl-cf-card-title">Manual de Usuario en PDF — CuotaFlow</h2>
                            <p class="zl-cf-card-desc">Descargá la guía completa en PDF con instrucciones de configuración, shortcodes, selectores CSS y resolución de problemas.</p>
                        </div>
                        <a href="<?php echo esc_url( $manual_url ); ?>" download="manual-usuario-cuotaflow-zamylabs.pdf" class="zl-cf-btn zl-cf-btn-primary">
                            Descargar Manual (PDF)
                        </a>
                    </div>

                    <div class="zl-cf-card">
                        <h2 class="zl-cf-card-title">Guía rápida paso a paso</h2>
                        <ol class="zl-cf-steps-list">
                            <li>
                                <strong>01. Conectá Mercado Pago</strong>
                                <p>En la pestaña <em>Conexión MP</em>, elegí reutilizar las credenciales del plugin oficial de Mercado Pago o ingresá tu Access Token de producción. Presioná <em>Probar conexión y sincronizar</em>.</p>
                            </li>
                            <li>
                                <strong>02. Elegí dónde mostrar el botón</strong>
                                <p>En <em>Ubicación y Shortcode</em>, seleccioná la posición automática en WooCommerce (recomendado: debajo del precio) o copiá <code>[zamylabs_cuotaflow]</code> para Elementor, Divi o Gutenberg.</p>
                            </li>
                            <li>
                                <strong>03. Ajustá la estética y tus íconos</strong>
                                <p>En <em>Estilos y CSS</em> elegí uno de los 4 presets y agregá reglas CSS si lo deseás. En <em>Medios e Íconos</em> podés ocultar tarjetas o subir tus propios SVG/PNG.</p>
                            </li>
                            <li>
                                <strong>04. Verificá en un producto real</strong>
                                <p>Abrí una ficha de producto simple o variable y hacé clic en el botón del simulador. Si modificás tus cuotas sin interés en tu cuenta de Mercado Pago, limpiá la caché desde <em>Conexión MP</em>.</p>
                            </li>
                        </ol>
                    </div>

                    <div class="zl-cf-card">
                        <h2 class="zl-cf-card-title">Preguntas frecuentes</h2>
                        <div class="zl-cf-faq">
                            <details open>
                                <summary>¿Interfiere con el checkout oficial de Mercado Pago?</summary>
                                <p>No. CuotaFlow solo renderiza el simulador en la ficha de producto; el carrito y el checkout siguen funcionando con el plugin oficial de Mercado Pago.</p>
                            </details>
                            <details>
                                <summary>¿Funciona con productos variables de WooCommerce?</summary>
                                <p>Sí. Escucha automáticamente el evento <code>found_variation</code> y actualiza tanto la cuota destacada como el importe dentro del modal al instante.</p>
                            </details>
                            <details>
                                <summary>¿Por qué no se reflejan cambios recientes de cuotas sin interés?</summary>
                                <p>Para proteger la velocidad de tu tienda, CuotaFlow cachea los planes mediante Transients. Presioná <em>Limpiar caché</em> en <em>Conexión MP</em> para refrescar de inmediato.</p>
                            </details>
                        </div>
                    </div>
                </div>

                <!-- Barra inferior de guardado -->
                <div class="zl-cf-save-bar">
                    <span class="zl-cf-save-note">Desarrollado por <strong>Zamy.Labs</strong> · Compatible con WooCommerce HPOS</span>
                    <?php submit_button( 'Guardar configuración de CuotaFlow', 'primary zl-cf-submit-btn', 'submit', false ); ?>
                </div>
            </form>
        </div>
        <?php
    }
}
