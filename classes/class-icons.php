<?php
/**
 * Icons for icon picker component
 *
 * @package ghostkit
 */

/**
 * GhostKit_Icons_List
 */
class GhostKit_Icons_List {
	/**
	 * GhostKit_Icons_List constructor.
	 */
	public function __construct() {
		add_filter( 'gkt_icons_list', array( $this, 'add_ghostkit_icons' ), 9 );
		add_filter( 'gkt_icons_list', array( $this, 'add_font_awesome_icons' ), 9 );

		// Enqueue icons.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_all_icons_assets' ), 12 );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_editor_icons_assets' ), 12 );

		add_action( 'init', array( $this, 'register_icon_collection' ) );
		add_filter( 'register_block_type_args', array( __CLASS__, 'register_icon_collection_for_saved_icons' ), 10, 2 );
		add_filter( 'render_block', array( __CLASS__, 'render_named_icons' ), 10 );
	}

	/**
	 * Offer the Ghost Kit icons in the WordPress icons registry, unless the site turned the pack off.
	 */
	public function register_icon_collection() {
		if ( self::is_pack_offered() ) {
			self::register_ghostkit_collection();
		}
	}

	/**
	 * Whether new icons may be picked from the Ghost Kit pack.
	 *
	 * @return bool
	 */
	public static function is_pack_offered() {
		$settings = get_option( 'ghostkit_settings', array() );

		return ! isset( $settings['icon_pack_ghostkit'] ) || (bool) $settings['icon_pack_ghostkit'];
	}

	/**
	 * Register the Ghost Kit icons when a core Icon block renders one, so a turned-off pack keeps published icons.
	 *
	 * Wraps the render callback because Navigation renders its inner blocks without the `pre_render_block` filter.
	 *
	 * @param array  $args       Block type arguments.
	 * @param string $block_type Block type name.
	 * @return array
	 */
	public static function register_icon_collection_for_saved_icons( $args, $block_type ) {
		if ( 'core/icon' !== $block_type || ! isset( $args['render_callback'] ) || ! is_callable( $args['render_callback'] ) ) {
			return $args;
		}

		$render = $args['render_callback'];

		$args['render_callback'] = static function ( $attributes, ...$rest ) use ( $render ) {
			if ( 0 === strpos( (string) ( $attributes['icon'] ?? '' ), 'ghostkit/' ) ) {
				self::register_ghostkit_collection();
			}

			return $render( $attributes, ...$rest );
		};

		return $args;
	}

	/**
	 * Register the Ghost Kit icons in the WordPress icons registry.
	 */
	private static function register_ghostkit_collection() {
		if (
			! function_exists( 'wp_register_icon_collection' ) ||
			WP_Icon_Collections_Registry::get_instance()->is_registered( 'ghostkit' ) ||
			! wp_register_icon_collection( 'ghostkit', array( 'label' => 'Ghost Kit' ) )
		) {
			return;
		}

		$registry = WP_Icons_Registry::get_instance();

		foreach ( self::get_named_icons() as $name => $svg ) {
			$content = self::prepare_registry_svg( $svg );

			if ( ! wp_register_icon(
				$name,
				array(
					'label'   => ucwords( str_replace( '-', ' ', substr( $name, 9 ) ) ),
					'content' => $content,
				)
			) ) {
				continue;
			}

			// WordPress 7.1 strips stroke attributes, which turns outline icons into filled blots, so those stay unregistered.
			$registered = $registry->get_registered_icon( $name );
			if ( substr_count( $content, 'stroke' ) !== substr_count( $registered['content'] ?? '', 'stroke' ) ) {
				wp_unregister_icon( $name );
			}
		}
	}

	/**
	 * SVG for the registry, styled by the core Icon block instead of Ghost Kit.
	 *
	 * @param string $svg Ghost Kit icon SVG.
	 * @return string
	 */
	private static function prepare_registry_svg( $svg ) {
		$processor = new WP_HTML_Tag_Processor( $svg );

		if ( ! $processor->next_tag( 'svg' ) ) {
			return $svg;
		}

		$processor->remove_attribute( 'class' );
		self::push_fill_to_shapes( $processor, null );

		return $processor->get_updated_html();
	}

	/**
	 * Give every shape without a fill the fill of the root SVG.
	 *
	 * Editor buttons and the core Icon block style the root SVG, so its fill only holds on the shapes.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor at the root SVG.
	 * @param string|null           $fallback  Fill for a root without one, null to leave the shapes.
	 */
	private static function push_fill_to_shapes( $processor, $fallback ) {
		// The style wins over the attribute, and its last declaration over earlier ones, as in CSS.
		if ( preg_match_all( '/(?:^|;)\s*fill\s*:\s*([^;]+)/i', (string) $processor->get_attribute( 'style' ), $matches ) ) {
			$fill = trim( end( $matches[1] ) );
		} else {
			$fill = $processor->get_attribute( 'fill' );
			$fill = is_string( $fill ) ? $fill : $fallback;
		}

		while ( null !== $fill && $processor->next_tag() ) {
			if ( null === $processor->get_attribute( 'fill' ) ) {
				$processor->set_attribute( 'fill', $fill );
			}
		}
	}

