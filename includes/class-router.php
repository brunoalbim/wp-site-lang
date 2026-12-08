<?php
/**
 * Idioma atual, URLs com prefixo e filtro das consultas no site.
 *
 * - O idioma principal não tem prefixo (/sobre/); os demais têm (/en/about/).
 * - O prefixo é retirado do REQUEST_URI só enquanto o WordPress interpreta a URL e depois
 *   é devolvido, então as regras de reescrita não mudam e não há flush ao criar idiomas.
 * - O locale do WordPress segue o idioma da URL: os .mo/.l10n.php do tema carregam sozinhos.
 * - Links de posts e termos usam o idioma do objeto; os demais links do site (home_url)
 *   usam o idioma atual.
 * - No site, as listagens mostram só o idioma atual: posts e termos de outros idiomas saem
 *   das consultas (NOT IN), e o que não tem idioma conta como principal.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

use WP_Post;
use WP_Query;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Roteamento por idioma.
 */
final class Router {

	private static ?string $current          = null;
	private static bool $from_url            = false;
	private static bool $explicit_default    = false;
	private static bool $ajax_lang           = false;
	private static ?string $original_uri     = null;
	private static ?string $stripped_uri     = null;
	private static bool $raw                 = false;

	public static function boot(): void {
		self::detect();

		add_filter( 'locale', array( __CLASS__, 'filter_locale' ), 1 );
		add_filter( 'do_parse_request', array( __CLASS__, 'before_parse' ), 1 );
		add_action( 'parse_request', array( __CLASS__, 'after_parse' ), 0 );
		add_filter( 'request', array( __CLASS__, 'resolve_request' ), 20 );
		add_action( 'wp', array( __CLASS__, 'detect_from_object' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_language' ), 0 );

		add_filter( 'home_url', array( __CLASS__, 'filter_home_url' ), 10, 2 );
		add_filter( 'post_link', array( __CLASS__, 'post_link' ), 20, 2 );
		add_filter( 'post_type_link', array( __CLASS__, 'post_link' ), 20, 2 );
		add_filter( 'page_link', array( __CLASS__, 'page_link' ), 20, 2 );
		add_filter( 'term_link', array( __CLASS__, 'term_link' ), 20, 3 );

		foreach ( array( 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy' ) as $option ) {
			add_filter( 'option_' . $option, array( __CLASS__, 'filter_page_option' ) );
		}

		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ), 5 );
		add_filter( 'get_terms_args', array( __CLASS__, 'terms_args' ), 10, 2 );
		add_filter( 'terms_clauses', array( __CLASS__, 'terms_clauses' ), 10, 3 );
		add_filter( 'option_sticky_posts', array( __CLASS__, 'filter_sticky_posts' ) );
		add_filter( 'get_previous_post_where', array( __CLASS__, 'adjacent_where' ), 10, 5 );
		add_filter( 'get_next_post_where', array( __CLASS__, 'adjacent_where' ), 10, 5 );
	}

	/* ---------------------------------------------------------------------
	 * Idioma atual
	 * ------------------------------------------------------------------- */

	/**
	 * Lê o idioma da URL (ou do parâmetro wpsl_lang no admin-ajax) antes de o tema carregar.
	 */
	private static function detect(): void {
		self::$current = Settings::default_language();
		if ( ! Settings::is_multilingual() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( wp_doing_ajax() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe o idioma da resposta.
			$requested = isset( $_REQUEST['wpsl_lang'] ) ? sanitize_key( wp_unslash( $_REQUEST['wpsl_lang'] ) ) : '';
			if ( Settings::exists( $requested ) ) {
				self::$current   = $requested;
				self::$ajax_lang = true;
			}
			return;
		}
		if ( is_admin() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$uri       = (string) wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- só é comparada e devolvida ao WordPress.
		$home_path = (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH );
		[ $lang, $stripped ] = self::split_path( $uri, $home_path, Settings::slugs() );
		if ( null === $lang ) {
			return;
		}
		self::$current      = $lang;
		self::$from_url     = true;
		self::$original_uri = $uri;
		self::$stripped_uri = $stripped;
		if ( $lang === Settings::default_language() ) {
			self::$explicit_default = true;
		}
	}

	public static function current(): string {
		return self::$current ?? Settings::default_language();
	}

	/**
	 * Troca o idioma atual (e o locale) no meio da requisição. Devolve o anterior.
	 */
	public static function switch_to( string $lang ): string {
		$previous = self::current();
		if ( Settings::exists( $lang ) && $lang !== $previous ) {
			self::$current = $lang;
			switch_to_locale( Settings::language( $lang )['locale'] );
		}
		return $previous;
	}

	/**
	 * A requisição é uma página do site (e não admin, REST, cron ou WP-CLI)?
	 * Só nela o idioma atual muda links, opções e consultas.
	 */
	public static function is_frontend(): bool {
		if ( ! Settings::is_multilingual() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || wp_doing_cron() ) {
			return false;
		}
		if ( wp_doing_ajax() ) {
			return self::$ajax_lang;
		}
		return ! is_admin();
	}

	public static function filter_locale( $locale ) {
		if ( self::$current && self::is_frontend() ) {
			$language = Settings::language( self::$current );
			if ( $language ) {
				return $language['locale'];
			}
		}
		return $locale;
	}

	/**
	 * Separa o prefixo de idioma do caminho. Função pura.
	 *
	 * split_path( '/en/about/?a=1', '', ['pt','en'] ) => ['en', '/about/?a=1']
	 * split_path( '/site/en', '/site', ['pt','en'] )   => ['en', '/site/']
	 *
	 * @return array{0: ?string, 1: string}
	 */
	public static function split_path( string $uri, string $home_path, array $slugs ): array {
		$home_path = rtrim( $home_path, '/' );
		if ( '' !== $home_path && 0 !== strncasecmp( $uri, $home_path, strlen( $home_path ) ) ) {
			return array( null, $uri );
		}
		$rest = substr( $uri, strlen( $home_path ) );
		if ( ! preg_match( '#^/([a-z0-9-]{2,10})(?=[/?\#]|$)(.*)$#is', $rest, $match ) ) {
			return array( null, $uri );
		}
		$slug = strtolower( $match[1] );
		if ( ! in_array( $slug, $slugs, true ) ) {
			return array( null, $uri );
		}
		$tail = $match[2];
		if ( '' === $tail || '/' !== $tail[0] ) {
			$tail = '/' . $tail;
		}
		return array( $slug, $home_path . $tail );
	}

	/**
	 * Põe (ou tira) o prefixo de idioma numa URL do site. Função pura e idempotente:
	 * um prefixo existente é trocado; o idioma principal fica sem prefixo.
	 */
	public static function prefix_url( string $url, string $home, ?string $lang, string $default, array $slugs ): string {
		$home_ns = (string) preg_replace( '#^https?:#i', '', rtrim( $home, '/' ) );
		$url_ns  = (string) preg_replace( '#^https?:#i', '', $url );
		if ( '' === $home_ns || 0 !== strncasecmp( $url_ns, $home_ns, strlen( $home_ns ) ) ) {
			return $url;
		}
		$scheme = substr( $url, 0, strlen( $url ) - strlen( $url_ns ) );
		$base   = substr( $url_ns, 0, strlen( $home_ns ) );
		$rest   = substr( $url_ns, strlen( $home_ns ) );
		if ( '' !== $rest && ! in_array( $rest[0], array( '/', '?', '#' ), true ) ) {
			return $url; // Outro host com o mesmo começo (exemplo.com x exemplo.com.br).
		}
		if ( preg_match( '#^/([a-z0-9-]+)(?=[/?\#]|$)#', $rest, $match ) && in_array( $match[1], $slugs, true ) ) {
			$rest = substr( $rest, strlen( $match[0] ) );
			if ( '' === $rest || '/' !== $rest[0] ) {
				$rest = '/' . $rest;
			}
		}
		if ( null !== $lang && $lang !== $default ) {
			if ( '' === $rest || '/' === $rest ) {
				$rest = '/' . $lang . '/';
			} elseif ( '/' !== $rest[0] ) {
				$rest = '/' . $lang . '/' . $rest;
			} else {
				$rest = '/' . $lang . $rest;
			}
		}
		return $scheme . $base . $rest;
	}

	/**
	 * URL com o prefixo do idioma.
	 */
	public static function localize_url( string $url, string $lang ): string {
		return self::prefix_url( $url, (string) get_option( 'home' ), $lang, Settings::default_language(), Settings::slugs() );
	}

	/**
	 * Página inicial do idioma.
	 */
	public static function home_url_for( string $lang ): string {
		self::$raw = true;
		$home      = home_url( '/' );
		self::$raw = false;
		return self::localize_url( $home, $lang );
	}

	/**
	 * Valor de uma option sem a troca pela tradução.
	 */
	public static function raw_option( string $name ) {
		self::$raw = true;
		$value     = get_option( $name );
		self::$raw = false;
		return $value;
	}

	/* ---------------------------------------------------------------------
	 * Interpretação da URL
	 * ------------------------------------------------------------------- */

	public static function before_parse( $parse ) {
		if ( null !== self::$stripped_uri ) {
			$_SERVER['REQUEST_URI'] = self::$stripped_uri;
		}
		return $parse;
	}

	public static function after_parse(): void {
		if ( null !== self::$original_uri ) {
			$_SERVER['REQUEST_URI'] = self::$original_uri;
		}
	}

	/**
	 * Mesmo slug em idiomas diferentes (/contato/ e /en/contato/): escolhe o do idioma atual.
	 */
	public static function resolve_request( array $query_vars ): array {
		if ( ! self::is_frontend() ) {
			return $query_vars;
		}
		$lang = self::current();

		if ( ! empty( $query_vars['pagename'] ) && Settings::is_translatable_post_type( 'page' ) ) {
			$ids = Content::find_all_by_path( (string) $query_vars['pagename'], 'page' );
			if ( count( $ids ) > 1 ) {
				$query_vars['page_id'] = Content::pick_language( $ids, $lang );
				unset( $query_vars['pagename'] );
			}
		}

		$post_type = $query_vars['post_type'] ?? 'post';
		if ( is_string( $post_type ) && Settings::is_translatable_post_type( $post_type ) && 'page' !== $post_type ) {
			$object = get_post_type_object( $post_type );
			$var    = $object && $object->query_var ? (string) $object->query_var : '';
			$slug   = '' !== $var && ! empty( $query_vars[ $var ] ) ? (string) $query_vars[ $var ] : (string) ( $query_vars['name'] ?? '' );
			if ( '' !== $slug ) {
				$ids = Content::find_all_by_path( $slug, $post_type );
				if ( count( $ids ) > 1 ) {
					$query_vars['p']         = Content::pick_language( $ids, $lang );
					$query_vars['post_type'] = $post_type;
					unset( $query_vars['name'] );
					if ( '' !== $var ) {
						unset( $query_vars[ $var ] );
					}
				}
			}
		}

		foreach ( Settings::taxonomies() as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			$var    = $object && $object->query_var ? (string) $object->query_var : '';
			if ( 'category' === $taxonomy ) {
				$var = 'category_name';
			}
			if ( '' === $var || empty( $query_vars[ $var ] ) || ! is_string( $query_vars[ $var ] ) || str_contains( $query_vars[ $var ], ',' ) ) {
				continue;
			}
			$parts = explode( '/', trim( $query_vars[ $var ], '/' ) );
			$terms = Content::terms_by_slug( $taxonomy, (string) end( $parts ) );
			// Mais de um idioma com o slug, ou só outro idioma (/en/category/noticias/): o termo
			// vira objeto da página e redirect_language leva ao link certo, em vez de 404.
			if ( count( $terms ) > 1 || ( 1 === count( $terms ) && Content::get_term_language( $terms[0] ) !== $lang ) ) {
				$term = Content::pick_term_language( $terms, $lang );
				unset( $query_vars[ $var ] );
				$query_vars['tax_query'] = array(
					array(
						'taxonomy'         => $taxonomy,
						'field'            => 'term_id',
						'terms'            => array( $term->term_id ),
						'include_children' => true,
					),
				);
			}
		}

		return $query_vars;
	}

	/**
	 * Idioma do objeto da página (post ou termo traduzível), ou null.
	 */
	private static function object_language(): ?string {
		$object = get_queried_object();
		if ( $object instanceof WP_Post && Settings::is_translatable_post_type( $object->post_type ) ) {
			return Content::get_language( $object );
		}
		if ( $object instanceof WP_Term && Settings::is_translatable_taxonomy( $object->taxonomy ) ) {
			return Content::get_term_language( $object );
		}
		return null;
	}

	/**
	 * Prévia de um rascunho em outro idioma (?p=12&preview=true): o idioma vem do objeto.
	 */
	public static function detect_from_object(): void {
		if ( ! is_preview() || ! self::is_frontend() ) {
			return;
		}
		$lang = self::object_language();
		if ( $lang && $lang !== self::current() ) {
			self::switch_to( $lang );
		}
	}

	/**
	 * Uma URL por conteúdo:
	 * - /pt/sobre/ vira /sobre/ (o idioma principal não usa prefixo);
	 * - conteúdo aberto com o prefixo de outro idioma (/en/sobre/, /about/) vai para o próprio link.
	 */
	public static function redirect_language(): void {
		if ( ! self::is_frontend() || is_preview() || is_404() ) {
			return;
		}
		$lang = self::object_language();
		if ( $lang && $lang !== self::current() ) {
			$object = get_queried_object();
			$target = $object instanceof WP_Post ? get_permalink( $object ) : get_term_link( $object );
			if ( $target && ! is_wp_error( $target ) ) {
				wp_safe_redirect( $target, 301 );
				exit;
			}
		}
		if ( ! self::$explicit_default || null === self::$original_uri ) {
			return;
		}
		// Origem do home_url (não do HTTP_HOST): com outro host, prefix_url não reconheceria a URL.
		self::$raw = true;
		$home      = (string) home_url( '/' );
		self::$raw = false;
		$parts     = wp_parse_url( $home );
		$origin    = ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		wp_safe_redirect( self::localize_url( $origin . self::$original_uri, Settings::default_language() ), 301 );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Links
	 * ------------------------------------------------------------------- */

	/**
	 * Links gerados pelo site (home, busca, feed, paginação, arquivos) seguem o idioma atual.
	 * Ficam de fora a REST API, wp-admin, wp-login, arquivos (.xml, .txt, .php) e sitemaps.
	 */
	public static function filter_home_url( $url, $path = '' ) {
		if ( self::$raw || ! self::is_frontend() || self::current() === Settings::default_language() || ! self::is_routable_path( (string) $path ) ) {
			return $url;
		}
		return self::localize_url( (string) $url, self::current() );
	}

	public static function is_routable_path( string $path ): bool {
		$path = ltrim( $path, '/' );
		if ( '' === $path || '?' === $path[0] || '#' === $path[0] ) {
			return true;
		}
		$first = (string) strtok( $path, '/?#' );
		if ( str_starts_with( $first, 'wp-' ) || str_contains( $first, '.' ) ) {
			return false;
		}
		return ! function_exists( 'rest_get_url_prefix' ) || rest_get_url_prefix() !== $first;
	}

	public static function post_link( $link, $post ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post || ! Settings::is_multilingual() ) {
			return $link;
		}
		if ( ! Settings::is_translatable_post_type( $post->post_type ) ) {
			return self::localize_url( (string) $link, Settings::default_language() );
		}
		return self::localize_url( (string) $link, Content::get_language( $post ) );
	}

	public static function page_link( $link, $post_id ) {
		if ( ! Settings::is_multilingual() ) {
			return $link;
		}
		$post_id = (int) $post_id;
		$lang    = Settings::is_translatable_post_type( 'page' ) ? Content::get_language( $post_id ) : Settings::default_language();
		$front   = (int) self::raw_option( 'page_on_front' );
		if ( $front && 'page' === get_option( 'show_on_front' ) && in_array( $post_id, Content::get_translations( $front ), true ) ) {
			return self::home_url_for( $lang );
		}
		return self::localize_url( (string) $link, $lang );
	}

	public static function term_link( $url, $term, $taxonomy ) {
		if ( ! Settings::is_multilingual() || ! Settings::is_translatable_taxonomy( (string) $taxonomy ) ) {
			return $url;
		}
		return self::localize_url( (string) $url, Content::get_term_language( $term ) );
	}

	/**
	 * Página inicial, página de posts e Política de Privacidade: a tradução no idioma atual.
	 */
	public static function filter_page_option( $value ) {
		if ( self::$raw || ! $value || ! self::is_frontend() ) {
			return $value;
		}
		return Content::get_public_translation( (int) $value, self::current() ) ?: $value;
	}

	/* ---------------------------------------------------------------------
	 * Consultas
	 * ------------------------------------------------------------------- */

	/**
	 * Posts de outros idiomas saem das listagens. 'wpsl_lang' => 'en' força um idioma
	 * em qualquer contexto; 'wpsl_lang' => 'all' desliga o filtro.
	 */
	public static function filter_query( WP_Query $query ): void {
		if ( ! Settings::is_multilingual() ) {
			return;
		}
		$lang = $query->get( 'wpsl_lang' );
		if ( 'all' === $lang ) {
			return;
		}
		if ( ! is_string( $lang ) || ! Settings::exists( $lang ) ) {
			if ( ! self::is_frontend() || $query->get( 'sitemap' ) || self::is_sitemap() ) {
				return;
			}
			$lang = self::current();
		}
		// Um post pelo ID ou slug, ou uma lista explícita de IDs, não é filtrado.
		// A página de posts tem page_id, mas lista posts: essa é filtrada.
		if ( $query->is_singular() || $query->get( 'post__in' ) ) {
			return;
		}
		$post_type = $query->get( 'post_type' );
		if ( $post_type && 'any' !== $post_type && ! array_intersect( (array) $post_type, Settings::post_types() ) ) {
			return;
		}
		$exclude = Content::language_tt_ids();
		unset( $exclude[ $lang ] );
		if ( ! $exclude ) {
			return;
		}
		$clause    = array(
			'taxonomy' => Content::TAXONOMY,
			'field'    => 'term_taxonomy_id',
			'terms'    => array_values( $exclude ),
			'operator' => 'NOT IN',
		);
		$tax_query = $query->get( 'tax_query' );
		$query->set( 'tax_query', $tax_query ? array( 'relation' => 'AND', $tax_query, $clause ) : array( $clause ) );
	}

	/**
	 * Sitemap do WordPress ou do Rank Math: lista todos os idiomas.
	 */
	public static function is_sitemap(): bool {
		global $wp_query;
		return $wp_query instanceof WP_Query && ( $wp_query->get( 'sitemap' ) || $wp_query->get( 'sitemap_n' ) );
	}

	/**
	 * No site, get_terms() recebe o idioma atual (também separa o cache por idioma).
	 */
	public static function terms_args( $args, $taxonomies ) {
		// 'id=>parent' monta o cache {tax}_children, que vale para todos os idiomas.
		if ( isset( $args['wpsl_lang'] ) || ! empty( $args['object_ids'] ) || ! empty( $args['include'] ) || 'id=>parent' === ( $args['fields'] ?? '' ) ) {
			return $args;
		}
		if ( ! array_intersect( (array) $taxonomies, Settings::taxonomies() ) ) {
			return $args;
		}
		// Inserindo um termo num idioma: as buscas de nome e slug repetidos do wp_insert_term
		// olham só esse idioma (Marketing em pt e Marketing em en convivem), em qualquer contexto.
		$inserting = Content::inserting();
		if ( null !== $inserting ) {
			$args['wpsl_lang'] = $inserting;
			return $args;
		}
		if ( self::is_frontend() && ! self::is_sitemap() ) {
			$args['wpsl_lang'] = self::current();
		}
		return $args;
	}

	public static function terms_clauses( $clauses, $taxonomies, $args ) {
		$lang = $args['wpsl_lang'] ?? null;
		if ( ! is_string( $lang ) || ! Settings::exists( $lang ) || ! array_intersect( (array) $taxonomies, Settings::taxonomies() ) ) {
			return $clauses;
		}
		if ( ! Settings::is_multilingual() ) {
			return $clauses;
		}
		global $wpdb;
		// Principal: tudo, menos os termos de outro idioma (inclusive removido). Outro idioma:
		// só os marcados com ele (termo sem idioma conta como principal).
		$clauses['where'] .= $lang === Settings::default_language()
			? $wpdb->prepare( " AND t.term_id NOT IN (SELECT wpsl_tm.term_id FROM {$wpdb->termmeta} wpsl_tm WHERE wpsl_tm.meta_key = %s AND wpsl_tm.meta_value != %s)", Content::TERM_META, $lang )
			: $wpdb->prepare( " AND t.term_id IN (SELECT wpsl_tm.term_id FROM {$wpdb->termmeta} wpsl_tm WHERE wpsl_tm.meta_key = %s AND wpsl_tm.meta_value = %s)", Content::TERM_META, $lang );
		return $clauses;
	}

	/**
	 * Posts fixos: só os do idioma atual. O core busca os fixos com post__in, que o
	 * filter_query não filtra, então a lista é filtrada na própria option.
	 */
	public static function filter_sticky_posts( $value ) {
		if ( self::$raw || ! is_array( $value ) || ! $value || ! self::is_frontend() || ! Settings::is_multilingual() ) {
			return $value;
		}
		$lang = self::current();
		return array_values( array_filter( $value, static fn( $id ) => Content::get_language( (int) $id ) === $lang ) );
	}

	/**
	 * Post anterior e próximo no mesmo idioma do post.
	 */
	public static function adjacent_where( $where, $in_same_term = false, $excluded = '', $taxonomy = '', $post = null ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post || ! Settings::is_multilingual() || ! Settings::is_translatable_post_type( $post->post_type ) ) {
			return $where;
		}
		$exclude = Content::language_tt_ids();
		unset( $exclude[ Content::get_language( $post ) ] );
		if ( ! $exclude ) {
			return $where;
		}
		global $wpdb;
		$in = implode( ',', array_fill( 0, count( $exclude ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in só tem placeholders.
		return $where . $wpdb->prepare( " AND p.ID NOT IN (SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ($in))", array_values( $exclude ) );
	}
}
