<?php
/**
 * Tests for the Table of Contents title.
 *
 * @package ghostkit
 */

/**
 * Table of Contents title test case.
 */
class GhostKitTocTitleTest extends WP_UnitTestCase {
	/**
	 * Only a block without a saved title prints the default in the site language.
	 */
	public function test_default_title_is_translated() {
		$translate = static function ( $translation, $text, $domain ) {
			return 'ghostkit' === $domain && 'Table of Contents' === $text ? 'Tabla de contenidos' : $translation;
		};
		add_filter( 'gettext', $translate, 10, 3 );

		$cases = array(
			'<!-- wp:ghostkit/table-of-contents /-->' => 'Tabla de contenidos',
			'<!-- wp:ghostkit/table-of-contents {"title":"Table of Contents"} /-->' => 'Table of Contents',
		);

		foreach ( $cases as $toc => $title ) {
			$post_id = self::factory()->post->create(
				array(
					'post_content' => $toc . '<!-- wp:heading --><h2 class="wp-block-heading" id="intro">Intro</h2><!-- /wp:heading -->',
				)
			);
			$this->go_to( get_permalink( $post_id ) );
			the_post();

			$html = apply_filters( 'the_content', get_the_content() );

			$this->assertMatchesRegularExpression( '#<h5 class="ghostkit-toc-title">\s*' . $title . '\s*</h5>#', $html );
		}

		remove_filter( 'gettext', $translate, 10 );
	}

	/**
	 * A default title another plugin already translated is printed as it is.
	 */
	public function test_translated_default_title_is_kept() {
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( 'ghostkit/table-of-contents' );
		$default    = $block_type->attributes['title']['default'];

		$block_type->attributes['title']['default'] = 'Sommaire';

		$post_id = self::factory()->post->create(
			array(
				'post_content' => '<!-- wp:ghostkit/table-of-contents /--><!-- wp:heading --><h2 class="wp-block-heading" id="intro">Intro</h2><!-- /wp:heading -->',
			)
		);
		$this->go_to( get_permalink( $post_id ) );
		the_post();

		$html = apply_filters( 'the_content', get_the_content() );

		$block_type->attributes['title']['default'] = $default;

		$this->assertMatchesRegularExpression( '#<h5 class="ghostkit-toc-title">\s*Sommaire\s*</h5>#', $html );
	}

	/**
	 * The list has the headings of the chosen levels, nested by level. By default these are h2 to h4.
	 */
	public function test_headings_of_the_chosen_levels() {
		$headings = '';
		foreach ( array( 2, 3, 4, 5, 2 ) as $i => $level ) {
			$headings .= '<!-- wp:heading {"level":' . $level . '} --><h' . $level . ' class="wp-block-heading" id="h-' . $i . '">H ' . $i . '</h' . $level . '><!-- /wp:heading -->';
		}

		$cases = array(
			'' => '<li><a href="#h-0">H 0</a><ul><li><a href="#h-1">H 1</a><ul><li><a href="#h-2">H 2</a></li></ul></li></ul></li><li><a href="#h-4">H 4</a></li>',
			'{"allowedHeaders":[2,5]} ' => '<li><a href="#h-0">H 0</a><ul><li><a href="#h-3">H 3</a></li></ul></li><li><a href="#h-4">H 4</a></li>',
		);

		foreach ( $cases as $attributes => $list ) {
			$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:ghostkit/table-of-contents ' . $attributes . '/-->' . $headings ) );
			$this->go_to( get_permalink( $post_id ) );
			the_post();

			$html = apply_filters( 'the_content', get_the_content() );

			$this->assertStringContainsString( '<ol class="is-style-styled">' . $list . '</ol>', $html );
		}
	}
}