	/**
	 * Ghost Kit icons that have a registered name.
	 *
	 * @return array SVG keyed by icon name, such as `ghostkit/star`.
	 */
	public static function get_named_icons() {
		static $icons = null;

		if ( null === $icons ) {
			$icons = array();
			$pack  = self::add_ghostkit_icons( array() );

			foreach ( $pack['ghostkit']['icons'] as $icon ) {
				if ( isset( $icon['name'] ) ) {
					$icons[ 'ghostkit/' . $icon['name'] ] = $icon['svg'];
				}
			}
		}

		return $icons;
	}

	/**
	 * SVG of a registered icon name.
	 *
	 * Ghost Kit names render from the pack, so they keep their look on every WordPress version.
	 *
	 * @param string $name Icon name, such as `core/plus`.
	 * @return string SVG markup, or an empty string for an unknown icon.
	 */
	public static function get_icon_svg( $name ) {
		$named = self::get_named_icons();

		if ( isset( $named[ $name ] ) ) {
			return $named[ $name ];
		}

		if ( ! function_exists( 'wp_get_icon' ) ) {
			return '';
		}

		$processor = new WP_HTML_Tag_Processor(
			wp_get_icon(
				$name,
				array(
					'size'  => null,
					'class' => 'ghostkit-svg-icon',
				)
			)
		);

		if ( ! $processor->next_tag( 'svg' ) ) {
			return '';
		}

		// Like the core Icon block, a root without fill paints its shapes with the text color.
		self::push_fill_to_shapes( $processor, 'currentColor' );

		return $processor->get_updated_html();
	}

	/**
	 * Fill the empty elements that blocks save for registered icon names.
	 *
	 * @param string $block_content Rendered block.
	 * @return string
	 */
	public static function render_named_icons( $block_content ) {
		if ( ! is_string( $block_content ) || false === strpos( $block_content, 'data-ghostkit-icon=' ) ) {
			return $block_content;
		}

		$processor = new GhostKit_Icon_Placeholders( $block_content );

		return $processor->fill();
	}

	/**
	 * Enqueue editor assets.
	 *
	 * Icons are rendered inside the block editor canvas, which is always iframed since
	 * WordPress 7.1. `enqueue_block_assets` is the only hook whose output core copies into
	 * that iframe, so icon packs have to be enqueued from there rather than from
	 * `enqueue_block_editor_assets` (which stays outside the canvas).
	 */
	public function enqueue_editor_icons_assets() {
		// The frontend is already covered by the `wp_enqueue_scripts` hook above.
		if ( ! is_admin() ) {
			return;
		}

		$this->enqueue_all_icons_assets();
	}

	/**
	 * Enqueue frontend & editor assets
	 */
	public function enqueue_all_icons_assets() {
		$icons    = apply_filters( 'gkt_icons_list', array() );
		$settings = get_option( 'ghostkit_settings', array() );

		do_action( 'gkt_icons_enqueue_assets' );

		$detected_packs = apply_filters( 'gkt_icons_detected_packs', null );

		if ( ! empty( $icons ) ) {
			foreach ( $icons as $key => $icon ) {
				$allow_icon = ! isset( $settings[ 'icon_pack_' . $key ] ) || isset( $settings[ 'icon_pack_' . $key ] ) && $settings[ 'icon_pack_' . $key ];

				if (
					null !== $detected_packs
					&& is_array( $detected_packs )
					&& ! is_admin()
					&& ! in_array( $key, $detected_packs, true )
				) {
					continue;
				}

				if ( $allow_icon ) {
					do_action( 'gkt_icons_enqueue_assets__' . $key );
				}
			}
		}
	}

	/**
	 * Icon packs without their icons. The editor loads the icons
	 * on demand from the `ghostkit/v1/get_icons` REST route.
	 *
	 * @return array
	 */
	public static function get_packs() {
		$packs = array();

		foreach ( apply_filters( 'gkt_icons_list', array() ) as $key => $pack ) {
			$packs[ $key ] = array(
				'name' => isset( $pack['name'] ) ? $pack['name'] : $key,
			);
		}

		return $packs;
	}

	/**
	 * Extend icons list.
	 *
	 * @param array $icons - icons list.
	 *
	 * @return array
	 */
	public static function add_ghostkit_icons( $icons ) {
		static $pack = null;

		$pack              = $pack ?? require __DIR__ . '/icons/ghostkit.php';
		$icons['ghostkit'] = $pack;

		return $icons;
	}

	/**
	 * Extend icons list with FontAwesome free icons.
	 *
	 * @param array $icons - icons list.
	 *
	 * @return array
	 */
	public static function add_font_awesome_icons( $icons ) {
		static $pack = null;

		$pack                  = $pack ?? require __DIR__ . '/icons/font-awesome.php';
		$icons['font-awesome'] = $pack;

		return $icons;
	}
}

new GhostKit_Icons_List();
