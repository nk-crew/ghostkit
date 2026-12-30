<?php
/**
 * Tests for pages with values the editor does not write.
 *
 * @package ghostkit
 */

/**
 * Unexpected values tests.
 */
class UnexpectedValuesTest extends WP_UnitTestCase {
	/**
	 * A form field with an option of another type leaves the option out and shows the rest.
	 *
	 * @dataProvider data_fields_with_options
	 *
	 * @param string $field Name and attributes of the field.
	 * @param string $value Attribute the page prints for the valid option.
	 */
	public function test_field_shows_its_valid_options( $field, $value ) {
		$html = do_blocks( '<!-- wp:ghostkit/form-field-' . $field . ' /--><p>Text after</p>' );

		$this->assertSame( 1, substr_count( $html, $value ) );
		$this->assertStringContainsString( 'Text after', $html );
	}

	/**
	 * Fields with options.
	 *
	 * @return array
	 */
	public function data_fields_with_options() {
		$options = '"slug":"a","options":["",{"label":"One","value":"one","selected":true}]';

		return array(
			'select'          => array( 'select {' . $options . '}', 'value="one"' ),
			'multiple select' => array( 'select {"multiple":true,' . $options . '}', 'value="one"' ),
			'checkbox'        => array( 'checkbox {' . $options . '}', 'value="one"' ),
			'radio'           => array( 'radio {' . $options . '}', 'value="one"' ),
		);
	}

	/**
	 * A pattern is read once, whatever type its number has.
	 */
	public function test_pattern_is_read_once() {
		$pattern_id = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		$content    = '<!-- wp:paragraph --><p>Pattern</p><!-- /wp:paragraph -->';

		foreach ( array( $pattern_id, '"' . $pattern_id . '"', $pattern_id . '.5', '"' . $pattern_id . '.0"' ) as $ref ) {
			$content .= '<!-- wp:block {"ref":' . $ref . '} /-->';
		}

		wp_update_post(
			array(
				'ID'           => $pattern_id,
				'post_content' => $content,
			)
		);

		$count = 0;
		add_action(
			'ghostkit_parse_blocks',
			function ( $blocks, $location, $is_reusable ) use ( &$count ) {
				$count += $is_reusable ? 1 : 0;
			},
			10,
			3
		);

		GhostKit_Parse_Blocks::maybe_parse_blocks( $content );

		$this->assertSame( 1, $count );
	}

	/**
	 * The widget shows a published pattern only, as the Pattern block does.
	 */
	public function test_widget_shows_published_patterns_only() {
		$shown = array();

		foreach ( array(
			'publish'  => array(),
			'draft'    => array( 'post_status' => 'draft' ),
			'private'  => array( 'post_status' => 'private' ),
			'trash'    => array( 'post_status' => 'trash' ),
			'password' => array( 'post_password' => 'secret' ),
		) as $name => $post ) {
			$id = self::factory()->post->create(
				$post + array(
					'post_type'    => 'wp_block',
					'post_content' => 'Pattern text',
				)
			);

			ob_start();
			the_widget( 'GhostKit_Reusable_Widget', array( 'block' => (string) $id ) );

			if ( str_contains( ob_get_clean(), 'Pattern text' ) ) {
				$shown[] = $name;
			}
		}

		$this->assertSame( array( 'publish' ), $shown );
	}

	/**
	 * A pattern that shows the widget it is in is printed once.
	 */
	public function test_widget_does_not_show_its_pattern_inside_itself() {
		$pattern_id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<p>Pattern</p><!-- wp:legacy-widget {"id":"ghostkit_reusable_widget-2"} /-->',
			)
		);

		update_option(
			'widget_ghostkit_reusable_widget',
			array(
				2              => array( 'block' => (string) $pattern_id ),
				'_multiwidget' => 1,
			)
		);
		$GLOBALS['wp_widget_factory']->widgets['GhostKit_Reusable_Widget']->_register();
		register_sidebar( array( 'id' => 'ghostkit-test' ) );
		wp_set_sidebars_widgets( array( 'ghostkit-test' => array( 'ghostkit_reusable_widget-2' ) ) );

		add_filter(
			'the_content',
			function ( $content ) {
				static $count = 0;

				if ( ++$count > 2 ) {
					throw new RuntimeException( 'The widget shows itself again.' );
				}

				return $content;
			},
			1
		);

		$block = '<!-- wp:legacy-widget {"id":"ghostkit_reusable_widget-2"} /-->';

		// The second widget with the same pattern is still shown.
		$this->assertSame( 1, substr_count( do_blocks( $block ), 'Pattern' ) );
		$this->assertSame( 1, substr_count( do_blocks( $block ), 'Pattern' ) );
	}
}
