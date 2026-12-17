<?php
/**
 * Worksheet generator shortcode controller.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ShortcodeController {
	/** @var GeneratorRegistry */
	private $registry;

	/** @var AuthorizationPolicy */
	private $authorization;

	/** @var Assets */
	private $assets;

	public function __construct( GeneratorRegistry $registry, AuthorizationPolicy $authorization, Assets $assets ) {
		$this->registry      = $registry;
		$this->authorization = $authorization;
		$this->assets        = $assets;
	}

	/**
	 * Register the public shortcode.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_shortcode( 'worksheet_generator', array( $this, 'render' ) );
	}

	/**
	 * Render a safe placeholder for a registered public generator.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts = shortcode_atts( array( 'type' => '' ), $atts, 'worksheet_generator' );
		$type = isset( $atts['type'] ) && is_scalar( $atts['type'] ) ? sanitize_key( (string) $atts['type'] ) : '';
		$id   = wp_unique_id( 'wsg-generator-' );

		$this->assets->enqueue_frontend();

		if ( '' === $type ) {
			return $this->render_message( $id, __( 'A worksheet generator type is required.', 'worksheet-generator' ) );
		}

		$definition = $this->registry->get( $type );

		if ( ! $definition ) {
			return $this->render_message( $id, __( 'The requested worksheet generator is not available.', 'worksheet-generator' ) );
		}

		if ( ! $this->authorization->allows( 'view_generator', $type ) ) {
			return $this->render_message( $id, __( 'You do not have access to this worksheet generator.', 'worksheet-generator' ) );
		}

		// Resolve and escape only when shortcode output is rendered, after init.
		$label   = $this->resolve_text( $definition['label'] );
		$message = $this->resolve_text( $definition['message'] );

		return sprintf(
			'<section id="%1$s" class="wsg-generator wsg-generator--%2$s" data-wsg-generator="%2$s" aria-labelledby="%1$s-title"><h2 id="%1$s-title" class="wsg-generator__title">%3$s</h2><p class="wsg-generator__message">%4$s</p></section>',
			esc_attr( $id ),
			esc_attr( $type ),
			$label,
			$message
		);
	}

	/**
	 * Render an accessible, non-sensitive error state.
	 *
	 * @param string $id Instance identifier.
	 * @param string $message Message.
	 * @return string
	 */
	private function render_message( $id, $message ) {
		return sprintf(
			'<section id="%1$s" class="wsg-generator wsg-generator--message" aria-labelledby="%1$s-title"><h2 id="%1$s-title" class="wsg-generator__title">%2$s</h2><p class="wsg-generator__message" role="alert">%3$s</p></section>',
			esc_attr( $id ),
			esc_html__( 'Worksheet Generator', 'worksheet-generator' ),
			esc_html( $message )
		);
	}

	/**
	 * Resolve a built-in or extension-provided display value and escape it once.
	 *
	 * Built-in callbacks contain literal gettext arguments for extraction. Extension
	 * callbacks may translate with their own text domain; string values remain
	 * supported and are treated as untrusted display text.
	 *
	 * @param string|callable $value Display value or lazy callback.
	 * @return string
	 */
	private function resolve_text( $value ) {
		$text = is_callable( $value ) ? call_user_func( $value ) : $value;

		return is_scalar( $text ) ? esc_html( (string) $text ) : '';
	}
}
