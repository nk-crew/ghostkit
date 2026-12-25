<?php
/**
 * Icon block.
 *
 * @package ghostkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GhostKit_Icon_Block
 */
class GhostKit_Icon_Block {
	/**
	 * GhostKit_Icon_Block constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'init' ) );
	}

	/**
	 * Init.
	 */
	public function init() {
		register_block_type_from_metadata(
			__DIR__,
			array(
				'render_callback' => array( $this, 'block_render' ),
			)
		);
	}

	/**
	 * Register gutenberg block output.
	 *
	 * Up to 4.0.3 the label of the link was saved as `arialabel`. WordPress removed it from posts
	 * of users without `unfiltered_html` and left an encoded label in the block comment.
	 *
	 * @param array  $attributes - block attributes.
	 * @param string $content - block render.
	 *
	 * @return string
	 */
	public function block_render( $attributes, $content ) {
		$processor = new WP_HTML_Tag_Processor( $content );
		$link      = array(
			'tag_name'   => 'a',
			'class_name' => 'ghostkit-icon-inner',
		);

		if ( ! $processor->next_tag( $link ) || null !== $processor->get_attribute( 'aria-label' ) ) {
			return $content;
		}

		$aria_label = $processor->get_attribute( 'arialabel' ) ?? html_entity_decode( $attributes['ariaLabel'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		if ( '' === $aria_label ) {
			return $content;
		}

		$processor->set_attribute( 'aria-label', $aria_label );
		$processor->remove_attribute( 'arialabel' );

		return $processor->get_updated_html();
	}
}
new GhostKit_Icon_Block();
