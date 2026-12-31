<?php
/** Explicit administrator-driven schema upgrades. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSchemaUpgradeController {
	private const ACTION = 'wsg_upgrade_export_schema';
	private const BATCH_SIZE = 10;
	public const NETWORK_PENDING_OPTION = 'wsg_export_schema_network_pending';
	private const SITE_PENDING_OPTION = 'wsg_export_schema_upgrade_pending';

	public function register_hooks(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'upgrade' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'network_admin_notices', array( $this, 'notice' ) );
		add_action( 'wp_initialize_site', array( $this, 'initialize_site' ), 20, 2 );
		add_action( 'upgrader_process_complete', array( $this, 'mark_upgrade_pending' ), 10, 2 );
	}

	public function notice(): void {
		$network_upgrade = is_multisite() && function_exists( 'is_network_admin' ) && is_network_admin();
		$capability = $network_upgrade ? 'manage_network_options' : 'manage_options';
		if ( ! is_admin() || ! current_user_can( $capability ) ) {
			return;
		}
		$pending = $network_upgrade ? (bool) get_site_option( self::NETWORK_PENDING_OPTION, false ) : (bool) get_option( self::SITE_PENDING_OPTION, false );
		if ( ! $pending && ExportSchema::VERSION === (int) get_option( ExportSchema::VERSION_OPTION, 0 ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Worksheet Generator snapshot storage needs a database schema upgrade.', 'worksheet-generator' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		if ( $network_upgrade ) {
			echo '<input type="hidden" name="network" value="1">';
		}
		wp_nonce_field( $network_upgrade ? self::network_nonce_action( get_current_network_id(), 0 ) : self::ACTION );
		submit_button( $network_upgrade ? __( 'Run the bounded network upgrade', 'worksheet-generator' ) : __( 'Run the site schema upgrade', 'worksheet-generator' ), 'primary', 'submit', false );
		echo '</form></div>';
	}

	public function upgrade(): void {
		$network_upgrade = is_multisite() && isset( $_POST['network'] ) && '1' === wp_unslash( $_POST['network'] );
		if ( $network_upgrade ) {
			if ( ! current_user_can( 'manage_network_options' ) ) {
				wp_die( esc_html__( 'You are not allowed to upgrade the network schema.', 'worksheet-generator' ), '', array( 'response' => 403 ) );
			}
		} elseif ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to upgrade the site schema.', 'worksheet-generator' ), '', array( 'response' => 403 ) );
		}
		$cursor = isset( $_POST['cursor'] ) ? absint( wp_unslash( $_POST['cursor'] ) ) : 0;
		$network_id = $network_upgrade ? get_current_network_id() : 0;
		if ( $network_upgrade && $network_id < 1 ) {
			wp_die( esc_html__( 'The current network could not be verified.', 'worksheet-generator' ), '', array( 'response' => 503 ) );
		}
		check_admin_referer( $network_upgrade ? self::network_nonce_action( $network_id, $cursor ) : self::ACTION );
		if ( ! $network_upgrade ) {
			if ( ! ExportSchema::install_or_upgrade() ) {
				wp_die( esc_html__( 'The site schema upgrade did not complete. You can retry it from the administrator notice.', 'worksheet-generator' ), '', array( 'response' => 503 ) );
			}
			delete_option( self::SITE_PENDING_OPTION );
			wp_die( esc_html__( 'Worksheet Generator site schema upgrade completed.', 'worksheet-generator' ) );
		}
		$this->upgrade_network_batch( $network_id );
	}

	/** Install a newly initialized site's schema in that explicit lifecycle. */
	public function initialize_site( \WP_Site $site, array $args ): void {
		switch_to_blog( (int) $site->blog_id );
		try {
			ExportSchema::install_or_upgrade();
		} finally {
			restore_current_blog();
		}
	}

	/** Mark an update as requiring an explicit administrator check, without migrating. */
	public function mark_upgrade_pending( $upgrader, $hook_extra ): void {
		if ( ! is_array( $hook_extra ) || 'update' !== ( $hook_extra['action'] ?? '' ) || 'plugin' !== ( $hook_extra['type'] ?? '' ) ) {
			return;
		}
		$plugin_file = plugin_basename( WSG_FILE );
		$updated_plugins = array();
		if ( is_string( $hook_extra['plugin'] ?? null ) ) {
			$updated_plugins[] = $hook_extra['plugin'];
		}
		if ( is_array( $hook_extra['plugins'] ?? null ) ) {
			foreach ( $hook_extra['plugins'] as $updated_plugin ) {
				if ( is_string( $updated_plugin ) ) {
					$updated_plugins[] = $updated_plugin;
				}
			}
		}
		if ( ! in_array( $plugin_file, $updated_plugins, true ) ) {
			return;
		}
		$network_active_plugins = is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
		if ( isset( $network_active_plugins[ $plugin_file ] ) ) {
			update_site_option( self::NETWORK_PENDING_OPTION, 1 );
			return;
		}
		update_option( self::SITE_PENDING_OPTION, 1, false );
	}

	private function upgrade_network_batch( int $network_id ): void {
		global $wpdb;
		$cursor = isset( $_POST['cursor'] ) ? absint( wp_unslash( $_POST['cursor'] ) ) : 0;
		$sites_table = $wpdb->blogs;
		$wpdb->last_error = '';
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT blog_id FROM {$sites_table} WHERE site_id = %d AND blog_id > %d AND deleted = 0 ORDER BY blog_id ASC LIMIT %d", $network_id, $cursor, self::BATCH_SIZE ) );
		if ( '' !== $wpdb->last_error || ! is_array( $ids ) ) {
			wp_die( esc_html__( 'The network site list is temporarily unavailable. Retry the upgrade.', 'worksheet-generator' ), '', array( 'response' => 503 ) );
		}
		if ( empty( $ids ) ) {
			if ( ! $this->clear_network_pending( $network_id ) ) {
				wp_die( esc_html__( 'The network upgrade could not be finalized. Retry the upgrade.', 'worksheet-generator' ), '', array( 'response' => 503 ) );
			}
			wp_die( esc_html__( 'Worksheet Generator network schema upgrade completed.', 'worksheet-generator' ) );
		}
		foreach ( $ids as $id ) {
			$id = (int) $id;
			switch_to_blog( $id );
			try {
				$ok = ExportSchema::install_or_upgrade();
			} finally {
				restore_current_blog();
			}
			if ( ! $ok ) {
				$this->continuation( $network_id, $cursor, true );
			}
			$cursor = $id;
		}
		$this->continuation( $network_id, $cursor, count( $ids ) === self::BATCH_SIZE );
	}

	private function continuation( int $network_id, int $cursor, bool $more ): void {
		if ( ! $more ) {
			if ( ! $this->clear_network_pending( $network_id ) ) {
				wp_die( esc_html__( 'The network upgrade could not be finalized. Retry the upgrade.', 'worksheet-generator' ), '', array( 'response' => 503 ) );
			}
			wp_die( esc_html__( 'Worksheet Generator network schema upgrade completed.', 'worksheet-generator' ) );
		}
		echo '<p>' . esc_html__( 'A bounded batch completed. Continue the network schema upgrade.', 'worksheet-generator' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="network" value="1"><input type="hidden" name="cursor" value="' . esc_attr( (string) $cursor ) . '">';
		wp_nonce_field( self::network_nonce_action( $network_id, $cursor ) );
		submit_button( __( 'Continue upgrade', 'worksheet-generator' ), 'primary', 'submit', false );
		echo '</form>';
		wp_die();
	}

	private static function network_nonce_action( int $network_id, int $cursor ): string {
		return self::ACTION . ':network:' . $network_id . ':cursor:' . $cursor;
	}

	private function clear_network_pending( int $network_id ): bool {
		global $wpdb;
		if ( $network_id < 1 || $network_id !== (int) get_current_network_id() || ! isset( $wpdb->sitemeta ) ) {
			return false;
		}

		$table = $wpdb->sitemeta;
		$wpdb->last_error = '';
		try {
			$row = $wpdb->get_row(
				$wpdb->prepare( "SELECT meta_id FROM {$table} WHERE site_id = %d AND meta_key = %s LIMIT 1", $network_id, self::NETWORK_PENDING_OPTION ),
				ARRAY_A
			);
		} catch ( \Throwable $exception ) {
			return false;
		}
		if ( '' !== $wpdb->last_error ) {
			return false;
		}
		if ( null === $row ) {
			self::invalidate_network_pending_cache( $network_id );
			return true;
		}
		if ( ! is_array( $row ) || ! isset( $row['meta_id'] ) || ! ctype_digit( (string) $row['meta_id'] ) || (int) $row['meta_id'] < 1 ) {
			return false;
		}

		$wpdb->last_error = '';
		try {
			$deleted = $wpdb->query(
				$wpdb->prepare( "DELETE FROM {$table} WHERE meta_id = %d AND site_id = %d AND meta_key = %s", (int) $row['meta_id'], $network_id, self::NETWORK_PENDING_OPTION )
			);
		} catch ( \Throwable $exception ) {
			self::invalidate_network_pending_cache( $network_id );
			return false;
		}
		// The query may have succeeded server-side before a connection error reached PHP.
		self::invalidate_network_pending_cache( $network_id );
		if ( '' !== $wpdb->last_error || 1 !== $deleted ) {
			return false;
		}

		$wpdb->last_error = '';
		try {
			$remaining = $wpdb->get_row(
				$wpdb->prepare( "SELECT meta_id FROM {$table} WHERE site_id = %d AND meta_key = %s LIMIT 1", $network_id, self::NETWORK_PENDING_OPTION ),
				ARRAY_A
			);
		} catch ( \Throwable $exception ) {
			return false;
		}
		return '' === $wpdb->last_error && null === $remaining;
	}

	/** Invalidate only this network option and its negative cache after direct SQL. */
	private static function invalidate_network_pending_cache( int $network_id ): void {
		wp_cache_delete( $network_id . ':' . self::NETWORK_PENDING_OPTION, 'site-options' );
		wp_cache_delete( $network_id . ':notoptions', 'site-options' );
	}
}
