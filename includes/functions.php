<?php
/**
 * API pública para temas e plugins. Sempre chame dentro de function_exists():
 *
 *     if ( function_exists( 'wpsl_language_links' ) ) { … }
 *
 * Assim o site continua funcionando com o plugin desativado.
 *
 * @package WPSiteLang
 */

use WPSiteLang\Content;
use WPSiteLang\Router;
use WPSiteLang\Settings;
use WPSiteLang\Strings;
use WPSiteLang\Switcher;

defined( 'ABSPATH' ) || exit;

/**
 * Slug do idioma atual (pt, en…).
 */
function wpsl_current_language(): string {
	return Router::current();
}

/**
 * Slug do idioma principal (sem prefixo na URL).
 */
function wpsl_default_language(): string {
	return Settings::default_language();
}

/**
 * Idiomas cadastrados: slug => [slug, locale, name, hreflang].
 */
function wpsl_languages(): array {
	return Settings::languages();
}

/**
 * Idioma de um post.
 */
function wpsl_get_post_language( $post ): string {
	return Content::get_language( $post );
}

/**
 * ID da tradução do post no idioma (0 se não houver). Sem idioma, usa o atual.
 */
function wpsl_get_translation( int $post_id, ?string $lang = null ): int {
	return Content::get_translation( $post_id, $lang ?? Router::current() );
}

/**
 * Traduções do post: idioma => ID.
 */
function wpsl_get_translations( int $post_id ): array {
	return Content::get_translations( $post_id );
}

/**
 * ID da tradução do termo no idioma (0 se não houver). Sem idioma, usa o atual.
 */
function wpsl_get_term_translation( int $term_id, ?string $lang = null ): int {
	return Content::get_term_translation( $term_id, $lang ?? Router::current() );
}

/**
 * Página inicial do idioma (sem idioma, a do atual).
 */
function wpsl_home_url( ?string $lang = null ): string {
	return Router::home_url_for( $lang ?? Router::current() );
}

/**
 * Troca o prefixo de idioma de uma URL do site.
 */
function wpsl_localize_url( string $url, ?string $lang = null ): string {
	return Router::localize_url( $url, $lang ?? Router::current() );
}

/**
 * Dados do seletor de idioma: um item por idioma com slug, locale, name, hreflang, url,
 * current (bool) e has_translation (bool; false quando a URL é a home do idioma).
 */
function wpsl_language_links(): array {
	return Switcher::links();
}

/**
 * HTML simples do seletor (<ul> com links, lang, hreflang e aria-current).
 *
 * @param array $args class, show (name|slug), hide_current, hide_missing.
 */
function wpsl_language_switcher( array $args = array() ): string {
	return Switcher::render( $args );
}

/**
 * Registra uma option com campos traduzíveis (Configurações globais do tema, por exemplo).
 *
 * @param string $option Nome da option.
 * @param array  $fields chave => rótulo ou chave => [label, type (text|textarea|url)].
 *                       Vazio para option de valor único.
 * @param string $label  Rótulo da option no painel.
 */
function wpsl_register_option( string $option, array $fields = array(), string $label = '' ): void {
	Strings::register( $option, $fields, $label );
}
