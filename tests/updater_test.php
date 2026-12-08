<?php
/**
 * Atualizador pelo GitHub com stubs mínimos do WordPress.
 *
 * Uso: php tests/updater_test.php. Imprime "OK" ou a primeira asserção que falhou.
 * Não substitui o teste de atualização num WordPress real (ver README).
 */

namespace {
	define( 'ABSPATH', '/' );
	define( 'WPSL_FILE', '/plugins/wp-site-lang/wp-site-lang.php' );

	$GLOBALS['transients'] = array();
	$GLOBALS['http']       = array();
	$GLOBALS['requests']   = array();

	class WP_Error {
		public $code;
		public function __construct( $code = '', $message = '' ) { $this->code = $code; }
		public function get_error_code() { return $this->code; }
	}
	function is_wp_error( $v ) { return $v instanceof WP_Error; }
	function __( $s, $d = null ) { return $s; }
	function esc_html( $s ) { return $s; }
	function esc_html__( $s, $d = null ) { return $s; }
	function wpautop( $s ) { return "<p>{$s}</p>"; }
	function add_filter( ...$a ) {}
	function add_action( ...$a ) {}
	function is_admin() { return false; }
	function current_user_can( $c ) { return false; }
	function plugin_basename( $f ) { return 'wp-site-lang/wp-site-lang.php'; }
	function get_site_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
	function set_site_transient( $k, $v, $e = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
	function delete_site_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
	function wp_remote_get( $url, $args = array() ) {
		$GLOBALS['requests'][] = array( 'url' => $url, 'args' => $args );
		return array_shift( $GLOBALS['http'] );
	}
	function wp_remote_retrieve_response_code( $r ) { return $r['code'] ?? 0; }
	function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
	function wp_remote_retrieve_header( $r, $h ) { return $r['headers'][ $h ] ?? ''; }
	function download_url( $url, $timeout = 300 ) { $GLOBALS['downloaded'] = $url; return '/tmp/pacote.zip'; }

	function check( $ok, string $message ): void {
		if ( ! $ok ) {
			echo "FAIL: {$message}\n";
			exit( 1 );
		}
	}

	require dirname( __DIR__ ) . '/includes/class-updater.php';

	use WPSiteLang\Updater;

	$repo  = Updater::REPO;
	$asset = array(
		'name'                 => Updater::ASSET,
		'url'                  => "https://api.github.com/repos/{$repo}/releases/assets/123",
		'browser_download_url' => "https://github.com/{$repo}/releases/download/v1.2.3/" . Updater::ASSET,
	);
	$data  = array(
		'tag_name'     => 'v1.2.3',
		'body'         => "* Correção.",
		'published_at' => '2026-01-01T00:00:00Z',
		'assets'       => array( array( 'name' => 'outro.zip' ), $asset ),
	);

	// Leitura do release: público usa o link direto; privado, o endereço da API.
	$public = Updater::parse_release( $data, false );
	check( '1.2.3' === $public['version'], 'version from tag' );
	check( $asset['browser_download_url'] === $public['package'], 'public package is the download link' );
	$private = Updater::parse_release( $data, true );
	check( $asset['url'] === $private['package'], 'private package is the API asset' );
	check( '' === Updater::parse_release( array_merge( $data, array( 'draft' => true ) ), false )['version'], 'draft ignored' );
	check( '' === Updater::parse_release( array_merge( $data, array( 'prerelease' => true ) ), false )['version'], 'prerelease ignored' );
	check( '' === Updater::parse_release( array_merge( $data, array( 'tag_name' => 'beta' ) ), false )['version'], 'non-semver tag ignored' );
	check( '' === Updater::parse_release( array_merge( $data, array( 'assets' => array() ) ), false )['version'], 'missing asset ignored' );
	$foreign = $asset;
	$foreign['url'] = 'https://api.github.com/repos/outro/repo/releases/assets/1';
	check( '' === Updater::parse_release( array_merge( $data, array( 'assets' => array( $foreign ) ) ), true )['version'], 'asset of another repo rejected' );

	check( Updater::is_private_asset( $asset['url'], true ), 'private asset url' );
	check( ! Updater::is_private_asset( $asset['url'] . '/x', true ), 'asset url must end in the id' );
	check( ! Updater::is_private_asset( $asset['url'], false ), 'public never treated as private asset' );

	// Outros plugins passam direto pelo filtro.
	check( 'x' === Updater::check( 'x', array(), 'outro/outro.php', array() ), 'other plugin untouched' );

	if ( Updater::PRIVATE_REPO ) {
		// Sem token: não consulta o GitHub e avisa na lista de plugins.
		check( null === Updater::latest() && array() === $GLOBALS['requests'], 'private without token does not call GitHub' );
		check( 1 === count( Updater::row_meta( array(), 'wp-site-lang/wp-site-lang.php' ) ), 'missing token notice' );
		check( 'github_token_missing' === Updater::download( false, $asset['url'] )->get_error_code(), 'download needs token' );

		define( 'GITHUB_PLUGINS_TOKEN', 'token-de-teste' );
		check( 'token-de-teste' === Updater::token(), 'shared token constant' );
		check( array() === Updater::row_meta( array(), 'wp-site-lang/wp-site-lang.php' ), 'no notice with token' );

		// Consulta com o token e cache.
		$GLOBALS['http'][] = array( 'code' => 200, 'body' => json_encode( $data ) );
		$update            = Updater::check( false, array( 'RequiresWP' => '6.5' ), 'wp-site-lang/wp-site-lang.php', array() );
		check( '1.2.3' === $update['version'] && $asset['url'] === $update['package'], 'update offered' );
		check( 'Bearer token-de-teste' === $GLOBALS['requests'][0]['args']['headers']['Authorization'], 'token sent to the API' );
		Updater::latest();
		check( 1 === count( $GLOBALS['requests'] ), 'second check uses the cache' );

		// Download: token só na API; o redirecionamento assinado é baixado sem token.
		$GLOBALS['http'][] = array( 'code' => 302, 'headers' => array( 'location' => 'https://release-assets.githubusercontent.com/assinado' ) );
		check( '/tmp/pacote.zip' === Updater::download( false, $asset['url'] ), 'download returns the file' );
		$last = end( $GLOBALS['requests'] );
		check( 0 === $last['args']['redirection'] && 'application/octet-stream' === $last['args']['headers']['Accept'], 'asset requested without following redirects' );
		check( 'https://release-assets.githubusercontent.com/assinado' === $GLOBALS['downloaded'], 'signed url downloaded' );
		$GLOBALS['http'][] = array( 'code' => 404 );
		check( 'github_download_failed' === Updater::download( false, $asset['url'] )->get_error_code(), 'download error reported' );
		check( 'pulado' === Updater::download( 'pulado', $asset['url'] ), 'earlier filter result kept' );
	} else {
		$GLOBALS['http'][] = array( 'code' => 200, 'body' => json_encode( $data ) );
		$update            = Updater::check( false, array(), 'wp-site-lang/wp-site-lang.php', array() );
		check( '1.2.3' === $update['version'] && $asset['browser_download_url'] === $update['package'], 'update offered' );
		check( ! isset( $GLOBALS['requests'][0]['args']['headers']['Authorization'] ), 'public repo sends no token' );
		check( array() === Updater::row_meta( array(), 'wp-site-lang/wp-site-lang.php' ), 'public has no token notice' );
		check( false === Updater::download( false, $asset['browser_download_url'] ), 'public download left to WordPress' );
	}

	// Falha na consulta: nada oferecido, cache curto.
	$GLOBALS['transients'] = array();
	$GLOBALS['http'][]     = array( 'code' => 500 );
	check( null === Updater::latest(), 'failure offers nothing' );

	echo "OK\n";
}
