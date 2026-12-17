<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
// Los especialistas NO se borran al desinstalar; solo se limpia la caché.
delete_option( 'cima_esp_ver' );
global $wpdb;
$wpdb->query( $wpdb->prepare(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
	$wpdb->esc_like( '_transient_cima_esp_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_cima_esp_' ) . '%'
) );
