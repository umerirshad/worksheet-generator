<?php
/**
 * Worksheet generator shortcode controller.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

use WorksheetGenerator\Domain\Input\EnglishText;
use WorksheetGenerator\Domain\Theme\ThemeCatalog;
use WorksheetGenerator\Preview\PreviewFixture;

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

	public function register_hooks() {
		add_shortcode( 'worksheet_generator', array( $this, 'render' ) );
	}

	public function render( $atts ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts = shortcode_atts( array( 'type' => '' ), $atts, 'worksheet_generator' );
		$type = isset( $atts['type'] ) && is_scalar( $atts['type'] ) ? sanitize_key( (string) $atts['type'] ) : '';
		$id   = 'wsg-generator-' . wp_generate_uuid4();
		$this->assets->enqueue_frontend();

		$definition = $this->registry->get( $type );
		if ( '' === $type || ! $definition || ! $this->authorization->allows( 'view_generator', $type ) ) {
			return $this->render_message( $id, __( 'The requested worksheet generator is not available.', 'worksheet-generator' ) );
		}

		// Extensions registered before the built-in form shells supply their own display text.
		if ( ! in_array( $type, array( 'word-scramble', 'word-search' ), true ) ) {
			return sprintf(
				'<section id="%1$s" class="wsg-generator wsg-generator--%2$s" data-wsg-generator="%2$s" aria-labelledby="%1$s-title"><h2 id="%1$s-title" class="wsg-generator__title">%3$s</h2><p class="wsg-generator__message">%4$s</p></section>',
				esc_attr( $id ),
				esc_attr( $type ),
				esc_html( $this->resolve_text( $definition['label'] ) ),
				esc_html( $this->resolve_text( $definition['message'] ) )
			);
		}
		$scramble = 'word-scramble' === $type;
		$search   = 'word-search' === $type;
		$fixture  = PreviewFixture::for_generator( $type );
		$branding = WorksheetBranding::resolve( $type );
		$secure_exports = function_exists( 'is_ssl' ) && is_ssl();
		$rest_nonce = function_exists( 'is_user_logged_in' ) && is_user_logged_in() && function_exists( 'wp_create_nonce' )
			? wp_create_nonce( 'wp_rest' )
			: '';
		ob_start();
		?>
		<section id="<?php echo esc_attr( $id ); ?>" class="wsg-generator wsg-generator--<?php echo esc_attr( $type ); ?>" data-wsg-generator="<?php echo esc_attr( $type ); ?>" data-wsg-endpoint="<?php echo esc_url( rest_url( 'worksheet-generator/v1/generate' ) ); ?>"
			data-wsg-snapshot-endpoint="<?php echo esc_url( rest_url( 'worksheet-generator/v2/snapshots' ) ); ?>"
			data-wsg-owner-context-endpoint="<?php echo esc_url( rest_url( 'worksheet-generator/v2/owner-context' ) ); ?>"
			data-wsg-worksheet-pdf-endpoint="<?php echo esc_url( rest_url( 'worksheet-generator/v2/exports/worksheet' ) ); ?>"
			data-wsg-answer-key-pdf-endpoint="<?php echo esc_url( rest_url( 'worksheet-generator/v2/exports/answer-key' ) ); ?>"
			data-wsg-rest-nonce="<?php echo esc_attr( $rest_nonce ); ?>"
			data-wsg-pdf-secure="<?php echo $secure_exports ? '1' : '0'; ?>"
			data-wsg-input="<?php echo esc_attr( wp_json_encode( $fixture ) ); ?>"
			data-wsg-title-punctuation="<?php echo esc_attr( EnglishText::PUNCTUATION ); ?>"
			data-wsg-title-unsupported="<?php esc_attr_e( 'Use English letters, numbers, spaces and supported punctuation only.', 'worksheet-generator' ); ?>"
			data-wsg-title-limit="<?php esc_attr_e( 'Use a worksheet title of 48 characters or fewer.', 'worksheet-generator' ); ?>"
			data-wsg-creating="<?php esc_attr_e( 'Creating worksheet…', 'worksheet-generator' ); ?>"
			data-wsg-shuffling="<?php esc_attr_e( 'Shuffling…', 'worksheet-generator' ); ?>"
			data-wsg-pdf-preparing="<?php esc_attr_e( 'Preparing a private PDF copy from your current settings. Its arrangement may differ from the preview; both PDF downloads will match each other.', 'worksheet-generator' ); ?>"
			data-wsg-pdf-ready="<?php esc_attr_e( 'Your PDF download is ready.', 'worksheet-generator' ); ?>"
			data-wsg-pdf-expired="<?php esc_attr_e( 'This worksheet has expired. Create the worksheet again before downloading.', 'worksheet-generator' ); ?>"
			data-wsg-pdf-unavailable="<?php esc_attr_e( 'PDF downloads are unavailable for this request. Reload the page and try again.', 'worksheet-generator' ); ?>"
			data-wsg-pdf-failed="<?php esc_attr_e( 'The PDF could not be prepared. Your worksheet is unchanged. Please try again.', 'worksheet-generator' ); ?>"
			data-wsg-pdf-insecure="<?php esc_attr_e( 'PDF downloads require a secure HTTPS connection.', 'worksheet-generator' ); ?>"
			data-wsg-page="<?php /* translators: 1: current page, 2: total pages. */ esc_attr_e( 'Page %1$d of %2$d', 'worksheet-generator' ); ?>"
			<?php if ( $search ) : ?>
			data-wsg-no-fit="<?php esc_attr_e( 'The selected grid is too small for these words. Increase the grid size or reduce your word list.', 'worksheet-generator' ); ?>"
			data-wsg-search-exhausted="<?php esc_attr_e( 'We couldn’t fit all your words this time. Try again or increase the grid size.', 'worksheet-generator' ); ?>"
			data-wsg-search-help="<?php esc_attr_e( 'Find and circle each word in the grid.', 'worksheet-generator' ); ?>"
			data-wsg-bank-label="<?php esc_attr_e( 'Word bank', 'worksheet-generator' ); ?>"
			data-wsg-scroll-help="<?php esc_attr_e( 'Scroll sideways to see the full grid.', 'worksheet-generator' ); ?>"
			data-wsg-grid-label="<?php esc_attr_e( 'Word search letter grid', 'worksheet-generator' ); ?>"
			<?php endif; ?>
			data-wsg-sample-label="<?php esc_attr_e( 'Sample worksheet', 'worksheet-generator' ); ?>"
			data-wsg-errors-label="<?php esc_attr_e( 'Please correct the following entries:', 'worksheet-generator' ); ?>"
			data-wsg-unavailable="<?php echo esc_attr( __( "We couldn't create your worksheet. Please try again.", 'worksheet-generator' ) ); ?>" aria-labelledby="<?php echo esc_attr( $id ); ?>-title">
			<h2 id="<?php echo esc_attr( $id ); ?>-title" class="wsg-generator__sr-only"><?php echo esc_html( $this->resolve_text( $definition['label'] ) ); ?></h2>
			<div class="wsg-generator__layout">
				<aside class="wsg-generator__settings">
					<div class="wsg-generator__row"><h3><?php esc_html_e( 'Worksheet settings', 'worksheet-generator' ); ?></h3><button type="button" class="wsg-generator__link" data-wsg-reset><?php esc_html_e( 'Reset', 'worksheet-generator' ); ?></button></div>
					<form method="post" data-wsg-form novalidate>
						<label for="<?php echo esc_attr( $id ); ?>-title-input"><?php esc_html_e( 'Worksheet title', 'worksheet-generator' ); ?></label>
						<textarea id="<?php echo esc_attr( $id ); ?>-title-input" name="title" rows="1" aria-describedby="<?php echo esc_attr( $id ); ?>-title-help" placeholder="<?php esc_attr_e( 'Add a title', 'worksheet-generator' ); ?>"></textarea>
						<small id="<?php echo esc_attr( $id ); ?>-title-help"><?php esc_html_e( 'Supported punctuation', 'worksheet-generator' ); ?> <?php echo esc_html( implode( ' ', str_split( EnglishText::PUNCTUATION ) ) ); ?></small>
						<div class="wsg-generator__row"><label for="<?php echo esc_attr( $id ); ?>-words"><?php esc_html_e( 'Words', 'worksheet-generator' ); ?></label><small data-wsg-count data-wsg-max="<?php echo (int) $definition['max_entries']; ?>">0 / <?php echo esc_html( $definition['max_entries'] ); ?></small></div>
						<textarea id="<?php echo esc_attr( $id ); ?>-words" name="words" rows="7" placeholder="<?php esc_attr_e( 'One word or phrase per line', 'worksheet-generator' ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>-help"></textarea>
						<div class="wsg-generator__row"><small id="<?php echo esc_attr( $id ); ?>-help"><?php esc_html_e( 'Use one word or phrase per line.', 'worksheet-generator' ); ?></small><button type="button" class="wsg-generator__link" data-wsg-sample><?php esc_html_e( 'Load sample', 'worksheet-generator' ); ?></button></div>
						<div class="wsg-generator__row wsg-generator__row--fields"><div><label for="<?php echo esc_attr( $id ); ?>-case"><?php esc_html_e( 'Letter case', 'worksheet-generator' ); ?></label><select id="<?php echo esc_attr( $id ); ?>-case" name="case_mode"><option value="upper"><?php esc_html_e( 'Uppercase', 'worksheet-generator' ); ?></option><option value="lower"><?php esc_html_e( 'Lowercase', 'worksheet-generator' ); ?></option></select></div><div><label for="<?php echo esc_attr( $id ); ?>-theme"><?php esc_html_e( 'Theme', 'worksheet-generator' ); ?></label><select id="<?php echo esc_attr( $id ); ?>-theme" name="theme_id">
							<?php foreach ( ThemeCatalog::options() as $theme_id => $label ) : ?>
								<option value="<?php echo esc_attr( $theme_id ); ?>"><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></div></div>
						<?php if ( $search ) : ?>
						<div class="wsg-generator__row wsg-generator__row--fields"><div><label for="<?php echo esc_attr( $id ); ?>-columns"><?php esc_html_e( 'Columns', 'worksheet-generator' ); ?></label><input id="<?php echo esc_attr( $id ); ?>-columns" name="columns" type="number" min="<?php echo (int) GeneratorRegistry::GRID_MIN; ?>" max="<?php echo (int) GeneratorRegistry::GRID_MAX; ?>" value="<?php echo (int) GeneratorRegistry::GRID_DEFAULT; ?>"></div><div><label for="<?php echo esc_attr( $id ); ?>-rows"><?php esc_html_e( 'Rows', 'worksheet-generator' ); ?></label><input id="<?php echo esc_attr( $id ); ?>-rows" name="rows" type="number" min="<?php echo (int) GeneratorRegistry::GRID_MIN; ?>" max="<?php echo (int) GeneratorRegistry::GRID_MAX; ?>" value="<?php echo (int) GeneratorRegistry::GRID_DEFAULT; ?>"></div></div><label class="wsg-generator__check"><input name="diagonals" type="checkbox" checked> <?php esc_html_e( 'Include diagonals', 'worksheet-generator' ); ?></label>
						<?php endif; ?>
						<p class="wsg-generator__error" id="<?php echo esc_attr( $id ); ?>-error" data-wsg-error role="alert"></p><button type="submit" class="wsg-generator__primary" disabled><span data-wsg-submit-label><?php esc_html_e( 'Create Worksheet', 'worksheet-generator' ); ?></span> <span aria-hidden="true">→</span></button>
					</form>
				</aside>
				<section class="wsg-generator__preview" aria-label="<?php esc_attr_e( 'Worksheet preview', 'worksheet-generator' ); ?>"><div class="wsg-generator__row wsg-generator__preview-top"><h3><?php esc_html_e( 'Worksheet preview', 'worksheet-generator' ); ?></h3><div><button type="button" class="wsg-generator__secondary" data-wsg-action="shuffle" disabled><?php esc_html_e( 'Shuffle', 'worksheet-generator' ); ?></button> <button type="button" class="wsg-generator__secondary" data-wsg-action="print" disabled><?php esc_html_e( 'Print worksheet', 'worksheet-generator' ); ?></button></div></div><div class="wsg-generator__downloads"><button type="button" class="wsg-generator__secondary" disabled data-wsg-action="worksheet-pdf"><?php esc_html_e( 'Download Worksheet PDF', 'worksheet-generator' ); ?></button><button type="button" class="wsg-generator__secondary" disabled data-wsg-action="answer-key-pdf"><?php esc_html_e( 'Download Answer Key PDF', 'worksheet-generator' ); ?></button></div><p class="wsg-generator__pdf-help"><?php esc_html_e( 'The first PDF download creates a temporary worksheet from your current settings. Its random arrangement may differ from the preview; download the other PDF before changing settings to keep the files paired.', 'worksheet-generator' ); ?></p><p class="wsg-generator__notice" data-wsg-status role="status"></p>
					<div class="wsg-generator__desk"><div class="wsg-generator__paper wsg-generator__paper--<?php echo esc_attr( $type ); ?> wsg-generator__paper--theme-<?php echo esc_attr( ThemeCatalog::DEFAULT_ID ); ?>" data-wsg-paper data-wsg-paper-size="letter">
						<div class="wsg-paper__meta"><span><?php esc_html_e( 'Name', 'worksheet-generator' ); ?> <i></i></span><span><?php esc_html_e( 'Date', 'worksheet-generator' ); ?> <i></i></span></div>
						<div class="wsg-paper__banner"><div class="wsg-paper__illustrations"><?php echo $this->render_theme_illustrations(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
							<strong><?php echo esc_html( 'word-search' === $type ? __( 'Word Search', 'worksheet-generator' ) : __( 'Word Scramble', 'worksheet-generator' ) ); ?></strong>
							<h4 data-wsg-title></h4>
						</div>
						<div class="wsg-paper__empty" data-wsg-guide>
							<h4><?php esc_html_e( 'Your worksheet preview will appear here', 'worksheet-generator' ); ?></h4>
							<p data-wsg-initial><?php esc_html_e( 'Enter your words or load a sample to get started.', 'worksheet-generator' ); ?></p>
							<p data-wsg-pending hidden><?php esc_html_e( 'Choose Create Worksheet to use your words.', 'worksheet-generator' ); ?></p>
							<button type="button" data-wsg-sample><?php esc_html_e( 'Try a sample worksheet', 'worksheet-generator' ); ?></button>
						</div>
						<div data-wsg-content hidden></div>
						<?php if ( $scramble ) : ?><template data-wsg-fixture>
							<?php echo $this->render_scramble_template(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</template><?php endif; ?>
						<div class="wsg-paper__footer"><span class="wsg-paper__brand wsg-paper__brand--<?php echo esc_attr( $branding['color'] ); ?>"><?php /* Preserve literal entity-like text such as &amp; in this text node. */ echo htmlspecialchars( $branding['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ); ?></span> <span><?php esc_html_e( 'Student worksheet', 'worksheet-generator' ); ?></span></div>
					</div></div>
					<div class="wsg-generator__row wsg-generator__preview-bottom"><small><?php esc_html_e( 'US Letter · Portrait', 'worksheet-generator' ); ?></small><small data-wsg-summary role="status"></small></div></section>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	private function render_scramble_template() {
		$output = '<p class="wsg-paper__instructions">' . esc_html__( 'Unscramble each word and write it on the line.', 'worksheet-generator' ) . '</p>';
		$output .= '<div class="wsg-paper__scramble"><div class="wsg-paper__scramble-head"><span>' . esc_html__( 'No.', 'worksheet-generator' ) . '</span><span>' . esc_html__( 'Scrambled word', 'worksheet-generator' ) . '</span><span>' . esc_html__( 'Your answer', 'worksheet-generator' ) . '</span></div>';
		$output .= '<ol class="wsg-paper__questions"></ol></div>';
		return $output;
	}

	private function render_theme_illustrations() {
		return '<span class="wsg-paper__illustration wsg-paper__illustration--orbit" data-wsg-theme="orbit"><svg viewBox="0 0 130 90" aria-hidden="true" focusable="false"><path d="M17 12l3 9 9 3-9 3-3 9-3-9-9-3 9-3zM105 55l3 8 8 3-8 3-3 8-3-8-8-3 8-3z" fill="#ed9b31"/><ellipse cx="64" cy="49" rx="53" ry="11" fill="none" stroke="currentColor" stroke-width="3" transform="rotate(-22 64 49)"/><circle cx="64" cy="49" r="28" fill="#a3c9f9" stroke="currentColor" stroke-width="3"/><path d="M42 35q18 11 45 3M45 65q15-6 36 0" fill="none" stroke="#557fc5" stroke-width="4"/></svg></span><span class="wsg-paper__illustration wsg-paper__illustration--botanical" data-wsg-theme="botanical"><svg viewBox="0 0 130 90" aria-hidden="true" focusable="false"><path d="M64 78Q64 42 101 11M64 70L29 31" fill="none" stroke="currentColor" stroke-width="4"/><path d="M63 70Q15 63 15 15q49 3 48 55M64 52Q61 7 108 4q8 47-44 48z" fill="#54ab84" stroke="currentColor" stroke-width="2"/></svg></span><span class="wsg-paper__illustration wsg-paper__illustration--plain" data-wsg-theme="plain" aria-hidden="true"></span>';
	}

	private function render_message( $id, $message ) {
		return sprintf( '<section id="%1$s" class="wsg-generator wsg-generator--message" aria-labelledby="%1$s-title"><h2 id="%1$s-title" class="wsg-generator__title">%2$s</h2><p class="wsg-generator__message" role="alert">%3$s</p></section>', esc_attr( $id ), esc_html__( 'Worksheet Generator', 'worksheet-generator' ), esc_html( $message ) );
	}

	private function resolve_text( $value ) {
		$text = is_callable( $value ) ? call_user_func( $value ) : $value;
		return is_scalar( $text ) ? (string) $text : '';
	}
}
