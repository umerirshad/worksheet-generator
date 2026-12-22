<?php
/**
 * Bounded JSON request decoder for worksheet REST routes.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WorksheetRequest {
	const MAX_BODY_BYTES = 16384;

	public static function oversized_request() {
		return new \WP_Error( 'wsg_invalid_input', __( 'Shorten the worksheet input and try again.', 'worksheet-generator' ), array( 'status' => 400, 'errors' => array() ) );
	}

	public static function decode( $request ) {
		$body = $request->get_body();
		if ( strlen( $body ) > self::MAX_BODY_BYTES ) {
			return self::oversized_request();
		}

		// Preserve JSON object/list distinctions, including empty and numeric-key objects.
		$input = json_decode( $body, false, 16 );
		if ( $input instanceof \stdClass ) {
			$input = get_object_vars( $input );
			if ( array_key_exists( 'generator_config', $input ) ) {
				$config = $input['generator_config'];
				$input['generator_config'] = $config instanceof \stdClass ? get_object_vars( $config ) : null;
			}
		} else {
			$input = null;
		}
		return $input;
	}
}
