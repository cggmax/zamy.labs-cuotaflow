<?php
/**
 * Renderizado en la página de producto de WooCommerce, Shortcode [zamylabs_cuotaflow]
 * y endpoints AJAX públicos para consultar bancos y cuotas sin exponer credenciales.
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
            'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
            'nonce'           => wp_create_nonce( 'zamylabs_cf_public' ),
            'modalTitle'      => $s['modal_title'],
            'preset'          => $s['preset'],
            'maxInstallments' => absint( $s['max_installments'] ),
            'showLegalRates'  => ! empty( $s['show_legal_rates'] ),
            'currencySymbol'  => get_woocommerce_currency_symbol(),
        ) );
    }

    public static function render_product_widget(): void {
        global $product;
        if ( ! $product instanceof WC_Product ) {
            return;
        }
        echo self::build_widget_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    public static function render_shortcode( array $atts = array() ): string {
        $s = zamylabs_cf_get_settings();
        if ( empty( $s['enabled'] ) ) {
            return '';
        }

        $atts = shortcode_atts( array(
            'id'    => 0,
            'label' => $s['button_label'],
            'style' => $s['preset'],
        ), $atts, 'zamylabs_cuotaflow' );

        $product = $atts['id'] ? wc_get_product( absint( $atts['id'] ) ) : wc_get_product( get_the_ID() );
        if ( ! $product instanceof WC_Product ) {
            return '';
        }

        return self::build_widget_html( $product, sanitize_text_field( $atts['label'] ), sanitize_key( $atts['style'] ) );
    }

    private static function build_widget_html( WC_Product $product, ?string $custom_label = null, ?string $custom_preset = null ): string {
        $s      = zamylabs_cf_get_settings();
        $price  = (float) wc_get_price_to_display( $product );
        $label  = $custom_label ?: $s['button_label'];
        $preset = $custom_preset ?: $s['preset'];

        ob_start();
        ?>
        <div class="zl-cf-widget zl-cf-preset-<?php echo esc_attr( $preset ); ?>"
             data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
             data-product-name="<?php echo esc_attr( $product->get_name() ); ?>"
             data-price="<?php echo esc_attr( $price ); ?>">
            <button type="button" class="zl-cf-trigger">
                <span><?php echo esc_html( $label ); ?></span>
            </button>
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
            wp_send_json_error( array( 'message' => 'Importe inválido.' ) );
        }

        if ( '' === $method_id ) {
            $methods = ZamyLabs_CF_MP_Client::get_payment_methods();
            if ( is_wp_error( $methods ) ) {
                wp_send_json_error( array( 'message' => $methods->get_error_message() ) );
            }

            // Reemplazar secure_thumbnail por íconos custom si el administrador los cargó
            foreach ( $methods as &$pm ) {
                $id = sanitize_key( $pm['id'] ?? '' );
                if ( ! empty( $s['custom_icons'][ $id ] ) ) {
                    $pm['secure_thumbnail'] = esc_url_raw( $s['custom_icons'][ $id ] );
                }
            }
            unset( $pm );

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
