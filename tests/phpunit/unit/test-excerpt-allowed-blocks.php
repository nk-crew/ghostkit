<?php
/**
 * Tests for the blocks Ghost Kit adds to automatic excerpts.
 *
 * @package ghostkit
 */

/**
 * Excerpt allowed blocks test case.
 */
class GhostkitExcerptAllowedBlocksTest extends WP_UnitTestCase {
	/**
	 * Text inside carousel slides reaches the excerpt when the carousel sits in a core wrapper block.
	 */
	public function test_carousel_slide_text_is_kept_in_excerpt() {
		$content = '<!-- wp:group --><div class="wp-block-group">'
			. '<!-- wp:ghostkit/carousel --><div class="ghostkit-carousel">'
			. '<!-- wp:ghostkit/carousel-slide --><div class="ghostkit-carousel-slide">'
			. '<!-- wp:paragraph --><p>Slide text</p><!-- /wp:paragraph -->'
			. '</div><!-- /wp:ghostkit/carousel-slide -->'
			. '</div><!-- /wp:ghostkit/carousel -->'
			. '</div><!-- /wp:group -->';

		$this->assertStringContainsString( 'Slide text', excerpt_remove_blocks( $content ) );
	}

	/**
	 * Text inside every Ghost Kit container reaches the excerpt.
	 */
	public function test_container_text_is_kept_in_excerpt() {
		$containers = array( 'accordion', 'accordion-item', 'alert', 'button', 'carousel', 'carousel-slide', 'changelog', 'counter-box', 'grid', 'grid-column', 'icon-box', 'pricing-table', 'pricing-table-item', 'tabs-v2', 'tabs-tab-v2', 'testimonial' );

		foreach ( $containers as $name ) {
			$content = '<!-- wp:ghostkit/' . $name . ' --><div><!-- wp:paragraph --><p>Inner text</p><!-- /wp:paragraph --></div><!-- /wp:ghostkit/' . $name . ' -->';

			$this->assertStringContainsString( 'Inner text', excerpt_remove_blocks( $content ), $name );
		}
	}
}
