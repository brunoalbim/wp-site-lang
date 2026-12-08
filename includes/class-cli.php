<?php
/**
 * Comandos WP-CLI: wp site-lang <subcomando>.
 *
 * Feitos para agentes de IA: toda saída aceita --format=json e toda escrita devolve IDs.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

use WP_CLI;
use WP_CLI\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Gerencia idiomas, traduções de posts e termos e textos traduzidos.
 *
 * ## EXAMPLES
 *
 *     wp site-lang languages
 *     wp site-lang add-language es_ES
 *     wp site-lang missing en --post_type=page
 *     wp site-lang translate 12 en --title="About us" --slug=about-us --content-file=sobre-en.html --status=publish --seo-title="About | Acme" --seo-description="..."
 *     wp site-lang strings list --format=json
 *     wp site-lang strings set theme_global_options en --field=slogan --value="Quality since 1990"
 */
final class Cli {

	public static function boot(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'site-lang', self::class );
		}
	}

	/**
	 * Lista os idiomas.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json, csv ou yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @subcommand languages
	 */
	public function languages( $args, $assoc ): void {
		$rows = array();
		foreach ( Settings::languages() as $slug => $language ) {
			$rows[] = $language + array( 'default' => $slug === Settings::default_language() ? 'sim' : '' );
		}
		Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'slug', 'locale', 'name', 'hreflang', 'default' ) );
	}

	/**
	 * Cadastra um idioma (e instala o pacote de tradução do core, se faltar).
	 *
	 * ## OPTIONS
	 *
	 * <locale>
	 * : Locale do WordPress (es_ES, fr_FR, en_US…).
	 *
	 * [--slug=<slug>]
	 * : Prefixo da URL. Padrão: as letras do idioma (es).
	 *
	 * [--name=<name>]
	 * : Nome exibido no seletor.
	 *
	 * [--hreflang=<hreflang>]
	 * : Código hreflang (es, en-GB…).
	 *
	 * [--default]
	 * : Torna o idioma principal (sem prefixo na URL).
	 *
	 * @subcommand add-language
	 */
	public function add_language( $args, $assoc ): void {
		$settings  = Settings::all();
		$language  = Settings::sanitize_language(
			array(
				'locale'   => $args[0],
				'slug'     => $assoc['slug'] ?? '',
				'name'     => $assoc['name'] ?? '',
				'hreflang' => $assoc['hreflang'] ?? '',
			)
		);
		if ( ! $language ) {
			WP_CLI::error( 'Locale ou slug inválido.' );
		}
		$settings['languages'] = array_values( array_filter( $settings['languages'], static fn( $item ) => $item['slug'] !== $language['slug'] ) );
		$settings['languages'][] = $language;
		if ( ! empty( $assoc['default'] ) ) {
			$settings['default'] = $language['slug'];
			update_option( Content::NEEDS_ASSIGN, 1, false );
		}
		Settings::save( $settings );
		if ( 'en_US' !== $language['locale'] && ! in_array( $language['locale'], get_available_languages(), true ) ) {
			WP_CLI::runcommand( 'language core install ' . escapeshellarg( $language['locale'] ), array( 'exit_error' => false ) );
		}
		WP_CLI::success( sprintf( 'Idioma %s (%s) cadastrado.', $language['slug'], $language['locale'] ) );
	}

	/**
	 * Remove um idioma (o conteúdo dele continua no banco).
	 *
	 * ## OPTIONS
	 *
	 * <slug>
	 * : Slug do idioma.
	 *
	 * @subcommand remove-language
	 */
	public function remove_language( $args ): void {
		$settings = Settings::all();
		if ( $args[0] === $settings['default'] ) {
			WP_CLI::error( 'Não é possível remover o idioma principal. Defina outro antes com add-language --default.' );
		}
		$settings['languages'] = array_values( array_filter( $settings['languages'], static fn( $item ) => $item['slug'] !== $args[0] ) );
		Settings::save( $settings );
		WP_CLI::success( sprintf( 'Idioma %s removido.', $args[0] ) );
	}

	/**
	 * Mostra o idioma e as traduções de um post.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : ID do post.
	 *
	 * [--format=<format>]
	 * : table ou json.
	 * ---
	 * default: table
	 * ---
	 */
	public function translations( $args, $assoc ): void {
		$id   = (int) $args[0];
		$rows = array();
		foreach ( Content::get_translations( $id ) as $lang => $post_id ) {
			$rows[] = array(
				'lang'   => $lang,
				'id'     => $post_id,
				'title'  => get_the_title( $post_id ),
				'slug'   => get_post_field( 'post_name', $post_id ),
				'status' => get_post_status( $post_id ),
				'url'    => get_permalink( $post_id ),
			);
		}
		Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'lang', 'id', 'title', 'slug', 'status', 'url' ) );
	}

	/**
	 * Lista posts sem tradução no idioma (um por grupo).
	 *
	 * ## OPTIONS
	 *
	 * <lang>
	 * : Slug do idioma.
	 *
	 * [--post_type=<post_type>]
	 * : Só este tipo.
	 *
	 * [--format=<format>]
	 * : table, json, csv ou ids.
	 * ---
	 * default: table
	 * ---
	 */
	public function missing( $args, $assoc ): void {
		$ids    = Content::missing( $args[0], $assoc['post_type'] ?? null, 1000 );
		$format = $assoc['format'] ?? 'table';
		if ( 'ids' === $format ) {
			WP_CLI::line( implode( ' ', $ids ) );
			return;
		}
		$rows = array_map(
			static fn( $id ) => array(
				'id'        => $id,
				'post_type' => get_post_type( $id ),
				'title'     => get_the_title( $id ),
				'status'    => get_post_status( $id ),
				'lang'      => Content::get_language( $id ),
			),
			$ids
		);
		Utils\format_items( $format, $rows, array( 'id', 'post_type', 'title', 'status', 'lang' ) );
	}

	/**
	 * Cria a tradução de um post (copia template, imagem, campos e termos traduzidos).
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : Post de origem.
	 *
	 * <lang>
	 * : Idioma da tradução.
	 *
	 * [--title=<title>]
	 * : Título traduzido.
	 *
	 * [--slug=<slug>]
	 * : Slug traduzido (ex.: about-us).
	 *
	 * [--content-file=<file>]
	 * : Arquivo com o conteúdo traduzido (marcação de blocos). Sem ele, copia o original.
	 *
	 * [--excerpt=<excerpt>]
	 * : Resumo traduzido.
	 *
	 * [--status=<status>]
	 * : draft (padrão), pending, publish ou private.
	 *
	 * [--seo-title=<title>]
	 * : Título SEO (Rank Math).
	 *
	 * [--seo-description=<description>]
	 * : Meta description (Rank Math).
	 *
	 * [--seo-keyword=<keyword>]
	 * : Palavra-chave foco (Rank Math).
	 *
	 * [--porcelain]
	 * : Só o ID criado.
	 */
	public function translate( $args, $assoc ): void {
		$data = self::post_data( $assoc );
		$id   = Content::create_translation( (int) $args[0], $args[1], $data );
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		if ( ! empty( $assoc['porcelain'] ) ) {
			WP_CLI::line( (string) $id );
			return;
		}
		WP_CLI::success( sprintf( 'Tradução %d criada: %s', $id, get_permalink( $id ) ) );
	}

	/**
	 * Atualiza título, slug, conteúdo, status e SEO de um post.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : Post.
	 *
	 * [--title=<title>]
	 * : Título.
	 *
	 * [--slug=<slug>]
	 * : Slug.
	 *
	 * [--content-file=<file>]
	 * : Arquivo com o conteúdo (marcação de blocos).
	 *
	 * [--excerpt=<excerpt>]
	 * : Resumo.
	 *
	 * [--status=<status>]
	 * : draft, pending, publish ou private.
	 *
	 * [--seo-title=<title>]
	 * : Título SEO (Rank Math).
	 *
	 * [--seo-description=<description>]
	 * : Meta description (Rank Math).
	 *
	 * [--seo-keyword=<keyword>]
	 * : Palavra-chave foco (Rank Math).
	 */
	public function update( $args, $assoc ): void {
		$result = Content::update_post( (int) $args[0], self::post_data( $assoc ) );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( sprintf( 'Post %d atualizado: %s', $result, get_permalink( $result ) ) );
	}

	/**
	 * Define o idioma de um post.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : Post.
	 *
	 * <lang>
	 * : Slug do idioma.
	 *
	 * @subcommand set-language
	 */
	public function set_language( $args ): void {
		$result = Content::set_language( (int) $args[0], $args[1] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( sprintf( 'Post %d agora está em %s.', $args[0], $args[1] ) );
	}

	/**
	 * Liga posts existentes como traduções (cada um no idioma que já tem).
	 *
	 * ## OPTIONS
	 *
	 * <post_id>...
	 * : Dois ou mais IDs.
	 */
	public function link( $args ): void {
		$result = Content::link( array_map( 'intval', $args ) );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( 'Ligados: ' . wp_json_encode( $result ) );
	}

	/**
	 * Tira um post do grupo de traduções.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : Post.
	 */
	public function unlink( $args ): void {
		Content::unlink( (int) $args[0] );
		WP_CLI::success( sprintf( 'Post %d desligado do grupo.', $args[0] ) );
	}

	/**
	 * Cria a tradução de um termo (categoria, tag ou taxonomia de CPT).
	 *
	 * ## OPTIONS
	 *
	 * <term_id>
	 * : Termo de origem.
	 *
	 * <lang>
	 * : Idioma.
	 *
	 * --name=<name>
	 * : Nome traduzido.
	 *
	 * [--slug=<slug>]
	 * : Slug traduzido.
	 *
	 * [--description=<description>]
	 * : Descrição traduzida.
	 *
	 * [--porcelain]
	 * : Só o ID criado.
	 *
	 * @subcommand translate-term
	 */
	public function translate_term( $args, $assoc ): void {
		$id = Content::create_term_translation( (int) $args[0], $args[1], array_intersect_key( $assoc, array_flip( array( 'name', 'slug', 'description' ) ) ) );
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		if ( ! empty( $assoc['porcelain'] ) ) {
			WP_CLI::line( (string) $id );
			return;
		}
		WP_CLI::success( sprintf( 'Termo %d criado.', $id ) );
	}

	/**
	 * Liga termos existentes como traduções.
	 *
	 * ## OPTIONS
	 *
	 * <term_id>...
	 * : Dois ou mais IDs.
	 *
	 * @subcommand link-terms
	 */
	public function link_terms( $args ): void {
		$result = Content::link_terms( array_map( 'intval', $args ) );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( 'Ligados: ' . wp_json_encode( $result ) );
	}

	/**
	 * Marca com o idioma principal os posts e termos traduzíveis sem idioma.
	 *
	 * ## OPTIONS
	 *
	 * [--all]
	 * : Também remarca no idioma principal todo post e termo que não está ligado a nenhuma
	 * tradução (corrige conteúdo marcado com o idioma errado, por exemplo quando o plugin foi
	 * ativado antes de o idioma do site ser configurado).
	 *
	 * @subcommand assign-default
	 */
	public function assign_default( $args, $assoc ): void {
		$count = Content::assign_default_language();
		if ( ! empty( $assoc['all'] ) ) {
			$default = Settings::default_language();
			$ids     = get_posts( array( 'post_type' => Settings::post_types(), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'wpsl_lang' => 'all', 'suppress_filters' => false ) );
			foreach ( $ids as $id ) {
				if ( 1 === count( Content::get_translations( (int) $id ) ) && Content::get_language( (int) $id ) !== $default ) {
					Content::set_language( (int) $id, $default );
					++$count;
				}
			}
			$terms = get_terms( array( 'taxonomy' => Settings::taxonomies(), 'hide_empty' => false, 'wpsl_lang' => 'all' ) );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( 1 === count( Content::get_term_translations( $term->term_id ) ) && Content::get_term_language( $term ) !== $default ) {
					Content::set_term_language( $term->term_id, $default );
					++$count;
				}
			}
		}
		WP_CLI::success( sprintf( '%d itens marcados com o idioma principal.', $count ) );
	}

	/**
	 * Textos traduzidos de options (nome do site, Configurações globais…).
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list ou set.
	 * ---
	 * options:
	 *   - list
	 *   - set
	 * ---
	 *
	 * [<option>]
	 * : Option (no set).
	 *
	 * [<lang>]
	 * : Idioma (no set; no list, filtra).
	 *
	 * [--field=<field>]
	 * : Campo da option array (no set).
	 *
	 * [--value=<value>]
	 * : Texto traduzido (no set; vazio apaga).
	 *
	 * [--format=<format>]
	 * : table ou json (no list).
	 * ---
	 * default: table
	 * ---
	 */
	public function strings( $args, $assoc ): void {
		if ( 'list' === $args[0] ) {
			$rows = Strings::export( $args[1] ?? null );
			if ( 'json' === ( $assoc['format'] ?? 'table' ) ) {
				WP_CLI::line( (string) wp_json_encode( $rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				return;
			}
			$table = array();
			foreach ( $rows as $row ) {
				foreach ( (array) ( $row['translations'] ?? array() ) as $lang => $text ) {
					$table[] = array( 'option' => $row['option'], 'field' => $row['field'], 'lang' => $lang, 'original' => $row['original'], 'translation' => $text );
				}
			}
			Utils\format_items( 'table', $table, array( 'option', 'field', 'lang', 'original', 'translation' ) );
			return;
		}
		if ( empty( $args[1] ) || empty( $args[2] ) ) {
			WP_CLI::error( 'Uso: wp site-lang strings set <option> <lang> [--field=<campo>] --value=<texto>' );
		}
		$value  = (string) ( $assoc['value'] ?? '' );
		$values = isset( $assoc['field'] ) ? array( $assoc['field'] => $value ) : $value;
		$result = Strings::set( $args[1], $args[2], $values );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( 'Tradução gravada.' );
	}

	private static function post_data( array $assoc ): array {
		$map  = array(
			'title'           => 'title',
			'slug'            => 'slug',
			'excerpt'         => 'excerpt',
			'status'          => 'status',
			'seo-title'       => 'seo_title',
			'seo-description' => 'seo_description',
			'seo-keyword'     => 'seo_keyword',
		);
		$data = array();
		foreach ( $map as $flag => $key ) {
			if ( isset( $assoc[ $flag ] ) ) {
				$data[ $key ] = (string) $assoc[ $flag ];
			}
		}
		if ( isset( $assoc['content-file'] ) ) {
			$file = (string) $assoc['content-file'];
			if ( ! is_readable( $file ) ) {
				WP_CLI::error( 'Arquivo de conteúdo não encontrado: ' . $file );
			}
			$data['content'] = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		return $data;
	}
}
