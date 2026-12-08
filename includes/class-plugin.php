<?php
/**
 * Inicialização do plugin: carrega os módulos e registra os hooks.
 *
 * Cada funcionalidade fica em um arquivo próprio em includes/ (class-<modulo>.php),
 * com um boot() chamado daqui. Este arquivo só orquestra.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

defined( 'ABSPATH' ) || exit;

/**
 * Ponto de entrada do plugin.
 */
final class Plugin {

	/** Módulos, na ordem de carga. Router vem cedo: lê o idioma da URL antes do tema. */
	/** Versão dos dados gravados (comparada com WPSL_VERSION a cada carga). */
	public const DB_VERSION_OPTION = 'wpsl_db_version';

	private const MODULES = array( 'settings', 'content', 'router', 'menus', 'switcher', 'seo', 'strings', 'admin', 'rest', 'cli', 'mcp' );

	public static function boot(): void {
		foreach ( self::MODULES as $module ) {
			require_once WPSL_DIR . 'includes/class-' . $module . '.php';
		}
		require_once WPSL_DIR . 'includes/functions.php';

		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_upgrade' ) );

		Settings::boot();
		Content::boot();
		Router::boot();
		Menus::boot();
		Switcher::boot();
		Seo::boot();
		Strings::boot();
		Admin::boot();
		Rest::boot();
		Cli::boot();
		Mcp::boot();
	}

	public static function load_textdomain(): void {
		load_plugin_textdomain( 'wp-site-lang', false, dirname( plugin_basename( WPSL_FILE ) ) . '/languages' );
	}

	/**
	 * Ativação: grava os idiomas padrão (idioma do site + inglês) e agenda a marcação do
	 * conteúdo existente com o idioma principal (feita no próximo init, com os CPTs registrados).
	 * Não há regra de reescrita: o prefixo é tratado na interpretação da URL.
	 */
	public static function activate(): void {
		add_option( Settings::OPTION, Settings::defaults( (string) get_option( 'WPLANG' ) ?: 'en_US' ) );
		update_option( Content::NEEDS_ASSIGN, 1, false );
		self::upgrade();
	}

	/**
	 * Atualização pelo painel não dispara a ativação: a migração roda quando a versão
	 * gravada difere de WPSL_VERSION. Cada passo é idempotente.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== WPSL_VERSION ) {
			self::upgrade();
		}
	}

	private static function upgrade(): void {
		add_option( Strings::OPTION, array() );
		// Migrações futuras: if ( version_compare( $from, 'X.Y.Z', '<' ) ) { … }.
		update_option( self::DB_VERSION_OPTION, WPSL_VERSION, false );
	}

	/**
	 * Desativação: remova crons agendados (wp_clear_scheduled_hook) e caches temporários.
	 * Dados do cliente só são apagados no uninstall.php.
	 */
	public static function deactivate(): void {
		delete_site_transient( Updater::CACHE_KEY );
		delete_transient( 'wpsl_assign_checked' );
	}
}
