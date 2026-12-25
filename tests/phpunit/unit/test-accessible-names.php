<?php
/**
 * Tests for the names screen readers announce for linked boxes and progress bars.
 *
 * @package ghostkit
 */

/**
 * Accessible names test case.
 */
class GhostKitAccessibleNamesTest extends WP_UnitTestCase {
	/**
	 * Get the attributes of the first tag with a class in rendered blocks.
	 *
	 * @param string $content    Saved block markup.
	 * @param string $class_name Class of the tag.
	 *
	 * @return string|null Value of `aria-label`.
	 */
	private function get_label( $content, $class_name ) {
		$processor = new WP_HTML_Tag_Processor( do_blocks( $content ) );

		$this->assertTrue( $processor->next_tag( array( 'class_name' => $class_name ) ) );

		return $processor->get_attribute( 'aria-label' );
	}

	/**
	 * Saved Icon Box with a link.
	 *
	 * @param string $content Inner blocks.
	 * @param string $label   Saved label.
	 *
	 * @return string
	 */
	private function icon_box( $content, $label = '' ) {
		$attributes = array( 'url' => 'https://example.com/' );

		if ( '' !== $label ) {
			$attributes['ariaLabel'] = $label;
		}

		return '<!-- wp:ghostkit/icon-box ' . wp_json_encode( $attributes ) . ' -->'
			. '<div class="ghostkit-icon-box ghostkit-icon-box-with-link"><a class="ghostkit-icon-box-link" href="https://example.com/"' . ( '' !== $label ? ' aria-label="' . esc_attr( $label ) . '"' : '' ) . '><span></span></a>'
			. '<div class="ghostkit-icon-box-content">' . $content . '</div></div>'
			. '<!-- /wp:ghostkit/icon-box -->';
	}

	/**
	 * The link that covers a box takes its name from the text of the box.
	 */
	public function test_box_link_is_named_after_its_content() {
		$heading   = '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Tips &amp; <em>Tricks</em></h3><!-- /wp:heading -->';
		$paragraph = '<!-- wp:paragraph --><p>Read more</p><!-- /wp:paragraph -->';
		$long      = '<!-- wp:paragraph --><p>' . implode( ' ', range( 1, 40 ) ) . '</p><!-- /wp:paragraph -->';

		$this->assertSame( 'Tips & Tricks', $this->get_label( $this->icon_box( $paragraph . $heading ), 'ghostkit-icon-box-link' ) );
		$this->assertSame( 'Read more Read more', $this->get_label( $this->icon_box( $paragraph . $paragraph ), 'ghostkit-icon-box-link' ) );
		$this->assertSame( implode( ' ', range( 1, 15 ) ) . '…', $this->get_label( $this->icon_box( $long ), 'ghostkit-icon-box-link' ) );
		$this->assertNull( $this->get_label( $this->icon_box( '' ), 'ghostkit-icon-box-link' ) );
	}

	/**
	 * An empty heading, a tag written as text and a nested testimonial do not hide the name of a box.
	 */
	public function test_box_link_is_named_after_unusual_content() {
		$empty       = '<!-- wp:heading --><h2 class="wp-block-heading">&nbsp;</h2><!-- /wp:heading -->';
		$paragraph   = '<!-- wp:paragraph --><p>Installation guide</p><!-- /wp:paragraph -->';
		$tag         = '<!-- wp:heading --><h2 class="wp-block-heading">&lt;dialog&gt;</h2><!-- /wp:heading -->';
		$testimonial = '<!-- wp:ghostkit/testimonial --><div class="ghostkit-testimonial"><div class="ghostkit-testimonial-content"></div><div class="ghostkit-testimonial-meta"><div class="ghostkit-testimonial-name">Ann Lee</div></div></div><!-- /wp:ghostkit/testimonial -->';
		$heading     = '<!-- wp:heading --><h2 class="wp-block-heading">Portfolio</h2><!-- /wp:heading -->';

		$this->assertSame( 'Installation guide', $this->get_label( $this->icon_box( $empty . $paragraph ), 'ghostkit-icon-box-link' ) );
		$this->assertSame( '<dialog>', $this->get_label( $this->icon_box( $tag ), 'ghostkit-icon-box-link' ) );
		$this->assertSame( 'Portfolio', $this->get_label( $this->icon_box( $testimonial . $heading ), 'ghostkit-icon-box-link' ) );
	}

	/**
	 * A label from the block settings wins over the text of the box.
	 */
	public function test_saved_label_is_kept() {
		$heading = '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Docs</h3><!-- /wp:heading -->';

		$this->assertSame( 'Open "docs"', $this->get_label( $this->icon_box( $heading, 'Open "docs"' ), 'ghostkit-icon-box-link' ) );
		$this->assertSame( '0', $this->get_label( $this->icon_box( $heading, '0' ), 'ghostkit-icon-box-link' ) );
	}

