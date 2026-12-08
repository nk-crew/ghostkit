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
}
