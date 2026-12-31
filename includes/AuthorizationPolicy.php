<?php
/**
 * Centralized action-based authorization policy.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AuthorizationPolicy {
	/** @var GeneratorRegistry */
	private $registry;

	/** @var array<int, string> */
	private $public_actions = array( 'view_generator', 'validate_input' );

	/**
	 * @param GeneratorRegistry $registry Generator registry.
	 */
	public function __construct( GeneratorRegistry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Evaluate an action for a registered generator.
	 *
	 * @param string $action Action identifier.
	 * @param string $generator_id Registered generator identifier.
	 * @param array  $context Optional non-sensitive context.
	 * @return bool
	 */
	public function allows( $action, $generator_id, array $context = array() ) {
		$allowed = is_string( $action ) && in_array( $action, $this->public_actions, true ) && $this->registry->has( $generator_id );

		if ( 'generate_worksheet' === $action ) {
			$allowed = in_array( $generator_id, array( 'word-scramble', 'word-search' ), true ) && null !== $this->registry->module( $generator_id );
		}

		if ( 'create_export_snapshot' === $action ) {
			$allowed = in_array( $generator_id, array( 'word-scramble', 'word-search' ), true ) && null !== $this->registry->module( $generator_id );
		}

		if ( in_array( $action, array( 'download_worksheet_pdf', 'download_answer_key_pdf' ), true ) ) {
			$allowed = in_array( $generator_id, array( 'word-scramble', 'word-search' ), true ) && null !== $this->registry->module( $generator_id );
		}

		if ( ! $allowed ) {
			return false;
		}

		return (bool) apply_filters( 'wsg_generator_access_policy', $allowed, $action, $generator_id, $context );
	}
}
