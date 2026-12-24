<?php
/**
 * Registry-based detection after WordPress init.
 *
 * @package ghostkit
 */

/**
 * Assets detector registry tests.
 */
class AssetsDetectorRegistryTest extends WP_UnitTestCase {

	/**
	 * Classic eager loading skips Ghost Kit styles until a block renders.
	 */
	public function test_classic_eager_loading_only_enqueues_used_ghostkit_styles() {
		$registry       = WP_Block_Type_Registry::get_instance();
		$previous_theme = get_stylesheet();
		$original_types = array();
		$styles         = wp_styles();
		$scripts        = wp_scripts();
		$assets_class   = new ReflectionClass( 'GhostKit_Assets' );
		$asset_state    = $assets_class->getStaticProperties();

		foreach ( $registry->get_all_registered() as $name => $block_type ) {
			if ( str_starts_with( $name, 'ghostkit/' ) ) {
				$original_types[ $name ] = clone $block_type;
			}
		}

		switch_theme( 'empty-theme-php' );
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:paragraph --><p>Plain page</p><!-- /wp:paragraph -->',
			)
		);
		$this->go_to( get_permalink( $page ) );
		$GLOBALS['wp_styles']         = clone $styles;
		$GLOBALS['wp_styles']->queue  = array();
		$GLOBALS['wp_scripts']         = clone $scripts;
		$GLOBALS['wp_scripts']->queue = array();

		add_filter( 'should_load_separate_core_block_assets', '__return_false', PHP_INT_MAX );
		add_filter( 'should_load_block_assets_on_demand', '__return_false', PHP_INT_MAX );
		wp_register_style( 'ghostkit-test-unrelated-style', false );
		register_block_type( 'test/other', array( 'style_handles' => array( 'ghostkit-test-unrelated-style' ) ) );
		$enqueue_theme_style = static function () {
			wp_enqueue_style( 'test-theme-override', get_stylesheet_uri() );
		};
		add_action( 'wp_enqueue_scripts', $enqueue_theme_style );
		$render_footer_block = static function () {
			echo do_blocks( '<!-- wp:ghostkit/alert --><div class="ghostkit-alert">Alert</div><!-- /wp:ghostkit/alert -->' );
		};
		add_action( 'wp_footer', $render_footer_block, 21 );

		$buffer_level = ob_get_level();
		ob_start();

		try {
			$this->assertFalse( wp_is_block_theme() );
			$template = get_index_template();

			add_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_false' );
			apply_filters( 'template_include', $template );
			remove_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_false' );

			$this->assertSame( $buffer_level + 1, ob_get_level() );

			apply_filters( 'template_include', $template );
			ob_start();
			echo '<html><head>';
			wp_head();
			echo '</head>';
			$head = ob_get_clean();

			$this->assertStringStartsWith( '<html><head>', $head );
			echo $head;

			$this->assertFalse( wp_style_is( 'ghostkit-block-carousel', 'enqueued' ) );
			$this->assertFalse( wp_script_is( 'ghostkit-swiper', 'enqueued' ) );
			$this->assertTrue( wp_style_is( 'ghostkit-test-unrelated-style', 'enqueued' ) );

			do_blocks( '<!-- wp:ghostkit/carousel --><div class="ghostkit-carousel">Carousel</div><!-- /wp:ghostkit/carousel -->' );

			$this->assertTrue( wp_style_is( 'ghostkit-block-carousel', 'enqueued' ) );
			$this->assertTrue( wp_script_is( 'ghostkit-swiper', 'enqueued' ) );
			$this->assertFalse( wp_style_is( 'ghostkit-block-alert', 'enqueued' ) );
			wp_footer();
			while ( ob_get_level() > $buffer_level + 1 ) {
				ob_end_flush();
			}
			$html = ob_get_clean();

			$this->assertStringContainsString( 'test-theme-override-css', $html );
			foreach ( array( 'ghostkit-block-carousel-css', 'ghostkit-block-alert-css' ) as $id ) {
				$this->assertSame( 1, substr_count( $html, $id ) );
				$this->assertLessThan( strpos( $html, 'test-theme-override-css' ), strpos( $html, $id ) );
			}
		} finally {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
			foreach ( $original_types as $name => $original ) {
				$block_type                     = $registry->get_registered( $name );
				$block_type->style_handles      = $original->style_handles;
				$block_type->view_style_handles = $original->view_style_handles;
			}
			unregister_block_type( 'test/other' );
			remove_action( 'wp_enqueue_scripts', $enqueue_theme_style );
			remove_action( 'wp_footer', $render_footer_block, 21 );
			$GLOBALS['wp_styles']  = $styles;
			$GLOBALS['wp_scripts'] = $scripts;
			foreach ( $asset_state as $property => $value ) {
				$assets_class->setStaticPropertyValue( $property, $value );
			}
			remove_filter( 'should_load_block_assets_on_demand', '__return_false', PHP_INT_MAX );
			remove_filter( 'should_load_separate_core_block_assets', '__return_false', PHP_INT_MAX );
			switch_theme( $previous_theme );
		}
	}

	/**
	 * Alert block should expose block stylesheet and script handles from registry.
	 */
	public function test_alert_block_registry_handles() {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'ghostkit/alert' ) ) {
			$this->markTestSkipped( 'ghostkit/alert is not registered.' );
		}

		$assets = GhostKit_Assets_Detector::detect_from_block(
			array(
				'blockName' => 'ghostkit/alert',
			)
		);

		$this->assertContains( 'ghostkit-block-alert', $assets['styles'] );
		$this->assertContains( 'ghostkit-block-alert', $assets['scripts'] );
		$this->assertContains( 'ghostkit', $assets['styles'] );
	}

	/**
	 * detect_from_blocks should merge nested innerBlocks.
	 */
	public function test_detect_from_blocks_includes_inner_blocks() {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'ghostkit/button' ) ) {
			$this->markTestSkipped( 'ghostkit/button is not registered.' );
		}

		$assets = GhostKit_Assets_Detector::detect_from_blocks(
			array(
				array(
					'blockName'   => 'core/paragraph',
					'attrs'       => array(
						'className' => 'ghostkit-badge',
					),
					'innerBlocks' => array(
						array(
							'blockName' => 'ghostkit/button',
						),
					),
				),
			)
		);

		$this->assertContains( 'ghostkit', $assets['styles'] );
		$this->assertContains( 'ghostkit-block-button', $assets['styles'] );
	}

	/**
	 * Parsing a page should store assets of nested blocks and detect each block once.
	 */
	public function test_parse_blocks_detects_each_nested_block_once() {
		wp_register_style( 'ghostkit-detector-test-nested', false );

		$detected = array();

		add_filter(
			'gkt_detect_block_assets',
			function ( $assets, $block ) use ( &$detected ) {
				$detected[] = $block['blockName'];

				if ( 'core/paragraph' === $block['blockName'] ) {
					$assets['styles'][] = 'ghostkit-detector-test-nested';
				}

				return $assets;
			},
			10,
			2
		);

		GhostKit_Parse_Blocks::parse_blocks(
			parse_blocks( '<!-- wp:group --><div><!-- wp:quote --><blockquote><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></blockquote><!-- /wp:quote --></div><!-- /wp:group -->' )
		);

		remove_all_filters( 'gkt_detect_block_assets' );

		$this->assertSame( array( 'core/group', 'core/quote', 'core/paragraph' ), $detected );
		$this->assertArrayHasKey( 'ghostkit-detector-test-nested', $this->get_stored_assets()['style'] );
	}

	/**
	 * Render context should not re-collect block.json handles (parse-time only).
	 */
	public function test_render_context_skips_registry_handles() {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'ghostkit/alert' ) ) {
			$this->markTestSkipped( 'ghostkit/alert is not registered.' );
		}

		$assets = GhostKit_Assets_Detector::detect_from_block(
			array(
				'blockName' => 'ghostkit/alert',
			),
			'render'
		);

		$this->assertNotContains( 'ghostkit-block-alert', $assets['styles'] );
		$this->assertNotContains( 'ghostkit-block-alert', $assets['scripts'] );
	}

	/**
	 * Render context should still detect extension assets from attrs and HTML.
	 */
	public function test_render_context_detects_style_variant_from_classname() {
		$assets = GhostKit_Assets_Detector::detect_from_block(
			array(
				'blockName' => 'core/list',
				'attrs'     => array(
					'className' => 'is-style-styled',
				),
			),
			'render'
		);

		$this->assertContains( 'ghostkit-style-variant-core-list', $assets['scripts'] );
		$this->assertContains( 'ghostkit', $assets['styles'] );
	}

	/**
	 * gkt_detect_block_assets filter should extend detection.
	 */
	public function test_gkt_detect_block_assets_filter() {
		add_filter(
			'gkt_detect_block_assets',
			function ( $assets ) {
				$assets['styles'][] = 'ghostkit-test-filter-style';
				return $assets;
			}
		);

		$assets = GhostKit_Assets_Detector::detect_from_block(
			array(
				'blockName' => 'core/paragraph',
			)
		);

		remove_all_filters( 'gkt_detect_block_assets' );

		$this->assertContains( 'ghostkit-test-filter-style', $assets['styles'] );
	}

	/**
	 * store_detected_assets should queue registered handles for enqueue.
	 */
	public function test_store_detected_assets_queues_registered_handles() {
		wp_register_style( 'ghostkit-detector-test-style', false );
		wp_register_script( 'ghostkit-detector-test-script', false );

		GhostKit_Assets_Detector::store_detected_assets(
			array(
				'styles'  => array( 'ghostkit-detector-test-style' ),
				'scripts' => array( 'ghostkit-detector-test-script' ),
			)
		);

		$stored = $this->get_stored_assets();

		$this->assertArrayHasKey( 'ghostkit-detector-test-style', $stored['style'] );
		$this->assertArrayHasKey( 'ghostkit-detector-test-script', $stored['script'] );
	}

	/**
	 * Render-time enqueue should work for assets only visible during render.
	 */
	public function test_enqueue_detected_assets_enqueues_registered_handles() {
		wp_register_style( 'ghostkit-detector-render-style', false );
		wp_register_script( 'ghostkit-detector-render-script', false );

		GhostKit_Assets_Detector::enqueue_detected_assets(
			array(
				'styles'  => array( 'ghostkit-detector-render-style' ),
				'scripts' => array( 'ghostkit-detector-render-script' ),
			)
		);

		$this->assertTrue( wp_style_is( 'ghostkit-detector-render-style', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'ghostkit-detector-render-script', 'enqueued' ) );
	}

	/**
	 * Effects attrs should enqueue at render time even with empty rendered HTML.
	 */
	public function test_render_block_enqueue_assets_uses_attrs_without_rendered_html() {
		wp_register_script( 'ghostkit', false );
		wp_register_script( 'ghostkit-extension-effects', false, array( 'ghostkit' ) );

		$assets = new GhostKit_Assets();
		$assets->render_block_enqueue_assets(
			'',
			array(
				'blockName' => 'core/paragraph',
				'attrs'     => array(
					'ghostkit' => array(
						'effects' => array(
							'opacity' => 1,
						),
					),
				),
			)
		);

		$this->assertTrue( wp_script_is( 'ghostkit-extension-effects', 'enqueued' ) );
	}

	/**
	 * Read stored assets via reflection (private static).
	 *
	 * @return array
	 */
	private function get_stored_assets() {
		$reflection = new ReflectionClass( 'GhostKit_Assets' );
		$property   = $reflection->getProperty( 'stored_assets' );
		$property->setAccessible( true );

		return $property->getValue();
	}
}
