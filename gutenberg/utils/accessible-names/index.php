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
 * Get the text of rendered HTML in one line.
 *
 * @param string $html Rendered HTML.
 *
 * @return string
 */
function ghostkit_get_accessible_text( $html ) {
	// Words of neighboring blocks must not stick together.
	$text = wp_strip_all_tags( preg_replace( '#<(?:br|/(?:p|div|li|h[1-6]))\b#i', ' $0', $html ) );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

	return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Set `aria-label` on the first tag with a class, unless it has one.
 *
 * @param string $block_content Rendered block.
 * @param string $class_name    Class of the tag.
 * @param string $name          Name of the tag.
 *
 * @return string
 */
function ghostkit_add_accessible_name( $block_content, $class_name, $name ) {
	$processor = new WP_HTML_Tag_Processor( $block_content );

	if (
		'' === $name ||
		! $processor->next_tag( array( 'class_name' => $class_name ) ) ||
		'' !== trim( (string) $processor->get_attribute( 'aria-label' ) )
	) {
		return $block_content;
	}

	$processor->set_attribute( 'aria-label', $name );

	return $processor->get_updated_html();
}

/**
 * Name the empty link that covers a box after the first heading in the box, or after its text.
 * A testimonial is named after its author.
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

	$pattern = 'ghostkit/testimonial' === $block['blockName']
		? '#<div class="ghostkit-testimonial-name">(.*?)</div>#s'
		: '#<h[1-6]\b[^>]*>(.*?)</h[1-6]>#is';

	preg_match_all( $pattern, $block_content, $matches );

	$names = array_filter( array_map( 'ghostkit_get_accessible_text', $matches[1] ), 'strlen' );
	$name  = reset( $names );

	if ( false === $name ) {
		$words = explode( ' ', ghostkit_get_accessible_text( $block_content ) );
		$name  = implode( ' ', array_slice( $words, 0, 15 ) ) . ( count( $words ) > 15 ? '…' : '' );
	}

	return ghostkit_add_accessible_name(
		$block_content,
		str_replace( '/', '-', $block['blockName'] ) . '-link',
		$name
	);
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
	preg_match( '#<div class="ghostkit-progress-caption">(.*?)</div>#s', $block_content, $caption );

	$name = ghostkit_get_accessible_text( $caption[1] ?? '' );

	return ghostkit_add_accessible_name(
		$block_content,
		'ghostkit-progress-bar',
		'' === $name ? __( 'Progress', 'ghostkit' ) : $name
	);
}
add_filter( 'render_block_ghostkit/progress', 'ghostkit_name_progress_bar' );
