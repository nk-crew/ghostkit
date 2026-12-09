<?php
/**
 * Tests for Ghost Kit icons in the WordPress icons registry.
 *
 * @package ghostkit
 */

/**
 * Icons registry tests.
 */
class GhostKitIconsRegistryTest extends WP_UnitTestCase {
	/**
	 * Registered Ghost Kit icons keep their shapes, so the core Icon block draws them as the picker does.
	 */
	public function test_registered_icons_keep_their_shapes() {
		if ( ! function_exists( 'wp_register_icon_collection' ) ) {
			$this->markTestSkipped( 'WordPress has no icon collections.' );
		}

		$registry = WP_Icons_Registry::get_instance();
		$named    = GhostKit_Icons_List::get_named_icons();
		$found    = 0;

		$this->assertTrue( WP_Icon_Collections_Registry::get_instance()->is_registered( 'ghostkit' ) );
		$this->assertTrue( $registry->is_registered( 'ghostkit/alert' ) );

		foreach ( $named as $name => $svg ) {
			$icon = $registry->get_registered_icon( $name );

			if ( null === $icon ) {
				// Only icons the core sanitizer would damage stay out.
				$this->assertStringContainsString( 'stroke=', $svg, $name );
				continue;
			}

			++$found;
			$this->assertSame( substr_count( $svg, 'stroke' ), substr_count( $icon['content'], 'stroke' ), $name );
			$this->assertStringNotContainsString( 'ghostkit-svg-icon', $icon['content'], $name );

			// Core paints the root SVG with currentColor, so a shape without its own fill would be filled.
			if ( false !== strpos( $svg, 'viewBox="0 0 24 24" fill="none"' ) ) {
				$this->assertSame( 0, preg_match( '/<path(?![^>]*\sfill=)/', $icon['content'] ), $name );
			}
		}

		$this->assertGreaterThan( 10, $found );
	}

	/**
	 * Saved name placeholders render as SVG once, even when a parent block renders them again.
	 */
	public function test_render_fills_named_icons_once() {
		$named   = GhostKit_Icons_List::get_named_icons();
		$content = '<div class="ghostkit-alert"><div class="ghostkit-alert-icon" data-ghostkit-icon="ghostkit/alert"></div><p>Text</p></div>';

		$rendered = GhostKit_Icons_List::render_named_icons( $content );

		$this->assertSame(
			'<div class="ghostkit-alert"><div class="ghostkit-alert-icon">' . $named['ghostkit/alert'] . '</div><p>Text</p></div>',
			$rendered
		);
		$this->assertSame( $rendered, GhostKit_Icons_List::render_named_icons( $rendered ) );
	}

	/**
	 * Unknown names render an empty element, and attribute text never becomes markup.
	 */
	public function test_render_ignores_unknown_and_invalid_names() {
		$unknown = '<span class="x" data-ghostkit-icon="ghostkit/missing"></span>';
		$invalid = '<span data-ghostkit-icon="ghostkit/&lt;img src=x onerror=alert(1)&gt;"></span>';

		$this->assertSame( '<span class="x"></span>', GhostKit_Icons_List::render_named_icons( $unknown ) );
		$this->assertSame( $invalid, GhostKit_Icons_List::render_named_icons( $invalid ) );
	}

	/**
	 * Icons of other collections render from the registry with the Ghost Kit icon class and color.
	 */
	public function test_render_core_icon() {
		if ( ! function_exists( 'wp_get_icon' ) || ! WP_Icons_Registry::get_instance()->is_registered( 'core/plus' ) ) {
			$this->markTestSkipped( 'WordPress does not register core/plus.' );
		}

		$rendered = GhostKit_Icons_List::render_named_icons( '<div class="ghostkit-icon-box-icon" data-ghostkit-icon="core/plus"></div>' );
		$svg      = new WP_HTML_Tag_Processor( $rendered );

		$this->assertTrue( $svg->next_tag( 'svg' ) );
		$this->assertTrue( $svg->has_class( 'ghostkit-svg-icon' ) );
		$this->assertTrue( $svg->next_tag( 'path' ) );
		$this->assertNotNull( $svg->get_attribute( 'fill' ) );
	}

