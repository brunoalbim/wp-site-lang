<?php
/**
 * Atualização pelo painel do WordPress a partir dos releases do GitHub.
 *
 * Funciona com repositório público ou privado:
 * - o cabeçalho "Update URI: https://github.com/brunoalbim/wp-site-lang" faz o WordPress
 *   perguntar a este filtro (update_plugins_github.com) se há versão nova;
 * - a versão vem do último release publicado (tag vX.Y.Z) com o asset wp-site-lang.zip;
 * - repositório privado exige um token só de leitura no wp-config.php
 *   (constante WPSL_GITHUB_TOKEN ou GITHUB_PLUGINS_TOKEN). O token nunca
 *   fica no código, no banco nem na URL do pacote.
 *
 * Arquivo padrão da skill desenvolvimento-plugins-wordpress
 * (references/atualizacao-github.md). Não altere a lógica por plugin: só as
 * constantes abaixo mudam. Correções vêm da skill e valem para todos os plugins.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Atualizador pelo GitHub Releases.
 */
final class Updater {

	/** Repositório no GitHub (owner/nome). */
	const REPO = 'brunoalbim/wp-site-lang';

	/** Slug do plugin: pasta e arquivo principal. */
	const SLUG = 'wp-site-lang';

	/** Asset anexado a cada release pelo workflow Release. */
	const ASSET = 'wp-site-lang.zip';

	/** Repositório privado: consulta e download exigem token. */
	const PRIVATE_REPO = false;

	/** Constante do wp-config.php com o token deste plugin. */
	const TOKEN_CONSTANT = 'WPSL_GITHUB_TOKEN';

	/** Constante compartilhada por todos os plugins privados do mesmo dono no site. */
	const SHARED_TOKEN_CONSTANT = 'GITHUB_PLUGINS_TOKEN';

	/** Cache da consulta ao GitHub. */
	const CACHE_KEY = 'wpsl_github_release';

	/** Validade do cache: 6 horas com release encontrado, 1 hora em falha. */
	const TTL = 21600;

