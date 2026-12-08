<?php
/**
 * Remoção definitiva do plugin (Plugins › Excluir).
 *
 * Apague aqui tudo o que o plugin criou: options wpsl_*, transients, crons,
 * tabelas próprias e metadados. Não apague conteúdo do cliente (posts, mídia)
 * sem que isso esteja documentado no README.
 *
 * @package WPSiteLang
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_site_transient( 'wpsl_github_release' );
