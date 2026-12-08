<?php
/**
 * Menus por idioma.
 *
 * Cada localização registrada pelo tema (primary, footer…) ganha uma cópia por idioma extra
 * ("Menu principal (English)", localização primary___en). No site, em inglês, wp_nav_menu e
 * has_nav_menu usam a cópia quando ela tem menu atribuído; o tema não muda nada.
 *
 * Sem menu próprio no idioma, o menu principal é usado e cada item que aponta para página,
 * post ou termo vira o link (e o título, se não foi personalizado) da tradução.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

defined( 'ABSPATH' ) || exit;

/**
 * Localizações de menu por idioma.
 */
final class Menus {

	public const SEPARATOR = '___';

	public static function boot(): void {
		add_action( 'after_setup_theme', array( __CLASS__, 'register_locations' ), 1000 );
		add_filter( 'theme_mod_nav_menu_locations', array( __CLASS__, 'filter_locations' ) );
		add_filter( 'wp_get_nav_menu_items', array( __CLASS__, 'translate_items' ), 20 );
	}

	/**
	 * Nome da localização no idioma.
	 */
	public static function location( string $base, string $lang ): string {
		return $lang === Settings::default_language() ? $base : $base . self::SEPARATOR . $lang;
	}

	public static function register_locations(): void {
		if ( ! Settings::is_multilingual() ) {
			return;
		}
		$extra = array();
		foreach ( get_registered_nav_menus() as $location => $label ) {
			if ( str_contains( (string) $location, self::SEPARATOR ) ) {
				continue;
			}
			foreach ( Settings::languages() as $slug => $language ) {
				if ( $slug !== Settings::default_language() ) {
					$extra[ self::location( (string) $location, $slug ) ] = sprintf( '%s (%s)', $label, $language['name'] );
				}
			}
		}
		if ( $extra ) {
			register_nav_menus( $extra );
		}
	}

	/**
	 * No site, a localização base aponta para o menu do idioma atual, quando houver.
	 */
	public static function filter_locations( $locations ) {
		if ( ! is_array( $locations ) || ! Router::is_frontend() ) {
			return $locations;
		}
		$lang = Router::current();
		if ( $lang === Settings::default_language() ) {
			return $locations;
		}
		foreach ( $locations as $location => $menu_id ) {
			if ( str_contains( (string) $location, self::SEPARATOR ) ) {
				continue;
			}
			$translated = $locations[ self::location( (string) $location, $lang ) ] ?? 0;
			if ( $translated ) {
				$locations[ $location ] = $translated;
			}
		}
		return $locations;
	}

	/**
	 * Itens que apontam para conteúdo de outro idioma passam a apontar para a tradução.
	 * Itens de um menu já traduzido não mudam (a tradução de um post em inglês é ele mesmo).
	 */
	public static function translate_items( $items ) {
		if ( ! is_array( $items ) || ! Router::is_frontend() ) {
			return $items;
		}
		$lang = Router::current();
		foreach ( $items as $item ) {
			if ( 'post_type' === $item->type && Settings::is_translatable_post_type( (string) $item->object ) ) {
				$translation = Content::get_public_translation( (int) $item->object_id, $lang );
				if ( $translation && $translation !== (int) $item->object_id ) {
					$custom          = '' !== trim( (string) $item->post_title );
					$item->object_id = (string) $translation;
					$item->url       = (string) get_permalink( $translation );
					if ( ! $custom ) {
						$item->title = get_the_title( $translation );
					}
				}
			} elseif ( 'taxonomy' === $item->type && Settings::is_translatable_taxonomy( (string) $item->object ) ) {
				$translation = Content::get_term_translation( (int) $item->object_id, $lang );
				if ( $translation && $translation !== (int) $item->object_id ) {
					$term            = get_term( $translation );
					$link            = get_term_link( $translation );
					$item->object_id = (string) $translation;
					if ( ! is_wp_error( $link ) ) {
						$item->url = $link;
					}
					if ( '' === trim( (string) $item->post_title ) && $term && ! is_wp_error( $term ) ) {
						$item->title = $term->name;
					}
				}
			} elseif ( 'custom' === $item->type ) {
				// Link para a home do site vira a home do idioma.
				$home = untrailingslashit( Router::home_url_for( Settings::default_language() ) );
				if ( untrailingslashit( (string) $item->url ) === $home ) {
					$item->url = Router::home_url_for( $lang );
				}
			}
		}
		return $items;
	}
}
