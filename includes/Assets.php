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
	private function use_file_versions(): bool {
		return ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG )
			|| in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
	}

	/** Defer development registration until render so unrelated pages never stat assets. */
	public function register_hooks() {
		if ( ! $this->use_file_versions() ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'register_styles' ) );
		}
	}

	/** Only the two fixed plugin-relative paths below reach this method. */
	private function version( string $relative_path ): string {
		if ( ! $this->use_file_versions() ) {
			return WSG_VERSION;
		}

		// Metadata may disappear during deployment, even after a successful existence check.
		$path     = WSG_DIR . $relative_path;
		$modified = is_file( $path ) ? @filemtime( $path ) : false;
		return false !== $modified && $modified > 0 ? (string) $modified : WSG_VERSION;
	}

	/** Register shared handles once, including when a block renders before the enqueue hook. */
	public function register_styles() {
		$style  = 'assets/css/frontend.css';
		$script = 'assets/js/frontend.js';

		if ( ! wp_style_is( 'wsg-frontend', 'registered' ) ) {
			wp_register_style( 'wsg-frontend', WSG_URL . $style, array(), $this->version( $style ) );
		}
		if ( ! wp_script_is( 'wsg-frontend', 'registered' ) ) {
			wp_register_script( 'wsg-frontend', WSG_URL . $script, array(), $this->version( $script ), true );
		}
	}

	/** WordPress deduplicates queued handles across shortcode instances. */
	public function enqueue_frontend() {
		$this->register_styles();
		wp_enqueue_style( 'wsg-frontend' );
		wp_enqueue_script( 'wsg-frontend' );
	}
}
