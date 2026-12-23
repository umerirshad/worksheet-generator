<?php
/**
 * Registry for generator definitions.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

use WorksheetGenerator\Domain\Generator\GeneratorInterface;
use WorksheetGenerator\Domain\Input\EnglishEntryValidator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GeneratorRegistry {
	const GRID_MIN     = 5;
	const GRID_MAX     = 20;
	const GRID_DEFAULT = 12;

	/** @var array<string, array<string, mixed>> */
	private $generators = array();

	private $modules = array();

	public function bind_module( GeneratorInterface $module ) {
		$id = $module->get_slug();
		if ( ! $this->has( $id ) || isset( $this->modules[ $id ] ) ) {
			throw new \LogicException( 'Expected a registered, unbound generator.' );
		}
		$this->modules[ $id ] = $module;
	}

	public function module( $id ) {
		return is_string( $id ) ? ( $this->modules[ $id ] ?? null ) : null;
	}

	/**
	 * Register the built-in generator definitions.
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
					return __( 'Create a word scramble from your words and phrases.', 'worksheet-generator' );
				},
				'min_distinct'     => 2,
				'max_entries'      => 20,
				'max_entry_length' => 30,
				'options'          => array(),
			)
		);
		$this->register(
			'word-search',
			array(
				'label'   => static function () {
					return __( 'Word Search Generator', 'worksheet-generator' );
				},
				'message' => static function () {
					return __( 'Create a vocabulary grid from a list of words and phrases.', 'worksheet-generator' );
				},
				'grid'             => true,
				'min_distinct'     => 1,
				'max_entries'      => 17,
				'max_entry_length' => 20,
				'options'          => array( 'columns', 'rows', 'diagonals' ),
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
			|| ( isset( $definition['entry_validator'] ) && ! is_callable( $definition['entry_validator'] ) )
			|| ! isset( $definition['label'], $definition['message'] )
			|| ( ! is_string( $definition['label'] ) && ! is_callable( $definition['label'] ) )
			|| ( ! is_string( $definition['message'] ) && ! is_callable( $definition['message'] ) )
		) {
			return false;
		}

		$this->generators[ $id ] = array(
			'entry_validator'   => $definition['entry_validator'] ?? array( EnglishEntryValidator::class, 'validate' ),
			'min_entries'       => $definition['min_entries'] ?? 1,
			'min_letters'       => $definition['min_letters'] ?? 2,
			'min_distinct'      => $definition['min_distinct'] ?? 1,
			'grid'              => $definition['grid'] ?? false,
			'label'             => $definition['label'],
			'message'           => $definition['message'],
			'max_entries'      => isset( $definition['max_entries'] ) ? (int) $definition['max_entries'] : 20,
			'max_entry_length' => isset( $definition['max_entry_length'] ) ? (int) $definition['max_entry_length'] : 30,
			'options'          => isset( $definition['options'] ) && is_array( $definition['options'] ) ? array_values( $definition['options'] ) : array(),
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
