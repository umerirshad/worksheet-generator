<?php
/**
 * Shared input normalization and validation boundary.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Input;

use WorksheetGenerator\Domain\Theme\ThemeCatalog;
use WorksheetGenerator\Domain\Validation\ValidationError;
use WorksheetGenerator\Domain\Validation\ValidationResult;
use WorksheetGenerator\GeneratorRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WorksheetInputNormalizer {
	/** @var GeneratorRegistry */
	private $registry;

	public function __construct( GeneratorRegistry $registry ) {
		$this->registry = $registry;
	}

	public function normalize( $payload ) {
		$result = new ValidationResult();

		if ( ! is_array( $payload ) || array_diff( array_keys( $payload ), array( 'generator_id', 'title', 'source_lines', 'case_mode', 'theme_id', 'generator_config' ) ) ) {
			$result->add_error( new ValidationError( 'invalid_payload', '', __( 'Worksheet input must be an object.', 'worksheet-generator' ) ) );
			return $result;
		}

		$generator_id = isset( $payload['generator_id'] ) && is_string( $payload['generator_id'] ) ? $payload['generator_id'] : '';
		$definition   = $this->registry->get( $generator_id );
		if ( ! $definition ) {
			$result->add_error( new ValidationError( 'unknown_generator', 'generator_id', __( 'Select a supported worksheet generator.', 'worksheet-generator' ) ) );
			return $result;
		}

		$payload += array( 'title' => '', 'case_mode' => 'upper', 'theme_id' => ThemeCatalog::DEFAULT_ID, 'generator_config' => array() );
		if ( ! is_string( $payload['title'] ) ) {
			$result->add_error( new ValidationError( 'invalid_title', 'title', __( 'Enter a text title.', 'worksheet-generator' ) ) );
			return $result;
		}
		$title     = self::normalize_title( $payload['title'], $result );
		$case_mode = $payload['case_mode'];
		self::validate_case( $case_mode, $result );

		$theme_id = $payload['theme_id'];
		if ( ! ThemeCatalog::supports( $theme_id ) ) {
			$result->add_error( new ValidationError( 'invalid_theme', 'theme_id', __( 'Select a supported worksheet theme.', 'worksheet-generator' ) ) );
		}

		$config     = $this->configuration( $payload['generator_config'], $definition, $result );
		$grid_limit = isset( $config['rows'], $config['columns'] ) ? max( $config['rows'], $config['columns'] ) : null;
		$entries    = call_user_func( $definition['entry_validator'], $payload['source_lines'] ?? null, $definition, $grid_limit, $result );

		if ( ! $result->is_valid() ) {
			return $result;
		}

		$data = array(
			'generator_id'     => $generator_id,
			'title'            => '' !== $title ? $title : $this->resolve_label( $definition['label'] ),
			'source_lines'     => array_column( $entries, 'display' ),
			'case_mode'        => $case_mode,
			'theme_id'         => $theme_id,
			'generator_config' => $config,
		);
		$data['input_fingerprint'] = hash( 'sha256', wp_json_encode( $data ) );
		$data['entries'] = $entries;
		$result->set_data( $data );
		return $result;
	}

	/** Preserve an empty presentation title before generator-specific defaults. */
	public static function normalize_title( string $title, ValidationResult $result ): string {
		$title = EnglishText::normalize( $title );
		if ( null === $title ) {
			$result->add_error( new ValidationError( 'title_unsupported_characters', 'title', __( 'Use English letters, numbers, spaces and supported punctuation only.', 'worksheet-generator' ) ) );
			return '';
		}
		if ( strlen( $title ) > 48 ) {
			$result->add_error( new ValidationError( 'title_too_long', 'title', __( 'Use a worksheet title of 48 characters or fewer.', 'worksheet-generator' ) ) );
		}

		return $title;
	}

	public static function validate_case( $case_mode, ValidationResult $result ): void {
		if ( ! in_array( $case_mode, array( 'upper', 'lower' ), true ) ) {
			$result->add_error( new ValidationError( 'invalid_case', 'case_mode', __( 'Select uppercase or lowercase.', 'worksheet-generator' ) ) );
		}
	}

	private function configuration( $config, array $definition, ValidationResult $result ) {
		if ( ! is_array( $config ) ) {
			$result->add_error( new ValidationError( 'invalid_configuration', 'generator_config', __( 'Use valid worksheet settings.', 'worksheet-generator' ) ) );
			return array();
		}
		if ( $definition['grid'] ) {
			$valid = true;
			if ( array_diff( array_keys( $config ), $definition['options'] ) ) {
				$valid = false;
				$result->add_error( new ValidationError( 'unknown_configuration', 'generator_config', __( 'Remove unsupported grid settings.', 'worksheet-generator' ) ) );
			}
			$columns = array_key_exists( 'columns', $config ) ? $config['columns'] : GeneratorRegistry::GRID_DEFAULT;
			$rows    = array_key_exists( 'rows', $config ) ? $config['rows'] : GeneratorRegistry::GRID_DEFAULT;
			if ( ! is_int( $columns ) || $columns < GeneratorRegistry::GRID_MIN || $columns > GeneratorRegistry::GRID_MAX ) {
				$valid = false;
				/* translators: 1: minimum grid dimension, 2: maximum. */
				$result->add_error( new ValidationError( 'invalid_columns', 'generator_config.columns', sprintf( __( 'Columns must be between %1$d and %2$d.', 'worksheet-generator' ), GeneratorRegistry::GRID_MIN, GeneratorRegistry::GRID_MAX ) ) );
			}
			if ( ! is_int( $rows ) || $rows < GeneratorRegistry::GRID_MIN || $rows > GeneratorRegistry::GRID_MAX ) {
				$valid = false;
				/* translators: 1: minimum grid dimension, 2: maximum. */
				$result->add_error( new ValidationError( 'invalid_rows', 'generator_config.rows', sprintf( __( 'Rows must be between %1$d and %2$d.', 'worksheet-generator' ), GeneratorRegistry::GRID_MIN, GeneratorRegistry::GRID_MAX ) ) );
			}
			if ( array_key_exists( 'diagonals', $config ) && ! is_bool( $config['diagonals'] ) ) {
				$valid = false;
				$result->add_error( new ValidationError( 'invalid_diagonals', 'generator_config.diagonals', __( 'Select a valid diagonals setting.', 'worksheet-generator' ) ) );
			}
			if ( ! $valid ) {
				return array();
			}
			$config = array( 'columns' => $columns, 'rows' => $rows, 'diagonals' => ! empty( $config['diagonals'] ) );
		} elseif ( ! empty( $config ) ) {
			$result->add_error( new ValidationError( 'unknown_configuration', 'generator_config', __( 'This generator has no additional options.', 'worksheet-generator' ) ) );
			return array();
		}
		return $config;
	}

	private function resolve_label( $value ) {
		$label = is_callable( $value ) ? call_user_func( $value ) : $value;
		return is_scalar( $label ) ? (string) $label : '';
	}
}
