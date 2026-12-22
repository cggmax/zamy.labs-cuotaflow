<?php
/**
 * Renderizado profesional en página de producto de WooCommerce, Shortcode [zamylabs_cuotaflow]
 * y endpoints AJAX públicos para consultar tarjetas, bancos y cuotas reales de Mercado Pago.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ZamyLabs_CF_Frontend {
    public static function init(): void {
        $s = zamylabs_cf_get_settings();

        add_shortcode( 'zamylabs_cuotaflow', array( __CLASS__, 'render_shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

        add_action( 'wp_ajax_zamylabs_cf_get_plan', array( __CLASS__, 'ajax_get_plan' ) );
        add_action( 'wp_ajax_nopriv_zamylabs_cf_get_plan', array( __CLASS__, 'ajax_get_plan' ) );

        if ( ! empty( $s['enabled'] ) && ! empty( $s['auto_display'] ) ) {
            add_action(
                'woocommerce_single_product_summary',
                array( __CLASS__, 'render_product_widget' ),
                absint( $s['hook_priority'] )
            );
        }
    }

    public static function enqueue_assets(): void {
        $s = zamylabs_cf_get_settings();
        if ( empty( $s['enabled'] ) ) {
            return;
        }

        wp_enqueue_style(
            'zamylabs-cf-frontend',
            ZAMYLABS_CF_URL . 'assets/css/cuotaflow-frontend.css',
            array(),
            ZAMYLABS_CF_VERSION
        );

        $dynamic_css = sprintf(
            ':root { --zl-cf-accent: %s; --zl-cf-radius: %dpx; }',
            esc_attr( $s['accent_color'] ),
            absint( $s['border_radius'] )
        );

        wp_add_inline_style( 'zamylabs-cf-frontend', $dynamic_css . "\n" . $s['custom_css'] );

        wp_enqueue_script(
            'zamylabs-cf-frontend',
            ZAMYLABS_CF_URL . 'assets/js/cuotaflow-frontend.js',
            array( 'jquery' ),
            ZAMYLABS_CF_VERSION,
            true
        );

        wp_localize_script( 'zamylabs-cf-frontend', 'ZamyLabsCF', array(
            'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
            'nonce'             => wp_create_nonce( 'zamylabs_cf_public' ),
            'modalTitle'        => $s['modal_title'],
            'preset'            => $s['preset'],
            'accentColor'       => $s['accent_color'],
            'maxInstallments'   => absint( $s['max_installments'] ),
            'showLegalRates'    => ! empty( $s['show_legal_rates'] ),
            'showDebit'         => ! empty( $s['show_debit'] ),
            'showCashWallet'    => ! empty( $s['show_cash_wallet'] ),
            'supportVariations' => ! empty( $s['support_variations'] ),
            'summaryTemplate'   => $s['summary_template'],
            'currencySymbol'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
            'decimals'          => wc_get_price_decimals(),
            'decimalSep'        => wc_get_price_decimal_separator(),
            'thousandSep'       => wc_get_price_thousand_separator(),
            'legalDisclaimer'   => 'CFT / TEA (Res. Defensa del Consumidor). Las condiciones finales se confirman en el checkout oficial de Mercado Pago.',
        ) );
    }

    public static function render_product_widget(): void {
        global $product;
        if ( ! $product instanceof WC_Product ) {
            return;
        }
        echo self::build_widget_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    public static function render_shortcode( $atts = array() ): string {
        $s = zamylabs_cf_get_settings();
        if ( empty( $s['enabled'] ) ) {
            return '';
        }

        $atts = shortcode_atts( array(
            'id'    => 0,
            'label' => $s['button_label'],
            'style' => $s['preset'],
        ), is_array( $atts ) ? $atts : array(), 'zamylabs_cuotaflow' );

        $product = $atts['id'] ? wc_get_product( absint( $atts['id'] ) ) : wc_get_product( get_the_ID() );
        if ( ! $product instanceof WC_Product ) {
            return '';
        }

        return self::build_widget_html(
            $product,
            sanitize_text_field( $atts['label'] ),
            sanitize_key( $atts['style'] )
        );
    }

    private static function get_filtered_methods_for_ui( array $s ): array {
        $raw = ZamyLabs_CF_MP_Client::get_payment_methods( false );
        if ( is_wp_error( $raw ) || ! is_array( $raw ) ) {
            return array();
        }

        $enabled = is_array( $s['enabled_methods'] ) ? $s['enabled_methods'] : array();
        $out     = array();

        foreach ( $raw as $pm ) {
            $id   = sanitize_key( $pm['id'] ?? '' );
            $type = sanitize_key( $pm['payment_type_id'] ?? '' );

            if ( ! empty( $enabled ) && ! in_array( $id, $enabled, true ) ) {
                continue;
            }
            if ( 'debit_card' === $type && empty( $s['show_debit'] ) ) {
                continue;
            }
            if ( in_array( $type, array( 'ticket', 'account_money', 'bank_transfer' ), true ) && empty( $s['show_cash_wallet'] ) ) {
                continue;
            }

            $out[] = array(
                'id'               => $id,
                'name'             => ! empty( $s['custom_names'][ $id ] ) ? $s['custom_names'][ $id ] : ( $pm['name'] ?? $id ),
                'payment_type_id'  => $type,
                'secure_thumbnail' => ! empty( $s['custom_icons'][ $id ] ) ? esc_url_raw( $s['custom_icons'][ $id ] ) : esc_url_raw( $pm['secure_thumbnail'] ?? '' ),
            );
        }

        return $out;
    }

    private static function build_widget_html( WC_Product $product, ?string $custom_label = null, ?string $custom_preset = null ): string {
        $s       = zamylabs_cf_get_settings();
        $price   = (float) wc_get_price_to_display( $product );
        $label   = $custom_label ?: $s['button_label'];
        $preset  = $custom_preset ?: $s['preset'];
        $methods = ! empty( $s['show_mini_icons'] ) ? array_slice( self::get_filtered_methods_for_ui( $s ), 0, absint( $s['max_mini_icons'] ) ) : array();

        ob_start();
        ?>
        <div class="zl-cf-widget zl-cf-preset-<?php echo esc_attr( $preset ); ?>"
             data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
             data-product-name="<?php echo esc_attr( $product->get_name() ); ?>"
             data-price="<?php echo esc_attr( $price ); ?>"
             data-preset="<?php echo esc_attr( $preset ); ?>">
            <?php if ( ! empty( $s['show_zero_interest'] ) ) : ?>
                <div class="zl-cf-widget-top">
                    <span class="zl-cf-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
                    </span>
                    <div>
                        <div class="zl-cf-zero-interest">Pagá en cuotas con Mercado Pago</div>
                        <div class="zl-cf-widget-sub">Consultá promociones sin interés y bancos habilitados</div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ( ! empty( $methods ) ) : ?>
                <div class="zl-cf-mini-icons">
                    <?php foreach ( $methods as $pm ) : ?>
                        <?php if ( ! empty( $pm['secure_thumbnail'] ) ) : ?>
                            <span class="zl-cf-mini-logo" title="<?php echo esc_attr( $pm['name'] ); ?>">
                                <img src="<?php echo esc_url( $pm['secure_thumbnail'] ); ?>" alt="<?php echo esc_attr( $pm['name'] ); ?>" loading="lazy" />
                            </span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="zl-cf-widget-foot">
                <button type="button" class="zl-cf-trigger">
                    <span><?php echo esc_html( $label ); ?></span>
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </button>
                <span class="zl-cf-mp-brand">Mercado Pago</span>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public static function ajax_get_plan(): void {
        check_ajax_referer( 'zamylabs_cf_public', 'nonce' );

        $amount    = isset( $_POST['amount'] ) ? floatval( wp_unslash( $_POST['amount'] ) ) : 0;
        $method_id = isset( $_POST['method_id'] ) ? sanitize_key( wp_unslash( $_POST['method_id'] ) ) : '';
        $issuer_id = isset( $_POST['issuer_id'] ) ? sanitize_text_field( wp_unslash( $_POST['issuer_id'] ) ) : '';
        $s         = zamylabs_cf_get_settings();

        if ( $amount <= 0 ) {
            wp_send_json_error( array( 'message' => 'Importe inválido para calcular cuotas.' ) );
        }

        if ( '' === $method_id ) {
            $methods = self::get_filtered_methods_for_ui( $s );
            if ( empty( $methods ) ) {
                wp_send_json_error( array( 'message' => 'No hay medios de pago disponibles. Verificá tu conexión con Mercado Pago.' ) );
            }
            wp_send_json_success( array( 'methods' => $methods ) );
        }

        $issuers      = ZamyLabs_CF_MP_Client::get_card_issuers( $method_id );
        $installments = ZamyLabs_CF_MP_Client::get_installments( $amount, $method_id, $issuer_id );

        if ( is_wp_error( $installments ) ) {
            wp_send_json_error( array( 'message' => $installments->get_error_message() ) );
        }

        wp_send_json_success( array(
            'issuers'      => is_wp_error( $issuers ) ? array() : $issuers,
            'installments' => $installments,
        ) );
    }
}
