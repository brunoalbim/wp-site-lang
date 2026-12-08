<?php
/**
 * Remoção definitiva do plugin (Plugins › Excluir).
 *
 * Apaga configurações, textos traduzidos, idiomas e vínculos entre traduções.
 * Os posts e termos de todos os idiomas continuam no site (README, "Desinstalar").
 *
 * @package WPSiteLang
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_site_transient( 'wpsl_github_release' );

// Configurações e textos traduzidos.
foreach ( array( 'wpsl_settings', 'wpsl_option_translations', 'wpsl_needs_assign' ) as $wpsl_option ) {
	delete_option( $wpsl_option );
}
delete_transient( 'wpsl_assign_checked' );

// Vínculos e idiomas. Os posts e termos traduzidos continuam no site como conteúdo comum.
global $wpdb;
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_wpsl_translations' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
$wpdb->delete( $wpdb->termmeta, array( 'meta_key' => '_wpsl_translations' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
$wpdb->delete( $wpdb->termmeta, array( 'meta_key' => '_wpsl_lang' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
$wpsl_tt = $wpdb->get_col( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'wpsl_language' ) );
if ( $wpsl_tt ) {
	$wpsl_in = implode( ',', array_map( 'intval', $wpsl_tt ) );
	$wpdb->query( "DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ($wpsl_in)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DELETE t FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.term_taxonomy_id IN ($wpsl_in)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN ($wpsl_in)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
wp_cache_flush();
