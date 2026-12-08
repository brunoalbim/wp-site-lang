<?php
/**
 * Textos traduzidos de options: nome e descrição do site e campos das Configurações globais.
 *
 * O tema (ou outro plugin) registra a option e os campos traduzíveis:
 *
 *     wpsl_register_option( 'theme_global_options', array(
 *         'slogan'      => 'Slogan',
 *         'hours'       => array( 'label' => 'Horário', 'type' => 'textarea' ),
 *         'cta_url'     => array( 'label' => 'CTA (link)', 'type' => 'url' ),
 *     ) );
 *
 * Os valores de cada idioma extra ficam na option wpsl_option_translations. No site, em outro
 * idioma, get_option() devolve o valor traduzido no lugar do original (campo vazio = original),
 * então o helper do tema não muda. Admin, REST, MCP e WP-CLI continuam lendo o original.
 *
 * @package WPSiteLang
 */

namespace WPSiteLang;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Registro, leitura e gravação das traduções de options.
 */
final class Strings {

	public const OPTION = 'wpsl_option_translations';
	public const TYPES  = array( 'text', 'textarea', 'url' );

	/** @var array<string, array{label:string, fields:array<string, array{label:string, type:string}>, type:string}> */
	private static array $registry = array();

	public static function boot(): void {
		// Já no carregamento: o nome do site pode ser lido antes do init. Rótulos em label().
		self::register( 'blogname' );
		self::register( 'blogdescription' );
	}

	/**
	 * Rótulo da option no painel (as do core são traduzidas só na hora de exibir).
	 */
	public static function label( string $option ): string {
		if ( 'blogname' === $option ) {
			return __( 'Título do site', 'wp-site-lang' );
		}
		if ( 'blogdescription' === $option ) {
			return __( 'Descrição do site', 'wp-site-lang' );
		}
		return self::$registry[ $option ]['label'] ?? $option;
	}

	/**
	 * Registra uma option traduzível.
	 *
	 * @param string $option Nome da option.
	 * @param array  $fields Campos traduzíveis de uma option array: chave => rótulo ou
	 *                       chave => [label, type]. Vazio para option de valor único.
	 * @param string $label  Rótulo da option no painel.
	 * @param string $type   Tipo do valor único (text, textarea, url).
	 */
	public static function register( string $option, array $fields = array(), string $label = '', string $type = 'text' ): void {
		$option = trim( $option );
		if ( '' === $option ) {
			return;
		}
		$normalized = array();
		foreach ( $fields as $key => $field ) {
			$field = is_array( $field ) ? $field : array( 'label' => (string) $field );
			$field_type                  = (string) ( $field['type'] ?? 'text' );
			$normalized[ (string) $key ] = array(
				'label' => (string) ( $field['label'] ?? $key ),
				'type'  => in_array( $field_type, self::TYPES, true ) ? $field_type : 'text',
			);
		}
		$first                    = ! isset( self::$registry[ $option ] );
		self::$registry[ $option ] = array(
			'label'  => '' !== $label ? $label : $option,
			'fields' => array_merge( self::$registry[ $option ]['fields'] ?? array(), $normalized ),
			'type'   => in_array( $type, self::TYPES, true ) ? $type : 'text',
		);
		if ( $first ) {
			add_filter( 'option_' . $option, array( __CLASS__, 'filter_option' ), 20, 2 );
		}
	}

	public static function registry(): array {
		return self::$registry;
	}

	/**
	 * No site, em outro idioma, troca os campos traduzidos.
	 */
	public static function filter_option( $value, $option ) {
		if ( ! Router::is_frontend() ) {
			return $value;
		}
		$lang = Router::current();
		if ( $lang === Settings::default_language() ) {
			return $value;
		}
		return self::merge( $value, self::get( (string) $option, $lang ), ! empty( self::$registry[ $option ]['fields'] ) );
	}

	/**
	 * Aplica a tradução sobre o valor original. Função pura: vazio mantém o original.
	 */
	public static function merge( $value, $translation, bool $is_array_option ) {
		if ( ! $is_array_option ) {
			return is_string( $translation ) && '' !== $translation ? $translation : $value;
		}
		if ( ! is_array( $value ) || ! is_array( $translation ) ) {
			return $value;
		}
		foreach ( $translation as $key => $text ) {
			if ( is_string( $text ) && '' !== $text ) {
				$value[ $key ] = $text;
			}
		}
		return $value;
	}

