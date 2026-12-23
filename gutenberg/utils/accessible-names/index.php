<?php
/**
 * Names for screen readers, added when a block is displayed.
 *
 * Saved posts keep their markup, so a block saved by an older version gets its name too.
 *
 * @package ghostkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Set `aria-label` on the first tag with a class, unless it has one.
 *
 * @param string $block_content Rendered block.
 * @param string $class_name    Class of the tag.
 * @param string $html          HTML that holds the name.
 *
 * @return string
 */
function ghostkit_add_accessible_name( $block_content, $class_name, $html ) {
	$processor = new WP_HTML_Tag_Processor( $block_content );

	if ( ! $processor->next_tag( array( 'class_name' => $class_name ) ) || $processor->get_attribute( 'aria-label' ) ) {
		return $block_content;
	}

	// Words of neighboring blocks must not stick together.
	$text = wp_strip_all_tags( preg_replace( '#<(?:br|/(?:p|div|li|h[1-6]))\b#i', ' $0', $html ) );
	$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );

	if ( '' === $text ) {
		return $block_content;
	}

	$processor->set_attribute( 'aria-label', wp_trim_words( $text, 15, '…' ) );

	return $processor->get_updated_html();
}

/**
 * Name the empty link that covers a box after the first heading in the box, or after its text.
 *
 * @param string $block_content Rendered block.
 * @param array  $block         Parsed block.
 *
 * @return string
 */
function ghostkit_name_box_link( $block_content, $block ) {
	if ( empty( $block['attrs']['url'] ) ) {
		return $block_content;
	}

	$html = $block_content;

	if (
		preg_match( '#<div class="ghostkit-testimonial-name">(.*?)</div>#s', $block_content, $name )
		|| preg_match( '#<h[1-6]\b[^>]*>(.*?)</h[1-6]>#is', $block_content, $name )
	) {
		$html = $name[1];
	}

	$class_name = str_replace( '/', '-', $block['blockName'] ) . '-link';

	return ghostkit_add_accessible_name( $block_content, $class_name, $html );
}
add_filter( 'render_block_ghostkit/icon-box', 'ghostkit_name_box_link', 10, 2 );
add_filter( 'render_block_ghostkit/counter-box', 'ghostkit_name_box_link', 10, 2 );
add_filter( 'render_block_ghostkit/testimonial', 'ghostkit_name_box_link', 10, 2 );

/**
 * Name a progress bar after its caption.
 *
 * @param string $block_content Rendered block.
 *
 * @return string
 */
function ghostkit_name_progress_bar( $block_content ) {
	$has_caption = preg_match( '#<div class="ghostkit-progress-caption">(.*?)</div>#s', $block_content, $caption );

	return ghostkit_add_accessible_name(
		$block_content,
		'ghostkit-progress-bar',
		$has_caption ? $caption[1] : esc_html__( 'Progress', 'ghostkit' )
	);
}
add_filter( 'render_block_ghostkit/progress', 'ghostkit_name_progress_bar' );
