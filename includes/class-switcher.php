<?php
/**
 * Seletor de idioma e URLs equivalentes da página atual.
 *
 * O tema desenha o seletor com wpsl_language_links() (dados) ou usa wpsl_language_switcher()
 * e o shortcode [wpsl_language_switcher] (HTML simples, sem estilo).
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Links entre idiomas.
 */
final class Switcher {

	public static function boot(): void {
		add_shortcode( 'wpsl_language_switcher', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * URL da página atual em cada idioma.
	 *
	 * @return array<int, array{slug:string, locale:string, name:string, hreflang:string, url:string, current:bool, has_translation:bool}>
	 */
	public static function links(): array {
		$out = array();
		foreach ( Settings::languages() as $slug => $language ) {
			if ( ! self::is_available( $slug ) ) {
				continue;
			}
			[ $url, $found ] = self::url_for( $slug );
			$out[]           = array(
				'slug'            => $slug,
				'locale'          => $language['locale'],
				'name'            => $language['name'],
				'hreflang'        => $language['hreflang'],
				'url'             => $url,
				'current'         => $slug === Router::current(),
				'has_translation' => $found,
			);
		}
		/**
		 * Links do seletor de idioma.
		 *
		 * @param array $out
		 */
		return (array) apply_filters( 'wpsl_language_links', $out );
	}

	/**
	 * O idioma já pode ser visitado? Com página inicial estática, só quando ela tem tradução
	 * publicada no idioma; antes disso o idioma fica fora do seletor e do hreflang.
	 */
	public static function is_available( string $lang ): bool {
		$available = true;
		if ( $lang !== Settings::default_language() && 'page' === get_option( 'show_on_front' ) ) {
			$front     = (int) Router::raw_option( 'page_on_front' );
			$tr        = $front ? Content::get_translation( $front, $lang ) : 0;
			$available = ! $front || ( $tr && 'publish' === get_post_status( $tr ) );
		}
		/**
		 * Idioma disponível no seletor e no hreflang.
		 *
		 * @param bool   $available
		 * @param string $lang
		 */
		return (bool) apply_filters( 'wpsl_language_available', $available, $lang );
	}

	/**
	 * URL equivalente no idioma e se ela existe de fato (senão, é a home do idioma).
	 *
	 * @return array{0:string, 1:bool}
	 */
	public static function url_for( string $lang ): array {
		$home = Router::home_url_for( $lang );

		if ( is_front_page() ) {
			return array( $home, true );
		}
		if ( is_home() ) {
			$page = (int) Router::raw_option( 'page_for_posts' );
			$tr   = $page ? Content::get_translation( $page, $lang ) : 0;
			return $tr && self::is_public( $tr ) ? array( (string) get_permalink( $tr ), true ) : array( $home, false );
		}

		$object = get_queried_object();
		if ( $object instanceof WP_Post ) {
			if ( ! Settings::is_translatable_post_type( $object->post_type ) ) {
				return array( Router::localize_url( (string) get_permalink( $object ), $lang ), true );
			}
			$tr = Content::get_translation( $object->ID, $lang );
			return $tr && self::is_public( $tr ) ? array( (string) get_permalink( $tr ), true ) : array( $home, false );
		}
		if ( $object instanceof WP_Term ) {
			if ( ! Settings::is_translatable_taxonomy( $object->taxonomy ) ) {
				$link = get_term_link( $object );
				return array( is_wp_error( $link ) ? $home : Router::localize_url( $link, $lang ), true );
			}
			$tr   = Content::get_term_translation( $object->term_id, $lang );
			$link = $tr ? get_term_link( $tr ) : null;
			return $link && ! is_wp_error( $link ) ? array( $link, true ) : array( $home, false );
		}
		if ( is_post_type_archive() ) {
			$link = get_post_type_archive_link( (string) get_query_var( 'post_type' ) );
			return $link ? array( Router::localize_url( $link, $lang ), true ) : array( $home, false );
		}
		if ( is_search() ) {
			return array( add_query_arg( 's', rawurlencode( get_search_query( false ) ), $home ), true );
		}
		return array( $home, false );
	}

	private static function is_public( int $post_id ): bool {
		$status = get_post_status( $post_id );
		return 'publish' === $status || ( $status && current_user_can( 'read_post', $post_id ) && is_preview() );
	}

	/**
	 * HTML simples: <ul> com um link por idioma, lang e hreflang, aria-current no atual.
	 *
	 * @param array $args class (classe do <ul>), show ('name' ou 'slug'), hide_current (bool),
	 *                    hide_missing (esconde idiomas sem tradução da página).
	 */
	public static function render( array $args = array() ): string {
		$args = wp_parse_args(
			$args,
			array(
				'class'        => 'wpsl-language-switcher',
				'show'         => 'name',
				'hide_current' => false,
				'hide_missing' => false,
			)
		);
		if ( ! Settings::is_multilingual() ) {
			return '';
		}
		$items = '';
		foreach ( self::links() as $link ) {
			if ( ( $args['hide_current'] && $link['current'] ) || ( $args['hide_missing'] && ! $link['has_translation'] ) ) {
				continue;
			}
			$label  = 'slug' === $args['show'] ? strtoupper( $link['slug'] ) : $link['name'];
			$items .= sprintf(
				'<li class="%1$s"><a href="%2$s" lang="%3$s" hreflang="%3$s"%4$s>%5$s</a></li>',
				esc_attr( 'wpsl-language-switcher__item' . ( $link['current'] ? ' is-current' : '' ) ),
				esc_url( $link['url'] ),
				esc_attr( $link['hreflang'] ),
				$link['current'] ? ' aria-current="true"' : '',
				esc_html( $label )
			);
		}
		return sprintf( '<ul class="%s">%s</ul>', esc_attr( (string) $args['class'] ), $items );
	}

	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'class'        => 'wpsl-language-switcher',
				'show'         => 'name',
				'hide_current' => '0',
				'hide_missing' => '0',
			),
			$atts,
			'wpsl_language_switcher'
		);
		$atts['hide_current'] = '1' === (string) $atts['hide_current'];
		$atts['hide_missing'] = '1' === (string) $atts['hide_missing'];
		return self::render( $atts );
	}
}