	/**
	 * A root fill set in `style`, as WordPress 7.2 outline icons do, reaches the shapes instead of being painted over.
	 */
	public function test_render_keeps_root_fill_of_registry_icons() {
		if ( ! function_exists( 'wp_register_icon_collection' ) ) {
			$this->markTestSkipped( 'WordPress has no icon collections.' );
		}

		wp_register_icon_collection( 'gkt-test', array( 'label' => 'Test' ) );
		wp_register_icon(
			'gkt-test/outline',
			array(
				'label'   => 'Outline',
				'content' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" style="fill: none" stroke="currentColor"><path d="M4 4h16v16H4z" /></svg>',
			)
		);
		wp_register_icon(
			'gkt-test/both',
			array(
				'label'   => 'Both',
				'content' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" style="fill: red; fill: none" stroke="currentColor"><path d="M4 4h16v16H4z" /></svg>',
			)
		);
		wp_register_icon(
			'gkt-test/solid',
			array(
				'label'   => 'Solid',
				'content' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M4 4h16v16H4z" /></svg>',
			)
		);

		$outline_kept_style = false !== strpos( WP_Icons_Registry::get_instance()->get_registered_icon( 'gkt-test/outline' )['content'], 'style=' );
		$outline            = new WP_HTML_Tag_Processor( GhostKit_Icons_List::render_named_icons( '<span data-ghostkit-icon="gkt-test/outline"></span>' ) );
		$solid              = new WP_HTML_Tag_Processor( GhostKit_Icons_List::render_named_icons( '<span data-ghostkit-icon="gkt-test/solid"></span>' ) );
		$both               = new WP_HTML_Tag_Processor( GhostKit_Icons_List::render_named_icons( '<span data-ghostkit-icon="gkt-test/both"></span>' ) );

		wp_unregister_icon( 'gkt-test/both' );
		wp_unregister_icon( 'gkt-test/outline' );
		wp_unregister_icon( 'gkt-test/solid' );
		wp_unregister_icon_collection( 'gkt-test' );

		$this->assertTrue( $solid->next_tag( 'path' ) );
		$this->assertSame( 'currentColor', $solid->get_attribute( 'fill' ) );

		if ( $outline_kept_style ) {
			$this->assertTrue( $outline->next_tag( 'path' ) );
			$this->assertSame( 'none', $outline->get_attribute( 'fill' ) );
			$this->assertTrue( $both->next_tag( 'path' ) );
			$this->assertSame( 'none', $both->get_attribute( 'fill' ) );
		}
	}

	/**
	 * Placeholder-looking text that is not an element, such as Custom HTML inside a textarea, stays as typed.
	 */
	public function test_render_leaves_placeholder_text_alone() {
		$named   = GhostKit_Icons_List::get_named_icons();
		$literal = array(
			'<textarea><span data-ghostkit-icon="ghostkit/star"></span></textarea>',
			'<div title=\'<span data-ghostkit-icon="ghostkit/star"></span>\'></div>',
			'<!-- <span data-ghostkit-icon="ghostkit/star"></span> -->',
		);

		foreach ( $literal as $content ) {
			$this->assertSame( $content, GhostKit_Icons_List::render_named_icons( $content ) );
		}

		$this->assertSame(
			'<textarea><span data-ghostkit-icon="ghostkit/star"></span></textarea><i class="a">' . $named['ghostkit/star'] . '</i><span data-ghostkit-icon="ghostkit/pin"><b>' . $named['ghostkit/heart'] . '</b></span>',
			GhostKit_Icons_List::render_named_icons( '<textarea><span data-ghostkit-icon="ghostkit/star"></span></textarea><i class="a" data-ghostkit-icon="ghostkit/star"></i><span data-ghostkit-icon="ghostkit/pin"><b data-ghostkit-icon="ghostkit/heart"></b></span>' )
		);
	}

	/**
	 * Icons published in core Icon blocks, also inside a Navigation menu, keep rendering after the site turns the Ghost Kit pack off.
	 */
	public function test_saved_icons_render_with_the_pack_turned_off() {
		if ( ! function_exists( 'wp_register_icon_collection' ) ) {
			$this->markTestSkipped( 'WordPress has no icon collections.' );
		}

		$icons = ( new ReflectionClass( 'GhostKit_Icons_List' ) )->newInstanceWithoutConstructor();

		wp_unregister_icon_collection( 'ghostkit' );
		update_option( 'ghostkit_settings', array( 'icon_pack_ghostkit' => false ) );
		$icons->register_icon_collection();
		$offered = WP_Icon_Collections_Registry::get_instance()->is_registered( 'ghostkit' );

		// Navigation renders its inner blocks this way, without the `pre_render_block` filter.
		$block    = new WP_Block( parse_blocks( '<!-- wp:icon {"icon":"ghostkit/star-fill"} /-->' )[0] );
		$rendered = $block->render();

		delete_option( 'ghostkit_settings' );
		$icons->register_icon_collection();

		$this->assertFalse( $offered );
		$this->assertStringContainsString( '<path', $rendered );
	}
}