	/**
	 * A linked counter is named after its number and text, a linked testimonial after its author.
	 */
	public function test_counter_and_testimonial_links_are_named() {
		$counter = '<!-- wp:ghostkit/counter-box {"url":"https://example.com/"} --><div class="ghostkit-counter-box ghostkit-counter-box-with-link"><a class="ghostkit-counter-box-link" href="https://example.com/"><span></span></a><div class="ghostkit-counter-box-number ghostkit-counter-box-number-align-left"><div class="ghostkit-counter-box-number-wrap">250</div></div><div class="ghostkit-counter-box-content"><!-- wp:paragraph --><p>happy clients</p><!-- /wp:paragraph --></div></div><!-- /wp:ghostkit/counter-box -->';

		$testimonial = '<!-- wp:ghostkit/testimonial {"url":"https://example.com/"} --><div class="ghostkit-testimonial ghostkit-testimonial-with-link"><a class="ghostkit-testimonial-link" href="https://example.com/"><span></span></a><div class="ghostkit-testimonial-content"><!-- wp:paragraph --><p>Great plugin.</p><!-- /wp:paragraph --></div><div class="ghostkit-testimonial-meta"><div class="ghostkit-testimonial-name"><strong>Ann</strong> Lee</div><div class="ghostkit-testimonial-source">Acme</div></div></div><!-- /wp:ghostkit/testimonial -->';

		$this->assertSame( '250 happy clients', $this->get_label( $counter, 'ghostkit-counter-box-link' ) );
		$this->assertSame( 'Ann Lee', $this->get_label( $testimonial, 'ghostkit-testimonial-link' ) );
	}

	/**
	 * The link of an icon keeps its label, also when WordPress removed it from the markup
	 * because the author of the post cannot save any HTML.
	 */
	public function test_icon_link_keeps_its_label() {
		$block = '<!-- wp:ghostkit/icon %s --><div class="wp-block-ghostkit-icon ghostkit-icon">%s</div><!-- /wp:ghostkit/icon -->';
		$link  = '<a href="#terms"%s class="ghostkit-icon-inner"><span class="fa fa-home"></span></a>';
		$label = '="Terms &amp; &quot;Conditions&quot;"';
		$old   = sprintf( $block, '{"url":"#terms","ariaLabel":"Terms \\u0026 \\u0022Conditions\\u0022"}', sprintf( $link, ' arialabel' . $label ) );
		$new   = sprintf( $block, '{"url":"#terms"}', sprintf( $link, ' aria-label' . $label ) );

		foreach ( array( $old, $new ) as $content ) {
			$by_author = wp_unslash( wp_filter_post_kses( wp_slash( $content ) ) );

			$this->assertStringNotContainsString( 'arialabel', $by_author );
			$this->assertSame( 'Terms & "Conditions"', $this->get_label( $content, 'ghostkit-icon-inner' ) );
			$this->assertSame( 'Terms & "Conditions"', $this->get_label( $by_author, 'ghostkit-icon-inner' ) );
			$this->assertStringNotContainsString( 'arialabel', do_blocks( $content ) );
		}

		// The label stays in the comment when the link is removed, and the SVG can have a link of its own.
		$svg = sprintf( $block, '{"ariaLabel":"Terms"}', '<div class="ghostkit-icon-inner"><svg><a href="#svg"><text>Open</text></a></svg></div>' );
		$this->assertStringNotContainsString( 'aria-label', do_blocks( $svg ) );
	}

	/**
	 * A progress bar is named after its caption, or gets a general name without one.
	 */
	public function test_progress_bar_is_named() {
		$bar  = '<div class="ghostkit-progress-wrap"><div class="ghostkit-progress-bar" role="progressbar" aria-valuenow="75" aria-valuemin="0" aria-valuemax="100"></div></div>';
		$with = '<!-- wp:ghostkit/progress --><div class="ghostkit-progress"><div class="ghostkit-progress-caption">HTML &amp; <strong>CSS</strong></div>' . $bar . '</div><!-- /wp:ghostkit/progress -->';
		$none = '<!-- wp:ghostkit/progress --><div class="ghostkit-progress">' . $bar . '</div><!-- /wp:ghostkit/progress -->';
		$void = '<!-- wp:ghostkit/progress --><div class="ghostkit-progress"><div class="ghostkit-progress-caption">&nbsp;</div>' . $bar . '</div><!-- /wp:ghostkit/progress -->';

		$this->assertSame( 'HTML & CSS', $this->get_label( $with, 'ghostkit-progress-bar' ) );
		$this->assertSame( 'Progress', $this->get_label( $none, 'ghostkit-progress-bar' ) );
		$this->assertSame( 'Progress', $this->get_label( $void, 'ghostkit-progress-bar' ) );
	}
}
