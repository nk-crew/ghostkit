<?php
/**
 * Icons of blocks that save an icon name
 *
 * @package ghostkit
 */

/**
 * Fills the empty elements that blocks save for registered icon names.
 *
 * Only real elements count: the same text inside an attribute, a comment, or a textarea stays as it is.
 */
class GhostKit_Icon_Placeholders extends WP_HTML_Tag_Processor {
	/**
	 * Put the SVG of its icon into every placeholder and drop the name attribute.
	 *
	 * @return string
	 */
	public function fill() {
		while ( $this->next_tag() ) {
			$name = $this->get_attribute( 'data-ghostkit-icon' );

			if (
				! is_string( $name ) ||
				! preg_match( '/^[a-z0-9](?:[a-z0-9_-]*[a-z0-9])?\/[a-z0-9](?:[a-z0-9_-]*[a-z0-9])?$/', $name ) ||
				! $this->set_bookmark( 'icon' )
			) {
				continue;
			}

			$opener = $this->bookmarks['icon'];
			$closer = '</' . strtolower( $this->get_tag() ) . '>';
			$tag    = preg_replace( '/\sdata-ghostkit-icon="' . preg_quote( $name, '/' ) . '"/', '', substr( $this->html, $opener->start, $opener->length ), 1, $removed );

			if ( 1 !== $removed || strtolower( substr( $this->html, $opener->start + $opener->length, strlen( $closer ) ) ) !== $closer ) {
				continue;
			}

			$this->lexical_updates[] = new WP_HTML_Text_Replacement( $opener->start, $opener->length, $tag . GhostKit_Icons_List::get_icon_svg( $name ) );
		}

		return $this->get_updated_html();
	}
}
