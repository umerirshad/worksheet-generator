<?php
/**
 * Main plugin coordinator.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance;

	/** @var GeneratorRegistry */
	private $registry;

	/** @var AuthorizationPolicy */
	private $authorization;

	/** @var Assets */
	private $assets;

	/** @var ShortcodeController */
	private $shortcode;

	/** @var Api\ValidationController */
	private $validation;

	/**
	 * Prevent duplicate initialization.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Get the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize plugin services and hooks once.
	 *
	 * @return void
	 */
	public function init() {
		if ( $this->initialized || ! $this->is_compatible() ) {
			return;
		}

		$this->registry      = new GeneratorRegistry();
		$this->authorization = new AuthorizationPolicy( $this->registry );
		$this->assets        = new Assets();
		$normalizer          = new Domain\Input\WorksheetInputNormalizer( $this->registry );
		$this->validation    = new Api\ValidationController( $normalizer, $this->authorization );
		$this->shortcode     = new ShortcodeController( $this->registry, $this->authorization, $this->assets );

		$this->registry->register_defaults();
		$capabilities = new Domain\Generator\GeneratorCapabilities( $this->registry->get( 'word-scramble' ) );
		$this->registry->bind_module( new Generators\WordScramble\WordScrambleGenerator( $capabilities ) );
		$search_capabilities = new Domain\Generator\GeneratorCapabilities( $this->registry->get( 'word-search' ) );
		$this->registry->bind_module( new Generators\WordSearch\WordSearchGenerator( $search_capabilities ) );
		$this->registry->register_hooks();
		$generation = new Api\GenerationController( $normalizer, $this->authorization, $this->registry, new Application\GeneratorExecutionService() );
		$generation->register_hooks();
		$this->assets->register_hooks();
		$this->shortcode->register_hooks();
		$this->validation->register_hooks();
		( new Infrastructure\ExportSchemaUpgradeController() )->register_hooks();
		( new Infrastructure\ExportCleanup() )->register_hooks();
		( new Api\OwnerContextController( new Export\KeyDerivation() ) )->register_hooks();

		$this->initialized = true;
	}

	/**
	 * Check the documented runtime baseline.
	 *
	 * @return bool
	 */
	private function is_compatible() {
		global $wp_version;

		return PHP_VERSION_ID >= 80100 && isset( $wp_version ) && version_compare( $wp_version, WSG_MINIMUM_WP, '>=' );
	}
}
