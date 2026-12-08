<?php
/**
 * Regras puras de idioma: prefixo da URL, links, configurações e textos traduzidos.
 *
 * Uso: php tests/language_test.php. Imprime "OK" ou a primeira asserção que falhou.
 * O comportamento com o WordPress (rotas, consultas, menus, Rank Math, MCP) é testado no
 * wp-env, conforme o README.
 */

namespace {
	define( 'ABSPATH', '/' );

	function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
	function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
	function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
	function esc_url_raw( $s ) { return preg_match( '#^https?://#', $s ) ? $s : ''; }
	function rest_get_url_prefix() { return 'wp-json'; }
	function add_action( ...$a ) {}
	function add_filter( ...$a ) {}
	function __( $s, $d = '' ) { return $s; }
	$GLOBALS['wpsl_test_options'] = array();
	function get_option( $name, $default = false ) { return $GLOBALS['wpsl_test_options'][ $name ] ?? $default; }
	function update_option( $name, $value, $autoload = null ) { $GLOBALS['wpsl_test_options'][ $name ] = $value; return true; }
	class WP_Error {
		public function __construct( public string $code = '', public string $message = '' ) {}
		public function get_error_code(): string { return $this->code; }
	}

	function check( $ok, string $message ): void {
		if ( ! $ok ) {
			echo "FAIL: {$message}\n";
			exit( 1 );
		}
	}

	require dirname( __DIR__ ) . '/includes/class-content.php';
	require dirname( __DIR__ ) . '/includes/class-settings.php';
	require dirname( __DIR__ ) . '/includes/class-router.php';
	require dirname( __DIR__ ) . '/includes/class-strings.php';

	use WPSiteLang\Router;
	use WPSiteLang\Settings;
	use WPSiteLang\Strings;

	$slugs = array( 'pt', 'en', 'es' );

	// split_path: prefixo de idioma no começo do caminho.
	check( array( 'en', '/about/?a=1' ) === Router::split_path( '/en/about/?a=1', '', $slugs ), 'split /en/about/' );
	check( array( 'en', '/' ) === Router::split_path( '/en/', '', $slugs ), 'split /en/' );
	check( array( 'en', '/' ) === Router::split_path( '/en', '', $slugs ), 'split /en' );
	check( array( 'en', '/?s=x' ) === Router::split_path( '/en?s=x', '', $slugs ), 'split /en?s=x' );
	check( array( 'en', '/site/contato/' ) === Router::split_path( '/site/en/contato/', '/site', $slugs ), 'split em subpasta' );
	check( array( null, '/english/' ) === Router::split_path( '/english/', '', $slugs ), 'slug parecido não é prefixo' );
	check( array( null, '/fr/x/' ) === Router::split_path( '/fr/x/', '', $slugs ), 'idioma não cadastrado' );
	check( array( null, '/outra/en/' ) === Router::split_path( '/outra/en/', '/site', $slugs ), 'fora da home' );
	check( array( 'pt', '/sobre/' ) === Router::split_path( '/pt/sobre/', '', $slugs ), 'prefixo do principal é detectado (para redirecionar)' );

