<?php
/**
 * Plugin Name:       WP Site Lang
 * Description:       Sites multilíngues sem plugin de terceiros: uma página por idioma, URLs com prefixo (/en/), slugs próprios, hreflang, menus e seletor de idioma, tradução de opções e ferramentas para agentes de IA (WP-CLI e Site MCP).
 * Version:           0.2.1
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Author:            Bruno Albim
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-site-lang
 * Domain Path:       /languages
 * Update URI:        https://github.com/brunoalbim/wp-site-lang
 *
 * @package WPSiteLang
 */

defined( 'ABSPATH' ) || exit;

// Mantenha igual ao Version do cabeçalho e ao Stable tag do readme.txt (bin/check-version.sh confere).
define( 'WPSL_VERSION', '0.2.1' );
define( 'WPSL_FILE', __FILE__ );
define( 'WPSL_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPSL_URL', plugin_dir_url( __FILE__ ) );

require_once WPSL_DIR . 'includes/class-plugin.php';
require_once WPSL_DIR . 'includes/class-updater.php';

register_activation_hook( __FILE__, array( '\WPSiteLang\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\WPSiteLang\Plugin', 'deactivate' ) );

\WPSiteLang\Plugin::boot();
\WPSiteLang\Updater::boot();
