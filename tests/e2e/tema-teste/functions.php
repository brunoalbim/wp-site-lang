<?php
add_action( 'after_setup_theme', function () {
	load_theme_textdomain( 'tema-teste', get_template_directory() . '/languages' );
	add_theme_support( 'title-tag' );
	register_nav_menus( array( 'primary' => 'Menu principal', 'footer' => 'Menu do rodapé' ) );
	if ( function_exists( 'wpsl_register_option' ) ) {
		wpsl_register_option( 'theme_global_options', array(
			'slogan'  => 'Slogan',
			'hours'   => array( 'label' => 'Horário', 'type' => 'textarea' ),
			'cta_url' => array( 'label' => 'CTA', 'type' => 'url' ),
		), 'Configurações globais' );
	}
} );
function tt_opt( $k ) { $o = get_option( 'theme_global_options', array() ); return is_array( $o ) ? ( $o[ $k ] ?? '' ) : ''; }