	// prefix_url: idempotente, troca prefixo e respeita o principal sem prefixo.
	$home = 'https://exemplo.com';
	check( 'https://exemplo.com/en/' === Router::prefix_url( 'https://exemplo.com/', $home, 'en', 'pt', $slugs ), 'home en' );
	check( 'https://exemplo.com/en/' === Router::prefix_url( 'https://exemplo.com', $home, 'en', 'pt', $slugs ), 'home sem barra' );
	check( 'https://exemplo.com/en/about/' === Router::prefix_url( 'https://exemplo.com/about/', $home, 'en', 'pt', $slugs ), 'página en' );
	check( 'https://exemplo.com/en/about/' === Router::prefix_url( 'https://exemplo.com/en/about/', $home, 'en', 'pt', $slugs ), 'idempotente' );
	check( 'https://exemplo.com/es/about/' === Router::prefix_url( 'https://exemplo.com/en/about/', $home, 'es', 'pt', $slugs ), 'troca de prefixo' );
	check( 'https://exemplo.com/sobre/' === Router::prefix_url( 'https://exemplo.com/en/sobre/', $home, 'pt', 'pt', $slugs ), 'principal sem prefixo' );
	check( 'https://exemplo.com/' === Router::prefix_url( 'https://exemplo.com/en/', $home, 'pt', 'pt', $slugs ), 'home do principal' );
	check( 'https://exemplo.com/en/?s=a' === Router::prefix_url( 'https://exemplo.com/?s=a', $home, 'en', 'pt', $slugs ), 'busca' );
	check( 'http://exemplo.com/en/x/' === Router::prefix_url( 'http://exemplo.com/x/', $home, 'en', 'pt', $slugs ), 'esquema diferente' );
	check( 'https://exemplo.com.br/x/' === Router::prefix_url( 'https://exemplo.com.br/x/', $home, 'en', 'pt', $slugs ), 'outro domínio não muda' );
	check( 'https://outro.com/x/' === Router::prefix_url( 'https://outro.com/x/', $home, 'en', 'pt', $slugs ), 'link externo não muda' );
	check( 'https://exemplo.com/site/en/x/' === Router::prefix_url( 'https://exemplo.com/site/x/', 'https://exemplo.com/site', 'en', 'pt', $slugs ), 'subpasta' );
	check( 'https://exemplo.com/entrar/' === Router::prefix_url( 'https://exemplo.com/entrar/', $home, null, 'pt', $slugs ), 'sem idioma, só tira prefixo' );

	// Caminhos que nunca recebem prefixo.
	check( Router::is_routable_path( '/' ) && Router::is_routable_path( '' ) && Router::is_routable_path( 'blog/page/2/' ) && Router::is_routable_path( '?s=a' ), 'caminhos do site' );
	check( ! Router::is_routable_path( 'wp-json/wp/v2' ) && ! Router::is_routable_path( '/wp-admin/' ) && ! Router::is_routable_path( 'wp-login.php' ), 'REST e admin' );
	check( ! Router::is_routable_path( 'sitemap_index.xml' ) && ! Router::is_routable_path( '/robots.txt' ), 'arquivos' );

	// Configurações.
	$clean = Settings::sanitize(
		array(
			'default'   => 'en',
			'languages' => array(
				array( 'slug' => 'pt', 'locale' => 'pt_BR' ),
				array( 'slug' => 'EN', 'locale' => 'en_US', 'name' => '<b>Inglês</b>' ),
				array( 'slug' => 'en', 'locale' => 'en_GB' ),
				array( 'slug' => 'x y', 'locale' => 'es_ES' ),
				array( 'slug' => '', 'locale' => 'fr_FR' ),
				array( 'slug' => 'de', 'locale' => 'nada errado' ),
			),
			'excluded_post_types' => array( 'servico', '<x>' ),
		)
	);
	check( 'en' === $clean['default'], 'principal mantido' );
	check( array( 'en', 'pt', 'fr' ) === array_column( $clean['languages'], 'slug' ), 'principal primeiro, duplicata, slug inválido e locale inválido descartados: ' . implode( ',', array_column( $clean['languages'], 'slug' ) ) );
	check( 'Inglês' === $clean['languages'][0]['name'], 'nome sem HTML' );
	check( 'Français' === $clean['languages'][2]['name'] && 'fr' === $clean['languages'][2]['hreflang'], 'nome e hreflang sugeridos' );
	check( array( 'servico', 'x' ) === $clean['excluded_post_types'], 'tipos excluídos sanitizados' );
	$fallback = Settings::sanitize( array( 'default' => 'zz', 'languages' => array( array( 'locale' => 'es_ES' ) ) ) );
	check( 'es' === $fallback['default'], 'principal inexistente vira o primeiro' );
	check( 'pt' === Settings::sanitize( array() )['default'], 'sem idiomas, pt_BR' );
	$defaults = Settings::defaults( 'pt_BR' );
	check( 'pt' === $defaults['default'] && array( 'pt', 'en' ) === array_column( $defaults['languages'], 'slug' ), 'padrão: pt + en' );
	check( array( 'en' ) === array_column( Settings::defaults( 'en_US' )['languages'], 'slug' ), 'site em inglês começa só com en' );

