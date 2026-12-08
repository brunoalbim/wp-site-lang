<?php
/**
 * Idiomas do site e conteúdos traduzíveis.
 *
 * Tudo fica na option wpsl_settings:
 * - languages: lista ordenada de idiomas (slug da URL, locale do WordPress, nome e hreflang);
 * - default: slug do idioma principal, servido sem prefixo na URL;
 * - excluded_post_types / excluded_taxonomies: tipos públicos que NÃO são traduzidos.
 *
 * Os tipos traduzíveis são calculados: todo tipo de conteúdo público (ou com tela no painel)
 * e toda taxonomia pública desses tipos, menos os excluídos. Um CPT novo do tema entra sozinho.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

defined( 'ABSPATH' ) || exit;

/**
 * Leitura, validação e gravação das configurações.
 */
final class Settings {

	public const OPTION = 'wpsl_settings';

	/** Locales conhecidos para sugerir nome e hreflang. Outros funcionam do mesmo jeito. */
	public const KNOWN = array(
		'pt_BR' => array( 'pt', 'Português', 'pt-BR' ),
		'pt_PT' => array( 'pt', 'Português (Portugal)', 'pt-PT' ),
		'en_US' => array( 'en', 'English', 'en' ),
		'en_GB' => array( 'en', 'English (UK)', 'en-GB' ),
		'es_ES' => array( 'es', 'Español', 'es' ),
		'fr_FR' => array( 'fr', 'Français', 'fr' ),
		'de_DE' => array( 'de', 'Deutsch', 'de' ),
		'it_IT' => array( 'it', 'Italiano', 'it' ),
		'ja'    => array( 'ja', '日本語', 'ja' ),
		'zh_CN' => array( 'zh', '中文', 'zh-CN' ),
	);

	/** Tipos internos que nunca são traduzidos. */
	private const INTERNAL_POST_TYPES = array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face' );

