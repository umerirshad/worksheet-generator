<?php
/**
 * Frontend asset registration and loading.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Assets {
	/**
	 * Register shared frontend CSS on the normal enqueue hook.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_styles' ) );
	}

	/**
	 * Register, without enqueueing, the scoped placeholder stylesheet.
	 *
	 * @return void
	 */
	public function register_styles() {
		wp_register_style(
			'wsg-frontend',
			WSG_URL . 'assets/css/frontend.css',
			array(),
			WSG_VERSION
		);

		wp_register_script(
			'wsg-frontend',
			WSG_URL . 'assets/js/frontend.js',
			array(),
			WSG_VERSION,
			true
		);
	}

	/**
	 * Enqueue styles when a shortcode actually renders.
	 *
	 * @return void
	 */
	public function enqueue_frontend() {
		if ( ! wp_style_is( 'wsg-frontend', 'registered' ) ) {
			$this->register_styles();
		}

		wp_enqueue_style( 'wsg-frontend' );
		if ( ! wp_script_is( 'wsg-frontend', 'registered' ) ) {
			$this->register_styles();
		}
		wp_enqueue_script( 'wsg-frontend' );
	}
}