	// Textos traduzidos: vazio mantém o original.
	check( 'Test' === Strings::merge( 'Teste', 'Test', false ), 'valor único traduzido' );
	check( 'Teste' === Strings::merge( 'Teste', '', false ), 'valor único vazio' );
	check( array( 'a' => 'A en', 'b' => 'B' ) === Strings::merge( array( 'a' => 'A', 'b' => 'B' ), array( 'a' => 'A en', 'b' => '' ), true ), 'campos traduzidos' );
	check( 'x' === Strings::merge( 'x', array( 'a' => 'y' ), true ), 'option não array fica como está' );

	// Textos traduzidos: só options e campos registrados, idioma extra e valores sanitizados.
	$GLOBALS['wpsl_test_options']['wpsl_settings'] = array( 'default' => 'pt', 'languages' => array( array( 'locale' => 'pt_BR' ), array( 'locale' => 'en_US' ) ) );
	Settings::flush();
	Strings::register( 'theme_global_options', array( 'slogan' => 'Slogan', 'cta_url' => array( 'label' => 'CTA', 'type' => 'url' ) ) );
	$code = static fn( $result ) => $result instanceof WP_Error ? $result->get_error_code() : 'ok';
	check( 'wpsl_unknown_option' === $code( Strings::set( 'admin_email', 'en', 'x@y.z' ) ), 'option não registrada recusada' );
	check( 'wpsl_invalid_language' === $code( Strings::set( 'theme_global_options', 'pt', array( 'slogan' => 'x' ) ) ), 'idioma principal recusado' );
	check( 'wpsl_invalid_language' === $code( Strings::set( 'theme_global_options', 'fr', array( 'slogan' => 'x' ) ) ), 'idioma não cadastrado recusado' );
	check( 'wpsl_unknown_field' === $code( Strings::set( 'theme_global_options', 'en', array( 'cnpj' => '1' ) ) ), 'campo não traduzível recusado' );
	check( 'wpsl_invalid_values' === $code( Strings::set( 'theme_global_options', 'en', 'texto solto' ) ), 'campos sem chave recusados' );
	check( 'ok' === $code( Strings::set( 'theme_global_options', 'en', array( 'slogan' => '<b>Quality</b>', 'cta_url' => 'javascript:alert(1)' ) ) ), 'gravação aceita' );
	check( array( 'en' => array( 'theme_global_options' => array( 'slogan' => 'Quality' ) ) ) === $GLOBALS['wpsl_test_options']['wpsl_option_translations'], 'HTML removido e URL inválida descartada' );

	// language_errors: o painel avisa em vez de descartar o idioma digitado errado.
	check( array() === Settings::language_errors( array( array( 'slug' => 'pt', 'locale' => 'pt_BR', 'hreflang' => 'pt-BR' ), array( 'slug' => 'en', 'locale' => 'en_US', 'hreflang' => '' ), array( 'locale' => '' ) ) ), 'idiomas válidos e linha nova vazia sem erro' );
	check( 1 === count( Settings::language_errors( array( array( 'slug' => 'en', 'locale' => 'en-US' ) ) ) ), 'locale com hífen é erro' );
	check( 1 === count( Settings::language_errors( array( array( 'slug' => 'EN!', 'locale' => 'en_US' ) ) ) ), 'prefixo inválido é erro' );
	check( 1 === count( Settings::language_errors( array( array( 'slug' => 'en', 'locale' => 'en_US' ), array( 'slug' => 'en', 'locale' => 'en_GB' ) ) ) ), 'prefixo repetido é erro' );
	check( 1 === count( Settings::language_errors( array( array( 'locale' => 'pt_BR' ), array( 'locale' => 'pt_PT' ) ) ) ), 'prefixo sugerido repetido (pt) é erro' );
	check( 1 === count( Settings::language_errors( array( array( 'slug' => 'en', 'locale' => 'en_US', 'hreflang' => 'en_US' ) ) ) ), 'hreflang com sublinhado é erro' );
	check( array() === Settings::language_errors( array( array( 'slug' => 'pt-pt', 'locale' => 'pt_PT', 'hreflang' => 'pt-PT' ) ) ), 'prefixo com região é válido' );

	echo "OK\n";
}
