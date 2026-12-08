<?php
/**
 * REST API: campos wpsl_lang e wpsl_translations nos tipos traduzíveis e filtro ?wpsl_lang=en
 * nas listagens de posts e termos.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Integração com a REST API do WordPress.
 */
final class Rest {

	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		foreach ( Settings::post_types() as $post_type ) {
			$object = get_post_type_object( $post_type );
			if ( ! $object || ! $object->show_in_rest ) {
				continue;
			}
			register_rest_field(
				$post_type,
				'wpsl_lang',
				array(
					'get_callback'    => static fn( $data ) => Content::get_language( (int) $data['id'] ),
					'update_callback' => array( __CLASS__, 'update_language' ),
					'schema'          => array(
						'description' => __( 'Idioma do conteúdo (slug).', 'wp-site-lang' ),
						'type'        => 'string',
						'enum'        => Settings::slugs(),
						'context'     => array( 'view', 'edit' ),
					),
				)
			);
			register_rest_field(
				$post_type,
				'wpsl_translations',
				array(
					'get_callback' => static fn( $data ) => array_filter( Content::get_translations( (int) $data['id'] ), static fn( $id ) => 'publish' === get_post_status( $id ) || current_user_can( 'read_post', $id ) ),
					'schema'       => array(
						'description' => __( 'Traduções: idioma => ID.', 'wp-site-lang' ),
						'type'        => 'object',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
				)
			);
			add_filter( "rest_{$post_type}_query", array( __CLASS__, 'query_args' ), 10, 2 );
			add_filter( "rest_{$post_type}_collection_params", array( __CLASS__, 'collection_param' ) );
		}
		foreach ( Settings::taxonomies() as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			if ( ! $object || ! $object->show_in_rest ) {
				continue;
			}
			register_rest_field(
				$taxonomy,
				'wpsl_lang',
				array(
					'get_callback' => static fn( $data ) => Content::get_term_language( (int) $data['id'] ),
					'schema'       => array( 'type' => 'string', 'context' => array( 'view', 'edit' ), 'readonly' => true ),
				)
			);
			add_filter( "rest_{$taxonomy}_query", array( __CLASS__, 'query_args' ), 10, 2 );
			add_filter( "rest_{$taxonomy}_collection_params", array( __CLASS__, 'collection_param' ) );
		}
	}

	public static function collection_param( array $params ): array {
		$params['wpsl_lang'] = array(
			'description' => __( 'Só conteúdo deste idioma (slug) ou "all".', 'wp-site-lang' ),
			'type'        => 'string',
			'enum'        => array_merge( Settings::slugs(), array( 'all' ) ),
		);
		return $params;
	}

	public static function query_args( array $args, WP_REST_Request $request ): array {
		$lang = $request->get_param( 'wpsl_lang' );
		if ( is_string( $lang ) && ( 'all' === $lang || Settings::exists( $lang ) ) ) {
			$args['wpsl_lang'] = $lang;
		}
		return $args;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function update_language( $value, $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sem permissão para editar este conteúdo.', 'wp-site-lang' ), array( 'status' => 403 ) );
		}
		$result = Content::set_language( (int) $post->ID, (string) $value );
		return is_wp_error( $result ) ? new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) ) : true;
	}
}
