<?php
/**
 * Remoção definitiva do plugin (Plugins › Excluir).
 *
 * Apaga configurações, textos traduzidos, idiomas, vínculos entre traduções e as
 * localizações de menu por idioma, em cada site da rede. Os posts e termos de todos
 * os idiomas continuam no site (README, "Desinstalar").
 *
 * @package WPSiteLang
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Limpa os dados do plugin no site atual.
 */
function wpsl_uninstall_site(): void {
	global $wpdb;

	// Configurações e textos traduzidos.
	foreach ( array( 'wpsl_settings', 'wpsl_option_translations', 'wpsl_needs_assign', 'wpsl_db_version' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'wpsl_assign_checked' );

	// Vínculos e idiomas. Os posts e termos traduzidos continuam no site como conteúdo comum.
	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_wpsl_translations' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	$wpdb->delete( $wpdb->termmeta, array( 'meta_key' => '_wpsl_translations' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	$wpdb->delete( $wpdb->termmeta, array( 'meta_key' => '_wpsl_lang' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	$tt_ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'wpsl_language' ) );
	if ( $tt_ids ) {
		$tt_ids = array_map( 'intval', $tt_ids );
		$in     = implode( ',', array_fill( 0, count( $tt_ids ), '%d' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in só tem placeholders.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ($in)", $tt_ids ) );
		$wpdb->query( $wpdb->prepare( "DELETE t FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.term_taxonomy_id IN ($in)", $tt_ids ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN ($in)", $tt_ids ) );
		// phpcs:enable
	}

	// Localizações de menu por idioma (primary___en) gravadas nos theme_mods de cada tema.
	$theme_mods = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'theme_mods_' ) . '%' ) );
	foreach ( $theme_mods as $option ) {
		$mods = get_option( $option );
		if ( ! is_array( $mods ) || empty( $mods['nav_menu_locations'] ) || ! is_array( $mods['nav_menu_locations'] ) ) {
			continue;
		}
		$locations = array_filter( $mods['nav_menu_locations'], static fn( $location ) => ! str_contains( (string) $location, '___' ), ARRAY_FILTER_USE_KEY );
		if ( count( $locations ) !== count( $mods['nav_menu_locations'] ) ) {
			$mods['nav_menu_locations'] = $locations;
			update_option( $option, $mods );
		}
	}
	wp_cache_flush();
}

delete_site_transient( 'wpsl_github_release' );

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wpsl_site_id ) {
		switch_to_blog( (int) $wpsl_site_id );
		wpsl_uninstall_site();
		restore_current_blog();
	}
} else {
	wpsl_uninstall_site();
}
