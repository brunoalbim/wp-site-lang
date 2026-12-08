<?php
/**
 * Idioma e traduções de posts, páginas, CPTs e termos.
 *
 * Modelo: cada tradução é um post (ou termo) próprio, com título, slug, conteúdo e SEO próprios.
 * - Idioma do post: taxonomia oculta wpsl_language (um termo por idioma, slug = slug do idioma).
 * - Idioma do termo: term meta _wpsl_lang.
 * - Grupo de traduções: meta _wpsl_translations com o mapa [idioma => ID], igual em todos os membros.
 * Post ou termo sem idioma conta como idioma principal.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

use WP_Error;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * API de idioma e traduções.
 */
final class Content {

	public const TAXONOMY     = 'wpsl_language';
	public const META_MAP     = '_wpsl_translations';
	public const TERM_META    = '_wpsl_lang';
	public const NEEDS_ASSIGN = 'wpsl_needs_assign';

	/** Idioma do post ou termo sendo inserido agora (para o slug único por idioma). */
	private static ?string $inserting = null;

	/** Idioma do post ou termo sendo inserido agora, ou null. */
	public static function inserting(): ?string {
		return self::$inserting;
	}

	public static function set_inserting( ?string $lang ): void {
		self::$inserting = null !== $lang && Settings::exists( $lang ) ? $lang : null;
	}

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'register_taxonomy' ), 0 );
		add_action( 'init', array( __CLASS__, 'maybe_assign_default' ), 99 );
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 5, 2 );
		add_action( 'created_term', array( __CLASS__, 'on_created_term' ), 5, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'unlink' ) );
		add_action( 'pre_delete_term', array( __CLASS__, 'unlink_term' ) );
		add_filter( 'wp_unique_post_slug', array( __CLASS__, 'unique_post_slug' ), 10, 6 );
		add_filter( 'wp_unique_term_slug', array( __CLASS__, 'unique_term_slug' ), 10, 3 );
		add_filter( 'wp_insert_term_duplicate_term_check', array( __CLASS__, 'duplicate_term_check' ), 10, 3 );
	}

	public static function register_taxonomy(): void {
		register_taxonomy(
			self::TAXONOMY,
			Settings::post_types(),
			array(
				'label'              => __( 'Idiomas', 'wp-site-lang' ),
				'public'             => false,
				'show_ui'            => false,
				'show_in_nav_menus'  => false,
				'show_in_rest'       => false,
				'show_tagcloud'      => false,
				'hierarchical'       => false,
				'rewrite'            => false,
				'query_var'          => false,
				'show_admin_column'  => false,
				'update_count_callback' => '_update_generic_term_count',
			)
		);
		// CPTs registrados depois deste ponto também recebem a taxonomia.
		add_action( 'registered_post_type', array( __CLASS__, 'attach_late_post_type' ) );
	}

	public static function attach_late_post_type( string $post_type ): void {
		if ( Settings::is_translatable_post_type( $post_type ) ) {
			register_taxonomy_for_object_type( self::TAXONOMY, $post_type );
		}
	}

	/* ---------------------------------------------------------------------
	 * Posts
	 * ------------------------------------------------------------------- */

	/**
	 * Slug do idioma do post. Sem idioma registrado, é o idioma principal.
	 */
	public static function get_language( $post ): string {
		$post_id = $post instanceof WP_Post ? $post->ID : (int) $post;
		$terms   = $post_id ? get_the_terms( $post_id, self::TAXONOMY ) : false;
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( Settings::exists( $term->slug ) ) {
					return $term->slug;
				}
			}
		}
		return Settings::default_language();
	}

	/** O post tem idioma gravado (e não só o principal por omissão)? */
	public static function has_language( int $post_id ): bool {
		$terms = get_the_terms( $post_id, self::TAXONOMY );
		return is_array( $terms ) && $terms;
	}

	/**
	 * Define o idioma do post. Recusa se outro post do mesmo grupo já usa o idioma.
	 *
	 * @return true|WP_Error
	 */
	public static function set_language( int $post_id, string $lang ) {
		if ( ! Settings::exists( $lang ) ) {
			return new WP_Error( 'wpsl_invalid_language', sprintf( __( 'Idioma desconhecido: %s.', 'wp-site-lang' ), $lang ) );
		}
		$map = self::get_translations( $post_id );
		if ( isset( $map[ $lang ] ) && $map[ $lang ] !== $post_id ) {
			return new WP_Error( 'wpsl_language_taken', sprintf( __( 'O post %1$d já é a tradução em %2$s deste grupo.', 'wp-site-lang' ), $map[ $lang ], $lang ) );
		}
		$term_id = self::language_term_id( $lang );
		if ( ! $term_id ) {
			return new WP_Error( 'wpsl_term', __( 'Não foi possível criar o termo do idioma.', 'wp-site-lang' ) );
		}
		wp_set_object_terms( $post_id, array( $term_id ), self::TAXONOMY, false );
		self::restore_slug( $post_id );

		// Atualiza a posição do post no grupo.
		if ( count( $map ) > 1 ) {
			$current = array_search( $post_id, $map, true );
			if ( false !== $current ) {
				unset( $map[ $current ] );
			}
			$map[ $lang ] = $post_id;
			self::save_map( $map );
		}
		return true;
	}

	/**
	 * O editor e a REST API gravam o idioma depois de salvar o post, quando o slug já
	 * ganhou "-2" por conflito no idioma anterior ("Contato" marcado en vira contato-2).
	 * Com o idioma novo gravado, devolve o slug do título se ele estiver livre nesse idioma.
	 */
	private static function restore_slug( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || '' === $post->post_name ) {
			return;
		}
		$base = sanitize_title( $post->post_title );
		if ( '' === $base || ! preg_match( '/^' . preg_quote( $base, '/' ) . '-\d+$/', $post->post_name ) ) {
			return;
		}
		if ( wp_unique_post_slug( $base, $post_id, $post->post_status, $post->post_type, (int) $post->post_parent ) !== $base ) {
			return;
		}
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_name' => $base ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
	}

	/**
	 * term_id do idioma na taxonomia oculta, criando o termo quando faltar.
	 */
	public static function language_term_id( string $lang ): int {
		$term = get_term_by( 'slug', $lang, self::TAXONOMY );
		if ( $term instanceof WP_Term ) {
			return (int) $term->term_id;
		}
		$created = wp_insert_term( $lang, self::TAXONOMY, array( 'slug' => $lang ) );
		return is_wp_error( $created ) ? 0 : (int) $created['term_id'];
	}

	/**
	 * term_taxonomy_id de cada idioma que já marcou algum conteúdo (para filtrar consultas).
	 *
	 * Inclui idiomas removidos das configurações: o conteúdo deles sai das listagens de
	 * todos os idiomas até o idioma ser cadastrado de novo, e nunca conta como "sem idioma".
	 *
	 * @return array<string, int>
	 */
	public static function language_tt_ids(): array {
		$terms = get_terms(
			array(
				'taxonomy'               => self::TAXONOMY,
				'hide_empty'             => false,
				'update_term_meta_cache' => false,
			)
		);
		$out = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$out[ $term->slug ] = (int) $term->term_taxonomy_id;
		}
		return $out;
	}

	/**
	 * Mapa [idioma => ID] do grupo de traduções, incluindo o próprio post.
	 * Só devolve membros que ainda existem e que estão no idioma indicado.
	 *
	 * @return array<string, int>
	 */
	public static function get_translations( int $post_id ): array {
		$own  = self::get_language( $post_id );
		$map  = get_post_meta( $post_id, self::META_MAP, true );
		$out  = array( $own => $post_id );
		if ( is_array( $map ) ) {
			foreach ( $map as $lang => $id ) {
				$id = (int) $id;
				if ( $id === $post_id || isset( $out[ $lang ] ) || ! Settings::exists( (string) $lang ) ) {
					continue;
				}
				$other = get_post( $id );
				if ( $other && 'trash' !== $other->post_status && self::get_language( $id ) === $lang ) {
					$out[ $lang ] = $id;
				}
			}
		}
		return self::order_map( $out );
	}

	/**
	 * ID da tradução no idioma, ou 0.
	 */
	public static function get_translation( int $post_id, string $lang ): int {
		return self::get_translations( $post_id )[ $lang ] ?? 0;
	}

	/**
	 * ID da tradução publicada no idioma, ou 0 (rascunhos não viram destino de links públicos).
	 */
	public static function get_public_translation( int $post_id, string $lang ): int {
		$id = self::get_translation( $post_id, $lang );
		return $id && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * Liga posts como traduções uns dos outros. Cada ID entra com o idioma que já tem.
	 * Membros de grupos antigos saem desses grupos.
	 *
	 * @param int[] $ids
	 * @return array<string,int>|WP_Error O mapa final.
	 */
	public static function link( array $ids ) {
		$map = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$post = get_post( $id );
			if ( ! $post || ! Settings::is_translatable_post_type( $post->post_type ) ) {
				return new WP_Error( 'wpsl_not_translatable', sprintf( __( 'O post %d não existe ou o tipo dele não é traduzível.', 'wp-site-lang' ), $id ) );
			}
			$lang = self::get_language( $id );
			if ( isset( $map[ $lang ] ) ) {
				return new WP_Error( 'wpsl_duplicate_language', sprintf( __( 'Os posts %1$d e %2$d estão no mesmo idioma (%3$s).', 'wp-site-lang' ), $map[ $lang ], $id, $lang ) );
			}
			$map[ $lang ] = $id;
		}
		$types = array_unique( array_map( static fn( $id ) => get_post_type( $id ), $map ) );
		if ( count( $types ) > 1 ) {
			return new WP_Error( 'wpsl_mixed_types', __( 'Traduções precisam ser do mesmo tipo de conteúdo.', 'wp-site-lang' ) );
		}
		foreach ( $map as $id ) {
			self::detach( $id );
		}
		self::save_map( $map );
		return self::order_map( $map );
	}

	/**
	 * Tira o post do grupo de traduções (os outros continuam ligados entre si).
	 */
	public static function unlink( $post_id ): void {
		self::detach( (int) $post_id );
	}

	private static function detach( int $post_id ): void {
		$map = get_post_meta( $post_id, self::META_MAP, true );
		delete_post_meta( $post_id, self::META_MAP );
		if ( ! is_array( $map ) ) {
			return;
		}
		$rest = array_filter( array_map( 'intval', $map ), static fn( $id ) => $id !== $post_id );
		self::save_map( $rest );
	}

	private static function save_map( array $map ): void {
		$map = self::order_map( array_map( 'intval', $map ) );
		foreach ( $map as $id ) {
			if ( count( $map ) > 1 ) {
				update_post_meta( $id, self::META_MAP, $map );
			} else {
				delete_post_meta( $id, self::META_MAP );
			}
		}
	}

	/** Ordena o mapa pela ordem dos idiomas cadastrados. */
	private static function order_map( array $map ): array {
		$out = array();
		foreach ( Settings::slugs() as $slug ) {
			if ( isset( $map[ $slug ] ) ) {
				$out[ $slug ] = (int) $map[ $slug ];
			}
		}
		return $out;
	}

	/**
	 * Cria a tradução de um post num idioma.
	 *
	 * Copia tipo, template, imagem destacada, ordem e campos personalizados; aponta o pai
	 * para a tradução do pai e os termos para as traduções dos termos. Título, slug, conteúdo,
	 * resumo e SEO vêm de $data; o que faltar é copiado do original (o SEO do Rank Math não é
	 * copiado, porque está no idioma de origem).
	 *
	 * @param array $data title, slug, content, excerpt, status (padrão draft), seo_title,
	 *                    seo_description, seo_keyword, meta (array chave => valor), author.
	 * @return int|WP_Error ID do novo post.
	 */
	public static function create_translation( int $source_id, string $lang, array $data = array() ) {
		$source = get_post( $source_id );
		if ( ! $source || ! Settings::is_translatable_post_type( $source->post_type ) ) {
			return new WP_Error( 'wpsl_not_translatable', __( 'Post de origem inexistente ou de tipo não traduzível.', 'wp-site-lang' ) );
		}
		if ( ! Settings::exists( $lang ) ) {
			return new WP_Error( 'wpsl_invalid_language', sprintf( __( 'Idioma desconhecido: %s.', 'wp-site-lang' ), $lang ) );
		}
		$map = self::get_translations( $source_id );
		if ( isset( $map[ $lang ] ) ) {
			return new WP_Error( 'wpsl_translation_exists', sprintf( __( 'Já existe tradução em %1$s: post %2$d.', 'wp-site-lang' ), $lang, $map[ $lang ] ) );
		}

		$parent = 0;
		if ( $source->post_parent ) {
			$parent = self::get_translation( (int) $source->post_parent, $lang );
		}

		$postarr = array(
			'post_type'      => $source->post_type,
			'post_status'    => self::sanitize_status( $data['status'] ?? 'draft' ),
			'post_title'     => array_key_exists( 'title', $data ) ? (string) $data['title'] : $source->post_title,
			'post_name'      => isset( $data['slug'] ) ? sanitize_title( (string) $data['slug'] ) : '',
			'post_content'   => array_key_exists( 'content', $data ) ? (string) $data['content'] : $source->post_content,
			'post_excerpt'   => array_key_exists( 'excerpt', $data ) ? (string) $data['excerpt'] : $source->post_excerpt,
			'post_parent'    => $parent,
			'menu_order'     => $source->menu_order,
			'comment_status' => $source->comment_status,
			'ping_status'    => $source->ping_status,
			'post_password'  => $source->post_password,
			'post_author'    => isset( $data['author'] ) ? (int) $data['author'] : ( get_current_user_id() ?: (int) $source->post_author ),
		);
		// Post publicado mantém a data do original: as listagens dos idiomas ficam na mesma ordem.
		if ( 'post' === $source->post_type || ! is_post_type_hierarchical( $source->post_type ) ) {
			if ( in_array( $source->post_status, array( 'publish', 'future', 'private' ), true ) ) {
				$postarr['post_date']     = $source->post_date;
				$postarr['post_date_gmt'] = $source->post_date_gmt;
			}
		}

		self::$inserting = $lang;
		$new_id          = wp_insert_post( wp_slash( $postarr ), true );
		self::$inserting = null;
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		wp_set_object_terms( $new_id, array( self::language_term_id( $lang ) ), self::TAXONOMY, false );
		$map[ $lang ] = $new_id;
		self::save_map( $map );

		self::copy_meta( $source_id, $new_id );
		self::copy_terms( $source, $new_id, $lang );
		self::apply_fields( $new_id, $data );

		/**
		 * Depois de criar uma tradução.
		 *
		 * @param int    $new_id    Novo post.
		 * @param int    $source_id Post de origem.
		 * @param string $lang      Idioma da tradução.
		 */
		do_action( 'wpsl_translation_created', $new_id, $source_id, $lang );

		return $new_id;
	}

	/**
	 * Atualiza título, slug, conteúdo, resumo, status e SEO de um post (tradução ou original).
	 *
	 * @return int|WP_Error
	 */
	public static function update_post( int $post_id, array $data ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'wpsl_not_found', __( 'Post não encontrado.', 'wp-site-lang' ) );
		}
		$postarr = array( 'ID' => $post_id );
		$fields  = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
		);
		foreach ( $fields as $key => $column ) {
			if ( array_key_exists( $key, $data ) ) {
				$postarr[ $column ] = (string) $data[ $key ];
			}
		}
		if ( isset( $data['slug'] ) ) {
			$postarr['post_name'] = sanitize_title( (string) $data['slug'] );
		}
		if ( isset( $data['status'] ) ) {
			$postarr['post_status'] = self::sanitize_status( $data['status'] );
		}
		if ( count( $postarr ) > 1 ) {
			self::$inserting = self::get_language( $post_id );
			$result          = wp_update_post( wp_slash( $postarr ), true );
			self::$inserting = null;
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		self::apply_fields( $post_id, $data );
		return $post_id;
	}

	private static function sanitize_status( $status ): string {
		$status = sanitize_key( (string) $status );
		return in_array( $status, array( 'draft', 'pending', 'publish', 'private', 'future' ), true ) ? $status : 'draft';
	}

	/**
	 * Campos de SEO (Rank Math) e meta extras.
	 */
	private static function apply_fields( int $post_id, array $data ): void {
		$seo = array(
			'seo_title'       => 'rank_math_title',
			'seo_description' => 'rank_math_description',
			'seo_keyword'     => 'rank_math_focus_keyword',
		);
		foreach ( $seo as $key => $meta_key ) {
			if ( array_key_exists( $key, $data ) ) {
				$value = sanitize_text_field( (string) $data[ $key ] );
				if ( '' === $value ) {
					delete_post_meta( $post_id, $meta_key );
				} else {
					update_post_meta( $post_id, $meta_key, $value );
				}
			}
		}
		if ( ! empty( $data['meta'] ) && is_array( $data['meta'] ) ) {
			foreach ( $data['meta'] as $key => $value ) {
				update_post_meta( $post_id, (string) $key, wp_slash( $value ) );
			}
		}
	}

	/**
	 * Copia os campos personalizados, menos os internos e o SEO textual do Rank Math.
	 */
	private static function copy_meta( int $source_id, int $target_id ): void {
		$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_encloseme', '_pingme', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', self::META_MAP );
		/**
		 * Meta que não é copiada para a tradução.
		 *
		 * @param string[] $skip
		 */
		$skip = (array) apply_filters( 'wpsl_skip_meta_keys', $skip );
		foreach ( get_post_meta( $source_id ) as $key => $values ) {
			$key = (string) $key;
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}
			// SEO textual do Rank Math fica no idioma de origem; robots e afins são copiados.
			if ( str_starts_with( $key, 'rank_math_' ) && ! in_array( $key, array( 'rank_math_robots', 'rank_math_advanced_robots', 'rank_math_rich_snippet' ), true ) ) {
				continue;
			}
			delete_post_meta( $target_id, $key );
			foreach ( $values as $value ) {
				add_post_meta( $target_id, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
	}

	/**
	 * Termos: taxonomias traduzíveis recebem a tradução do termo (quando existe);
	 * as demais recebem os mesmos termos.
	 */
	private static function copy_terms( WP_Post $source, int $target_id, string $lang ): void {
		foreach ( get_object_taxonomies( $source->post_type ) as $taxonomy ) {
			if ( self::TAXONOMY === $taxonomy ) {
				continue;
			}
			$terms = wp_get_object_terms( $source->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_wp_error( $terms ) || ! $terms ) {
				continue;
			}
			if ( Settings::is_translatable_taxonomy( $taxonomy ) ) {
				$terms = array_values( array_filter( array_map( static fn( $id ) => self::get_term_translation( (int) $id, $lang ), $terms ) ) );
			}
			if ( $terms ) {
				wp_set_object_terms( $target_id, array_map( 'intval', $terms ), $taxonomy, false );
			}
		}
	}

	/**
	 * Posts traduzíveis sem tradução no idioma.
	 *
	 * @return int[]
	 */
	public static function missing( string $lang, ?string $post_type = null, int $limit = 100 ): array {
		$types = $post_type ? array( $post_type ) : Settings::post_types();
		$ids   = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'wpsl_lang'        => 'all',
				'suppress_filters' => false,
				'orderby'          => 'menu_order title',
				'order'            => 'ASC',
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( self::get_language( $id ) === $lang ) {
				continue;
			}
			$map = self::get_translations( $id );
			if ( isset( $map[ $lang ] ) ) {
				continue;
			}
			// Um item por grupo: o do idioma principal, ou o primeiro encontrado.
			$key = min( $map );
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = $map[ Settings::default_language() ] ?? $id;
			}
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return array_values( $out );
	}

	/**
	 * Posts com o caminho (pai/filho) no tipo, em qualquer idioma.
	 * Usada para resolver URLs em que o mesmo slug existe em mais de um idioma.
	 *
	 * @return int[]
	 */
	public static function find_all_by_path( string $path, string $post_type ): array {
		global $wpdb;
		$path  = str_replace( array( '%2F', '%20' ), array( '/', ' ' ), rawurlencode( urldecode( trim( $path, '/' ) ) ) );
		$parts = array_values( array_filter( array_map( 'sanitize_title_for_query', explode( '/', $path ) ), 'strlen' ) );
		if ( ! $parts ) {
			return array();
		}
		$in   = implode( ',', array_fill( 0, count( $parts ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name, post_parent, post_type FROM {$wpdb->posts} WHERE post_name IN ($in) AND post_type = %s AND post_status NOT IN ('trash', 'auto-draft', 'inherit')", array_merge( $parts, array( $post_type ) ) ), OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$leaf  = end( $parts );
		$found = array();
		foreach ( $rows as $row ) {
			if ( $row->post_name !== $leaf ) {
				continue;
			}
			// Sobe pelos pais conferindo cada parte do caminho.
			$ok     = true;
			$parent = (int) $row->post_parent;
			for ( $i = count( $parts ) - 2; $i >= 0; $i-- ) {
				if ( ! $parent || ! isset( $rows[ $parent ] ) || $rows[ $parent ]->post_name !== $parts[ $i ] ) {
					$ok = false;
					break;
				}
				$parent = (int) $rows[ $parent ]->post_parent;
			}
			if ( $ok && ( 0 === $parent || 1 === count( $parts ) && ! is_post_type_hierarchical( $post_type ) ) ) {
				$found[] = (int) $row->ID;
			}
		}
		sort( $found );
		return $found;
	}

	/**
	 * Entre posts com o mesmo caminho, o do idioma pedido (ou o primeiro).
	 */
	public static function pick_language( array $ids, string $lang ): int {
		foreach ( $ids as $id ) {
			if ( self::get_language( (int) $id ) === $lang ) {
				return (int) $id;
			}
		}
		return (int) ( $ids[0] ?? 0 );
	}

	public static function find_by_path( string $path, string $post_type, string $lang ): int {
		return self::pick_language( self::find_all_by_path( $path, $post_type ), $lang );
	}

	/**
	 * Slug único por idioma: o mesmo slug pode existir em idiomas diferentes
	 * (/contato/ e /en/contato/), mas não duas vezes no mesmo idioma.
	 */
	public static function unique_post_slug( $slug, $post_id, $post_status, $post_type, $post_parent, $original_slug ) {
		if ( ! Settings::is_translatable_post_type( (string) $post_type ) ) {
			return $slug;
		}
		// Reservado: na raiz, o slug não pode ser o prefixo de um idioma (/en/).
		if ( ! $post_parent && Settings::exists( (string) $slug ) ) {
			return wp_unique_post_slug( $slug . '-2', $post_id, $post_status, $post_type, $post_parent );
		}
		if ( $slug === $original_slug || ! Settings::is_multilingual() ) {
			return $slug;
		}
		$lang = self::$inserting ?? ( $post_id ? self::get_language( (int) $post_id ) : Settings::default_language() );
		global $wpdb;
		$conflicts = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND ID != %d AND post_parent = %d AND post_status NOT IN ('trash', 'auto-draft', 'inherit')", $original_slug, $post_type, (int) $post_id, (int) $post_parent ) );
		foreach ( $conflicts as $id ) {
			if ( self::get_language( (int) $id ) === $lang ) {
				return $slug;
			}
		}
		if ( ( ! $post_parent && Settings::exists( (string) $original_slug ) ) || self::is_reserved_slug( (string) $original_slug, (string) $post_type, (int) $post_id, (int) $post_parent ) ) {
			return $slug;
		}
		return $original_slug;
	}

	/**
	 * Slugs que o core troca por "-2" sem haver outro post com o mesmo nome: feeds, embed,
	 * paginação (páginas), números que disputam com arquivos por data (posts), anexos e os
	 * filtros wp_unique_post_slug_is_bad_*. Esses continuam com o slug do core.
	 */
	private static function is_reserved_slug( string $slug, string $post_type, int $post_id, int $post_parent ): bool {
		global $wp_rewrite, $wpdb;
		$feeds = $wp_rewrite && is_array( $wp_rewrite->feeds ) ? $wp_rewrite->feeds : array( 'feed', 'rdf', 'rss', 'rss2', 'atom' );
		if ( in_array( $slug, $feeds, true ) || 'embed' === $slug ) {
			return true;
		}
		if ( is_post_type_hierarchical( $post_type ) ) {
			$pagination = $wp_rewrite ? preg_quote( (string) $wp_rewrite->pagination_base, '@' ) : 'page';
			if ( preg_match( "@^($pagination)?\d+$@", $slug ) || apply_filters( 'wp_unique_post_slug_is_bad_hierarchical_slug', false, $slug, $post_type, $post_parent ) ) {
				return true;
			}
			return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = 'attachment' AND ID != %d LIMIT 1", $slug, $post_id ) );
		}
		return (bool) preg_match( '/^[0-9]+$/', $slug ) || (bool) apply_filters( 'wp_unique_post_slug_is_bad_flat_slug', false, $slug, $post_type );
	}

	/* ---------------------------------------------------------------------
	 * Termos
	 * ------------------------------------------------------------------- */

	public static function get_term_language( $term ): string {
		$term_id = $term instanceof WP_Term ? $term->term_id : (int) $term;
		$lang    = $term_id ? (string) get_term_meta( $term_id, self::TERM_META, true ) : '';
		return Settings::exists( $lang ) ? $lang : Settings::default_language();
	}

	/**
	 * @return true|WP_Error
	 */
	public static function set_term_language( int $term_id, string $lang ) {
		if ( ! Settings::exists( $lang ) ) {
			return new WP_Error( 'wpsl_invalid_language', sprintf( __( 'Idioma desconhecido: %s.', 'wp-site-lang' ), $lang ) );
		}
		$map = self::get_term_translations( $term_id );
		if ( isset( $map[ $lang ] ) && $map[ $lang ] !== $term_id ) {
			return new WP_Error( 'wpsl_language_taken', sprintf( __( 'O termo %1$d já é a tradução em %2$s deste grupo.', 'wp-site-lang' ), $map[ $lang ], $lang ) );
		}
		update_term_meta( $term_id, self::TERM_META, $lang );
		if ( count( $map ) > 1 ) {
			$current = array_search( $term_id, $map, true );
			if ( false !== $current ) {
				unset( $map[ $current ] );
			}
			$map[ $lang ] = $term_id;
			self::save_term_map( $map );
		}
		return true;
	}

	/**
	 * @return array<string,int>
	 */
	public static function get_term_translations( int $term_id ): array {
		$out = array( self::get_term_language( $term_id ) => $term_id );
		$map = get_term_meta( $term_id, self::META_MAP, true );
		if ( is_array( $map ) ) {
			foreach ( $map as $lang => $id ) {
				$id = (int) $id;
				if ( $id === $term_id || isset( $out[ $lang ] ) || ! Settings::exists( (string) $lang ) ) {
					continue;
				}
				if ( get_term( $id ) instanceof WP_Term && self::get_term_language( $id ) === $lang ) {
					$out[ $lang ] = $id;
				}
			}
		}
		return self::order_map( $out );
	}

	public static function get_term_translation( int $term_id, string $lang ): int {
		return self::get_term_translations( $term_id )[ $lang ] ?? 0;
	}

	/**
	 * @param int[] $ids
	 * @return array<string,int>|WP_Error
	 */
	public static function link_terms( array $ids ) {
		$map = array();
		$tax = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$term = get_term( $id );
			if ( ! $term instanceof WP_Term || ! Settings::is_translatable_taxonomy( $term->taxonomy ) ) {
				return new WP_Error( 'wpsl_not_translatable', sprintf( __( 'O termo %d não existe ou a taxonomia não é traduzível.', 'wp-site-lang' ), $id ) );
			}
			$lang = self::get_term_language( $id );
			if ( isset( $map[ $lang ] ) ) {
				return new WP_Error( 'wpsl_duplicate_language', sprintf( __( 'Os termos %1$d e %2$d estão no mesmo idioma (%3$s).', 'wp-site-lang' ), $map[ $lang ], $id, $lang ) );
			}
			$map[ $lang ]           = $id;
			$tax[ $term->taxonomy ] = true;
		}
		if ( count( $tax ) > 1 ) {
			return new WP_Error( 'wpsl_mixed_types', __( 'Traduções de termos precisam ser da mesma taxonomia.', 'wp-site-lang' ) );
		}
		foreach ( $map as $id ) {
			self::detach_term( $id );
		}
		self::save_term_map( $map );
		return self::order_map( $map );
	}

	public static function unlink_term( $term_id ): void {
		self::detach_term( (int) $term_id );
	}

	private static function detach_term( int $term_id ): void {
		$map = get_term_meta( $term_id, self::META_MAP, true );
		delete_term_meta( $term_id, self::META_MAP );
		if ( is_array( $map ) ) {
			self::save_term_map( array_filter( array_map( 'intval', $map ), static fn( $id ) => $id !== $term_id ) );
		}
	}

	private static function save_term_map( array $map ): void {
		$map = self::order_map( array_map( 'intval', $map ) );
		foreach ( $map as $id ) {
			if ( count( $map ) > 1 ) {
				update_term_meta( $id, self::META_MAP, $map );
			} else {
				delete_term_meta( $id, self::META_MAP );
			}
		}
	}

	/**
	 * Cria a tradução de um termo. O pai aponta para a tradução do pai.
	 *
	 * @param array $data name (obrigatório), slug, description.
	 * @return int|WP_Error
	 */
	public static function create_term_translation( int $term_id, string $lang, array $data ) {
		$term = get_term( $term_id );
		if ( ! $term instanceof WP_Term || ! Settings::is_translatable_taxonomy( $term->taxonomy ) ) {
			return new WP_Error( 'wpsl_not_translatable', __( 'Termo inexistente ou de taxonomia não traduzível.', 'wp-site-lang' ) );
		}
		if ( ! Settings::exists( $lang ) ) {
			return new WP_Error( 'wpsl_invalid_language', sprintf( __( 'Idioma desconhecido: %s.', 'wp-site-lang' ), $lang ) );
		}
		$map = self::get_term_translations( $term_id );
		if ( isset( $map[ $lang ] ) ) {
			return new WP_Error( 'wpsl_translation_exists', sprintf( __( 'Já existe tradução em %1$s: termo %2$d.', 'wp-site-lang' ), $lang, $map[ $lang ] ) );
		}
		$name = trim( (string) ( $data['name'] ?? '' ) );
		if ( '' === $name ) {
			return new WP_Error( 'wpsl_missing_name', __( 'Informe o nome do termo traduzido.', 'wp-site-lang' ) );
		}
		$args = array(
			'slug'        => isset( $data['slug'] ) ? sanitize_title( (string) $data['slug'] ) : sanitize_title( $name ),
			'description' => (string) ( $data['description'] ?? '' ),
			'parent'      => $term->parent ? self::get_term_translation( (int) $term->parent, $lang ) : 0,
		);
		self::$inserting = $lang;
		$created         = wp_insert_term( $name, $term->taxonomy, $args );
		self::$inserting = null;
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		$new_id = (int) $created['term_id'];
		update_term_meta( $new_id, self::TERM_META, $lang );
		$map[ $lang ] = $new_id;
		self::save_term_map( $map );
		return $new_id;
	}

	/**
	 * Mesmo nome de termo em idiomas diferentes (Marketing em pt e en) não é duplicata.
	 */
	public static function duplicate_term_check( $duplicate, $term, $taxonomy ) {
		if ( $duplicate && null !== self::$inserting && Settings::is_translatable_taxonomy( (string) $taxonomy ) ) {
			if ( self::get_term_language( (int) $duplicate->term_id ) !== self::$inserting ) {
				return null;
			}
		}
		return $duplicate;
	}

	/**
	 * Slug de termo único por idioma.
	 */
	public static function unique_term_slug( $slug, $term, $original_slug ) {
		if ( null === self::$inserting || $slug === $original_slug || ! isset( $term->taxonomy ) || ! Settings::is_translatable_taxonomy( (string) $term->taxonomy ) ) {
			return $slug;
		}
		foreach ( self::terms_by_slug( (string) $term->taxonomy, (string) $original_slug ) as $existing ) {
			if ( self::get_term_language( $existing ) === self::$inserting ) {
				return $slug;
			}
		}
		return $original_slug;
	}

	/**
	 * Termos da taxonomia com o slug, em qualquer idioma.
	 *
	 * @return WP_Term[]
	 */
	public static function terms_by_slug( string $taxonomy, string $slug ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'slug'       => sanitize_title_for_query( $slug ),
				'hide_empty' => false,
				'wpsl_lang'  => 'all',
			)
		);
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * @param WP_Term[] $terms
	 */
	public static function pick_term_language( array $terms, string $lang ): ?WP_Term {
		foreach ( $terms as $term ) {
			if ( self::get_term_language( $term ) === $lang ) {
				return $term;
			}
		}
		return $terms[0] ?? null;
	}

	public static function find_term_by_slug( string $taxonomy, string $slug, string $lang ): ?WP_Term {
		return self::pick_term_language( self::terms_by_slug( $taxonomy, $slug ), $lang );
	}

	/* ---------------------------------------------------------------------
	 * Idioma automático
	 * ------------------------------------------------------------------- */

	/**
	 * Post novo sem idioma recebe o idioma escolhido no editor (?wpsl_lang=) ou o principal.
	 */
	public static function on_save_post( int $post_id, WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || ! Settings::is_translatable_post_type( $post->post_type ) || self::has_language( $post_id ) ) {
			return;
		}
		$lang = self::$inserting ?? Settings::default_language();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só lê a escolha do link "Adicionar em <idioma>".
		$requested = isset( $_REQUEST['wpsl_lang'] ) ? sanitize_key( wp_unslash( $_REQUEST['wpsl_lang'] ) ) : '';
		if ( null === self::$inserting && Settings::exists( $requested ) && current_user_can( 'edit_post', $post_id ) ) {
			$lang = $requested;
		}
		wp_set_object_terms( $post_id, array( self::language_term_id( $lang ) ), self::TAXONOMY, false );
	}

	public static function on_created_term( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( Settings::is_translatable_taxonomy( $taxonomy ) && '' === (string) get_term_meta( $term_id, self::TERM_META, true ) ) {
			update_term_meta( $term_id, self::TERM_META, self::$inserting ?? Settings::default_language() );
		}
	}

	/**
	 * Na ativação ou quando um tipo passa a ser traduzível, os posts sem idioma recebem o principal.
	 */
	public static function maybe_assign_default(): void {
		$flag = get_option( self::NEEDS_ASSIGN );
		$day  = get_transient( 'wpsl_assign_checked' );
		if ( ! $flag && ( $day || ! is_admin() ) ) {
			return;
		}
		self::assign_default_language();
		delete_option( self::NEEDS_ASSIGN );
		set_transient( 'wpsl_assign_checked', 1, DAY_IN_SECONDS );
	}

	/**
	 * Grava o idioma principal em todo post traduzível que ainda não tem idioma.
	 *
	 * Também grava o idioma principal nos termos traduzíveis sem idioma.
	 *
	 * @return int Quantos posts foram marcados.
	 */
	public static function assign_default_language(): int {
		global $wpdb;
		$types = Settings::post_types();
		if ( ! $types ) {
			return 0;
		}
		$term_id = self::language_term_id( Settings::default_language() );
		$term    = get_term( $term_id, self::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			return 0;
		}
		$tt_ids = array_values( self::language_tt_ids() ) ?: array( (int) $term->term_taxonomy_id );
		$types_in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$tt_in    = implode( ',', array_fill( 0, count( $tt_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "INSERT IGNORE INTO {$wpdb->term_relationships} (object_id, term_taxonomy_id, term_order)
			SELECT p.ID, %d, 0 FROM {$wpdb->posts} p
			WHERE p.post_type IN ($types_in) AND p.post_status NOT IN ('auto-draft', 'inherit')
			AND NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr WHERE tr.object_id = p.ID AND tr.term_taxonomy_id IN ($tt_in))";
		$count = (int) $wpdb->query( $wpdb->prepare( $sql, array_merge( array( (int) $term->term_taxonomy_id ), $types, $tt_ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$taxonomies = Settings::taxonomies();
		if ( $taxonomies ) {
			$tax_in = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$terms_sql = "INSERT INTO {$wpdb->termmeta} (term_id, meta_key, meta_value)
				SELECT tt.term_id, %s, %s FROM {$wpdb->term_taxonomy} tt
				WHERE tt.taxonomy IN ($tax_in)
				AND NOT EXISTS (SELECT 1 FROM {$wpdb->termmeta} tm WHERE tm.term_id = tt.term_id AND tm.meta_key = %s)";
			$terms = (int) $wpdb->query( $wpdb->prepare( $terms_sql, array_merge( array( self::TERM_META, Settings::default_language() ), $taxonomies, array( self::TERM_META ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( $terms ) {
				self::flush_cache_group( 'term_meta' );
				wp_cache_set_terms_last_changed();
			}
		}
		if ( $count ) {
			wp_update_term_count_now( array( (int) $term->term_taxonomy_id ), self::TAXONOMY );
			self::flush_cache_group( self::TAXONOMY . '_relationships' );
			wp_cache_set_terms_last_changed();
			wp_cache_set_posts_last_changed();
		}
		return $count;
	}

	private static function flush_cache_group( string $group ): void {
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( $group );
		} else {
			wp_cache_flush();
		}
	}
}
