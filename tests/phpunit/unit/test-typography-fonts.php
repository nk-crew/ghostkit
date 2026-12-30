<?php
/**
 * Tests for Ghost Kit typography font sources.
 *
 * @package ghostkit
 */

/**
 * Typography font source tests.
 */
class GhostKitTypographyFontsTest extends WP_UnitTestCase {

	/**
	 * Saved Google typography still renders when its category is present.
	 */
	public function test_saved_font_category_renders_without_warnings() {
		update_option(
			'ghostkit_typography',
			array( 'ghostkit_typography' => '{"body":{"fontFamily":"Inter","fontFamilyCategory":"google-fonts"}}' )
		);

		$styles = GhostKit_Typography::generate_typography_styles();

		$this->assertStringContainsString( 'font-family: "Inter", sans-serif;', $styles['front'] );
	}

	/**
	 * A value that is not a CSS value is left out, and the others stay.
	 */
	public function test_values_stay_inside_their_declarations() {
		update_option(
			'ghostkit_typography',
			array( 'ghostkit_typography' => '{"body":{"fontSize":"1px}p{margin:9px","lineHeight":"calc(1em + 2px)"},"headings":{"fontWeight":["700"],"letterSpacing":"0.1em"},"h1":{"fontSize":"clamp(1rem, 2vw, 3rem)"}}' )
		);

		$styles = GhostKit_Typography::generate_typography_styles();

		foreach ( $styles as $css ) {
			$this->assertStringNotContainsString( 'margin', $css );
			$this->assertStringContainsString( 'line-height: calc(1em + 2px);', $css );
			$this->assertStringContainsString( 'letter-spacing: 0.1em;', $css );
			$this->assertStringContainsString( 'font-size: clamp(1rem, 2vw, 3rem);', $css );
		}
	}

	/**
	 * A size is printed only when the declaration ends after it.
	 *
	 * @dataProvider data_sizes
	 *
	 * @param string $size     Font size.
	 * @param bool   $is_valid Whether it is printed.
	 * @param string $printed  Printed value, when it is not the same.
	 */
	public function test_size_ends_inside_its_declaration( $size, $is_valid, $printed = null ) {
		update_option(
			'ghostkit_typography',
			array( 'ghostkit_typography' => wp_json_encode( array( 'body' => array( 'fontSize' => $size ) ) ) )
		);

		$styles = GhostKit_Typography::generate_typography_styles();

		$this->assertSame( $is_valid, false !== strpos( $styles['front'], '{font-size: ' . ( $printed ?? $size ) . ';}' ) );
		$this->assertSame( $is_valid, '' !== $styles['front'] );
	}

	/**
	 * Font sizes.
	 *
	 * @return array
	 */
	public function data_sizes() {
		return array(
			'unit'               => array( '1.5rem', true ),
			'nested brackets'    => array( 'max(1rem, calc(1rem + (2vw - 1px)))', true ),
			'semicolon in if()'  => array( 'if(media(min-width: 600px): 33px; else: 12px)', true ),
			'color in if()'      => array( 'if(style(--a: #fff): 40px; else: 20px)', true ),
			'semicolon at end'   => array( '16px;', true, '16px' ),
			'spaces around'      => array( "\n\t 16px ; \r\n", true, '16px' ),
			'line break inside'  => array( "clamp(1rem,\n\t2vw, 3rem)", true ),
			'zero and semicolon' => array( '0;', true, '0 ' ),
			'zero alone'         => array( '0', false ),
			'only a semicolon'   => array( ' ; ', false ),
			'missing bracket'    => array( 'calc(1rem + 2vw', false ),
			'extra bracket'      => array( '1rem)', false ),
			'escaped bracket'    => array( 'calc(1rem\\)', false ),
			'start of a comment' => array( '1px/*', false ),
			'text after the end' => array( '16px; color: red', true, '16px' ),
			'ampersand'          => array( '1px&color:red', false ),
			'quote'              => array( "1px' color:red", false ),
			'address'            => array( 'url(a(b);color:red;c:d)', false ),
		);
	}

	/**
	 * The name of a font can have any signs, and a weight is checked the way it is printed.
	 */
	public function test_font_name_and_weight() {
		update_option(
			'ghostkit_typography',
			array( 'ghostkit_typography' => '{"body":{"fontFamily":"Font (Beta; [1]","fontWeight":"400/i*"},"buttons":{"fontFamily":"Font\\\\","fontWeight":"700i"}}' )
		);

		$this->assertSame(
			'body{font-family: "Font (Beta; [1]", sans-serif;}.wp-block-button, .ghostkit-button, .entry .entry-content .wp-block-button .wp-block-button__link{font-style: italic;font-weight: 700;}',
			GhostKit_Typography::generate_typography_styles()['front']
		);
	}