	/**
	 * Tradução gravada (string para option de valor único, array para option array).
	 */
	public static function get( string $option, string $lang ) {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? ( $all[ $lang ][ $option ] ?? null ) : null;
	}

	/**
	 * Valor original, sem tradução.
	 */
	public static function original( string $option ) {
		remove_filter( 'option_' . $option, array( __CLASS__, 'filter_option' ), 20 );
		$value = get_option( $option );
		add_filter( 'option_' . $option, array( __CLASS__, 'filter_option' ), 20, 2 );
		return $value;
	}

	/**
	 * Grava a tradução de uma option registrada. Campos não registrados são recusados.
	 *
	 * @param string|array $values String (valor único) ou chave => texto. Texto vazio apaga.
	 * @return true|WP_Error
	 */
	public static function set( string $option, string $lang, $values ) {
		if ( ! isset( self::$registry[ $option ] ) ) {
			return new WP_Error( 'wpsl_unknown_option', sprintf( __( 'A option %s não está registrada como traduzível.', 'wp-site-lang' ), $option ) );
		}
		if ( ! Settings::exists( $lang ) || $lang === Settings::default_language() ) {
			return new WP_Error( 'wpsl_invalid_language', __( 'Informe um idioma extra (o principal é o valor original da option).', 'wp-site-lang' ) );
		}
		$entry = self::$registry[ $option ];
		$all   = get_option( self::OPTION, array() );
		$all   = is_array( $all ) ? $all : array();

		if ( ! $entry['fields'] ) {
			$clean = self::sanitize_value( is_scalar( $values ) ? (string) $values : '', $entry['type'] );
			if ( '' === $clean ) {
				unset( $all[ $lang ][ $option ] );
			} else {
				$all[ $lang ][ $option ] = $clean;
			}
		} else {
			if ( ! is_array( $values ) ) {
				return new WP_Error( 'wpsl_invalid_values', __( 'Envie os campos como chave => texto.', 'wp-site-lang' ) );
			}
			$current = is_array( $all[ $lang ][ $option ] ?? null ) ? $all[ $lang ][ $option ] : array();
			foreach ( $values as $key => $text ) {
				$key = (string) $key;
				if ( ! isset( $entry['fields'][ $key ] ) ) {
					return new WP_Error( 'wpsl_unknown_field', sprintf( __( 'O campo %1$s não é traduzível em %2$s.', 'wp-site-lang' ), $key, $option ) );
				}
				$clean = self::sanitize_value( is_scalar( $text ) ? (string) $text : '', $entry['fields'][ $key ]['type'] );
				if ( '' === $clean ) {
					unset( $current[ $key ] );
				} else {
					$current[ $key ] = $clean;
				}
			}
			if ( $current ) {
				$all[ $lang ][ $option ] = $current;
			} else {
				unset( $all[ $lang ][ $option ] );
			}
		}
		$all = array_filter( $all );
		update_option( self::OPTION, $all, true );
		return true;
	}

	public static function sanitize_value( string $value, string $type ): string {
		switch ( $type ) {
			case 'textarea':
				return sanitize_textarea_field( $value );
			case 'url':
				return esc_url_raw( trim( $value ) );
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Lista para agentes e painel: option, campo, rótulo, original e tradução por idioma.
	 */
	public static function export( ?string $lang = null ): array {
		$langs = $lang ? array( $lang ) : array_diff( Settings::slugs(), array( Settings::default_language() ) );
		$out   = array();
		foreach ( self::$registry as $option => $entry ) {
			$original = self::original( $option );
			$label    = self::label( $option );
			$fields   = $entry['fields'] ? $entry['fields'] : array( '' => array( 'label' => $label, 'type' => $entry['type'] ) );
			foreach ( $fields as $key => $field ) {
				$row = array(
					'option'   => $option,
					'field'    => $key,
					'label'    => $entry['fields'] ? $label . ' › ' . $field['label'] : $label,
					'type'     => $field['type'],
					'original' => '' === $key ? (string) $original : (string) ( is_array( $original ) ? ( $original[ $key ] ?? '' ) : '' ),
				);
				foreach ( $langs as $slug ) {
					$translation          = self::get( $option, $slug );
					$row['translations'][ $slug ] = '' === $key ? (string) ( is_string( $translation ) ? $translation : '' ) : (string) ( is_array( $translation ) ? ( $translation[ $key ] ?? '' ) : '' );
				}
				$out[] = $row;
			}
		}
		return $out;
	}
}
