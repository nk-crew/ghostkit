<?php
/**
 * TOC block.
 *
 * @package ghostkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GhostKit_TOC_Block
 */
class GhostKit_TOC_Block {
	/**
	 * GhostKit_TOC_Block constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'init' ) );

		add_filter( 'the_content', array( $this, 'parse_toc_headings' ), 8 );
		add_filter( 'pre_render_block', array( $this, 'enter_pattern' ), 9999, 2 );
		add_filter( 'render_block_core/block', array( $this, 'leave_pattern' ), 10, 2 );
		add_filter( 'render_block_core/heading', array( $this, 'add_pattern_heading_anchor' ) );
	}

	/**
	 * List with all available page headings for TOC.
	 *
	 * @var boolean
	 */
	private $available_headings = array();

	/**
	 * Anchors for the pattern headings saved without one, by the tag and the slug of the heading.
	 *
	 * @var array
	 */
	private $pattern_anchors = array();

	/**
	 * IDs of the synced patterns around the block WordPress renders now.
	 *
	 * @var array
	 */
	private $open_patterns = array();

	/**
	 * Is TOC exist in the current page.
	 *
	 * @var boolean
	 */
	private $is_toc_exist = false;

	/**
	 * TOC allowed headers for the current page.
	 *
	 * @var array
	 */
	private $toc_allowed_headers = array();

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
	 * Get heading text and id from html tag.
	 *
	 * @param String $html heading html.
	 *
	 * @return Array heading data.
	 */
	public function get_heading_data( $html ) {
		$return = array(
			'content' => '',
			'id'      => '',
		);

		preg_match_all( '/(<h([1-6]{1})[^>]*>)(.*)<\/h\2>/msuU', $html, $matches, PREG_SET_ORDER );

		if ( isset( $matches[0][1] ) ) {
			preg_match( '/id=(["\'])(.*?)\1[\s>]/si', $matches[0][1], $matched_ids );
		}

		$return['content'] = isset( $matches[0][3] ) ? wp_strip_all_tags( $matches[0][3] ) : '';
		$return['id']      = isset( $matched_ids[2] ) ? $matched_ids[2] : '';

		return $return;
	}

