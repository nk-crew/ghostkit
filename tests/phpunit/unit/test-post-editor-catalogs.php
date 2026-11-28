<?php
/**
 * Checks how Ghost Kit shares catalogs with the editor canvas.
 *
 * @package GhostKit
 */

class Test_Post_Editor_Catalogs extends WP_UnitTestCase {
	private $original_scripts;

	public function set_up() {
		parent::set_up();

		$this->original_scripts = $GLOBALS['wp_scripts'] ?? null;
		$GLOBALS['wp_scripts']  = new WP_Scripts();

		wp_register_script( 'ghostkit-helper', '/ghostkit-helper-fixture.js' );
		wp_localize_script(
			'ghostkit-helper',
			'ghostkitVariables',
			array(
				'fonts'    => array( 'Fixture font' ),
				'shapes'   => array( 'Fixture shape' ),
				'template' => '<span>Fixture</span>',
			)
		);
	}

	public function tear_down() {
		$GLOBALS['wp_scripts'] = $this->original_scripts;
		parent::tear_down();
	}

	private function reuse_catalogs( $settings ) {
		$reflection = new ReflectionClass( GhostKit_Assets::class );
		$assets     = $reflection->newInstanceWithoutConstructor();
		$context    = new WP_Block_Editor_Context( array( 'name' => 'core/edit-post' ) );

		return $assets->reuse_post_editor_catalogs( $settings, $context );
	}

	public function test_reduced_canvas_data_uses_wordpress_script_escaping() {
		$data     = wp_scripts()->get_data( 'ghostkit-helper', 'data' );
		$settings = array( '__unstableResolvedAssets' => array( 'scripts' => wp_get_inline_script_tag( $data ) ) );
		$reused   = $this->reuse_catalogs( $settings );

		$this->assertStringContainsString( '\u003Cspan\u003EFixture\u003C/span\u003E', $reused['__unstableResolvedAssets']['scripts'] );
		$this->assertStringNotContainsString( 'Fixture font', $reused['__unstableResolvedAssets']['scripts'] );
		$this->assertSame( $data, wp_scripts()->get_data( 'ghostkit-helper', 'data' ) );
	}

	public function test_keeps_the_canvas_catalog_if_the_helper_already_printed() {
		$data     = wp_scripts()->get_data( 'ghostkit-helper', 'data' );
		$settings = array( '__unstableResolvedAssets' => array( 'scripts' => wp_get_inline_script_tag( $data ) ) );

		ob_start();
		wp_print_scripts( 'ghostkit-helper' );
		ob_end_clean();

		$this->assertTrue( wp_script_is( 'ghostkit-helper', 'done' ) );
		$this->assertSame( $settings, $this->reuse_catalogs( $settings ) );
	}
}
