<?php
/**
 * Painel: Configurações › Idiomas, coluna e filtro de idioma nas listas, caixa "Idioma"
 * no editor, botão "Criar tradução" e idioma dos termos.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

use WP_Post;
use WP_Query;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Telas de administração.
 */
final class Admin {

	public const PAGE = 'wp-site-lang';

	public static function boot(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_init', array( __CLASS__, 'list_hooks' ) );
		add_action( 'admin_post_wpsl_save_strings', array( __CLASS__, 'save_strings' ) );
		add_action( 'admin_post_wpsl_create_translation', array( __CLASS__, 'create_translation' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 20, 2 );
		add_action( 'pre_get_posts', array( __CLASS__, 'list_filter' ), 1 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'pre_insert_term', array( __CLASS__, 'term_insert_language' ), 10, 2 );
		add_action( 'created_term', array( __CLASS__, 'term_inserted' ), 99 );
		add_filter( 'plugin_action_links_' . plugin_basename( WPSL_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Termo novo pela tela do termo: o idioma escolhido vale já na checagem de nome e slug
	 * repetidos (Marketing em en ao lado de Marketing em pt).
	 */
	public static function term_insert_language( $term, $taxonomy ) {
		if ( null === Content::inserting() && Settings::is_translatable_taxonomy( (string) $taxonomy ) && isset( $_POST['wpsl_term_nonce'], $_POST['wpsl_term_lang'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpsl_term_nonce'] ) ), 'wpsl_term' ) ) {
			Content::set_inserting( sanitize_key( wp_unslash( $_POST['wpsl_term_lang'] ) ) );
		}
		return $term;
	}

	public static function term_inserted(): void {
		if ( isset( $_POST['wpsl_term_lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- só encerra o idioma aberto em term_insert_language.
			Content::set_inserting( null );
		}
	}

	/* ---------------------------------------------------------------------
	 * Configurações › Idiomas
	 * ------------------------------------------------------------------- */

	public static function menu(): void {
		add_options_page( __( 'Idiomas', 'wp-site-lang' ), __( 'Idiomas', 'wp-site-lang' ), 'manage_options', self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	public static function action_links( array $links ): array {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ), esc_html__( 'Configurar', 'wp-site-lang' ) ) );
		return $links;
	}

	public static function register_setting(): void {
		register_setting(
			'wpsl_settings_group',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_form' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Converte o formulário (linhas de idioma, "remover", "traduzir") nas configurações.
	 */
	public static function sanitize_form( $input ): array {
		if ( ! is_array( $input ) || ! isset( $input['form'] ) ) {
			return Settings::sanitize( $input );
		}
		$languages = array();
		foreach ( (array) ( $input['languages'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['remove'] ) || '' === trim( (string) ( $row['locale'] ?? '' ) ) ) {
				continue;
			}
			$languages[] = $row;
		}
		$translate_types = array_map( 'strval', (array) ( $input['translate_post_types'] ?? array() ) );
		$translate_taxes = array_map( 'strval', (array) ( $input['translate_taxonomies'] ?? array() ) );
		$settings        = Settings::sanitize(
			array(
				'default'             => $input['default'] ?? '',
				'languages'           => $languages,
				'excluded_post_types' => array_diff( array_keys( Settings::candidate_post_types() ), $translate_types ),
				'excluded_taxonomies' => array_diff( array_keys( Settings::candidate_taxonomies() ), $translate_taxes ),
			)
		);

		// Novos idiomas: tenta instalar o pacote de tradução do WordPress e marca o conteúdo antigo.
		$before = Settings::all();
		foreach ( $settings['languages'] as $language ) {
			self::install_language_pack( $language['locale'] );
		}
		if ( $before['excluded_post_types'] !== $settings['excluded_post_types'] || $before['default'] !== $settings['default'] ) {
			update_option( Content::NEEDS_ASSIGN, 1, false );
		}
		return $settings;
	}

	/**
	 * Baixa o pacote de idioma do core quando faltar (precisa da capability install_languages).
	 */
	public static function install_language_pack( string $locale ): void {
		if ( 'en_US' === $locale || ! current_user_can( 'install_languages' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		if ( in_array( $locale, get_available_languages(), true ) || ! wp_can_install_language_pack() ) {
			return;
		}
		wp_download_language_pack( $locale );
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe a aba.
		$tab  = isset( $_GET['tab'] ) && 'textos' === $_GET['tab'] ? 'textos' : 'idiomas';
		$base = admin_url( 'options-general.php?page=' . self::PAGE );
		echo '<div class="wrap"><h1>' . esc_html__( 'Idiomas', 'wp-site-lang' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper">';
		printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( $base ), 'idiomas' === $tab ? ' nav-tab-active' : '', esc_html__( 'Idiomas e conteúdo', 'wp-site-lang' ) );
		printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( add_query_arg( 'tab', 'textos', $base ) ), 'textos' === $tab ? ' nav-tab-active' : '', esc_html__( 'Textos traduzidos', 'wp-site-lang' ) );
		echo '</nav>';
		if ( 'textos' === $tab ) {
			self::render_strings();
		} else {
			self::render_languages();
		}
		echo '</div>';
	}

	private static function render_languages(): void {
		$settings = Settings::all();
		$name     = Settings::OPTION;
		echo '<form method="post" action="options.php">';
		settings_fields( 'wpsl_settings_group' );
		printf( '<input type="hidden" name="%s[form]" value="1">', esc_attr( $name ) );

		echo '<h2>' . esc_html__( 'Idiomas do site', 'wp-site-lang' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'O idioma principal fica sem prefixo na URL (/sobre/); os demais usam o slug como prefixo (/en/about/). O locale escolhe as traduções do WordPress e do tema (ex.: pt_BR, en_US, es_ES).', 'wp-site-lang' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr>';
		foreach ( array( __( 'Principal', 'wp-site-lang' ), __( 'Slug da URL', 'wp-site-lang' ), __( 'Locale', 'wp-site-lang' ), __( 'Nome', 'wp-site-lang' ), __( 'hreflang', 'wp-site-lang' ), __( 'Remover', 'wp-site-lang' ) ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$rows   = $settings['languages'];
		$rows[] = array( 'slug' => '', 'locale' => '', 'name' => '', 'hreflang' => '' );
		foreach ( $rows as $index => $language ) {
			$field = static fn( string $key ) => sprintf( '%s[languages][%d][%s]', $name, $index, $key );
			$new   = '' === $language['slug'];
			echo '<tr>';
			printf( '<td><input type="radio" name="%s[default]" value="%s"%s%s></td>', esc_attr( $name ), esc_attr( $language['slug'] ), checked( $settings['default'], $language['slug'], false ), $new ? ' disabled' : '' );
			printf( '<td><input type="text" class="small-text" name="%s" value="%s" placeholder="es"></td>', esc_attr( $field( 'slug' ) ), esc_attr( $language['slug'] ) );
			printf( '<td><input type="text" class="regular-text" style="width:8em" name="%s" value="%s" placeholder="es_ES"></td>', esc_attr( $field( 'locale' ) ), esc_attr( $language['locale'] ) );
			printf( '<td><input type="text" class="regular-text" name="%s" value="%s" placeholder="Español"></td>', esc_attr( $field( 'name' ) ), esc_attr( $language['name'] ) );
			printf( '<td><input type="text" class="small-text" style="width:6em" name="%s" value="%s" placeholder="es"></td>', esc_attr( $field( 'hreflang' ) ), esc_attr( $language['hreflang'] ) );
			if ( $new ) {
				echo '<td>' . esc_html__( '(novo idioma)', 'wp-site-lang' ) . '</td>';
			} else {
				printf( '<td><input type="checkbox" name="%s" value="1"%s></td>', esc_attr( $field( 'remove' ) ), disabled( $settings['default'], $language['slug'], false ) );
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Remover um idioma não apaga o conteúdo: os posts e termos dele continuam no banco, saem do site e voltam a aparecer se o idioma for cadastrado de novo.', 'wp-site-lang' ) . '</p>';

		echo '<h2>' . esc_html__( 'Conteúdo traduzível', 'wp-site-lang' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Desmarcados: o conteúdo é único e aparece igual em todos os idiomas.', 'wp-site-lang' ) . '</p><fieldset>';
		foreach ( Settings::candidate_post_types() as $type => $label ) {
			printf( '<label style="display:inline-block;margin-right:1.5em"><input type="checkbox" name="%s[translate_post_types][]" value="%s"%s> %s</label>', esc_attr( $name ), esc_attr( $type ), checked( ! in_array( $type, $settings['excluded_post_types'], true ), true, false ), esc_html( $label ) );
		}
		echo '</fieldset><fieldset style="margin-top:1em">';
		foreach ( Settings::candidate_taxonomies() as $taxonomy => $label ) {
			printf( '<label style="display:inline-block;margin-right:1.5em"><input type="checkbox" name="%s[translate_taxonomies][]" value="%s"%s> %s</label>', esc_attr( $name ), esc_attr( $taxonomy ), checked( ! in_array( $taxonomy, $settings['excluded_taxonomies'], true ), true, false ), esc_html( $label ) );
		}
		echo '</fieldset>';

		$menus = admin_url( 'nav-menus.php?action=locations' );
		echo '<h2>' . esc_html__( 'Menus', 'wp-site-lang' ) . '</h2><p>';
		printf(
			/* translators: %s: link para Aparência › Menus › Gerenciar localizações. */
			esc_html__( 'Cada localização de menu do tema ganha uma versão por idioma em %s. Sem menu no idioma, o menu principal é usado com os links trocados pelas traduções.', 'wp-site-lang' ),
			'<a href="' . esc_url( $menus ) . '">' . esc_html__( 'Aparência › Menus › Gerenciar localizações', 'wp-site-lang' ) . '</a>'
		);
		echo '</p>';
		submit_button();
		echo '</form>';
	}

	private static function render_strings(): void {
		$langs = array_diff( Settings::slugs(), array( Settings::default_language() ) );
		echo '<p class="description">' . esc_html__( 'Textos das opções do site em cada idioma. Campo vazio usa o texto original. O original é editado na própria tela da opção (Configurações › Geral, Configurações globais do tema…).', 'wp-site-lang' ) . '</p>';
		if ( ! $langs ) {
			echo '<p>' . esc_html__( 'Cadastre um segundo idioma para traduzir textos.', 'wp-site-lang' ) . '</p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wpsl_save_strings">';
		wp_nonce_field( 'wpsl_save_strings' );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Campo', 'wp-site-lang' ) . '</th><th>' . esc_html__( 'Original', 'wp-site-lang' ) . '</th>';
		foreach ( $langs as $slug ) {
			echo '<th>' . esc_html( Settings::language( $slug )['name'] ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( Strings::export() as $row ) {
			echo '<tr><td><strong>' . esc_html( $row['label'] ) . '</strong></td><td>' . nl2br( esc_html( $row['original'] ) ) . '</td>';
			foreach ( $langs as $slug ) {
				$input = sprintf( 'strings[%s][%s][%s]', $slug, $row['option'], '' === $row['field'] ? '_value' : $row['field'] );
				$value = $row['translations'][ $slug ] ?? '';
				if ( 'textarea' === $row['type'] ) {
					printf( '<td><textarea name="%s" rows="3" class="large-text">%s</textarea></td>', esc_attr( $input ), esc_textarea( $value ) );
				} else {
					printf( '<td><input type="%s" name="%s" value="%s" class="large-text"></td>', 'url' === $row['type'] ? 'url' : 'text', esc_attr( $input ), esc_attr( $value ) );
				}
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		submit_button();
		echo '</form>';
	}

	public static function save_strings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'wp-site-lang' ), 403 );
		}
		check_admin_referer( 'wpsl_save_strings' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cada valor é sanitizado em Strings::set().
		$input = isset( $_POST['strings'] ) && is_array( $_POST['strings'] ) ? wp_unslash( $_POST['strings'] ) : array();
		foreach ( $input as $lang => $options ) {
			foreach ( (array) $options as $option => $fields ) {
				$fields = (array) $fields;
				$values = array_key_exists( '_value', $fields ) ? (string) $fields['_value'] : $fields;
				Strings::set( (string) $option, sanitize_key( (string) $lang ), $values );
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'tab' => 'textos', 'updated' => 1 ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Listas de posts e termos
	 * ------------------------------------------------------------------- */

	public static function list_hooks(): void {
		if ( ! Settings::is_multilingual() ) {
			return;
		}
		foreach ( Settings::post_types() as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( __CLASS__, 'columns' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( __CLASS__, 'column' ), 10, 2 );
		}
		add_action( 'restrict_manage_posts', array( __CLASS__, 'list_dropdown' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'list_script' ) );
		add_filter( 'wp_count_posts', array( __CLASS__, 'list_counts' ), 10, 3 );
		foreach ( Settings::post_types() as $post_type ) {
			add_filter( "views_edit-{$post_type}", array( __CLASS__, 'list_views' ) );
		}
		foreach ( Settings::taxonomies() as $taxonomy ) {
			add_action( "{$taxonomy}_add_form_fields", array( __CLASS__, 'term_add_fields' ) );
			add_action( "{$taxonomy}_edit_form_fields", array( __CLASS__, 'term_edit_fields' ), 10, 2 );
			add_action( "created_{$taxonomy}", array( __CLASS__, 'save_term' ) );
			add_action( "edited_{$taxonomy}", array( __CLASS__, 'save_term' ) );
			add_filter( "manage_edit-{$taxonomy}_columns", array( __CLASS__, 'columns' ) );
			add_filter( "manage_{$taxonomy}_custom_column", array( __CLASS__, 'term_column' ), 10, 3 );
		}
	}

	public static function columns( array $columns ): array {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key || 'name' === $key ) {
				$out['wpsl'] = __( 'Idiomas', 'wp-site-lang' );
			}
		}
		if ( ! isset( $out['wpsl'] ) ) {
			$out['wpsl'] = __( 'Idiomas', 'wp-site-lang' );
		}
		return $out;
	}

	public static function column( string $column, int $post_id ): void {
		if ( 'wpsl' !== $column ) {
			return;
		}
		$own   = Content::get_language( $post_id );
		$map   = Content::get_translations( $post_id );
		$parts = array();
		foreach ( Settings::languages() as $slug => $language ) {
			$code = strtoupper( $slug );
			if ( $slug === $own ) {
				$parts[] = '<strong title="' . esc_attr( $language['name'] ) . '">' . esc_html( $code ) . '</strong>';
			} elseif ( isset( $map[ $slug ] ) ) {
				$parts[] = sprintf( '<a href="%s" title="%s">%s</a>', esc_url( (string) get_edit_post_link( $map[ $slug ] ) ), esc_attr( get_the_title( $map[ $slug ] ) ), esc_html( $code ) );
			} elseif ( current_user_can( 'edit_post', $post_id ) ) {
				$parts[] = sprintf( '<a href="%s" title="%s" style="opacity:.6">+%s</a>', esc_url( self::create_url( $post_id, $slug ) ), esc_attr( sprintf( __( 'Criar tradução em %s', 'wp-site-lang' ), $language['name'] ) ), esc_html( $code ) );
			}
		}
		echo implode( ' · ', $parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partes escapadas acima.
	}

	public static function term_column( $content, $column, $term_id ) {
		if ( 'wpsl' !== $column ) {
			return $content;
		}
		$own   = Content::get_term_language( (int) $term_id );
		$map   = Content::get_term_translations( (int) $term_id );
		$parts = array();
		foreach ( Settings::slugs() as $slug ) {
			if ( $slug === $own ) {
				$parts[] = '<strong>' . esc_html( strtoupper( $slug ) ) . '</strong>';
			} elseif ( isset( $map[ $slug ] ) ) {
				$parts[] = sprintf( '<a href="%s">%s</a>', esc_url( (string) get_edit_term_link( $map[ $slug ] ) ), esc_html( strtoupper( $slug ) ) );
			}
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Idioma da listagem de posts no painel: o escolhido no seletor, ou o principal.
	 * 'all' mostra todos os idiomas juntos.
	 */
	public static function list_language(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filtro de listagem.
		$requested = isset( $_GET['wpsl_lang'] ) ? sanitize_key( wp_unslash( $_GET['wpsl_lang'] ) ) : '';
		if ( 'all' === $requested || Settings::exists( $requested ) ) {
			return $requested;
		}
		return Settings::default_language();
	}

	/**
	 * Tipo de post da tela de listagem atual (edit.php), se ele for traduzível.
	 */
	private static function list_post_type(): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit' !== $screen->base || ! Settings::is_translatable_post_type( (string) $screen->post_type ) ) {
			return '';
		}
		return (string) $screen->post_type;
	}

	public static function list_dropdown( $post_type ): void {
		if ( ! Settings::is_translatable_post_type( (string) $post_type ) ) {
			return;
		}
		$current = self::list_language();
		echo '<label class="screen-reader-text" for="wpsl-list-lang">' . esc_html__( 'Idioma', 'wp-site-lang' ) . '</label>';
		echo '<select name="wpsl_lang" id="wpsl-list-lang">';
		foreach ( Settings::languages() as $slug => $language ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $slug ), selected( $current, $slug, false ), esc_html( $language['name'] ) );
		}
		printf( '<option value="all"%s>%s</option>', selected( $current, 'all', false ), esc_html__( 'Todos os idiomas', 'wp-site-lang' ) );
		echo '</select>';
	}

	public static function list_filter( WP_Query $query ): void {
		if ( $query->is_main_query() && '' !== self::list_post_type() ) {
			$query->set( 'wpsl_lang', self::list_language() );
		}
	}

	/**
	 * Na listagem, o seletor de idioma filtra ao mudar e "Adicionar" cria no idioma escolhido.
	 */
	public static function list_script(): void {
		$post_type = self::list_post_type();
		if ( '' === $post_type ) {
			return;
		}
		$lang = self::list_language();
		$new  = add_query_arg( array( 'post_type' => $post_type, 'wpsl_lang' => 'all' === $lang ? Settings::default_language() : $lang ), admin_url( 'post-new.php' ) );
		wp_add_inline_script(
			'common',
			sprintf(
				'document.addEventListener("DOMContentLoaded",function(){var s=document.getElementById("wpsl-list-lang");if(s){s.addEventListener("change",function(){var p=s.form.querySelector("input[name=paged]");if(p){p.value=1;}s.form.submit();});}document.querySelectorAll(".page-title-action").forEach(function(a){if(a.href.indexOf("post-new.php")>-1){a.href=%s;}});});',
				wp_json_encode( $new )
			)
		);
	}

	/**
	 * Contagens de status (Todos, Publicados, Rascunhos...) só do idioma da listagem.
	 *
	 * @param object $counts Contagens do wp_count_posts().
	 */
	public static function list_counts( $counts, $type, $perm ) {
		$lang = self::list_language();
		if ( 'all' === $lang || self::list_post_type() !== $type ) {
			return $counts;
		}
		static $cache = array();
		$key = $type . '|' . $perm . '|' . $lang;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		$exclude = Content::language_tt_ids();
		unset( $exclude[ $lang ] );
		$out = clone $counts;
		foreach ( array_keys( get_object_vars( $out ) ) as $status ) {
			$out->$status = 0;
		}
		global $wpdb;
		$sql  = "SELECT post_status, COUNT(*) AS num_posts FROM {$wpdb->posts} WHERE post_type = %s";
		$args = array( $type );
		if ( 'readable' === $perm && is_user_logged_in() ) {
			$object = get_post_type_object( $type );
			if ( $object && ! current_user_can( $object->cap->read_private_posts ) ) {
				$sql   .= ' AND (post_status != %s OR post_author = %d)';
				$args[] = 'private';
				$args[] = get_current_user_id();
			}
		}
		if ( $exclude ) {
			$sql .= " AND ID NOT IN (SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN (" . implode( ',', array_fill( 0, count( $exclude ), '%d' ) ) . '))';
			$args = array_merge( $args, array_values( $exclude ) );
		}
		$sql .= ' GROUP BY post_status';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- SQL montado acima só com placeholders.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) as $row ) {
			$out->{$row->post_status} = (int) $row->num_posts;
		}
		$cache[ $key ] = $out;
		return $out;
	}

	/**
	 * Links de status mantêm o idioma escolhido; "Meus" e "Fixos" contam só esse idioma.
	 *
	 * @param array<string, string> $views Links de status da listagem.
	 */
	public static function list_views( array $views ): array {
		$post_type = self::list_post_type();
		if ( '' === $post_type ) {
			return $views;
		}
		$lang = self::list_language();
		foreach ( $views as $key => $html ) {
			$views[ $key ] = (string) preg_replace_callback(
				'/href=([\'"])(.*?)\1/',
				static fn( $m ) => 'href="' . esc_url( add_query_arg( 'wpsl_lang', $lang, html_entity_decode( $m[2] ) ) ) . '"',
				$html
			);
		}
		if ( 'all' === $lang ) {
			return $views;
		}
		$exclude = Content::language_tt_ids();
		unset( $exclude[ $lang ] );
		$recount = array(
			'mine'   => array( 'author' => get_current_user_id() ),
			'sticky' => array( 'post__in' => array_map( 'intval', (array) get_option( 'sticky_posts', array() ) ) ),
		);
		foreach ( $recount as $key => $args ) {
			if ( ! isset( $views[ $key ] ) ) {
				continue;
			}
			if ( isset( $args['post__in'] ) && ! $args['post__in'] ) {
				unset( $views[ $key ] );
				continue;
			}
			$ids   = get_posts(
				array_merge(
					$args,
					array(
						'post_type'        => $post_type,
						'post_status'      => 'sticky' === $key ? 'publish' : array_values( get_post_stati( array( 'show_in_admin_all_list' => true ) ) ),
						'fields'           => 'ids',
						'posts_per_page'   => -1,
						'no_found_rows'    => true,
						'wpsl_lang'        => 'all',
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- mesma exclusão da listagem.
						'tax_query'        => $exclude ? array(
							array(
								'taxonomy' => Content::TAXONOMY,
								'field'    => 'term_taxonomy_id',
								'terms'    => array_values( $exclude ),
								'operator' => 'NOT IN',
							),
						) : array(),
					)
				)
			);
			$count = count( $ids );
			// Como o WordPress: "Meus" some quando é igual a "Todos".
			$all = 'mine' === $key ? array_sum( array_intersect_key( (array) wp_count_posts( $post_type, 'readable' ), array_flip( get_post_stati( array( 'show_in_admin_all_list' => true ) ) ) ) ) : -1;
			if ( 0 === $count || $count === $all ) {
				unset( $views[ $key ] );
				continue;
			}
			$views[ $key ] = (string) preg_replace( '/<span class="count">\(.*?\)<\/span>/', '<span class="count">(' . number_format_i18n( $count ) . ')</span>', $views[ $key ] );
		}
		return $views;
	}

	/* ---------------------------------------------------------------------
	 * Editor
	 * ------------------------------------------------------------------- */

	public static function meta_box(): void {
		if ( ! Settings::is_multilingual() ) {
			return;
		}
		foreach ( Settings::post_types() as $post_type ) {
			add_meta_box( 'wpsl-language', __( 'Idioma', 'wp-site-lang' ), array( __CLASS__, 'render_meta_box' ), $post_type, 'side', 'high' );
		}
	}

	public static function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'wpsl_meta_box', 'wpsl_meta_box_nonce' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- idioma sugerido pelo link "Adicionar".
		$requested = isset( $_GET['wpsl_lang'] ) ? sanitize_key( wp_unslash( $_GET['wpsl_lang'] ) ) : '';
		$own       = Content::has_language( $post->ID ) ? Content::get_language( $post ) : ( Settings::exists( $requested ) ? $requested : Settings::default_language() );
		$map       = Content::get_translations( $post->ID );
		echo '<p><label for="wpsl-lang-select">' . esc_html__( 'Idioma deste conteúdo', 'wp-site-lang' ) . '</label><br><select id="wpsl-lang-select" name="wpsl_lang_select" style="width:100%">';
		foreach ( Settings::languages() as $slug => $language ) {
			$taken = isset( $map[ $slug ] ) && $map[ $slug ] !== $post->ID;
			printf( '<option value="%s"%s%s>%s</option>', esc_attr( $slug ), selected( $own, $slug, false ), disabled( $taken, true, false ), esc_html( $language['name'] ) );
		}
		echo '</select></p><ul style="margin:0">';
		foreach ( Settings::languages() as $slug => $language ) {
			if ( $slug === $own ) {
				continue;
			}
			if ( isset( $map[ $slug ] ) ) {
				printf( '<li>%s: <a href="%s">%s</a> (%s)</li>', esc_html( $language['name'] ), esc_url( (string) get_edit_post_link( $map[ $slug ] ) ), esc_html( get_the_title( $map[ $slug ] ) ?: '#' . $map[ $slug ] ), esc_html( (string) get_post_status( $map[ $slug ] ) ) );
			} elseif ( 'auto-draft' !== $post->post_status ) {
				printf( '<li>%s: <a href="%s">%s</a></li>', esc_html( $language['name'] ), esc_url( self::create_url( $post->ID, $slug ) ), esc_html__( 'criar tradução', 'wp-site-lang' ) );
			}
		}
		echo '</ul>';
	}

	public static function save_meta_box( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['wpsl_meta_box_nonce'], $_POST['wpsl_lang_select'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpsl_meta_box_nonce'] ) ), 'wpsl_meta_box' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! Settings::is_translatable_post_type( $post->post_type ) ) {
			return;
		}
		$lang = sanitize_key( wp_unslash( $_POST['wpsl_lang_select'] ) );
		if ( Content::has_language( $post_id ) && Content::get_language( $post_id ) === $lang ) {
			return;
		}
		$result = Content::set_language( $post_id, $lang );
		if ( is_wp_error( $result ) ) {
			set_transient( 'wpsl_notice_' . get_current_user_id(), $result->get_error_message(), 60 );
		}
	}

	public static function create_url( int $post_id, string $lang ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=wpsl_create_translation&post=' . $post_id . '&lang=' . $lang ), 'wpsl_create_' . $post_id . '_' . $lang );
	}

	/**
	 * "Criar tradução": duplica como rascunho ligado e abre o editor.
	 */
	public static function create_translation(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$lang    = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
		check_admin_referer( 'wpsl_create_' . $post_id . '_' . $lang );
		$type = get_post_type_object( (string) get_post_type( $post_id ) );
		if ( ! $type || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( $type->cap->create_posts ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'wp-site-lang' ), 403 );
		}
		$new_id = Content::create_translation( $post_id, $lang );
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}
		wp_safe_redirect( (string) get_edit_post_link( $new_id, 'raw' ) );
		exit;
	}

	public static function notices(): void {
		$key     = 'wpsl_notice_' . get_current_user_id();
		$message = get_transient( $key );
		if ( $message ) {
			delete_transient( $key );
			printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( (string) $message ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Termos
	 * ------------------------------------------------------------------- */

	public static function term_add_fields( string $taxonomy ): void {
		wp_nonce_field( 'wpsl_term', 'wpsl_term_nonce' );
		echo '<div class="form-field"><label for="wpsl-term-lang">' . esc_html__( 'Idioma', 'wp-site-lang' ) . '</label><select id="wpsl-term-lang" name="wpsl_term_lang">';
		foreach ( Settings::languages() as $slug => $language ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $slug ), selected( Settings::default_language(), $slug, false ), esc_html( $language['name'] ) );
		}
		echo '</select></div>';
	}

	public static function term_edit_fields( WP_Term $term, string $taxonomy ): void {
		wp_nonce_field( 'wpsl_term', 'wpsl_term_nonce' );
		$own = Content::get_term_language( $term );
		$map = Content::get_term_translations( $term->term_id );
		echo '<tr class="form-field"><th scope="row"><label for="wpsl-term-lang">' . esc_html__( 'Idioma', 'wp-site-lang' ) . '</label></th><td><select id="wpsl-term-lang" name="wpsl_term_lang">';
		foreach ( Settings::languages() as $slug => $language ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $slug ), selected( $own, $slug, false ), esc_html( $language['name'] ) );
		}
		echo '</select></td></tr>';
		foreach ( Settings::languages() as $slug => $language ) {
			if ( $slug === $own ) {
				continue;
			}
			$options = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'wpsl_lang' => $slug ) );
			printf( '<tr class="form-field"><th scope="row">%s</th><td><select name="wpsl_term_translation[%s]"><option value="0">—</option>', esc_html( sprintf( __( 'Tradução em %s', 'wp-site-lang' ), $language['name'] ) ), esc_attr( $slug ) );
			foreach ( is_array( $options ) ? $options : array() as $option ) {
				printf( '<option value="%d"%s>%s</option>', (int) $option->term_id, selected( $map[ $slug ] ?? 0, $option->term_id, false ), esc_html( $option->name ) );
			}
			echo '</select></td></tr>';
		}
	}

	public static function save_term( int $term_id ): void {
		if ( ! isset( $_POST['wpsl_term_nonce'], $_POST['wpsl_term_lang'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpsl_term_nonce'] ) ), 'wpsl_term' ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$lang = sanitize_key( wp_unslash( $_POST['wpsl_term_lang'] ) );
		if ( Settings::exists( $lang ) ) {
			Content::set_term_language( $term_id, $lang );
		}
		if ( isset( $_POST['wpsl_term_translation'] ) && is_array( $_POST['wpsl_term_translation'] ) ) {
			$ids = array( $term_id );
			foreach ( array_map( 'absint', wp_unslash( $_POST['wpsl_term_translation'] ) ) as $other_lang => $other_id ) {
				if ( $other_id && $other_lang !== $lang ) {
					$ids[] = $other_id;
				}
			}
			$result = count( $ids ) > 1 ? Content::link_terms( $ids ) : null;
			if ( null === $result ) {
				Content::unlink_term( $term_id );
			} elseif ( is_wp_error( $result ) ) {
				set_transient( 'wpsl_notice_' . get_current_user_id(), $result->get_error_message(), 60 );
			}
		}
	}
}
