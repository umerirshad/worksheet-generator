<?php
/** Private transport wrapper; REST JSON serialization never contains PDF bytes. @package WorksheetGenerator */

namespace WorksheetGenerator\Api;

use WorksheetGenerator\Application\PdfExportResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PdfDownloadPayload implements \JsonSerializable {
	public function __construct(
		private readonly string $bytes,
		private readonly string $filename
	) {
		if ( '' === $bytes || ! preg_match( '/\A[a-z0-9-]+\.pdf\z/D', $filename ) ) {
			throw new \InvalidArgumentException( 'Invalid PDF download payload.' );
		}
	}

	public static function from_export( PdfExportResult $result ): self {
		return new self( $result->bytes, $result->filename );
	}

	public function bytes(): string {
		return $this->bytes;
	}

	public function filename(): string {
		return $this->filename;
	}

	/** Keep an unexpected JSON fallback free of worksheet bytes and metadata. */
	public function jsonSerialize(): object {
		return new \stdClass();
	}
}
