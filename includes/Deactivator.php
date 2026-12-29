<?php
/**
 * Deactivation behavior.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Deactivator {
	/**
	 * Deactivate without deleting data or changing site structure.
	 *
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		if ( ! is_multisite() || ! $network_wide ) {
			Infrastructure\ExportCleanup::unschedule_current_site();
			return;
		}

		$network_id = get_current_network_id();
		$offset     = 0;
		$batch_size = 100;

		do {
			$site_ids = get_sites(
				array(
					'network_id' => $network_id,
					'number'     => $batch_size,
					'offset'     => $offset,
					'orderby'    => 'id',
					'order'      => 'ASC',
					'fields'     => 'ids',
				)
			);
			if ( ! is_array( $site_ids ) || empty( $site_ids ) ) {
				break;
			}

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				try {
					Infrastructure\ExportCleanup::unschedule_current_site();
				} finally {
					restore_current_blog();
				}
			}

			$offset += count( $site_ids );
		} while ( $batch_size === count( $site_ids ) );
	}
}
