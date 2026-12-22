<?php
/**
 * Cliente HTTP oficial de CuotaFlow para consultar Mercado Pago API v1
 * de forma directa desde WordPress (sin proxies externos ni Base64) con caché en Transients.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ZamyLabs_CF_MP_Client {
    const API_BASE = 'https://api.mercadopago.com/v1';

    /**
     * Resuelve el Access Token configurado o lee el del plugin oficial de Mercado Pago para WooCommerce.
     */
    public static function get_access_token(): string {
        $settings = zamylabs_cf_get_settings();

        if ( 'official_plugin' === $settings['auth_mode'] ) {
            $is_sandbox = ( 'sandbox' === $settings['environment'] );
            $candidates = $is_sandbox
                ? array( '_mp_access_token_test', 'mp_access_token_test' )
                : array( '_mp_access_token_prod', 'mp_access_token_prod' );

            foreach ( $candidates as $option_key ) {
                $official = get_option( $option_key, '' );
                if ( ! empty( $official ) ) {
                    return sanitize_text_field( (string) $official );
                }
            }
        }

        return sanitize_text_field( (string) $settings['access_token'] );
    }

    /**
     * Consulta los medios de pago habilitados en la cuenta del comercio.
     */
    public static function get_payment_methods( bool $force_refresh = false ) {
        $cache_key = 'zamylabs_cf_payment_methods';
        if ( ! $force_refresh ) {
            $cached = get_transient( $cache_key );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }

        $response = self::request( '/payment_methods' );
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        // Filtrar solo medios activos
        $active = array_values( array_filter( $response, function ( $pm ) {
            return is_array( $pm ) && ( $pm['status'] ?? 'active' ) === 'active';
        } ) );

        $settings = zamylabs_cf_get_settings();
        $ttl      = max( 1, absint( $settings['cache_hours'] ) ) * HOUR_IN_SECONDS;
        set_transient( $cache_key, $active, $ttl );

        return $active;
    }

    /**
     * Consulta los bancos emisores disponibles para una tarjeta.
     */
    public static function get_card_issuers( string $payment_method_id ) {
        $method    = sanitize_key( $payment_method_id );
        $cache_key = 'zamylabs_cf_issuers_' . $method;
        $cached    = get_transient( $cache_key );
        if ( false !== $cached && is_array( $cached ) ) {
            return $cached;
        }

        $response = self::request( '/payment_methods/card_issuers', array(
            'payment_method_id' => $method,
        ) );

        if ( ! is_wp_error( $response ) ) {
            set_transient( $cache_key, $response, 6 * HOUR_IN_SECONDS );
        }

        return $response;
    }

    /**
     * Consulta los planes reales de cuotas (payer_costs) para monto + medio + banco.
     */
    public static function get_installments( float $amount, string $payment_method_id, string $issuer_id = '' ) {
        $params = array(
            'amount'            => number_format( max( 0.01, $amount ), 2, '.', '' ),
            'payment_method_id' => sanitize_key( $payment_method_id ),
        );

        if ( '' !== $issuer_id ) {
            $params['issuer.id'] = sanitize_text_field( $issuer_id );
        }

        $cache_key = 'zamylabs_cf_inst_' . md5( wp_json_encode( $params ) );
        $cached    = get_transient( $cache_key );
        if ( false !== $cached && is_array( $cached ) ) {
            return $cached;
        }

        $response = self::request( '/payment_methods/installments', $params );
        if ( ! is_wp_error( $response ) ) {
            set_transient( $cache_key, $response, 30 * MINUTE_IN_SECONDS );
        }

        return $response;
    }

    /**
     * Elimina todos los Transients cacheados por CuotaFlow.
     */
    public static function flush_cache(): void {
        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_zamylabs_cf_%' OR option_name LIKE '_transient_timeout_zamylabs_cf_%'"
        );
    }

    private static function request( string $endpoint, array $query_args = array() ) {
        $token = self::get_access_token();
        if ( empty( $token ) ) {
            return new WP_Error(
                'missing_token',
                'Configurá el Access Token de Mercado Pago en Zamy.Labs → CuotaFlow → Conexión MP.'
            );
        }

        $url = add_query_arg( $query_args, self::API_BASE . $endpoint );
        $res = wp_remote_get( $url, array(
            'timeout'   => 12,
            'sslverify' => true,
            'headers'   => array(
                'Authorization' => 'Bearer ' . $token,
                'Accept'        => 'application/json',
            ),
        ) );

        if ( is_wp_error( $res ) ) {
            return $res;
        }

        $code = wp_remote_retrieve_response_code( $res );
        $body = json_decode( wp_remote_retrieve_body( $res ), true );

        if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
            $api_msg = is_array( $body ) && ! empty( $body['message'] ) ? ' (' . sanitize_text_field( (string) $body['message'] ) . ')' : '';
            return new WP_Error( 'mp_api_error', 'Mercado Pago devolvió HTTP ' . $code . $api_msg );
        }

        return $body;
    }
}
