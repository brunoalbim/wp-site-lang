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

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );

		// Módulos do plugin, um por arquivo:
		// require_once WPSL_DIR . 'includes/class-exemplo.php';
		// Exemplo::boot();
	}

	public static function load_textdomain(): void {
		load_plugin_textdomain( 'wp-site-lang', false, dirname( plugin_basename( WPSL_FILE ) ) . '/languages' );
	}

	/**
	 * Ativação: crie options padrão com add_option() (autoload só quando lido em toda página)
	 * e chame flush_rewrite_rules() se o plugin registrar CPTs ou rotas.
	 */
	public static function activate(): void {
	}

	/**
	 * Desativação: remova crons agendados (wp_clear_scheduled_hook) e caches temporários.
	 * Dados do cliente só são apagados no uninstall.php.
	 */
	public static function deactivate(): void {
		delete_site_transient( Updater::CACHE_KEY );
	}
}
