<?php
/**
 * Plugin Name: WP Site Lang — demo
 * Description: Só para o ambiente de demonstração. Registra o local de menu "Menu principal" no Twenty Twenty-Five (tema de blocos não tem) para mostrar os menus por idioma, desenha o menu no cabeçalho pelo shortcode [wpsl_demo_menu] e dá estilo ao seletor de idioma.
 */

defined( 'ABSPATH' ) || exit;

// Antes do WP Site Lang (prioridade 1000), que cria "Menu principal (English)" a partir deste local.
add_action(
	'after_setup_theme',
	static function () {
		register_nav_menus( array( 'primary' => 'Menu principal' ) );
	}
);

add_shortcode(
	'wpsl_demo_menu',
	static function () {
		if ( ! has_nav_menu( 'primary' ) ) {
			return '';
		}
		$menu = wp_nav_menu(
			array(
				'theme_location'  => 'primary',
				'container'       => 'nav',
				'container_class' => 'wpsl-demo-nav',
				'container_aria_label' => 'Menu principal',
				'menu_class'      => 'wpsl-demo-menu',
				'fallback_cb'     => false,
				'echo'            => false,
			)
		);
		return str_replace( array( "\n", "\t" ), '', (string) $menu );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_register_style( 'wpsl-demo', false, array(), '2' );
		wp_enqueue_style( 'wpsl-demo' );
		wp_add_inline_style(
			'wpsl-demo',
			'.wpsl-demo-menu,.wpsl-demo-menu .sub-menu{list-style:none;margin:0;padding:0}'
			. '.wpsl-demo-menu{display:flex;flex-wrap:wrap;gap:1.25rem;align-items:center}'
			. '.wpsl-demo-menu li{position:relative}'
			. '.wpsl-demo-menu a{text-decoration:none}'
			. '.wpsl-demo-menu .current-menu-item>a{text-decoration:underline;text-underline-offset:.3em}'
			. '.wpsl-demo-menu .sub-menu{display:none;position:absolute;left:0;top:100%;z-index:10;min-width:10rem;padding:.5rem .75rem;background:var(--wp--preset--color--base,#fff);box-shadow:0 4px 16px rgba(0,0,0,.12)}'
			. '.wpsl-demo-menu li:hover>.sub-menu,.wpsl-demo-menu li:focus-within>.sub-menu{display:block}'
			. '.wpsl-language-switcher{display:flex;gap:.5rem;list-style:none;margin:0;padding:0}'
			. '.wpsl-language-switcher a{text-decoration:none;padding:.15rem .45rem;border:1px solid currentColor;border-radius:4px;font-size:.85em}'
			. '.wpsl-language-switcher .is-current a{font-weight:700;border-width:2px}'
		);
	}
);
