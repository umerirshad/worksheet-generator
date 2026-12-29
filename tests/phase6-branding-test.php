<?php
/**
 * Isolated theme catalog, branding and shortcode checks.
 *
 * @package WorksheetGenerator
 */

use WorksheetGenerator\Domain\Theme\ThemeCatalog;
use WorksheetGenerator\WorksheetBranding;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'WSG_TEST_BRANDING', true );
require __DIR__ . '/phase3-contract-test.php';

set_error_handler( static function ( $level, $message ) {
	throw new ErrorException( $message, 0, $level );
} );
check( array( 'orbit' => 'Orbit', 'botanical' => 'Botanical', 'plain' => 'Plain' ) === ThemeCatalog::options(), 'Ordered theme catalog' );
$defaults = array( 'text' => 'Worksheet Studio', 'color' => 'default' );
$GLOBALS['wsg_test_branding'] = static function () {
	throw new RuntimeException( 'Branding must not run for unavailable widgets.' );
};
$shortcode->render( array( 'type' => 'missing' ) );
$GLOBALS['wsg_test_policy_override'] = false;
$shortcode->render( array( 'type' => 'word-search' ) );
unset( $GLOBALS['wsg_test_policy_override'], $GLOBALS['wsg_test_branding'] );
foreach ( array( 'word-scramble', 'word-search' ) as $slug ) {
	$args = array( 'type' => $slug );
	$data = $normalizer->normalize( array( 'generator_id' => $slug, 'source_lines' => array( 'Pear' ) ) )->get_data();
	check( 'orbit' === $data['theme_id'], 'Default theme' );
	$html = $shortcode->render( $args );
	check( str_contains( $html, 'wsg-paper__brand--default">Worksheet Studio</span>' ), 'Unfiltered label' );
	$calls = 0;
	$GLOBALS['wsg_test_branding'] = static function ( $config, $id ) use ( &$calls, $slug, $defaults ) {
		check( $defaults === $config && $id === $slug, 'Filter arguments' );
		++$calls;
		return array( 'text' => '  Arts   & "Science" ', 'color' => 'navy' );
	};
	for ( $i = 1; $i <= 2; ++$i ) {
		$html = $shortcode->render( $args );
		check( $calls === $i && str_contains( $html, 'wsg-paper__brand--navy">Arts &amp; &quot;Science&quot;</span>' ), 'One escaped label per render' );
	}
	$GLOBALS['wsg_test_branding'] = static fn() => array( 'text' => 'A &amp; B' );
	check( str_contains( $shortcode->render( $args ), '>A &amp;amp; B</span>' ), 'Preserve literal entity spelling' );
	// Valid text and color survive independently, including by-reference filter returns.
	foreach ( array( 'A', 'ABC Learning Academy', "John's School", 'ABC School & College', 'Grade 5 - Room 2', 'English Academy (USA)', 'A+ Learning', "Teacher's Corner", 'School #12', "-'\".,:;!?&()/#+", str_repeat( 'W', 32 ) ) as $label ) {
		$text  = $label;
		$color = 'forest';
		$GLOBALS['wsg_test_branding'] = static function () use ( &$text, &$color ) {
			return array( 'text' => &$text, 'color' => &$color );
		};
		$resolved = WorksheetBranding::resolve( $slug );
		$text     = '<b>Changed</b>';
		$color    = 'invalid';
		check( array( 'text' => $label, 'color' => 'forest' ) === $resolved, 'Independent plain-text values' );
	}
	$GLOBALS['wsg_test_branding'] = static fn() => array( 'text' => 'Valid', 'color' => 'ink', 'other' => true );
	check( $defaults === WorksheetBranding::resolve( $slug ), 'Unexpected key resets both fields' );
	foreach ( array( 'text' => str_repeat( 'X', 33 ), 'spaces' => "\u{00a0}\u{3000}", 'missing' => null ) as $case => $invalid ) {
		$GLOBALS['wsg_test_branding'] = static fn() => 'missing' === $case ? array( 'color' => 'ink' ) : array( 'text' => $invalid, 'color' => 'ink' );
		check( array( 'text' => 'Worksheet Studio', 'color' => 'ink' ) === WorksheetBranding::resolve( $slug ), 'Independent label fallback' );
	}
	foreach ( array( null, false, 1, 'CSS', new stdClass(), array(), array( 'url' => 'https://invalid' ) ) as $invalid ) {
		$GLOBALS['wsg_test_branding'] = static fn() => $invalid;
		check( $defaults === WorksheetBranding::resolve( $slug ), 'Malformed filter' );
	}
	foreach ( array( array(), new stdClass(), false, '', '   ', "\xff", "a\tb", "a\u{202e}b", '<svg>', '<script>alert(1)</script>', 'https://example.org', "A\0", 'Arts & Crafts — K–5!', 'علم کی دنیا', 'ABC تعلیمی ادارہ', 'عربي', '“school”', "X\u{00a0}Y", "a\u{200b}", "a\n", 'www.school', 'data:text', 'javascript:test', 'https:test', 'x//y', str_repeat( '🌱', 32 ), str_repeat( 'É', 33 ), str_repeat( 'x', 129 ) ) as $text ) {
		$GLOBALS['wsg_test_branding'] = static fn() => array( 'text' => $text );
		check( $defaults === WorksheetBranding::resolve( $slug ), 'Unsafe label' );
	}
	foreach ( array( 'forest', 'ink', 'red', 'navy;display:none', array(), new stdClass() ) as $color ) {
		$text = str_repeat( 'W', 32 );
		$GLOBALS['wsg_test_branding'] = static fn() => array( 'text' => $text, 'color' => $color );
		$expected = in_array( $color, array( 'forest', 'ink' ), true ) ? $color : 'default';
		check( array( 'text' => $text, 'color' => $expected ) === WorksheetBranding::resolve( $slug ), 'ASCII limit and color policy' );
	}
	unset( $GLOBALS['wsg_test_branding'] );
	check( $defaults === WorksheetBranding::resolve( $slug ), 'Filter removal restores both defaults' );
}
restore_error_handler();
echo "Phase 6 catalog, branding and shortcode checks passed.\n";
