<?php
/**
 * Tests for the CSS that the Styles extension prints from block styles.
 *
 * @package ghostkit
 */

/**
 * Styles parse tests.
 */
class StylesParseTest extends WP_UnitTestCase {

	/**
	 * A zero value reaches the page, as it does in the editor.
	 */
	public function test_zero_values_are_kept() {
		$css = GhostKit_Extension_Styles::parse(
			array(
				'.ghostkit-custom-a' => array(
					'marginTop'   => 0,
					'paddingTop'  => '0',
					'opacity'     => '0 !important',
					'--gkt-gap'   => '0',
					'marginLeft'  => '',
				),
			)
		);

		$this->assertSame(
			'.ghostkit-custom-a { margin-top: 0; padding-top: 0px; opacity: 0 !important; --gkt-gap: 0; }',
			$css
		);
	}

	/**
	 * Saved styles of a block become the CSS of the page.
	 */
	public function test_saved_styles_become_css() {
		$block = array(
			'blockName' => 'core/paragraph',
			'attrs'     => array(
				'ghostkit' => array(
					'id'     => 'Z1abc',
					'styles' => array(
						'margin-top'  => 10,
						'paddingLeft' => '5.5',
						'z-index'     => 3,
						'top'         => '-4 !important',
						'width'       => 'calc(100%25 + 20px)',
						'color'       => 'var(_u002d__u002d_main)',
						'&:hover'     => array( 'max-width' => '50%25' ),
						'.child'      => array( 'height' => 7 ),
						'media_xl'    => array( 'margin-top' => 9 ),
						'media_lg'    => array( 'margin-top' => 8 ),
						'media_md'    => array( 'margin-top' => 7 ),
						'media_sm'    => array( '&:hover' => array( 'margin-top' => 6 ) ),
						'custom'      => 'selector%20a%20%7B%20color%3A%20red%3B%20%7D',
					),
				),
			),
		);

		$this->assertSame(
			'.ghostkit-custom-Z1abc a { color: red; }'
			. ' .ghostkit-custom-Z1abc { margin-top: 10px; padding-left: 5.5px; z-index: 3; top: -4px !important; width: calc(100% + 20px); color: var(--main); }'
			. ' .ghostkit-custom-Z1abc:hover { max-width: 50%; }'
			. ' .ghostkit-custom-Z1abc .child { height: 7px; }'
			. ' @media (max-width: 1200px) { .ghostkit-custom-Z1abc { margin-top: 9px; } }'
			. ' @media (max-width: 992px) { .ghostkit-custom-Z1abc { margin-top: 8px; } }'
			. ' @media (max-width: 768px) { .ghostkit-custom-Z1abc { margin-top: 7px; } }'
			. ' @media (max-width: 576px) { .ghostkit-custom-Z1abc:hover { margin-top: 6px; } }',
			ghostkit()->replace_vars( apply_filters( 'gkt_block_custom_styles', '', $block ) )
		);
	}

	/**
	 * Nested styles that repeat the parent selector stay in proportion to what is saved.
	 *
	 * @dataProvider data_repeated_selectors
	 *
	 * @param array $attrs Block attributes.
	 */
	public function test_repeated_selectors_stay_small( $attrs ) {
		$css = apply_filters(
			'gkt_block_custom_styles',
			'',
			array(
				'blockName' => 'core/paragraph',
				'attrs'     => $attrs,
			)
		);

		$this->assertLessThan( 500000, strlen( $css ) );
	}

	/**
	 * Block attributes with a selector repeated many times.
	 *
	 * @return array
	 */
	public function data_repeated_selectors() {
		$styles = array( 'color' => 'red' );

		for ( $i = 0; $i < 6; $i++ ) {
			$styles = array( '%26%26%26%26%26%26%26%26%26%26' => $styles );
		}

		return array(
			'nested styles'            => array(
				array(
					'ghostkit' => array(
						'id'     => 'a',
						'styles' => $styles,
					),
				),
			),
			'nested styles before 3.1' => array(
				array(
					'ghostkitId'     => 'a',
					'ghostkitStyles' => array( '.a' => $styles ),
				),
			),
			'many nested styles'       => array(
				array(
					'ghostkit' => array(
						'id'     => 'a',
						'styles' => array( str_repeat( 'a', 5000 ) => array_fill_keys( str_split( implode( '', range( 1000, 1199 ) ), 4 ), array( 'color' => 'red' ) ) ),
					),
				),
			),
			'custom CSS'               => array(
				array(
					'ghostkit' => array(
						'id'     => str_repeat( 'a', 1000 ),
						'styles' => array( 'custom' => str_repeat( 'selector{color:red}', 2000 ) ),
					),
				),
			),
			'custom CSS before 3.1'    => array(
				array(
					'ghostkitId'        => str_repeat( 'a', 1000 ),
					'ghostkitCustomCSS' => str_repeat( 'selector{color:red}', 2000 ),
				),
			),
			'custom CSS that is a list' => array(
				array(
					'ghostkitId'        => 'a',
					'ghostkitCustomCSS' => array( 'selector{color:red}' ),
				),
			),
		);
	}

	/**
	 * A nested style can repeat the parent selector.
	 */
	public function test_nested_styles_repeat_the_parent_selector() {
		$this->assertSame(
			'.a:hover, .a:focus { color: red; }',
			GhostKit_Extension_Styles::parse( array( '.a' => array( '&:hover, &:focus' => array( 'color' => 'red' ) ) ) )
		);
	}
}