	public static function boot(): void {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 4 );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), 10, 4 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ), 10, 2 );
	}

	public static function basename(): string {
		return plugin_basename( WPSL_FILE );
	}

	/** Token do wp-config.php: o do plugin ou o compartilhado. Vazio quando não há. */
	public static function token(): string {
		foreach ( array( self::TOKEN_CONSTANT, self::SHARED_TOKEN_CONSTANT ) as $name ) {
			if ( defined( $name ) && is_string( constant( $name ) ) && '' !== trim( constant( $name ) ) ) {
				return trim( constant( $name ) );
			}
		}
		return '';
	}

	/**
	 * Cabeçalhos das requisições à API do GitHub.
	 *
	 * @return array<string, string>
	 */
	private static function headers( string $accept ): array {
		$headers = array(
			'Accept'               => $accept,
			'User-Agent'           => 'wordpress-plugin-' . self::SLUG,
			'X-GitHub-Api-Version' => '2022-11-28',
		);
		$token   = self::token();
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		return $headers;
	}

	/**
	 * Filtro update_plugins_github.com: informa a versão do último release.
	 * O WordPress compara com a versão instalada e mostra a atualização.
	 *
	 * @param array|false $update      Resultado de outro filtro.
	 * @param array       $plugin_data Cabeçalho do plugin.
	 * @param string      $plugin_file Arquivo do plugin (pasta/arquivo.php).
	 * @param string[]    $locales     Idiomas.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file, $locales ) {
		if ( self::basename() !== $plugin_file ) {
			return $update;
		}
		$release = self::latest();
		if ( ! $release ) {
			return $update;
		}
		return array(
			'id'           => 'https://github.com/' . self::REPO,
			'slug'         => self::SLUG,
			'plugin'       => $plugin_file,
			'version'      => $release['version'],
			'url'          => self::PRIVATE_REPO ? '' : 'https://github.com/' . self::REPO,
			'package'      => $release['package'],
			'requires'     => (string) ( $plugin_data['RequiresWP'] ?? '' ),
			'requires_php' => (string) ( $plugin_data['RequiresPHP'] ?? '' ),
		);
	}

	/**
	 * Último release publicado, com cache.
	 *
	 * @return array{version:string,package:string,notes:string,published:string}|null
	 */
	public static function latest(): ?array {
		$cached = get_site_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && ! self::forced() ) {
			return '' !== ( $cached['version'] ?? '' ) ? $cached : null;
		}
		if ( self::PRIVATE_REPO && '' === self::token() ) {
			return null; // Sem token não há como consultar um repositório privado.
		}
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => self::headers( 'application/vnd.github+json' ),
			)
		);
		$release  = self::parse_release( null, self::PRIVATE_REPO );
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$release = self::parse_release( json_decode( (string) wp_remote_retrieve_body( $response ), true ), self::PRIVATE_REPO );
		}
		set_site_transient( self::CACHE_KEY, $release, '' !== $release['version'] ? self::TTL : 3600 );
		return '' !== $release['version'] ? $release : null;
	}

	/**
	 * Lê a resposta de releases/latest: versão da tag e endereço do asset.
	 * Público usa o link de download direto; privado usa o endereço do asset
	 * na API, baixado com o token por download().
	 *
	 * @param mixed $data    Resposta decodificada.
	 * @param bool  $private Repositório privado.
	 * @return array{version:string,package:string,notes:string,published:string}
	 */
	public static function parse_release( $data, bool $private ): array {
		$empty = array(
			'version'   => '',
			'package'   => '',
			'notes'     => '',
			'published' => '',
		);
		if ( ! is_array( $data ) || ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) ) {
			return $empty;
		}
		$version = ltrim( (string) ( $data['tag_name'] ?? '' ), 'vV' );
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
			return $empty;
		}
		foreach ( (array) ( $data['assets'] ?? array() ) as $asset ) {
			if ( ! is_array( $asset ) || self::ASSET !== ( $asset['name'] ?? '' ) ) {
				continue;
			}
			$package = (string) ( $private ? ( $asset['url'] ?? '' ) : ( $asset['browser_download_url'] ?? '' ) );
			$valid   = $private ? self::is_private_asset( $package, true ) : 0 === strpos( $package, 'https://github.com/' . self::REPO . '/releases/download/' );
			if ( ! $valid ) {
				return $empty;
			}
			return array(
				'version'   => $version,
				'package'   => $package,
				'notes'     => (string) ( $data['body'] ?? '' ),
				'published' => (string) ( $data['published_at'] ?? '' ),
			);
		}
		return $empty;
	}

	/** Endereço de asset deste repositório na API (só faz sentido em repositório privado). */
	public static function is_private_asset( string $package, bool $private = self::PRIVATE_REPO ): bool {
		return $private && 1 === preg_match( '#^https://api\.github\.com/repos/' . preg_quote( self::REPO, '#' ) . '/releases/assets/\d+$#', $package );
	}

	/**
	 * Filtro upgrader_pre_download: baixa o pacote de repositório privado.
	 * A API responde com redirecionamento para uma URL assinada e temporária;
	 * o token só vai na primeira requisição, nunca para o destino do redirecionamento.
	 *
	 * @param bool|string|WP_Error $reply      Resultado de outro filtro.
	 * @param string               $package    Endereço do pacote.
	 * @param mixed                $upgrader   Upgrader.
	 * @param array                $hook_extra Contexto.
	 * @return bool|string|WP_Error Caminho do arquivo baixado, erro ou $reply.
	 */
	public static function download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		if ( false !== $reply || ! self::is_private_asset( (string) $package ) ) {
			return $reply;
		}
		if ( '' === self::token() ) {
			/* translators: %s: nome da constante. */
			return new WP_Error( 'github_token_missing', sprintf( __( 'Defina %s no wp-config.php para baixar a atualização do repositório privado.', 'wp-site-lang' ), self::TOKEN_CONSTANT ) );
		}
		$response = wp_remote_get(
			(string) $package,
			array(
				'timeout'     => 30,
				'redirection' => 0,
				'headers'     => self::headers( 'application/octet-stream' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			if ( 0 !== strpos( $location, 'https://' ) ) {
				return new WP_Error( 'github_download_redirect', __( 'O GitHub não informou o endereço do pacote.', 'wp-site-lang' ) );
			}
			if ( ! function_exists( 'download_url' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			return download_url( $location, 300 );
		}
		if ( 200 === $code ) {
			$file = wp_tempnam( self::ASSET );
			if ( ! $file || false === file_put_contents( $file, wp_remote_retrieve_body( $response ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				return new WP_Error( 'github_download_write', __( 'Não foi possível gravar o pacote baixado.', 'wp-site-lang' ) );
			}
			return $file;
		}
		/* translators: %d: código HTTP. */
		return new WP_Error( 'github_download_failed', sprintf( __( 'O GitHub respondeu %d ao baixar o pacote. Confira o token e o acesso ao repositório.', 'wp-site-lang' ), $code ) );
	}

	/**
	 * Filtro plugins_api: janela "Ver detalhes" com as notas do release.
	 *
	 * @param false|object|array $result Resultado de outro filtro.
	 * @param string             $action Ação.
	 * @param object             $args   Argumentos (slug).
	 * @return false|object|array
	 */
	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$release = self::latest();
		if ( ! $release ) {
			return $result;
		}
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$data  = get_plugin_data( WPSL_FILE, false, false );
		$notes = trim( $release['notes'] );
		return (object) array(
			'name'          => $data['Name'],
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => $data['Author'],
			'requires'      => $data['RequiresWP'],
			'requires_php'  => $data['RequiresPHP'],
			'last_updated'  => $release['published'],
			'homepage'      => self::PRIVATE_REPO ? '' : 'https://github.com/' . self::REPO,
			'download_link' => self::PRIVATE_REPO ? '' : $release['package'],
			'sections'      => array(
				'description' => esc_html( $data['Description'] ),
				'changelog'   => '' === $notes ? '<p>' . esc_html__( 'Sem notas de versão.', 'wp-site-lang' ) . '</p>' : wpautop( esc_html( $notes ) ),
			),
		);
	}

	/**
	 * Aviso na lista de plugins quando o repositório é privado e falta o token.
	 *
	 * @param string[] $links Links da linha.
	 * @param string   $file  Plugin da linha.
	 * @return string[]
	 */
	public static function row_meta( $links, $file ) {
		if ( self::basename() === $file && self::PRIVATE_REPO && '' === self::token() ) {
			/* translators: %s: nome da constante. */
			$links[] = '<span style="color:#b32d2e">' . esc_html( sprintf( __( 'Atualizações pelo GitHub desligadas: defina %s no wp-config.php.', 'wp-site-lang' ), self::TOKEN_CONSTANT ) ) . '</span>';
		}
		return $links;
	}

	/** "Verificar novamente" em Painel › Atualizações ignora o cache. */
	private static function forced(): bool {
		return is_admin() && ! empty( $_GET['force-check'] ) && current_user_can( 'update_plugins' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Limpa o cache depois de atualizar este plugin.
	 *
	 * @param mixed $upgrader Upgrader.
	 * @param array $options  Contexto da atualização.
	 */
	public static function flush( $upgrader, $options ): void {
		$plugins = (array) ( $options['plugins'] ?? array() );
		if ( 'plugin' === ( $options['type'] ?? '' ) && in_array( self::basename(), $plugins, true ) ) {
			delete_site_transient( self::CACHE_KEY );
		}
	}
}
