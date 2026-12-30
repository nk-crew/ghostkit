<?php
/**
 * Tests for headings of synced patterns in the Table of Contents.
 *
 * @package ghostkit
 */

/**
 * Table of Contents and synced patterns test case.
 */
class GhostKitTocSyncedPatternsTest extends WP_UnitTestCase {
	const TOC = '<!-- wp:ghostkit/table-of-contents /-->';

	/**
	 * Heading block markup.
	 *
	 * @param string $id    Anchor.
	 * @param string $attrs Block attributes in JSON.
	 *
	 * @return string
	 */
	private function heading( $id, $attrs = '' ) {
		return '<!-- wp:heading ' . $attrs . ' --><h2 class="wp-block-heading" id="' . $id . '">Text ' . $id . '</h2><!-- /wp:heading -->';
	}

	/**
	 * Create a synced pattern and return the block that shows it.
	 *
	 * @param string $content Pattern content.
	 * @param array  $post    Other post fields.
	 *
	 * @return string
	 */
	private function pattern( $content, $post = array() ) {
		$id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => 'wp_block',
					'post_content' => $content,
				),
				$post
			)
		);

		return '<!-- wp:block {"ref":' . $id . '} /-->';
	}

	/**
	 * Open a post with the content and return its links in the Table of Contents.
	 *
	 * @param string $content Post content.
	 *
	 * @return array Link texts by anchor.
	 */
	private function toc_links( $content ) {
		$this->go_to( get_permalink( self::factory()->post->create( array( 'post_content' => wp_slash( $content ) ) ) ) );
		the_post();

		$html = apply_filters( 'the_content', get_the_content() );

		preg_match_all( '#<a href="\#([^"]+)">([^<]*)</a>#', $html, $links );

		foreach ( $links[1] as $anchor ) {
			$this->assertSame( 1, preg_match_all( '#<h2[^>]* id="' . preg_quote( $anchor, '#' ) . '"#', $html ), 'Headings with the anchor ' . $anchor );
		}

		return array_combine( $links[1], $links[2] );
	}

	/**
	 * A block hidden in the editor is not on the page, and neither are the headings in it.
	 */
	public function test_hidden_blocks_are_not_listed() {
		$hidden  = '{"metadata":{"blockVisibility":false}}';
		$pattern = $this->pattern( $this->heading( 'pattern' ) );

		$this->assertSame(
			array( 'first', 'phone' ),
			array_keys(
				$this->toc_links(
					self::TOC . $this->heading( 'first' ) . $this->heading( 'heading', $hidden )
					. '<!-- wp:group ' . $hidden . ' --><div class="wp-block-group">' . $this->heading( 'group' ) . '</div><!-- /wp:group -->'
					. str_replace( '} /-->', ',' . substr( $hidden, 1 ) . ' /-->', $pattern )
					. $this->heading( 'phone', '{"metadata":{"blockVisibility":{"viewport":{"mobile":false}}}}' )
				)
			)
		);
	}

	/**
	 * A link leads to the visible heading of a pattern when a hidden one has the same text.
	 */
	public function test_hidden_heading_does_not_take_the_anchor() {
		$heading = '<!-- wp:heading --><h2 class="wp-block-heading">Plans</h2><!-- /wp:heading -->';
		$hidden  = '{"metadata":{"blockVisibility":false}}';
		$group   = '<div class="wp-block-group">' . $heading . self::TOC . '</div><!-- /wp:group -->';

		$anchors = array_keys(
			$this->toc_links(
				'<!-- wp:group ' . $hidden . ' -->' . $group
				. self::TOC
				. $this->pattern( '<!-- wp:group ' . $hidden . ' -->' . $group . str_replace( 'wp:heading -->', 'wp:heading ' . $hidden . ' -->', $heading ) . $heading )
			)
		);

		$this->assertCount( 1, $anchors );
		$this->assertStringContainsString( ' id="' . $anchors[0] . '"', apply_filters( 'the_content', get_the_content() ) );
	}

	/**
	 * Headings of patterns, also nested ones, keep their place among the headings of the post.
	 */
	public function test_pattern_headings_are_listed_in_order() {
		$inner   = $this->pattern( $this->heading( 'inner' ) );
		$pattern = $this->pattern( $this->heading( 'outer' ) . '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->' );

		$this->assertSame(
			array( 'first', 'outer', 'inner', 'last' ),
			array_keys( $this->toc_links( self::TOC . $this->heading( 'first' ) . $pattern . $this->heading( 'last' ) ) )
		);
	}

	/**
	 * The Table of Contents works from inside a pattern.
	 */
	public function test_toc_inside_pattern() {
		$this->assertSame(
			array( 'first' ),
			array_keys( $this->toc_links( $this->pattern( self::TOC ) . $this->heading( 'first' ) ) )
		);
	}

	/**
	 * A pattern that contains itself is listed once, as WordPress prints it.
	 */
	public function test_pattern_inside_itself() {
		$pattern = $this->pattern( '' );
		$id      = (int) preg_replace( '/\D/', '', $pattern );

		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => $this->heading( 'loop' ) . $pattern,
			)
		);

		$this->assertSame( array( 'loop' ), array_keys( $this->toc_links( self::TOC . $pattern ) ) );
	}

	/**
	 * Patterns WordPress does not print stay out of the list.
	 */
	public function test_hidden_patterns_are_not_listed() {
		$content = self::TOC . $this->heading( 'first' );
		$content .= $this->pattern( $this->heading( 'draft' ), array( 'post_status' => 'draft' ) );
		$content .= $this->pattern( $this->heading( 'password' ), array( 'post_password' => 'secret' ) );
		$content .= $this->pattern( $this->heading( 'post' ), array( 'post_type' => 'post' ) );
		$content .= '<!-- wp:block {"ref":999999} /--><!-- wp:block /-->';

		$this->assertSame( array( 'first' ), array_keys( $this->toc_links( $content ) ) );
	}

	/**
	 * A heading with overrides is listed with the text of this pattern instance.
	 */
	public function test_pattern_overrides() {
		$bound   = '{"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}}';
		$pattern = $this->pattern( $this->heading( 'bound', $bound ) . $this->heading( 'plain', '{"metadata":{"name":"Plain"}}' ) );
		$pattern = str_replace( '} /-->', ',"content":{"Title":{"content":"Own \u003cem\u003etext\u003c/em\u003e"},"Plain":{"content":"Stale"}}} /-->', $pattern );

		$this->assertSame(
			array(
				'bound' => 'Own text',
				'plain' => 'Text plain',
			),
			$this->toc_links( self::TOC . $pattern )
		);
	}

	/**
	 * Headings saved without an anchor get their own one on the page, but only inside patterns.
	 */
	public function test_pattern_headings_without_anchor() {
		$plain   = '<!-- wp:heading --><h2 class="wp-block-heading">%s</h2><!-- /wp:heading -->';
		$pattern = $this->pattern( $this->pattern( sprintf( $plain, 'Terms &amp; <em>rules</em>' ) ) . sprintf( $plain, 'Цена' ) . sprintf( $plain, '…' ) );

		$this->assertSame(
			array(
				'terms-rules'   => 'Text terms-rules',
				'terms-rules-1' => 'Terms &amp; rules',
				'цена'          => 'Цена',
				'terms-rules-2' => 'Terms &amp; rules',
				'цена-1'        => 'Цена',
			),
			$this->toc_links( self::TOC . $this->heading( 'terms-rules' ) . sprintf( $plain, 'Post' ) . $pattern . $pattern )
		);
	}

	/**
	 * A link leads to the heading of the pattern, not to one with the same text before it.
	 */
	public function test_pattern_heading_repeats_the_text_of_others() {
		$plain   = '<!-- wp:heading {"className":"%1$s"} --><h2 class="wp-block-heading %1$s">Shipping</h2><!-- /wp:heading -->';
		$small   = '<!-- wp:heading {"level":5} --><h5 class="wp-block-heading">Shipping</h5><!-- /wp:heading -->';
		$loop    = '<!-- wp:query {"query":{"postType":"page","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template -->' . sprintf( $plain, 'empty-loop' ) . '<!-- /wp:post-template --></div><!-- /wp:query -->';
		$content = self::TOC . sprintf( $plain, 'post' ) . $loop . $this->pattern( $small . sprintf( $plain, 'pattern' ) );

		$this->assertSame( array( 'shipping' => 'Shipping' ), $this->toc_links( $content ) );
		$this->assertMatchesRegularExpression( '#<h2[^>]* id="shipping"[^>]* class="[^"]*pattern|<h2[^>]* class="[^"]*pattern[^>]* id="shipping"#', apply_filters( 'the_content', get_the_content() ) );
	}

	/**
	 * The page opens with settings that have another type or that WordPress cannot read.
	 *
	 * @dataProvider data_unusual_settings
	 *
	 * @param string $content Post content.
	 * @param array  $links   Anchors in the Table of Contents.
	 */
	public function test_unusual_settings( $content, $links ) {
		// Settings that cannot be read stay in the post only when nothing filters it on save. When the page opens,
		// newer WordPress replaces them in its own filter, and older versions pass them to the blocks.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		kses_init();
		remove_filter( 'the_content', 'apply_block_hooks_to_content_from_post_object', 8 );

		$this->assertSame( $links, array_keys( $this->toc_links( $content . $this->heading( 'last' ) ) ) );
	}

	/**
	 * Content with unusual settings.
	 *
	 * @return array
	 */
	public function data_unusual_settings() {
		return array(
			'level as a number'  => array( '<!-- wp:ghostkit/table-of-contents {"allowedHeaders":2} /-->', array() ),
			'level as text'      => array( '<!-- wp:ghostkit/table-of-contents {"allowedHeaders":"x"} /-->', array() ),
			'unreadable setting' => array( '<!-- wp:ghostkit/table-of-contents {"title":"a} /-->', array( 'last' ) ),
			'unreadable form'    => array( self::TOC . '<!-- wp:ghostkit/form {"mailTo":"a} --><!-- wp:ghostkit/form-field-email /--><!-- /wp:ghostkit/form -->', array( 'last' ) ),
		);
	}

	/**
	 * A pattern heading with a name of another type is listed with its own text.
	 */
	public function test_pattern_heading_with_unusual_name() {
		$pattern = $this->pattern( $this->heading( 'inner', '{"metadata":{"name":["a"]}}' ) );

		$this->assertSame( array( 'inner' => 'Text inner' ), $this->toc_links( self::TOC . $pattern ) );
	}
}
