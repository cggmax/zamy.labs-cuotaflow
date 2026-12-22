<?php
/**
 * Limpieza controlada al desinstalar Zamy.Labs CuotaFlow desde WordPress.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'zamylabs_cuotaflow_settings' );

global $wpdb;
$wpdb->query(
    "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_zamylabs_cf_%' OR option_name LIKE '_transient_timeout_zamylabs_cf_%'"
);
