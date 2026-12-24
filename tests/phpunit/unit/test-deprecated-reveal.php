<?php
/**
 * Tests for reveal effects saved before 3.1.0.
 *
 * @package ghostkit
 */

/**
 * Old reveal effects tests.
 */
class GhostKitDeprecatedRevealTest extends WP_UnitTestCase {
	/**
	 * Old values and the effects they mean.
	 *
	 * @return array
	 */
	public function data_old_values() {
		return array(
			'default distance'  => array( 'fade-up', 0, 50, 1, 0.9, 0 ),
			'number'            => array( 'fade-left;distance:30', -30, 0, 1, 0.9, 0 ),
			'pixels'            => array( 'fade-down;distance:60px;duration:500;delay:1000', 0, -60, 1, 0.5, 1 ),
			'zoom'              => array( 'zoom-right;distance:20px;scale:0.8', 20, 0, 0.8, 0.9, 0 ),
			'zoom in place'     => array( 'zoom', 0, 0, 0.9, 0.9, 0 ),
			'not a number'      => array( 'fade-left;distance:abc', 0, 0, 1, 0.9, 0 ),
		);
	}

	/**
	 * The block gets the new effect with the values it had.
	 *
	 * @dataProvider data_old_values
	 *
	 * @param string    $value    Old value.
	 * @param int|float $x        Horizontal shift.
	 * @param int|float $y        Vertical shift.
	 * @param int|float $scale    Scale.
	 * @param int|float $duration Duration in seconds.
	 * @param int|float $delay    Delay in seconds.
	 */
	public function test_old_value( $value, $x, $y, $scale, $duration, $delay ) {
		$html      = do_blocks( '<!-- wp:paragraph {"ghostkitSR":"' . $value . '"} --><p class="text" data-ghostkit-sr="' . $value . '">Text</p><!-- /wp:paragraph -->' );
		$processor = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $processor->next_tag( 'p' ) );
		$this->assertNull( $processor->get_attribute( 'data-ghostkit-sr' ) );
		$this->assertTrue( $processor->has_class( 'ghostkit-effects-reveal' ) );
		$this->assertEquals(
			array(
				'reveal' => array(
					'x'          => $x,
					'y'          => $y,
					'opacity'    => 0,
					'scale'      => $scale,
					'transition' => array(
						'type'     => 'easing',
						'duration' => $duration,
						'delay'    => $delay,
						'easing'   => array( 0.5, 0, 0, 1 ),
					),
				),
			),
			json_decode( $processor->get_attribute( 'data-gkt-effects' ), true )
		);
	}

	/**
	 * The block stays hidden until the script of the effects runs.
	 */
	public function test_old_value_adds_the_script() {
		wp_dequeue_script( 'ghostkit-extension-effects' );

		do_blocks( '<!-- wp:paragraph --><p data-ghostkit-sr="fade-up">Text</p><!-- /wp:paragraph -->' );

		$this->assertTrue( wp_script_is( 'ghostkit-extension-effects' ) );
	}
}
