<?php
/**
 * Worksheet generator shortcode controller.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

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
		$fixture  = PreviewFixture::for_generator( $type );
		ob_start();
		?>
		<section id="<?php echo esc_attr( $id ); ?>" class="wsg-generator wsg-generator--<?php echo esc_attr( $type ); ?>" data-wsg-generator="<?php echo esc_attr( $type ); ?>" data-wsg-endpoint="<?php echo esc_url( rest_url( $scramble ? 'worksheet-generator/v1/generate' : 'worksheet-generator/v1/validate' ) ); ?>"
			<?php if ( $scramble ) : ?>
			data-wsg-creating="<?php esc_attr_e( 'Creating Worksheet…', 'worksheet-generator' ); ?>"
			data-wsg-shuffling="<?php esc_attr_e( 'Shuffling…', 'worksheet-generator' ); ?>"
			data-wsg-page="<?php /* translators: 1: current page, 2: total pages. */ esc_attr_e( 'Page %1$d of %2$d', 'worksheet-generator' ); ?>"
			<?php endif; ?>
			data-wsg-sample-label="<?php esc_attr_e( 'Sample worksheet', 'worksheet-generator' ); ?>"
			data-wsg-errors-label="<?php esc_attr_e( 'Please correct the following entries:', 'worksheet-generator' ); ?>"
			data-wsg-validating="<?php esc_attr_e( 'Validating worksheet settings…', 'worksheet-generator' ); ?>"
			data-wsg-valid="<?php esc_attr_e( 'Your worksheet settings are valid.', 'worksheet-generator' ); ?>"
			data-wsg-unavailable="<?php echo esc_attr( $scramble ? __( "We couldn't create your worksheet. Please try again.", 'worksheet-generator' ) : __( 'Settings could not be validated. Please try again.', 'worksheet-generator' ) ); ?>" aria-labelledby="<?php echo esc_attr( $id ); ?>-title">
			<h2 id="<?php echo esc_attr( $id ); ?>-title" class="wsg-generator__sr-only"><?php echo esc_html( $this->resolve_text( $definition['label'] ) ); ?></h2>
			<div class="wsg-generator__layout">
				<aside class="wsg-generator__settings">
					<div class="wsg-generator__row"><h3><?php esc_html_e( 'Worksheet settings', 'worksheet-generator' ); ?></h3><button type="button" class="wsg-generator__link" data-wsg-reset><?php esc_html_e( 'Reset', 'worksheet-generator' ); ?></button></div>
					<form method="post" data-wsg-form novalidate>
						<label for="<?php echo esc_attr( $id ); ?>-title-input"><?php esc_html_e( 'Worksheet title', 'worksheet-generator' ); ?></label>
						<input id="<?php echo esc_attr( $id ); ?>-title-input" name="title" type="text" placeholder="<?php esc_attr_e( 'Add a title', 'worksheet-generator' ); ?>">
						<div class="wsg-generator__row"><label for="<?php echo esc_attr( $id ); ?>-words"><?php esc_html_e( 'Words', 'worksheet-generator' ); ?></label><small data-wsg-count data-wsg-max="<?php echo (int) $definition['max_entries']; ?>">0 / <?php echo esc_html( $definition['max_entries'] ); ?></small></div>
						<textarea id="<?php echo esc_attr( $id ); ?>-words" name="words" rows="7" placeholder="<?php esc_attr_e( 'One word or phrase per line', 'worksheet-generator' ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>-help"></textarea>
						<div class="wsg-generator__row"><small id="<?php echo esc_attr( $id ); ?>-help"><?php esc_html_e( 'Use one word or phrase per line.', 'worksheet-generator' ); ?></small><button type="button" class="wsg-generator__link" data-wsg-sample><?php esc_html_e( 'Load sample', 'worksheet-generator' ); ?></button></div>
						<div class="wsg-generator__row wsg-generator__row--fields"><div><label for="<?php echo esc_attr( $id ); ?>-case"><?php esc_html_e( 'Letter case', 'worksheet-generator' ); ?></label><select id="<?php echo esc_attr( $id ); ?>-case" name="case_mode"><option value="upper"><?php esc_html_e( 'Uppercase', 'worksheet-generator' ); ?></option><option value="lower"><?php esc_html_e( 'Lowercase', 'worksheet-generator' ); ?></option></select></div><div><label for="<?php echo esc_attr( $id ); ?>-theme"><?php esc_html_e( 'Theme', 'worksheet-generator' ); ?></label><select id="<?php echo esc_attr( $id ); ?>-theme" name="theme_id"><option value="orbit"><?php esc_html_e( 'Orbit', 'worksheet-generator' ); ?></option><option value="botanical"><?php esc_html_e( 'Botanical', 'worksheet-generator' ); ?></option><option value="plain"><?php esc_html_e( 'Plain', 'worksheet-generator' ); ?></option></select></div></div>
						<?php if ( 'word-search' === $type ) : ?>
						<div class="wsg-generator__row wsg-generator__row--fields"><div><label for="<?php echo esc_attr( $id ); ?>-columns"><?php esc_html_e( 'Columns', 'worksheet-generator' ); ?></label><input id="<?php echo esc_attr( $id ); ?>-columns" name="columns" type="number" min="<?php echo (int) GeneratorRegistry::GRID_MIN; ?>" max="<?php echo (int) GeneratorRegistry::GRID_MAX; ?>" value="<?php echo (int) GeneratorRegistry::GRID_DEFAULT; ?>"></div><div><label for="<?php echo esc_attr( $id ); ?>-rows"><?php esc_html_e( 'Rows', 'worksheet-generator' ); ?></label><input id="<?php echo esc_attr( $id ); ?>-rows" name="rows" type="number" min="<?php echo (int) GeneratorRegistry::GRID_MIN; ?>" max="<?php echo (int) GeneratorRegistry::GRID_MAX; ?>" value="<?php echo (int) GeneratorRegistry::GRID_DEFAULT; ?>"></div></div><label class="wsg-generator__check"><input name="diagonals" type="checkbox" checked> <?php esc_html_e( 'Include diagonals', 'worksheet-generator' ); ?></label>
						<?php endif; ?>
						<p class="wsg-generator__error" id="<?php echo esc_attr( $id ); ?>-error" data-wsg-error role="alert"></p><button type="submit" class="wsg-generator__primary" disabled><?php echo esc_html( $scramble ? __( 'Create Worksheet', 'worksheet-generator' ) : __( 'Validate worksheet settings', 'worksheet-generator' ) ); ?> <span aria-hidden="true">→</span></button>
					</form>
				</aside>
				<section class="wsg-generator__preview" aria-label="<?php esc_attr_e( 'Worksheet preview', 'worksheet-generator' ); ?>"><div class="wsg-generator__row wsg-generator__preview-top"><h3><?php esc_html_e( 'Worksheet preview', 'worksheet-generator' ); ?></h3><div><button type="button" class="wsg-generator__secondary" data-wsg-action="shuffle" disabled><?php esc_html_e( 'Shuffle', 'worksheet-generator' ); ?></button> <button type="button" class="wsg-generator__secondary" data-wsg-action="print" disabled><?php esc_html_e( 'Print worksheet', 'worksheet-generator' ); ?></button></div></div><div class="wsg-generator__downloads"><button type="button" class="wsg-generator__secondary" disabled data-wsg-action="worksheet-pdf"><?php esc_html_e( 'Download Worksheet PDF', 'worksheet-generator' ); ?></button><button type="button" class="wsg-generator__secondary" disabled data-wsg-action="answer-key-pdf"><?php esc_html_e( 'Download Answer Key PDF', 'worksheet-generator' ); ?></button></div><p class="wsg-generator__notice" data-wsg-status role="status"></p>
					<div class="wsg-generator__desk"><div class="wsg-generator__paper wsg-generator__paper--<?php echo esc_attr( $type ); ?> wsg-generator__paper--theme-orbit" data-wsg-paper data-wsg-paper-size="letter">
						<div class="wsg-paper__meta"><span><?php esc_html_e( 'Name', 'worksheet-generator' ); ?> <i></i></span><span><?php esc_html_e( 'Date', 'worksheet-generator' ); ?> <i></i></span></div>
						<div class="wsg-paper__banner"><div class="wsg-paper__illustrations"><?php echo $this->render_theme_illustrations(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
							<strong><?php echo esc_html( 'word-search' === $type ? __( 'Word Search', 'worksheet-generator' ) : __( 'Word Scramble', 'worksheet-generator' ) ); ?></strong>
							<h4 data-wsg-title></h4>
						</div>
						<div class="wsg-paper__empty" data-wsg-guide>
							<h4><?php esc_html_e( 'Your worksheet preview will appear here', 'worksheet-generator' ); ?></h4>
							<p data-wsg-initial><?php esc_html_e( 'Enter your words or load a sample to get started.', 'worksheet-generator' ); ?></p>
							<p data-wsg-pending hidden><?php echo esc_html( $scramble ? __( 'Choose Create Worksheet to use your words.', 'worksheet-generator' ) : __( 'Check your custom words with Validate worksheet settings. Load a sample to see a worksheet.', 'worksheet-generator' ) ); ?></p>
							<button type="button" data-wsg-sample><?php esc_html_e( 'Try a sample worksheet', 'worksheet-generator' ); ?></button>
						</div>
						<div data-wsg-content hidden></div>
						<template data-wsg-fixture data-wsg-input="<?php echo esc_attr( wp_json_encode( array_intersect_key( $fixture, array_flip( array( 'title', 'words', 'config' ) ) ) ) ); ?>">
							<?php echo $this->render_fixture( $fixture, $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</template>
						<div class="wsg-paper__footer"><span class="wsg-paper__brand"><?php esc_html_e( 'Worksheet Studio', 'worksheet-generator' ); ?></span> <span><?php esc_html_e( 'Student worksheet', 'worksheet-generator' ); ?></span></div>
					</div></div>
					<div class="wsg-generator__row wsg-generator__preview-bottom"><small><?php esc_html_e( 'US Letter · Portrait', 'worksheet-generator' ); ?></small><small data-wsg-summary role="status"></small></div></section>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	private function render_fixture( array $fixture, $type ) {
		$output = '<p class="wsg-paper__instructions">' . esc_html( 'word-search' === $type ? __( 'Find and circle the words listed below.', 'worksheet-generator' ) : __( 'Unscramble each word and write it on the line.', 'worksheet-generator' ) ) . '</p>';
		if ( 'word-search' === $type ) {
			$output .= '<div class="wsg-paper__grid" style="--w:' . (int) $fixture['config']['columns'] . '">';
			foreach ( str_split( implode( '', $fixture['grid'] ) ) as $letter ) {
				$output .= '<span data-wsg-case-text>' . esc_html( $letter ) . '</span>';
			}
			$output .= '</div><div class="wsg-paper__bank">';
			foreach ( $fixture['words'] as $word ) {
				$output .= '<span data-wsg-case-text>□ ' . esc_html( $word ) . '</span>';
			}
			$output .= '</div>';
		} else {
			$output .= '<div class="wsg-paper__scramble"><div class="wsg-paper__scramble-head"><span>' . esc_html__( 'No.', 'worksheet-generator' ) . '</span><span>' . esc_html__( 'Scrambled word', 'worksheet-generator' ) . '</span><span>' . esc_html__( 'Your answer', 'worksheet-generator' ) . '</span></div>';
			$output .= '<ol class="wsg-paper__questions"></ol></div>';
		}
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