	/**
	 * Put the blocks of synced patterns in place of the references to them.
	 *
	 * Skips the patterns that `render_block_core_block` does not print, and hidden headings and TOC blocks.
	 *
	 * @param array $blocks    blocks array.
	 * @param array $parents   IDs of the patterns around these blocks.
	 * @param bool  $is_hidden whether a block around these blocks is hidden.
	 *
	 * @return array blocks array. The ones inside a hidden block have an `is_hidden` flag.
	 */
	private function add_pattern_blocks( $blocks, $parents = array(), $is_hidden = false ) {
		foreach ( $blocks as $k => &$block ) {
			$is_block_hidden    = false === ( $block['attrs']['metadata']['blockVisibility'] ?? null );
			$block['is_hidden'] = $is_hidden;

			if (
				( $is_block_hidden && 'core/heading' === $block['blockName'] ) ||
				( ( $is_block_hidden || $is_hidden ) && 'ghostkit/table-of-contents' === $block['blockName'] )
			) {
				unset( $blocks[ $k ] );
			} elseif ( 'core/block' === $block['blockName'] ) {
				$id      = (int) ( $block['attrs']['ref'] ?? 0 );
				$pattern = $id && ! in_array( $id, $parents, true ) ? get_post( $id ) : null;

				if ( $pattern && 'wp_block' === $pattern->post_type && 'publish' === $pattern->post_status && ! $pattern->post_password ) {
					$block['innerBlocks'] = $this->add_pattern_blocks( parse_blocks( $pattern->post_content ), array_merge( $parents, array( $id ) ), $is_block_hidden || $is_hidden );
				}
			} elseif ( ! empty( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = $this->add_pattern_blocks( $block['innerBlocks'], $parents, $is_block_hidden || $is_hidden );
			}
		}

		return $blocks;
	}

	/**
	 * Get all available headings.
	 *
	 * @param Array      $blocks blocks array.
	 * @param Array      $allowed_headers array with allowed headers.
	 * @param Array|null $overrides values the pattern around these blocks gets from its instance, by block name. Null outside patterns.
	 *
	 * @return Array headings array. Headings without a saved anchor are listed only inside patterns.
	 */
	public function get_all_headings( $blocks, $allowed_headers, $overrides = null ) {
		$headings = array();

		if ( ! empty( $allowed_headers ) ) {
			foreach ( $blocks as $block ) {
				if ( 'core/heading' !== $block['blockName'] ) {
					if ( isset( $block['innerBlocks'] ) && ! empty( $block['innerBlocks'] ) ) {
						$headings = array_merge(
							$headings,
							$this->get_all_headings(
								$block['innerBlocks'],
								$allowed_headers,
								'core/block' === $block['blockName'] ? ( $block['attrs']['content'] ?? array() ) : $overrides
							)
						);
					}

					continue;
				}

				$level = isset( $block['attrs']['level'] ) ? $block['attrs']['level'] : 2;

				if ( in_array( $level, $allowed_headers, true ) ) {
					$data = isset( $block['innerHTML'] ) ? $this->get_heading_data( $block['innerHTML'] ) : '';

					$metadata = $block['attrs']['metadata'] ?? array();
					$binding  = $metadata['bindings']['content'] ?? $metadata['bindings']['__default'] ?? array();
					$name     = $metadata['name'] ?? '';
					$override = is_string( $name ) ? $overrides[ $name ]['content'] ?? null : null;

					if ( is_string( $override ) && 'core/pattern-overrides' === ( $binding['source'] ?? '' ) ) {
						$data['content'] = wp_strip_all_tags( $override );
					}

					// Only an editor with a TOC gives anchors to headings, and the one of patterns has none.
					if ( $data['content'] && ( $data['id'] || null !== $overrides ) ) {
						$headings[] = array(
							'level'     => $level,
							'content'   => $data['content'],
							'anchor'    => $data['id'],
							'is_hidden' => ! empty( $block['is_hidden'] ),
						);
					}
				}
			}
		}

		return $headings;
	}

	/**
	 * Give an anchor to pattern headings that have none.
	 *
	 * WordPress renders the blocks inside a hidden one before it drops them, so a hidden heading takes an anchor too.
	 *
	 * @param array $headings headings array.
	 *
	 * @return array visible headings.
	 */
	private function add_pattern_anchors( $headings ) {
		$used = array_column( $headings, 'anchor' );

		$this->pattern_anchors = array();

		foreach ( $headings as $k => $heading ) {
			if ( $heading['anchor'] ) {
				continue;
			}

			$slug   = sanitize_title( $heading['content'] );
			$anchor = urldecode( $slug );

			if ( ! $slug ) {
				unset( $headings[ $k ] );
				continue;
			}

			for ( $i = 1; in_array( $anchor, $used, true ); $i++ ) {
				$anchor = urldecode( $slug ) . '-' . $i;
			}

			$used[]                   = $anchor;
			$headings[ $k ]['anchor'] = $anchor;

			$this->pattern_anchors[ 'H' . $heading['level'] . $slug ][] = $anchor;
		}

		return array_values(
			array_filter(
				$headings,
				static function ( $heading ) {
					return ! $heading['is_hidden'];
				}
			)
		);
	}

	/**
	 * Remember that WordPress starts to render a synced pattern.
	 *
	 * @param string|null $content content that replaces the block.
	 * @param array       $block   block data.
	 *
	 * @return string|null content that replaces the block.
	 */
	public function enter_pattern( $content, $block ) {
		if ( null === $content && 'core/block' === $block['blockName'] ) {
			$this->open_patterns[] = $block['attrs']['ref'] ?? 0;
		}

		return $content;
	}

	/**
	 * Remember that WordPress has rendered a synced pattern.
	 *
	 * @param string $content pattern html.
	 * @param array  $block   block data.
	 *
	 * @return string pattern html.
	 */
	public function leave_pattern( $content, $block ) {
		// WordPress 6.9 and later run this filter twice for a pattern: after its blocks, and after the whole.
		if ( end( $this->open_patterns ) === ( $block['attrs']['ref'] ?? 0 ) ) {
			array_pop( $this->open_patterns );
		}

		return $content;
	}

	/**
	 * Print the anchor the TOC links to.
	 *
	 * @param string $content heading html.
	 *
	 * @return string heading html.
	 */
	public function add_pattern_heading_anchor( $content ) {
		if ( ! $this->open_patterns || ! $this->pattern_anchors ) {
			return $content;
		}

		$processor = new WP_HTML_Tag_Processor( $content );

		if ( ! $processor->next_tag() || $processor->get_attribute( 'id' ) ) {
			return $content;
		}

		$key    = $processor->get_tag() . sanitize_title( $content );
		$anchor = empty( $this->pattern_anchors[ $key ] ) ? null : array_shift( $this->pattern_anchors[ $key ] );

		if ( null === $anchor ) {
			return $content;
		}

		$processor->set_attribute( 'id', $anchor );

		return $processor->get_updated_html();
	}

	/**
	 * Find toc block.
	 *
	 * @param array $blocks post blocks.
	 *
	 * @return array|bool toc block data.
	 */
	public function find_toc_block( $blocks ) {
		$result = false;

		if ( ! $blocks || empty( $blocks ) ) {
			return false;
		}

		foreach ( $blocks as $block ) {
			if ( 'ghostkit/table-of-contents' === $block['blockName'] ) {
				$result = $block;
				break;
			} elseif ( ! $result && isset( $block['innerBlocks'] ) && ! empty( $block['innerBlocks'] ) ) {
				$result = $this->find_toc_block( $block['innerBlocks'] );
			}
		}

		return $result;
	}

	/**
	 * Check if TOC block exists and parse headings.
	 *
	 * @param string $content post content.
	 * @return string post content.
	 */
	public function parse_toc_headings( $content ) {
		if ( ! is_singular() || ! has_blocks( get_the_ID() ) ) {
			return $content;
		}

		$blocks = parse_blocks( $content );
		if ( ! is_array( $blocks ) || empty( $blocks ) ) {
			return '';
		}

		$blocks = $this->add_pattern_blocks( $blocks );

		// Find TOC block.
		$toc = $this->find_toc_block( $blocks );

		if ( $toc ) {
			$attrs = array_merge(
				array(
					'allowedHeaders' => array( 2, 3, 4 ),
				),
				// Null when WordPress cannot read the settings.
				$toc['attrs'] ?? array()
			);

			$this->is_toc_exist        = true;
			$this->toc_allowed_headers = (array) $attrs['allowedHeaders'];

			$this->available_headings = $this->add_pattern_anchors( $this->get_all_headings( $blocks, $this->toc_allowed_headers ) );
		}

		return $content;
	}

	/**
	 * Get toc HTML string from REST
	 *
	 * @param Array $data - data for toc.
	 * @return array
	 */
	public function get_toc_html( $data ) {
		$request = new WP_REST_Request( 'GET', '/ghostkit/v1/get_table_of_contents' );
		$request->set_query_params( $data );
		$response = rest_do_request( $request );
		$server   = rest_get_server();
		$data     = $server->response_to_data( $response, false );

		return isset( $data['response'] ) && isset( $data['success'] ) && $data['success'] ? $data['response'] : false;
	}

	/**
	 * Register gutenberg block output
	 *
	 * @param array    $attributes - block attributes.
	 * @param string   $content - block content.
	 * @param WP_Block $block - block instance.
	 *
	 * @return string
	 */
	public function block_render( $attributes, $content = '', $block = null ) {
		$attributes = array_merge(
			array(
				'title'          => 'Table of Contents',
				'listStyle'      => 'ol-styled',
				'allowedHeaders' => array( 2, 3, 4 ),
				'className'      => '',
			),
			$attributes
		);

		// WordPress fills in block.json defaults untranslated, unless a plugin such as WPML translated the default.
		if ( ! isset( $block->parsed_block['attrs']['title'] ) && 'Table of Contents' === $attributes['title'] ) {
			$attributes['title'] = __( 'Table of Contents', 'ghostkit' );
		}

		if ( empty( $this->available_headings ) ) {
			return '';
		}

		$headings_html = $this->get_toc_html(
			array(
				'headings'       => $this->available_headings,
				'allowedHeaders' => $attributes['allowedHeaders'],
				'listStyle'      => $attributes['listStyle'],
			)
		);

		if ( ! $headings_html ) {
			return '';
		}

		ob_start();

		$class = 'ghostkit-toc';

		if ( $attributes['className'] ) {
			$class .= ' ' . $attributes['className'];
		}

		?>
		<div class="<?php echo esc_attr( $class ); ?>">
			<?php if ( $attributes['title'] ) : ?>
				<h5 class="ghostkit-toc-title">
					<?php echo wp_kses_post( $attributes['title'] ); ?>
				</h5>
			<?php endif; ?>
			<div class="ghostkit-toc-list">
				<?php
                // phpcs:ignore
                echo $headings_html;
				?>
			</div>
		</div>
		<?php

		return ob_get_clean();
	}
}
new GhostKit_TOC_Block();