	/**
	 * A list in place of the font category loads no font and does not stop the page.
	 */
	public function test_font_category_of_another_type() {
		update_option(
			'ghostkit_typography',
			array( 'ghostkit_typography' => '{"body":{"fontFamily":"Roboto","fontFamilyCategory":["google-fonts"],"fontWeight":"400"}}' )
		);

		$fonts = new GhostKit_Fonts();

		$this->assertEmpty( $fonts->get_font_loader_list() );
		$this->assertStringContainsString( 'font-family: "Roboto", sans-serif;', GhostKit_Typography::generate_typography_styles()['front'] );
	}

	/**
	 * A palette color prints no markup in the global styles.
	 */
	public function test_palette_color_is_text() {
		update_option(
			'ghostkit_color_palette',
			array(
				array(
					'slug'  => 'brand',
					'name'  => 'Brand',
					'color' => 'rgba(1, 2, 3, 0.5)',
				),
				array(
					'slug'  => 'other',
					'name'  => 'Other',
					'color' => 'red</style><b>',
				),
			)
		);
		( new GhostKit_Color_Palette_Plugin() )->add_palette();
		wp_clean_theme_json_cache();

		$css = wp_get_global_stylesheet( array( 'variables' ) );

		remove_theme_support( 'editor-color-palette' );
		wp_clean_theme_json_cache();

		$this->assertStringContainsString( '--wp--preset--color--brand: rgba(1, 2, 3, 0.5);', $css );
		$this->assertStringNotContainsString( '<', $css );
	}

	/**
	 * Valid WordPress presets are offered once the current theme has font families.
	 */
	public function test_native_presets_match_core_css_when_available() {
		$families = array(
			array(
				'slug'       => 'local-cardo',
				'name'       => 'Cardo',
				'fontFamily' => 'Cardo, serif',
			),
			array(
				'slug'       => 'local-inter',
				'name'       => 'Local Inter',
				'fontFamily' => 'Inter, sans-serif',
			),
			array(
				'slug'       => '0',
				'name'       => 'Numeric Fixture',
				'fontFamily' => 'monospace',
			),
			array(
				'slug'       => 'नमस्ते',
				'name'       => 'International Fixture',
				'fontFamily' => 'serif',
			),
			array(
				'slug'       => 'book-📚',
				'name'       => 'Symbol Fixture',
				'fontFamily' => 'system-ui',
			),
		);
		$theme = static function ( $theme_json ) use ( $families ) {
			return $theme_json->update_with(
				array(
					'version'  => 3,
					'settings' => array( 'typography' => array( 'fontFamilies' => $families ) ),
				)
			);
		};
		$previous_theme = get_stylesheet();
		switch_theme( 'empty-theme' );
		set_current_screen( 'dashboard' );

		try {
			$this->assertArrayNotHasKey( 'font-library', apply_filters( 'gkt_fonts_list', array() ) );
			add_filter( 'wp_theme_json_data_theme', $theme );
			wp_clean_theme_json_cache();

			$fonts   = apply_filters( 'gkt_fonts_list', array() );
			$choices = array_column( $fonts['font-library']['fonts'], 'name' );
			$core    = wp_get_global_stylesheet( array( 'variables' ) );

			foreach ( $families as $family ) {
				$slug     = $family['slug'];
				$variable = '--wp--preset--font-family--' . $slug;
				$this->assertContains( $slug, $choices );
				$this->assertStringContainsString( $variable . ':', $core );

				update_option(
					'ghostkit_typography',
					array(
						'ghostkit_typography' => wp_json_encode(
							array(
								'body' => array(
									'fontFamily'         => $slug,
									'fontFamilyCategory' => 'font-library',
								),
							)
						),
					)
				);
				$styles = GhostKit_Typography::generate_typography_styles();
				$this->assertStringContainsString( 'font-family: var(' . $variable . ', sans-serif);', $styles['front'] );
			}
		} finally {
			remove_filter( 'wp_theme_json_data_theme', $theme );
			switch_theme( $previous_theme );
			wp_clean_theme_json_cache();
			set_current_screen( 'front' );
		}
	}

	/**
	 * Every saved typography setting reaches the page and the editor.
	 */
	public function test_saved_settings_become_css() {
		update_option(
			'ghostkit_typography',
			array( 'ghostkit_typography' => '{"body":{"fontSize":"18px","fontWeight":"700i","lineHeight":"1.4","letterSpacing":"0.1em"},"h2":{"lineHeight":"1.2"}}' )
		);

		$styles = GhostKit_Typography::generate_typography_styles();
		$body   = '{font-size: 18px;font-style: italic;font-weight: 700;line-height: 1.4;letter-spacing: 0.1em;}';

		$this->assertSame( 'body' . $body . 'h2, h2.wp-block-heading{line-height: 1.2;}', $styles['front'] );
		$this->assertSame( '.editor-styles-wrapper, .editor-styles-wrapper p' . $body . '.editor-styles-wrapper h2{line-height: 1.2;}', $styles['editor'] );
	}
}
