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
	 * Up to 4.0.3 the label of the link was saved as `arialabel`, and WordPress removed it
	 * from posts of users without `unfiltered_html`. Print the label of these posts too.
	 *
	 * @param array  $attributes - block attributes.
	 * @param string $content - block render.
	 *
	 * @return string
	 */
	public function block_render( $attributes, $content ) {
		$processor = new WP_HTML_Tag_Processor( $content );

		if ( ! $processor->next_tag( 'a' ) || null !== $processor->get_attribute( 'aria-label' ) ) {
			return $content;
		}

		$aria_label = $processor->get_attribute( 'arialabel' ) ?? $attributes['ariaLabel'] ?? '';

		if ( '' === $aria_label ) {
			return $content;
		}

		$processor->set_attribute( 'aria-label', $aria_label );
		$processor->remove_attribute( 'arialabel' );

		return $processor->get_updated_html();
	}
}
new GhostKit_Icon_Block();
