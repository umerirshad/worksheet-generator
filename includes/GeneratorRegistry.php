<?php
/**
 * Registry for generator definitions.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GeneratorRegistry {
	/** @var array<string, array<string, string>> */
	private $generators = array();

	/**
	 * Register the current placeholder generators.
	 *
	 * @return void
	 */
	public function register_defaults() {
		$this->register(
			'word-scramble',
			array(
				'label'   => static function () {
					return __( 'Word Scramble Generator', 'worksheet-generator' );
				},
				'message' => static function () {
					return __( 'This generator is currently under development.', 'worksheet-generator' );
				},
			)
		);
		$this->register(
			'word-search',
			array(
				'label'   => static function () {
					return __( 'Word Search Generator', 'worksheet-generator' );
				},
				'message' => static function () {
					return __( 'This generator is currently under development.', 'worksheet-generator' );
				},
			)
		);
	}

	/**
	 * Register a validated generator definition.
	 *
	 * @param string $id Generator identifier.
	 * @param array  $definition Display definition.
	 * @return bool
	 */
	public function register( $id, array $definition ) {
		$id = sanitize_key( $id );

		if (
			'' === $id
			|| isset( $this->generators[ $id ] )
			|| ! isset( $definition['label'], $definition['message'] )
			|| ( ! is_string( $definition['label'] ) && ! is_callable( $definition['label'] ) )
			|| ( ! is_string( $definition['message'] ) && ! is_callable( $definition['message'] ) )
		) {
			return false;
		}

		$this->generators[ $id ] = array(
			'label'   => $definition['label'],
			'message' => $definition['message'],
		);

		return true;
	}

	/**
	 * Register third-party definitions through the documented filter.
	 *
	 * @return void
	 */
	public function register_hooks() {
		$definitions = apply_filters( 'wsg_registered_generators', array(), $this );

		if ( ! is_array( $definitions ) ) {
			return;
		}

		foreach ( $definitions as $id => $definition ) {
			if ( is_array( $definition ) ) {
				$this->register( $id, $definition );
			}
		}
	}

	/**
	 * Determine whether an identifier is registered.
	 *
	 * @param string $id Generator identifier.
	 * @return bool
	 */
	public function has( $id ) {
		return is_string( $id ) && isset( $this->generators[ $id ] );
	}

	/**
	 * Get a definition or null.
	 *
	 * @param string $id Generator identifier.
	 * @return array<string, string>|null
	 */
	public function get( $id ) {
		return $this->has( $id ) ? $this->generators[ $id ] : null;
	}
}
