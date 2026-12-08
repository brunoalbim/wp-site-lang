<?php
/**
 * SEO entre idiomas: hreflang, x-default e og:locale:alternate.
 *
 * Título, descrição, canonical, og:locale e sitemap ficam com o plugin de SEO (Rank Math é o
 * padrão): como cada tradução é um post próprio, o Rank Math já lê o SEO de cada idioma, usa o
 * link com prefixo no canonical e no sitemap e o locale do idioma no og:locale. Este módulo
 * acrescenta só o que o plugin de SEO não sabe: quais URLs são a mesma página em outro idioma.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

defined( 'ABSPATH' ) || exit;

/**
 * Metadados de idioma no <head>.
 */
final class Seo {

	public static function boot(): void {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 2 );
		add_action( 'plugins_loaded', array( __CLASS__, 'rank_math' ), 1 );
	}

	/**
	 * Rank Math: nome do site, da organização, títulos fixos e rótulos do breadcrumb
	 * entram em Configurações › Idiomas › Textos traduzidos.
	 */
	public static function rank_math(): void {
		if ( ! defined( 'RANK_MATH_VERSION' ) ) {
			return;
		}
		Strings::register(
			'rank-math-options-titles',
			array(
				'website_name'           => 'Nome do site',
				'website_alternate_name' => 'Nome alternativo do site',
				'knowledgegraph_name'    => 'Nome da organização ou pessoa',
				'homepage_title'         => 'Título da página inicial (posts)',
				'homepage_description'   => array( 'label' => 'Descrição da página inicial (posts)', 'type' => 'textarea' ),
				'search_title'           => 'Título da busca',
				'404_title'              => 'Título da página 404',
			),
			'Rank Math › Títulos e metas'
		);
		Strings::register(
			'rank-math-options-general',
			array(
				'breadcrumbs_home_label'     => 'Breadcrumb: início',
				'breadcrumbs_archive_format' => 'Breadcrumb: arquivo',
				'breadcrumbs_search_format'  => 'Breadcrumb: busca',
				'breadcrumbs_404_label'      => 'Breadcrumb: 404',
			),
			'Rank Math › Breadcrumbs'
		);
		add_action( 'init', array( __CLASS__, 'rank_math_reset' ), 1 );
	}

	/**
	 * O Rank Math guarda as opções em cache antes do idioma ser aplicado; recarrega no idioma
	 * da página (o mesmo que ele faz para o WPML).
	 */
	public static function rank_math_reset(): void {
		if ( ! Router::is_frontend() || Router::current() === Settings::default_language() || ! function_exists( 'rank_math' ) ) {
			return;
		}
		$settings = rank_math()->settings ?? null;
		if ( is_object( $settings ) && method_exists( $settings, 'reset' ) ) {
			$settings->reset();
		}
	}

	/**
	 * Alternativas publicadas da página atual.
	 *
	 * @return array<string, array{hreflang:string, locale:string, url:string}> Por slug do idioma.
	 */
	public static function alternates(): array {
		if ( ! Settings::is_multilingual() || is_404() || is_search() || is_feed() || is_preview() ) {
			return array();
		}
		$out = array();
		foreach ( Switcher::links() as $link ) {
			if ( $link['has_translation'] ) {
				$out[ $link['slug'] ] = array(
					'hreflang' => $link['hreflang'],
					'locale'   => $link['locale'],
					'url'      => $link['url'],
				);
			}
		}
		// Só faz sentido com pelo menos uma outra versão além da atual.
		return count( $out ) > 1 ? $out : array();
	}

	public static function head(): void {
		$alternates = self::alternates();
		if ( ! $alternates ) {
			return;
		}
		/**
		 * Desliga a saída de hreflang (por exemplo, se outro plugin já imprime).
		 *
		 * @param bool $print
		 */
		if ( ! apply_filters( 'wpsl_print_hreflang', true ) ) {
			return;
		}
		echo "\n<!-- WP Site Lang -->\n";
		foreach ( $alternates as $alternate ) {
			printf( '<link rel="alternate" hreflang="%s" href="%s" />' . "\n", esc_attr( $alternate['hreflang'] ), esc_url( $alternate['url'] ) );
		}
		$default = $alternates[ Settings::default_language() ] ?? null;
		if ( $default ) {
			printf( '<link rel="alternate" hreflang="x-default" href="%s" />' . "\n", esc_url( $default['url'] ) );
		}
		foreach ( $alternates as $slug => $alternate ) {
			if ( $slug !== Router::current() ) {
				printf( '<meta property="og:locale:alternate" content="%s" />' . "\n", esc_attr( $alternate['locale'] ) );
			}
		}
		echo "<!-- /WP Site Lang -->\n";
	}
}
