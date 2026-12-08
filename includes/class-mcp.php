<?php
/**
 * Ferramentas para assistentes de IA pelo plugin Site MCP (quando ele estiver ativo).
 *
 * As ferramentas genéricas do Site MCP (ler-conteudo, atualizar-conteudo…) continuam valendo
 * para editar cada tradução; estas cuidam do que é específico de idioma.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Integração com o Site MCP (contrato v2, \SiteMcp\Catalog::define).
 */
final class Mcp {

	public static function boot(): void {
		add_action( 'site_mcp_define', array( __CLASS__, 'define' ) );
	}

	public static function define(): void {
		if ( ! class_exists( '\SiteMcp\Catalog' ) || ! class_exists( '\SiteMcp\Util' ) ) {
			return;
		}
		$lang_prop = array(
			'type'        => 'string',
			'description' => 'Slug do idioma (ver wpsl-listar-idiomas).',
		);
		$post_fields = array(
			'title'           => array( 'type' => 'string', 'description' => 'Título no idioma.' ),
			'slug'            => array( 'type' => 'string', 'description' => 'Slug no idioma, sem barras (ex.: about-us). Pode repetir o de outro idioma.' ),
			'content'         => array( 'type' => 'string', 'description' => 'Conteúdo completo no idioma, com a mesma marcação de blocos do original (traduza só os textos).' ),
			'excerpt'         => array( 'type' => 'string', 'description' => 'Resumo no idioma.' ),
			'status'          => array( 'type' => 'string', 'enum' => array( 'draft', 'pending', 'publish', 'private' ), 'description' => 'Status. Padrão: draft.' ),
			'seo_title'       => array( 'type' => 'string', 'description' => 'Título SEO (Rank Math), até ~60 caracteres.' ),
			'seo_description' => array( 'type' => 'string', 'description' => 'Meta description (Rank Math), até ~160 caracteres.' ),
			'seo_keyword'     => array( 'type' => 'string', 'description' => 'Palavra-chave foco (Rank Math).' ),
		);

		\SiteMcp\Catalog::define(
			'wpsl-listar-idiomas',
			array(
				'label'        => 'Listar idiomas do site',
				'description'  => 'Lista os idiomas do site (slug da URL, locale, nome, hreflang), qual é o principal e os tipos de conteúdo e taxonomias traduzíveis.',
				'group'        => 'site',
				'readonly'     => true,
				'idempotent'   => true,
				'input_schema' => \SiteMcp\Util::schema( array() ),
				'permission'   => static fn() => current_user_can( 'edit_posts' ),
				'execute'      => static fn() => array(
					'default'    => Settings::default_language(),
					'languages'  => array_values( Settings::languages() ),
					'post_types' => Settings::post_types(),
					'taxonomies' => Settings::taxonomies(),
				),
			)
		);

		\SiteMcp\Catalog::define(
			'wpsl-listar-traducoes',
			array(
				'label'        => 'Listar traduções de um conteúdo',
				'description'  => 'Mostra o idioma de um post/página/CPT e as traduções ligadas (ID, título, slug, status e URL de cada idioma).',
				'group'        => 'site',
				'readonly'     => true,
				'idempotent'   => true,
				'input_schema' => \SiteMcp\Util::schema( array( 'post_id' => array( 'type' => 'integer' ) ), array( 'post_id' ) ),
				'permission'   => static fn( $input ) => current_user_can( 'edit_post', (int) ( $input['post_id'] ?? 0 ) ),
				'execute'      => static fn( $input ) => self::translations( (int) $input['post_id'] ),
			)
		);

		\SiteMcp\Catalog::define(
			'wpsl-traducoes-pendentes',
			array(
				'label'        => 'Listar conteúdos sem tradução',
				'description'  => 'Lista posts, páginas e CPTs que ainda não têm versão no idioma pedido (um por grupo de traduções), para traduzir o site em lote.',
				'group'        => 'site',
				'readonly'     => true,
				'idempotent'   => true,
				'input_schema' => \SiteMcp\Util::schema(
					array(
						'lang'      => $lang_prop,
						'post_type' => array( 'type' => 'string', 'description' => 'Opcional: só este tipo (page, post, servico…).' ),
						'limit'     => array( 'type' => 'integer', 'description' => 'Máximo de itens (padrão 50, até 200).' ),
					),
					array( 'lang' )
				),
				'permission'   => static fn() => current_user_can( 'edit_posts' ),
				'execute'      => static function ( $input ) {
					$ids = Content::missing( (string) $input['lang'], isset( $input['post_type'] ) ? (string) $input['post_type'] : null, \SiteMcp\Util::int( $input, 'limit', 50, 1, 200 ) );
					return array(
						'items' => array_map(
							static fn( $id ) => array(
								'id'        => $id,
								'post_type' => get_post_type( $id ),
								'title'     => get_the_title( $id ),
								'status'    => get_post_status( $id ),
								'lang'      => Content::get_language( $id ),
							),
							$ids
						),
					);
				},
			)
		);

		\SiteMcp\Catalog::define(
			'wpsl-criar-traducao',
			array(
				'label'        => 'Criar tradução',
				'description'  => 'Cria a versão de um post/página/CPT em outro idioma, já ligada ao original: copia template, imagem destacada, campos e termos (traduzidos quando existem) e grava título, slug, conteúdo, resumo e SEO do Rank Math traduzidos. Leia o original antes (ler-conteudo) e envie o conteúdo com a mesma marcação de blocos.',
				'group'        => 'site',
				'input_schema' => \SiteMcp\Util::schema( array_merge( array( 'post_id' => array( 'type' => 'integer', 'description' => 'Post de origem.' ), 'lang' => $lang_prop ), $post_fields ), array( 'post_id', 'lang', 'title' ) ),
				'permission'   => static function ( $input ) {
					$type = get_post_type_object( (string) get_post_type( (int) ( $input['post_id'] ?? 0 ) ) );
					if ( ! $type || ! current_user_can( 'edit_post', (int) $input['post_id'] ) || ! current_user_can( $type->cap->create_posts ) ) {
						return false;
					}
					return ! in_array( $input['status'] ?? 'draft', array( 'publish', 'private' ), true ) || current_user_can( $type->cap->publish_posts );
				},
				'execute'      => static function ( $input ) {
					$id = Content::create_translation( (int) $input['post_id'], (string) $input['lang'], self::post_data( $input ) );
					return is_wp_error( $id ) ? self::error( $id ) : self::translations( $id );
				},
			)
		);

		\SiteMcp\Catalog::define(
			'wpsl-atualizar-traducao',
			array(
				'label'        => 'Atualizar tradução',
				'description'  => 'Atualiza título, slug, conteúdo, resumo, status e SEO do Rank Math de um conteúdo em qualquer idioma. Só os campos enviados mudam.',
				'group'        => 'site',
				'idempotent'   => true,
				'input_schema' => \SiteMcp\Util::schema( array_merge( array( 'post_id' => array( 'type' => 'integer' ) ), $post_fields ), array( 'post_id' ) ),
				'permission'   => static function ( $input ) {
					$id   = (int) ( $input['post_id'] ?? 0 );
					$type = get_post_type_object( (string) get_post_type( $id ) );
					if ( ! $type || ! current_user_can( 'edit_post', $id ) ) {
						return false;
					}
					return ! in_array( $input['status'] ?? '', array( 'publish', 'private' ), true ) || current_user_can( $type->cap->publish_posts );
				},
				'execute'      => static function ( $input ) {
					$id = Content::update_post( (int) $input['post_id'], self::post_data( $input ) );
					return is_wp_error( $id ) ? self::error( $id ) : self::translations( $id );
				},
			)
		);

		\SiteMcp\Catalog::define(
			'wpsl-definir-idioma',
			array(
				'label'        => 'Definir idioma e ligar traduções',
				'description'  => 'Define o idioma de um conteúdo existente e, opcionalmente, liga-o como tradução de outro (translation_of). Use para organizar conteúdo criado antes do plugin.',
				'group'        => 'site',
				'idempotent'   => true,
				'input_schema' => \SiteMcp\Util::schema(
					array(
						'post_id'        => array( 'type' => 'integer' ),
						'lang'           => $lang_prop,
						'translation_of' => array( 'type' => 'integer', 'description' => 'Opcional: ID de um conteúdo em outro idioma do mesmo grupo.' ),
					),
					array( 'post_id', 'lang' )
				),
				'permission'   => static fn( $input ) => current_user_can( 'edit_post', (int) ( $input['post_id'] ?? 0 ) ) && ( empty( $input['translation_of'] ) || current_user_can( 'edit_post', (int) $input['translation_of'] ) ),
				'execute'      => static function ( $input ) {
					$id     = (int) $input['post_id'];
					$result = Content::set_language( $id, (string) $input['lang'] );
					if ( is_wp_error( $result ) ) {
						return self::error( $result );
					}
					if ( ! empty( $input['translation_of'] ) ) {
						$group  = array_values( Content::get_translations( (int) $input['translation_of'] ) );
						$result = Content::link( array_merge( $group, array( $id ) ) );
						if ( is_wp_error( $result ) ) {
							return self::error( $result );
						}
					}
					return self::translations( $id );
				},
			)
		);

		\SiteMcp\Catalog::define(
			'wpsl-traduzir-termo',
			array(
				'label'        => 'Traduzir categoria, tag ou termo',
				'description'  => 'Cria a versão de um termo (categoria, tag ou taxonomia de CPT) em outro idioma, ligada ao original. O pai aponta para a tradução do pai. Traduza os termos antes dos posts para os posts herdarem as categorias traduzidas.',
				'group'        => 'site',
				'input_schema' => \SiteMcp\Util::schema(
					array(
						'term_id'     => array( 'type' => 'integer' ),
						'lang'        => $lang_prop,
						'name'        => array( 'type' => 'string' ),
						'slug'        => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
					),
					array( 'term_id', 'lang', 'name' )
				),
				'permission'   => static function ( $input ) {
					$term = get_term( (int) ( $input['term_id'] ?? 0 ) );
					$tax  = $term && ! is_wp_error( $term ) ? get_taxonomy( $term->taxonomy ) : null;
					return $tax && current_user_can( $tax->cap->manage_terms );
				},
				'execute'      => static function ( $input ) {
					$id = Content::create_term_translation( (int) $input['term_id'], (string) $input['lang'], array_intersect_key( $input, array_flip( array( 'name', 'slug', 'description' ) ) ) );
					if ( is_wp_error( $id ) ) {
						return self::error( $id );
					}
					$out = array();
					foreach ( Content::get_term_translations( $id ) as $lang => $term_id ) {
						$term         = get_term( $term_id );
						$link         = get_term_link( $term_id );
						$out[ $lang ] = array(
							'id'   => $term_id,
							'name' => $term->name,
							'slug' => $term->slug,
							'url'  => is_wp_error( $link ) ? '' : $link,
						);
					}
					return array( 'term_id' => $id, 'translations' => $out );
				},
			)
		);

		\SiteMcp\Catalog::define(
			'wpsl-ler-textos-traduzidos',
			array(
				'label'        => 'Ler textos traduzidos',
				'description'  => 'Lista os textos traduzíveis das opções do site (nome e descrição do site, campos das Configurações globais) com o original e a tradução em cada idioma.',
				'group'        => 'site',
				'readonly'     => true,
				'idempotent'   => true,
				'input_schema' => \SiteMcp\Util::schema( array( 'lang' => $lang_prop ) ),
				'permission'   => static fn() => current_user_can( 'manage_options' ),
				'execute'      => static fn( $input ) => array( 'items' => Strings::export( isset( $input['lang'] ) ? (string) $input['lang'] : null ) ),
			)
		);

		\SiteMcp\Catalog::define(
			'wpsl-salvar-textos-traduzidos',
			array(
				'label'        => 'Salvar textos traduzidos',
				'description'  => 'Grava a tradução de textos de uma opção num idioma extra. Para option de valor único (blogname, blogdescription) envie value; para option com campos, envie fields {campo: texto}. Texto vazio volta a usar o original.',
				'group'        => 'site',
				'idempotent'   => true,
				'input_schema' => \SiteMcp\Util::schema(
					array(
						'option' => array( 'type' => 'string' ),
						'lang'   => $lang_prop,
						'value'  => array( 'type' => 'string' ),
						'fields' => array( 'type' => 'object', 'additionalProperties' => array( 'type' => 'string' ) ),
					),
					array( 'option', 'lang' )
				),
				'permission'   => static fn() => current_user_can( 'manage_options' ),
				'execute'      => static function ( $input ) {
					$values = isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : (string) ( $input['value'] ?? '' );
					$result = Strings::set( (string) $input['option'], (string) $input['lang'], $values );
					return is_wp_error( $result ) ? self::error( $result ) : array( 'items' => array_values( array_filter( Strings::export( (string) $input['lang'] ), static fn( $row ) => $row['option'] === $input['option'] ) ) );
				},
			)
		);
	}

	private static function post_data( array $input ): array {
		return array_intersect_key( $input, array_flip( array( 'title', 'slug', 'content', 'excerpt', 'status', 'seo_title', 'seo_description', 'seo_keyword' ) ) );
	}

	private static function translations( int $post_id ): array {
		$out = array();
		foreach ( Content::get_translations( $post_id ) as $lang => $id ) {
			$out[ $lang ] = array(
				'id'              => $id,
				'title'           => get_the_title( $id ),
				'slug'            => get_post_field( 'post_name', $id ),
				'status'          => get_post_status( $id ),
				'url'             => get_permalink( $id ),
				'seo_title'       => (string) get_post_meta( $id, 'rank_math_title', true ),
				'seo_description' => (string) get_post_meta( $id, 'rank_math_description', true ),
			);
		}
		return array(
			'post_id'      => $post_id,
			'lang'         => Content::get_language( $post_id ),
			'post_type'    => get_post_type( $post_id ),
			'translations' => $out,
		);
	}

	private static function error( WP_Error $error ): WP_Error {
		return \SiteMcp\Util::error( $error->get_error_code(), $error->get_error_message(), 400 );
	}
}