	private const INTERNAL_TAXONOMIES = array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'wp_pattern_category', Content::TAXONOMY );

	/** @var array|null Cache da requisição. */
	private static ?array $cache = null;

	public static function boot(): void {
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Configuração inicial: o idioma do site como principal e inglês como segundo.
	 */
	public static function defaults( string $site_locale = 'pt_BR' ): array {
		$main = self::language_from_locale( $site_locale );
		$list = array( $main );
		if ( 'en' !== $main['slug'] ) {
			$list[] = self::language_from_locale( 'en_US' );
		}
		return array(
			'default'             => $main['slug'],
			'languages'           => $list,
			'excluded_post_types' => array(),
			'excluded_taxonomies' => array(),
		);
	}

	/**
	 * Monta um idioma a partir do locale, com nome e hreflang conhecidos quando existirem.
	 */
	public static function language_from_locale( string $locale, string $slug = '', string $name = '' ): array {
		$known = self::KNOWN[ $locale ] ?? null;
		$base  = strtolower( (string) preg_replace( '/[_-].*$/', '', $locale ) );
		return array(
			'slug'     => '' !== $slug ? $slug : ( $known[0] ?? $base ),
			'locale'   => $locale,
			'name'     => '' !== $name ? $name : ( $known[1] ?? $locale ),
			'hreflang' => $known[2] ?? str_replace( '_', '-', $locale ),
		);
	}

	public static function all(): array {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, null );
			self::$cache = is_array( $saved ) ? self::sanitize( $saved ) : self::defaults( (string) get_option( 'WPLANG' ) ?: 'en_US' );
		}
		return self::$cache;
	}

	public static function save( array $settings ): void {
		update_option( self::OPTION, self::sanitize( $settings ) );
		self::flush();
	}

	/**
	 * Idiomas indexados pelo slug, na ordem cadastrada.
	 *
	 * @return array<string, array{slug:string, locale:string, name:string, hreflang:string}>
	 */
	public static function languages(): array {
		$out = array();
		foreach ( self::all()['languages'] as $language ) {
			$out[ $language['slug'] ] = $language;
		}
		return $out;
	}

	public static function slugs(): array {
		return array_keys( self::languages() );
	}

	public static function default_language(): string {
		return self::all()['default'];
	}

	public static function exists( string $slug ): bool {
		return isset( self::languages()[ $slug ] );
	}

	public static function language( string $slug ): ?array {
		return self::languages()[ $slug ] ?? null;
	}

	/** Há mais de um idioma? Com um só, o plugin não filtra nada no site. */
	public static function is_multilingual(): bool {
		return count( self::languages() ) > 1;
	}

	/**
	 * Tipos de conteúdo traduzíveis (públicos ou com tela no painel, menos os excluídos).
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$types = array();
		foreach ( get_post_types( array(), 'objects' ) as $name => $object ) {
			if ( in_array( $name, self::INTERNAL_POST_TYPES, true ) || ( ! $object->public && ! $object->show_ui ) ) {
				continue;
			}
			$types[] = $name;
		}
		$types = array_values( array_diff( $types, self::all()['excluded_post_types'] ) );
		/**
		 * Tipos de conteúdo traduzíveis.
		 *
		 * @param string[] $types
		 */
		return (array) apply_filters( 'wpsl_post_types', $types );
	}

	public static function is_translatable_post_type( string $post_type ): bool {
		return in_array( $post_type, self::post_types(), true );
	}

	/**
	 * Taxonomias traduzíveis: públicas ou com tela, ligadas a um tipo traduzível, menos as excluídas.
	 *
	 * @return string[]
	 */
	public static function taxonomies(): array {
		$post_types = self::post_types();
		$taxonomies = array();
		foreach ( get_taxonomies( array(), 'objects' ) as $name => $object ) {
			if ( in_array( $name, self::INTERNAL_TAXONOMIES, true ) || ( ! $object->public && ! $object->show_ui ) ) {
				continue;
			}
			if ( array_intersect( (array) $object->object_type, $post_types ) ) {
				$taxonomies[] = $name;
			}
		}
		$taxonomies = array_values( array_diff( $taxonomies, self::all()['excluded_taxonomies'] ) );
		/**
		 * Taxonomias traduzíveis.
		 *
		 * @param string[] $taxonomies
		 */
		return (array) apply_filters( 'wpsl_taxonomies', $taxonomies );
	}

	public static function is_translatable_taxonomy( string $taxonomy ): bool {
		return in_array( $taxonomy, self::taxonomies(), true );
	}

	/**
	 * Tipos que podem ser excluídos no painel (antes da exclusão).
	 */
	public static function candidate_post_types(): array {
		$out = array();
		foreach ( get_post_types( array(), 'objects' ) as $name => $object ) {
			if ( ! in_array( $name, self::INTERNAL_POST_TYPES, true ) && ( $object->public || $object->show_ui ) ) {
				$out[ $name ] = $object->labels->name;
			}
		}
		return $out;
	}

	public static function candidate_taxonomies(): array {
		$out = array();
		foreach ( get_taxonomies( array(), 'objects' ) as $name => $object ) {
			if ( ! in_array( $name, self::INTERNAL_TAXONOMIES, true ) && ( $object->public || $object->show_ui ) ) {
				$out[ $name ] = $object->labels->name;
			}
		}
		return $out;
	}

	/**
	 * Valida e normaliza as configurações. Função pura: não lê nada do banco.
	 *
	 * Regras: slug com 2 ou 3 letras (opcionalmente -região), locale no formato do WordPress,
	 * slugs únicos, ao menos um idioma e o principal precisa existir (senão vira o primeiro).
	 */
	public static function sanitize( $input ): array {
		$input     = is_array( $input ) ? $input : array();
		$languages = array();
		foreach ( (array) ( $input['languages'] ?? array() ) as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$language = self::sanitize_language( $raw );
			if ( $language && ! isset( $languages[ $language['slug'] ] ) ) {
				$languages[ $language['slug'] ] = $language;
			}
		}
		if ( ! $languages ) {
			$fallback                        = self::language_from_locale( 'pt_BR' );
			$languages[ $fallback['slug'] ] = $fallback;
		}

		$default = is_string( $input['default'] ?? null ) ? strtolower( trim( $input['default'] ) ) : '';
		if ( ! isset( $languages[ $default ] ) ) {
			$default = (string) array_key_first( $languages );
		}

		// Idioma principal sempre primeiro: é a ordem do seletor e do x-default.
		$ordered = array( $languages[ $default ] );
		foreach ( $languages as $slug => $language ) {
			if ( $slug !== $default ) {
				$ordered[] = $language;
			}
		}

		return array(
			'default'             => $default,
			'languages'           => $ordered,
			'excluded_post_types' => self::sanitize_keys( $input['excluded_post_types'] ?? array() ),
			'excluded_taxonomies' => self::sanitize_keys( $input['excluded_taxonomies'] ?? array() ),
		);
	}

	/**
	 * Um idioma válido ou null.
	 */
	public static function sanitize_language( array $raw ): ?array {
		$locale = trim( (string) ( $raw['locale'] ?? '' ) );
		if ( ! preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]{2,8})*$/', $locale ) ) {
			return null;
		}
		$slug = strtolower( trim( (string) ( $raw['slug'] ?? '' ) ) );
		if ( '' === $slug ) {
			$slug = self::language_from_locale( $locale )['slug'];
		}
		if ( ! preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,4})?$/', $slug ) ) {
			return null;
		}
		$suggested = self::language_from_locale( $locale, $slug );
		$name      = trim( wp_strip_all_tags( (string) ( $raw['name'] ?? '' ) ) );
		$hreflang  = trim( (string) ( $raw['hreflang'] ?? '' ) );
		if ( ! preg_match( '/^[a-z]{2,3}(-[A-Za-z0-9]{2,4})?$/', $hreflang ) ) {
			$hreflang = $suggested['hreflang'];
		}
		return array(
			'slug'     => $slug,
			'locale'   => $locale,
			'name'     => '' !== $name ? $name : $suggested['name'],
			'hreflang' => $hreflang,
		);
	}

	/**
	 * Erros dos idiomas enviados pelo painel, para avisar em vez de descartar a linha.
	 * Função pura. Linhas sem locale (a linha "novo idioma" vazia) são ignoradas.
	 *
	 * @param array<int, array> $rows Linhas com slug, locale, name e hreflang.
	 * @return string[] Mensagens, vazio quando está tudo certo.
	 */
	public static function language_errors( array $rows ): array {
		$errors = array();
		$seen   = array();
		foreach ( $rows as $raw ) {
			$locale = trim( (string) ( $raw['locale'] ?? '' ) );
			if ( '' === $locale ) {
				continue;
			}
			$slug     = strtolower( trim( (string) ( $raw['slug'] ?? '' ) ) );
			$hreflang = trim( (string) ( $raw['hreflang'] ?? '' ) );
			if ( ! preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]{2,8})*$/', $locale ) ) {
				/* translators: %s: locale digitado */
				$errors[] = sprintf( __( 'Locale "%s" inválido. Escolha o idioma na lista (ex.: pt_BR, en_US, es_ES).', 'wp-site-lang' ), $locale );
				continue;
			}
			if ( '' === $slug ) {
				$slug = self::language_from_locale( $locale )['slug'];
			}
			if ( ! preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,4})?$/', $slug ) ) {
				/* translators: %s: prefixo digitado */
				$errors[] = sprintf( __( 'Prefixo "%s" inválido. Use 2 ou 3 letras minúsculas, com região opcional depois de hífen (ex.: en, es, pt-pt).', 'wp-site-lang' ), $slug );
			} elseif ( isset( $seen[ $slug ] ) ) {
				/* translators: %s: prefixo */
				$errors[] = sprintf( __( 'O prefixo "%s" está em mais de um idioma. Cada idioma precisa de um prefixo próprio.', 'wp-site-lang' ), $slug );
			}
			$seen[ $slug ] = true;
			if ( '' !== $hreflang && ! preg_match( '/^[a-z]{2,3}(-[A-Za-z0-9]{2,4})?$/', $hreflang ) ) {
				/* translators: %s: hreflang digitado */
				$errors[] = sprintf( __( 'hreflang "%s" inválido. Use o código do idioma, com região opcional depois de hífen (ex.: en, pt-BR). Deixe vazio para preencher sozinho.', 'wp-site-lang' ), $hreflang );
			}
		}
		return $errors;
	}

	private static function sanitize_keys( $list ): array {
		$out = array();
		foreach ( (array) $list as $item ) {
			$key = strtolower( (string) preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $item ) );
			if ( '' !== $key ) {
				$out[] = $key;
			}
		}
		return array_values( array_unique( $out ) );
	}
}
