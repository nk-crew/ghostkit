<?php
/**
 * Assets static and dynamic.
 *
 * @package ghostkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GhostKit_Assets
 */
class GhostKit_Assets {
	/**
	 * List with stored assets.
	 *
	 * @var array
	 */
	private static $stored_assets = array(
		'script'     => array(),
		'style'      => array(),
		'custom-css' => array(),
	);

	/**
	 * Already added custom assets in head.
	 *
	 * @var boolean
	 */
	private static $already_added_custom_assets = false;

	/**
	 * Already add styles.
	 *
	 * @var array
	 */
	private static $already_added_styles = array();

	/**
	 * Registered block styles moved to render time on classic pages.
	 *
	 * @var string[]
	 */
	private $deferred_block_styles = array();

	/**
	 * Marker for late Ghost Kit styles in the template's head.
	 *
	 * @var string
	 */
	private $late_style_marker = '';

	/**
	 * List with assets to skip from Autoptimize when CSS generated.
	 *
	 * @var array
	 */
	protected static $skip_from_autoptimize = array(
		'ghostkit-blocks-content-custom-css',
		'ghostkit-blocks-widget-custom-css',
	);

	/**
	 * GhostKit_Assets constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_scripts' ) );
		add_action( 'enqueue_block_assets', array( $this, 'defer_classic_block_styles' ), 9 );
		add_filter( 'template_include', array( $this, 'buffer_classic_template' ), PHP_INT_MAX );
		add_filter( 'block_editor_settings_all', array( $this, 'reuse_post_editor_catalogs' ), 10, 2 );
		add_filter( 'render_block', array( $this, 'render_block_enqueue_assets' ), 9, 2 );
		add_action( 'plugins_loaded', array( $this, 'enqueue_scripts_action' ), 11 );
		add_action( 'ghostkit_parse_blocks', array( $this, 'maybe_enqueue_blocks_assets' ), 11, 4 );
		add_action( 'wp_enqueue_scripts', array( $this, 'add_custom_assets' ), 100 );

		add_action( 'autoptimize_filter_css_exclude', 'GhostKit_Assets::autoptimize_filter_css_exclude' );

		// enqueue runtime.
		add_action( 'enqueue_block_editor_assets', 'GhostKit_Assets::enqueue_runtime', 11 );
		add_action( 'wp_enqueue_scripts', 'GhostKit_Assets::enqueue_runtime', 8 );
	}

	/**
	 * Keep Ghost Kit styles out of the classic frontend's eager block style pass.
	 */
	public function defer_classic_block_styles() {
		if ( ! $this->uses_eager_classic_block_styles() ) {
			return;
		}

		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $block_type ) {
			if ( ! str_starts_with( $name, 'ghostkit/' ) || empty( $block_type->style_handles ) ) {
				continue;
			}

			$this->deferred_block_styles = array_merge( $this->deferred_block_styles, $block_type->style_handles );

			// Core eagerly queues style_handles, and queues view_style_handles only when the block renders.
			$block_type->view_style_handles = array_values( array_unique( array_merge( $block_type->style_handles, (array) $block_type->view_style_handles ) ) );
			$block_type->style_handles      = array();
		}
	}

	/**
	 * Check whether core eagerly enqueues block styles in the current frontend.
	 *
	 * @return bool
	 */
	private function uses_eager_classic_block_styles() {
		if ( is_admin() || wp_is_block_theme() || is_customize_preview() ) {
			return false;
		}

		return function_exists( 'wp_should_load_block_assets_on_demand' )
			? ! wp_should_load_block_assets_on_demand()
			: ! wp_should_load_separate_core_block_assets();
	}

	/**
	 * Buffer the template before a theme starts capturing any of its own markup.
	 *
	 * @param string $template Template path.
	 * @return string
	 */
	public function buffer_classic_template( $template ) {
		if ( ! $template || is_embed() || ! $this->uses_eager_classic_block_styles() ) {
			return $template;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Honor WordPress's template buffering opt-out.
		if ( apply_filters( 'wp_should_output_buffer_template_for_enhancement', true ) ) {
			$this->hoist_late_block_styles();
		}

		return $template;
	}

	/**
	 * Reuse the editor's serialized catalogs in the post editor canvas.
	 *
	 * @param array                   $settings Block editor settings.
	 * @param WP_Block_Editor_Context $context Block editor context.
	 * @return array Block editor settings.
	 */
	public function reuse_post_editor_catalogs( $settings, $context ) {
		$scripts = $settings['__unstableResolvedAssets']['scripts'] ?? false;

		if ( 'core/edit-post' !== $context->name || ! is_string( $scripts ) || wp_script_is( 'ghostkit-helper', 'done' ) ) {
			return $settings;
		}

		$data   = wp_scripts()->get_data( 'ghostkit-helper', 'data' );
		$prefix = 'var ghostkitVariables = ';

		if ( ! is_string( $data ) || ! str_starts_with( $data, $prefix ) || ! str_ends_with( $data, ';' ) || 1 !== substr_count( $scripts, $data ) ) {
			return $settings;
		}

		$catalogs = json_decode( substr( $data, strlen( $prefix ), -1 ) );

		if ( ! is_object( $catalogs ) || ! property_exists( $catalogs, 'fonts' ) || ! property_exists( $catalogs, 'shapes' ) ) {
			return $settings;
		}

		$catalogs->fonts  = array();
		$catalogs->shapes = array();

		$reduced = wp_json_encode( $catalogs, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES );

		if ( false === $reduced || ! wp_add_inline_script(
			'ghostkit-helper',
			'window.ghostkitEditorCatalogs = JSON.stringify({fonts: ghostkitVariables.fonts, shapes: ghostkitVariables.shapes});',
			'before'
		) ) {
			return $settings;
		}

		wp_enqueue_script( 'ghostkit-helper' );

		$copy = <<<'JS'
(function () {
	var snapshot = window.parent.ghostkitEditorCatalogs;
	if (typeof snapshot === 'string') {
		var catalogs = JSON.parse(snapshot);
		ghostkitVariables.fonts = catalogs.fonts;
		ghostkitVariables.shapes = catalogs.shapes;
	}
})();
JS;

		$settings['__unstableResolvedAssets']['scripts'] = str_replace(
			$data,
			$prefix . $reduced . ";\n" . $copy,
			$scripts
		);

		return $settings;
	}

	/**
	 * Check if Webpack HMR file available.
	 *
	 * @return boolean
	 */
	public static function is_webpack_hmr_support() {
		return file_exists( ghostkit()->plugin_path . 'build/runtime.js' );
	}

	/**
	 * Enqueue runtime script.
	 */
	public static function enqueue_runtime() {
		// HMR Webpack.
		if ( self::is_webpack_hmr_support() ) {
			self::enqueue_script( 'ghostkit-runtime', 'build/runtime', array(), null, false );
		}
	}

	/**
	 * Get .asset.php file data.
	 *
	 * @param string $filepath asset file path.
	 * @param string $filetype asset file type [style|script].
	 *
	 * @return array
	 */
	public static function get_asset_file( $filepath, $filetype = '' ) {
		$asset_path = ghostkit()->plugin_path . str_replace( '.min', '', $filepath ) . '.asset.php';

		if ( file_exists( $asset_path ) ) {
			// phpcs:ignore WPThemeReview.CoreFunctionality.FileInclude.FileIncludeFound
			return include $asset_path;
		} elseif ( ! empty( $filetype ) ) {
			$file_ext       = 'style' === $filetype ? 'css' : 'js';
			$full_file_path = ghostkit()->plugin_path . $filepath . '.' . $file_ext;
			$file_version   = file_exists( $full_file_path ) ? filemtime( $full_file_path ) : null;
		}

		return array(
			'dependencies' => array(),
			'version'      => $file_version ?? GHOSTKIT_VERSION,
		);
	}

	/**
	 * Register script.
	 *
	 * @param string  $name asset name.
	 * @param string  $path file path.
	 * @param array   $dependencies asset dependencies.
	 * @param string  $version asset version.
	 * @param boolean $in_footer render in footer.
	 */
	public static function register_script( $name, $path, $dependencies = array(), $version = null, $in_footer = true ) {
		global $current_screen;

		$script_data = self::get_asset_file( $path, 'script' );

		if ( ! empty( $dependencies ) ) {
			$script_data['dependencies'] = array_unique(
				array_merge(
					$script_data['dependencies'],
					$dependencies
				)
			);
		}

		// Fix for Widgets screen.
		if ( isset( $current_screen->id ) && 'widgets' === $current_screen->id ) {
			foreach ( array( 'wp-edit-post', 'wp-editor' ) as $skip ) {
				$key = array_search( $skip, $script_data['dependencies'], true );

				if ( false !== $key ) {
					unset( $script_data['dependencies'][ $key ] );
				}
			}
		}

		wp_register_script(
			$name,
			ghostkit()->plugin_url . $path . '.js',
			$script_data['dependencies'],
			$version ?? $script_data['version'],
			$in_footer
		);
	}

	/**
	 * Enqueue script.
	 *
	 * @param string  $name asset name.
	 * @param string  $path file path.
	 * @param array   $dependencies asset dependencies.
	 * @param string  $version asset version.
	 * @param boolean $in_footer render in footer.
	 */
	public static function enqueue_script( $name, $path, $dependencies = array(), $version = null, $in_footer = true ) {
		self::register_script( $name, $path, $dependencies, $version, $in_footer );

		wp_enqueue_script( $name );
	}

	/**
	 * Register style
	 *
	 * @param string $name asset name.
	 * @param string $path file path.
	 * @param array  $dependencies asset dependencies.
	 * @param string $version asset version.
	 */
	public static function register_style( $name, $path, $dependencies = array(), $version = null ) {
		$style_data = self::get_asset_file( $path, 'style' );

		wp_register_style(
			$name,
			ghostkit()->plugin_url . $path . '.css',
			$dependencies,
			$version ?? $style_data['version']
		);
	}

	/**
	 * Enqueue style
	 *
	 * @param string $name asset name.
	 * @param string $path file path.
	 * @param array  $dependencies asset dependencies.
	 * @param string $version asset version.
	 */
	public static function enqueue_style( $name, $path, $dependencies = array(), $version = null ) {
		self::register_style( $name, $path, $dependencies, $version );

		wp_enqueue_style( $name );
	}

	/**
	 * Store used assets, so we can enqueue it later.
	 *
	 * @param string      $name - asset name.
	 * @param bool|string $value - just enqueue flag or url to asset.
	 * @param string      $type - assets type [script|style|custom-css].
	 * @param int         $priority - asset enqueue priority.
	 */
	public static function store_used_assets( $name, $value = true, $type = 'script', $priority = 10 ) {
		if ( ! isset( self::$stored_assets[ $type ] ) ) {
			return;
		}

		// We need to check for duplicate assets, which may be added because of custom locations.
		// Sometimes custom CSS is duplicated in Astra or Blocksy themes.
		if ( 'custom-css' === $type ) {
			if ( in_array( $value, self::$already_added_styles, true ) ) {
				return;
			}
			self::$already_added_styles[] = $value;
		}

		if ( isset( self::$stored_assets[ $type ][ $name ] ) ) {
			if ( 'custom-css' === $type ) {
				if ( ! self::$stored_assets[ $type ][ $name ]['value'] ) {
					self::$stored_assets[ $type ][ $name ]['value'] = '';
				}

				self::$stored_assets[ $type ][ $name ]['value'] .= $value;
			}

			do_action( 'gkt_assets_store', $name, $value, $type, $priority );

			return;
		}

		self::$stored_assets[ $type ][ $name ] = array(
			'value'    => $value,
			'priority' => $priority,
		);

		do_action( 'gkt_assets_store', $name, $value, $type, $priority );
	}

	/**
	 * Enqueue stored assets.
	 *
	 * @param string $type - assets type [script|style|custom-css].
	 */
	public static function enqueue_stored_assets( $type = 'script' ) {
		if ( ! isset( self::$stored_assets[ $type ] ) || empty( self::$stored_assets[ $type ] ) ) {
			return;
		}

		uasort(
			self::$stored_assets[ $type ],
			function ( $a, $b ) {
				if ( $a === $b ) {
					return 0;
				}

				if ( isset( $a['priority'] ) && isset( $b['priority'] ) ) {
					return $a['priority'] < $b['priority'] ? -1 : 1;
				}

				return 0;
			}
		);

		foreach ( self::$stored_assets[ $type ] as $name => $data ) {
			if ( isset( $data['value'] ) && $data['value'] ) {
				if ( 'script' === $type ) {
					wp_enqueue_script( $name );
				} elseif ( 'style' === $type ) {
					wp_enqueue_style( $name );
				} elseif ( 'custom-css' === $type ) {
					self::add_custom_css( $name, $data['value'] );
				}

				self::$stored_assets[ $type ][ $name ]['value'] = false;
			}
		}
	}

	/**
	 * Enqueue assets for blocks.
	 *
	 * @param array  $blocks - blocks array.
	 * @param string $location - blocks location [content,widget].
	 * @param bool   $detect_assets - detect scripts and styles of the blocks and their inner blocks.
	 */
	public static function enqueue( $blocks = array(), $location = 'content', $detect_assets = true ) {
		if ( $detect_assets && ! empty( $blocks ) && is_array( $blocks ) ) {
			$detected_assets = GhostKit_Assets_Detector::detect_from_blocks( $blocks, 'parse' );
			GhostKit_Assets_Detector::store_detected_assets( $detected_assets );
		}

		$blocks_css = '';

		// Prepare blocks assets.
		foreach ( $blocks as $block ) {
			// Filter blocks custom CSS.
			if ( isset( $block['blockName'] ) ) {
				$custom_styles = apply_filters( 'gkt_block_custom_styles', '', $block );

				if ( ! empty( $custom_styles ) ) {
					if ( ! empty( $blocks_css ) ) {
						$blocks_css .= ' ';
					}

					$blocks_css .= $custom_styles;
				}
			}
		}

		// Store custom CSS.
		if ( ! empty( $blocks_css ) && $blocks_css ) {
			self::store_used_assets( 'ghostkit-blocks-' . $location . '-custom-css', ghostkit()->replace_vars( $blocks_css ), 'custom-css' );
		}
	}

	/**
	 * Enqueue extension, style-variant, and attr-based assets during block render.
	 *
	 * Block.json handles are detected at parse-time only; this callback covers
	 * attrs and rendered HTML markers (e.g. effects, list style variants).
	 *
	 * @param string $block_content rendered block content.
	 * @param array  $block block data.
	 *
	 * @return string
	 */
	public function render_block_enqueue_assets( $block_content, $block ) {
		if ( ! is_array( $block ) ) {
			return $block_content;
		}

		$content = is_string( $block_content ) ? $block_content : '';

		$detected_assets = GhostKit_Assets_Detector::detect_from_block( $block, 'render', $content );
		GhostKit_Assets_Detector::enqueue_detected_assets( $detected_assets );

		return $block_content;
	}

	/**
	 * Enqueue scripts and styles actions.
	 * We need this to be used inside 'plugins_loaded' action to prevent conflicts with plugins and themes.
	 *
	 * 1. Enqueue plugins assets
	 * 2. Enqueue Ghost Kit assets
	 * 3. Enqueue theme assets
	 * 4. Enqueue Ghost Kit custom css
	 */
	public function enqueue_scripts_action() {
		add_action( 'wp_enqueue_scripts', array( $this, 'wp_enqueue_head_assets' ) );
		add_action( 'wp_footer', array( $this, 'wp_enqueue_foot_assets' ) );

		// Custom css with higher priority to overwrite theme styles.
		add_action( 'wp_enqueue_scripts', array( $this, 'wp_enqueue_head_custom_assets' ), 11 );
		add_action( 'wp_footer', array( $this, 'wp_enqueue_foot_custom_assets' ), 11 );
	}

	/**
	 * Register scripts that will be used in the future when portfolio will be printed.
	 */
	public function register_scripts() {
		$css_deps = array();
		$js_deps  = array( 'ghostkit-helper', 'ghostkit-event-fallbacks' );

		do_action( 'gkt_before_assets_register' );

		// Motion.
		if ( apply_filters( 'gkt_enqueue_plugin_motion', true ) ) {
			self::register_script( 'motion', 'assets/vendor/motion/dist/motion.min' );

			$js_deps[] = 'motion';
		}

		// Ivent.
		if ( apply_filters( 'gkt_enqueue_plugin_ivent', true ) ) {
			self::register_script( 'ivent', 'assets/vendor/ivent/dist/ivent.min' );

			// Browsers show an element with an ID as a global variable, so with headings such as "Module" and "Exports"
			// the libraries take the page for Node.js or an element for jQuery. A property of `window` goes first.
			wp_add_inline_script( 'ivent', '["module","exports","jQuery"].forEach((name)=>{if(!Object.hasOwn(window,name)){window[name]=undefined;}});', 'before' );
		}

		// Jarallax.
		if ( apply_filters( 'gkt_enqueue_plugin_jarallax', true ) ) {
			self::register_script( 'jarallax', 'assets/vendor/jarallax/dist/jarallax.min' );
			self::register_script( 'jarallax-video', 'assets/vendor/jarallax/dist/jarallax-video.min', array( 'jarallax' ) );
		}

		// Swiper.
		if ( apply_filters( 'gkt_enqueue_plugin_swiper', true ) ) {
			self::register_style( 'ghostkit-swiper', 'build/assets/js/swiper' );
			self::register_script( 'ghostkit-swiper', 'build/assets/js/swiper' );
			if ( ! class_exists( '\\Elementor\\Plugin' ) ) {
				if ( ! wp_script_is( 'swiper', 'registered' ) ) {
					wp_register_script( 'swiper', false, array( 'ghostkit-swiper' ), null, true );
					wp_add_inline_script( 'ghostkit-swiper', 'if (typeof window.Swiper === "undefined") { window.Swiper = window.GhostKitSwiper; }' );
				}
				if ( ! wp_style_is( 'swiper', 'registered' ) ) {
					wp_register_style( 'swiper', false, array( 'ghostkit-swiper' ), null );
				}
			}
		}

		// Luxon.
		if ( apply_filters( 'gkt_enqueue_plugin_luxon', true ) ) {
			self::register_script( 'luxon', 'assets/vendor/luxon/build/global/luxon.min' );
		}

		// Lottie Player.
		if ( apply_filters( 'gkt_enqueue_plugin_lottie_player', true ) ) {
			self::register_script( 'lottie-player', 'assets/vendor/lottie-player/lottie-player' );
			wp_script_add_data( 'lottie-player', 'async', true );
		}

		// GistEmbed.
		if ( apply_filters( 'gkt_enqueue_plugin_gist_simple', true ) ) {
			self::register_style( 'gist-simple', 'assets/vendor/gist-simple/dist/gist-simple' );
			self::register_script( 'gist-simple', 'assets/vendor/gist-simple/dist/gist-simple.min' );
		}

		// Google reCaptcha.
		$recaptcha_site_key   = get_option( 'ghostkit_google_recaptcha_api_site_key' );
		$recaptcha_secret_key = get_option( 'ghostkit_google_recaptcha_api_secret_key' );

		if ( apply_filters( 'gkt_enqueue_google_recaptcha', true ) && $recaptcha_site_key && $recaptcha_secret_key ) {
			wp_register_script( 'google-recaptcha', 'https://www.google.com/recaptcha/api.js?render=' . esc_attr( $recaptcha_site_key ), array(), '3.0.0', true );
		}

		// Get all sidebars.
		$sidebars = array();
		if ( ! empty( $GLOBALS['wp_registered_sidebars'] ) ) {
			foreach ( $GLOBALS['wp_registered_sidebars'] as $k => $sidebar ) {
				$sidebars[ $k ] = array(
					'id'   => $sidebar['id'],
					'name' => $sidebar['name'],
				);
			}
		}

		// helper script.
		self::register_script(
			'ghostkit-helper',
			'build/assets/js/helper',
			array( 'ivent' )
		);

		// Google Maps prepare localization as in WordPress settings.
		$gmaps_locale = get_locale();
		$gmaps_suffix = '.com';
		switch ( $gmaps_locale ) {
			case 'he_IL':
				// Hebrew correction.
				$gmaps_locale = 'iw';
				break;
			case 'zh_CN':
				// Chinese integration.
				$gmaps_suffix = '.cn';
				break;
		}
		$gmaps_locale = substr( $gmaps_locale, 0, 2 );

		$theme_data = wp_get_theme( get_template() );

		$breakpoints = GhostKit_Breakpoints::get_breakpoints();

		$timezone = wp_timezone_string();

		if ( substr( $timezone, 0, 1 ) === '+' || substr( $timezone, 0, 1 ) === '-' ) {
			$timezone = 'UTC' . $timezone;
		}

		$global_data = array(
			'version'                     => GHOSTKIT_VERSION,
			'pro'                         => false,
			'supportsBlockTypeTemplate'   => version_compare( strtok( get_bloginfo( 'version' ), '-' ), '7.2', '>=' ),
			'supportsNativeTabsHashLinks' => version_compare( get_bloginfo( 'version' ), '7.2-RC3', '>=' ),

			'themeName'                   => $theme_data->get( 'Name' ),
			'settings'                    => get_option( 'ghostkit_settings', array() ),
			'disabledBlocks'              => get_option( 'ghostkit_disabled_blocks', array() ),

			// TODO: Due to different formats in scss and assets there is an offset.
			'media_sizes'                 => array(
				'sm' => $breakpoints['xs'],
				'md' => $breakpoints['sm'],
				'lg' => $breakpoints['md'],
				'xl' => $breakpoints['lg'],
			),
			'timezone'                    => $timezone,
			'googleMapsAPIKey'            => get_option( 'ghostkit_google_maps_api_key' ),
			'googleMapsAPIUrl'            => 'https://maps.googleapis' . $gmaps_suffix . '/maps/api/js?v=3.exp&language=' . esc_attr( $gmaps_locale ),
			'googleReCaptchaAPISiteKey'   => $recaptcha_site_key,
			// Same capability as the route that saves the key.
			'googleReCaptchaAPISecretKey' => is_admin() && current_user_can( 'manage_options' ) ? $recaptcha_secret_key : '',
			'sidebars'                    => $sidebars,
			'icons'                       => is_admin() ? GhostKit_Icons_List::get_packs() : array(),
			'namedIcons'                  => is_admin() ? GhostKit_Icons_List::get_named_icons() : array(),
			'shapes'                      => is_admin() ? apply_filters( 'gkt_shapes_list', array() ) : array(),
			'fonts'                       => is_admin() ? apply_filters( 'gkt_fonts_list', array() ) : array(),
			'customTypographyList'        => is_admin() ? apply_filters( 'gkt_custom_typography', array() ) : array(),
			'admin_url'                   => admin_url(),
		);

		$global_data = apply_filters( 'gkt_global_data', $global_data );

		wp_localize_script(
			'ghostkit-helper',
			'ghostkitVariables',
			$global_data
		);

		// events fallback script.
		self::register_script(
			'ghostkit-event-fallbacks',
			'build/assets/js/event-fallbacks',
			array( 'ghostkit-helper' )
		);

		// Fallback for classic themes.
		if ( ! wp_is_block_theme() ) {
			self::register_style(
				'ghostkit-classic-theme-fallback',
				'assets/css/fallback-classic-theme'
			);
			$css_deps[] = 'ghostkit-classic-theme-fallback';
		}

		// Ghost Kit.
		self::register_style(
			'ghostkit',
			'build/gutenberg/style',
			$css_deps
		);
		wp_style_add_data( 'ghostkit', 'rtl', 'replace' );

		self::register_script(
			'ghostkit',
			'build/assets/js/main',
			$js_deps
		);

		// Extensions.
		foreach ( glob( ghostkit()->plugin_path . 'build/gutenberg/extend/*/frontend.js' ) as $file ) {
			$ext_name       = basename( dirname( $file ) );
			$ext_script_url = 'build/gutenberg/extend/' . $ext_name . '/frontend';
			$ext_js_deps    = array( 'ghostkit' );

			switch ( $ext_name ) {
				case 'effects':
					$ext_js_deps[] = 'motion';
					break;
			}

			self::register_script(
				'ghostkit-extension-' . $ext_name,
				$ext_script_url,
				array_unique( $ext_js_deps )
			);
		}

		// Style Variants.
		foreach ( glob( ghostkit()->plugin_path . 'build/gutenberg/style-variants/*/frontend.js' ) as $template ) {
			$ext_name       = basename( dirname( $template ) );
			$ext_script_url = 'build/gutenberg/style-variants/' . $ext_name . '/frontend';
			$ext_js_deps    = array( 'ghostkit' );

			self::register_script(
				'ghostkit-style-variant-' . $ext_name,
				$ext_script_url,
				array_unique( $ext_js_deps )
			);
		}

		// Blocks.
		foreach ( glob( ghostkit()->plugin_path . 'build/gutenberg/blocks/*/frontend.js' ) as $file ) {
			$block_name       = basename( dirname( $file ) );
			$block_script_url = 'build/gutenberg/blocks/' . $block_name . '/frontend';
			$block_js_deps    = array( 'ghostkit' );

			switch ( $block_name ) {
				case 'accordion':
				case 'alert':
					$block_js_deps[] = 'motion';
					break;
				case 'grid':
				case 'grid-column':
					if ( wp_script_is( 'jarallax-video' ) || wp_script_is( 'jarallax-video', 'registered' ) ) {
						$block_js_deps[] = 'jarallax-video';
					}
					if ( wp_script_is( 'jarallax' ) || wp_script_is( 'jarallax', 'registered' ) ) {
						$block_js_deps[] = 'jarallax';
					}
					break;
				case 'video':
					if ( wp_script_is( 'jarallax-video' ) || wp_script_is( 'jarallax-video', 'registered' ) ) {
						$block_js_deps[] = 'jarallax-video';
					}
					break;
				case 'gist':
					if ( wp_script_is( 'gist-simple' ) || wp_script_is( 'gist-simple', 'registered' ) ) {
						$block_js_deps[] = 'gist-simple';
					}
					break;
				case 'carousel':
					$swiper_handle = wp_script_is( 'ghostkit-swiper', 'registered' ) ? 'ghostkit-swiper' : 'swiper';
					if ( wp_script_is( $swiper_handle ) || wp_script_is( $swiper_handle, 'registered' ) ) {
						$block_js_deps[] = $swiper_handle;
					}
					break;
				case 'countdown':
					$block_js_deps[] = 'luxon';
					break;
				case 'form':
					if ( wp_script_is( 'google-recaptcha' ) || wp_script_is( 'google-recaptcha', 'registered' ) ) {
						$block_js_deps[] = 'google-recaptcha';
					}
					$block_js_deps[] = 'wp-i18n';
					break;
				case 'lottie':
					$block_js_deps[] = 'motion';
					$block_js_deps[] = 'lottie-player';
					break;
				case 'tabs':
					$block_name = 'tabs-v2';
					break;
			}

			self::register_script(
				'ghostkit-block-' . $block_name,
				$block_script_url,
				array_unique( $block_js_deps )
			);
		}
		foreach ( glob( ghostkit()->plugin_path . 'build/gutenberg/blocks/*/styles/style.css' ) as $file ) {
			$block_name      = basename( dirname( $file, 2 ) );
			$block_style_url = 'build/gutenberg/blocks/' . $block_name . '/styles/style';
			$block_css_deps  = array( 'ghostkit' );

			switch ( $block_name ) {
				case 'gist':
					$block_css_deps[] = 'gist-simple';
					break;
				case 'carousel':
					$block_css_deps[] = wp_style_is( 'ghostkit-swiper', 'registered' ) ? 'ghostkit-swiper' : 'swiper';
					break;
				case 'tabs':
					$block_name = 'tabs-v2';
					break;
			}

			self::register_style(
				'ghostkit-block-' . $block_name,
				$block_style_url,
				array_unique( $block_css_deps )
			);
			wp_style_add_data( 'ghostkit-block-' . $block_name, 'rtl', 'replace' );
		}

		do_action( 'gkt_after_assets_register' );
	}

	/**
	 * Enqueue styles in head.
	 */
	public function wp_enqueue_head_assets() {
		self::enqueue_stored_assets( 'style' );
		self::enqueue_stored_assets( 'script' );

		if ( $this->late_style_marker ) {
			wp_register_style( 'ghostkit-block-styles-placeholder', false );
			wp_add_inline_style( 'ghostkit-block-styles-placeholder', '/*' . $this->late_style_marker . '*/' );
			wp_enqueue_style( 'ghostkit-block-styles-placeholder' );
			$this->late_style_marker = '';
		}
	}

	/**
	 * Preserve the theme cascade on classic requests without core style hoisting.
	 */
	private function hoist_late_block_styles() {
		$marker = wp_unique_id( 'ghostkit-block-styles-' );
		$head   = '~<style\b[^>]*>\s*/\*' . $marker . '\*/\s*(?:/\*# sourceURL=[^*]*\*/\s*)?</style>~';
		$start  = '<!--' . $marker . '-->';
		$end    = '<!--/' . $marker . '-->';
		$footer = array();

		$this->late_style_marker = $marker;

		ob_start(
			static function ( $html ) use ( $head, $start, $end, &$footer ) {
				if ( preg_match( $head, $html, $matches ) ) {
					$head_styles = '';

					foreach ( $footer as $marked_styles => $styles ) {
						if ( str_contains( $html, $marked_styles ) ) {
							$head_styles .= $styles;
							$html         = str_replace( $marked_styles, '', $html );
						}
					}

					return str_replace( $matches[0], $head_styles, $html );
				}

				// Keep the CSS in the footer when the head has already been flushed.
				return str_replace( array( $start, $end ), '', $html );
			}
		);

		$capture = function () use ( $start, $end, &$footer ) {
			$registry = wp_styles();
			$pending  = array_diff( array_intersect( $registry->queue, $this->deferred_block_styles ), $registry->done );

			if ( ! $pending ) {
				return;
			}

			ob_start();
			$registry->do_items( $pending );
			$styles = ob_get_clean();

			if ( $styles ) {
				$marked_styles            = $start . $styles . $end;
				$footer[ $marked_styles ] = $styles;
				echo $marked_styles;
			}
		};

		add_action( 'wp_print_footer_scripts', $capture, 9 );
		add_action( 'wp_footer', $capture, PHP_INT_MAX );
	}

	/**
	 * Enqueue custom styles in head.
	 */
	public function wp_enqueue_head_custom_assets() {
		self::enqueue_stored_assets( 'custom-css' );
	}

	/**
	 * Enqueue scripts and styles in foot.
	 */
	public function wp_enqueue_foot_assets() {
		self::enqueue_stored_assets( 'style' );
		self::enqueue_stored_assets( 'script' );
	}

	/**
	 * Enqueue custom styles in foot.
	 */
	public function wp_enqueue_foot_custom_assets() {
		self::enqueue_stored_assets( 'custom-css' );
	}

	/**
	 * Enqueue blocks assets.
	 *
	 * @param array $blocks - blocks array.
	 * @param array $location - blocks location [content,widget].
	 * @param bool  $is_reusable - is from reusable block.
	 * @param bool  $is_inner_blocks - is from inner blocks.
	 */
	public function maybe_enqueue_blocks_assets( $blocks, $location, $is_reusable = false, $is_inner_blocks = false ) {
		if ( self::$already_added_custom_assets ) {
			$location = 'widget';
		}

		// Assets of inner blocks are detected together with their parent.
		self::enqueue( $blocks, $location, ! $is_inner_blocks );
	}

	/**
	 * Add styles from blocks to the head section.
	 *
	 * @param int $post_id - current post id.
	 */
	public function add_custom_assets( $post_id ) {
		$global_code = get_option( 'ghostkit_custom_code', array() );

		if ( is_singular() && ! $post_id ) {
			$post_id = get_the_ID();
		}

		$is_single = is_singular() && $post_id;

		// Global custom CSS.
		if ( $global_code && isset( $global_code['ghostkit_custom_css'] ) && $global_code['ghostkit_custom_css'] ) {
			self::add_custom_css( 'ghostkit-global-custom-css', $global_code['ghostkit_custom_css'] );
		}

		// Local custom CSS.
		if ( $is_single ) {
			$meta_css = get_post_meta( $post_id, 'ghostkit_custom_css', true );

			if ( ! empty( $meta_css ) ) {
				self::add_custom_css( 'ghostkit-custom-css', $meta_css );
			}
		}

		// Global custom JS head.
		if ( $global_code && isset( $global_code['ghostkit_custom_js_head'] ) && $global_code['ghostkit_custom_js_head'] ) {
			self::add_custom_js( 'ghostkit-global-custom-js-head', $global_code['ghostkit_custom_js_head'] );
		}

		// Local custom JS head.
		if ( $is_single ) {
			$meta_js_head = get_post_meta( $post_id, 'ghostkit_custom_js_head', true );

			if ( ! empty( $meta_js_head ) ) {
				self::add_custom_js( 'ghostkit-custom-js-head', $meta_js_head );
			}
		}

		// Global custom JS foot.
		if ( $global_code && isset( $global_code['ghostkit_custom_js_foot'] ) && $global_code['ghostkit_custom_js_foot'] ) {
			self::add_custom_js( 'ghostkit-global-custom-js-foot', $global_code['ghostkit_custom_js_foot'], true );
		}

		// Local custom JS foot.
		if ( $is_single ) {
			$meta_js_foot = get_post_meta( $post_id, 'ghostkit_custom_js_foot', true );

			if ( ! empty( $meta_js_foot ) ) {
				self::add_custom_js( 'ghostkit-custom-js-foot', $meta_js_foot, true );
			}
		}

		self::$already_added_custom_assets = true;
	}

	/**
	 * Skip custom styles from Autoptimize.
	 * We need this since generated CSS with custom breakpoints are excluded
	 * from Autoptimize by default and this cause conflicts.
	 *
	 * @param string $result - allowed list.
	 * @return string
	 */
	public static function autoptimize_filter_css_exclude( $result ) {
		$upload_dir = defined( 'UPLOADS' ) ? UPLOADS : 'wp-content/uploads/';

		// By default in Autoptimize excluded folder `wp-content/uploads/`.
		// We need to check, if this folder is not excluded, then we
		// don't need to use our hack.
		if ( $result && strpos( $result, $upload_dir ) === false ) {
			return $result;
		}

		foreach ( self::$skip_from_autoptimize as $name ) {
			if ( $result ) {
				$result .= ',';
			} else {
				$result = '';
			}

			$result .= $name;
		}

		return $result;
	}

	/**
	 * Add custom CSS.
	 *
	 * @param string $name - handle name.
	 * @param string $css - code.
	 */
	public static function add_custom_css( $name, $css ) {
		if ( ! wp_style_is( $name, 'enqueued' ) ) {
			$css = self::sanitize_custom_css( $css );

			$allow_js_fallback = apply_filters( 'gkt_custom_css_allow_js_fallback', self::$already_added_custom_assets, $name, $css );

			// Enqueue custom CSS.
			if ( ! $allow_js_fallback ) {
				wp_register_style( $name, false, array(), GHOSTKIT_VERSION );
				wp_enqueue_style( $name );
				wp_add_inline_style( $name, $css );

				// Enqueue JS instead of CSS when rendering in <body> to prevent W3C errors.
			} elseif ( ! wp_script_is( $name, 'enqueued' ) ) {
				wp_register_script( $name, false, array(), GHOSTKIT_VERSION, true );
				wp_enqueue_script( $name );
				wp_add_inline_script(
					$name,
					'(function(){
                        var styleTag = document.createElement("style");
                        styleTag.id = "' . esc_attr( $name ) . '-inline-css";
                        styleTag.innerHTML = ' . wp_json_encode( $css ) . ';
                        document.body.appendChild(styleTag);
                    }());'
				);
			}
		}

		self::$stored_assets[] = $name;
	}

	/**
	 * Sanitize custom CSS for output inside a <style> tag.
	 * Unlike wp_kses() it keeps `&`, `>` and `<` intact.
	 *
	 * @param string $css - code.
	 *
	 * @return string
	 */
	public static function sanitize_custom_css( $css ) {
		// Drop HTML tags such as a <style> wrapper but keep their text, so CSS pasted with tags still applies.
		$stripped = preg_replace( '#</?[a-zA-Z](?:[^<>"\']|"[^"]*"|\'[^\']*\')*>#', '', (string) $css );
		if ( null !== $stripped ) {
			$css = $stripped;
		}

		// No end tag or comment can open: `</` becomes the CSS escape `\3c /`, `<!--` a space, and ESC bytes
		// (ISO-2022-JP shift sequences that hide `</style` from byte matching) are dropped.
		$css = (string) preg_replace(
			array( '#<!--#', '#<(?=/)#' ),
			array( ' ', '\\\\3c ' ),
			str_replace( "\x1b", '', (string) $css )
		);

		// GhostKit_Extension_Styles::parse() escapes `>` in block style selectors at render time.
		return str_replace( '&gt;', '>', $css );
	}

	/**
	 * Add custom JS.
	 *
	 * @param string  $name - handle name.
	 * @param string  $js - code.
	 * @param boolean $footer - print in footer.
	 */
	public static function add_custom_js( $name, $js, $footer = false ) {
		wp_register_script( $name, '', array(), GHOSTKIT_VERSION, $footer );
		wp_enqueue_script( $name );
		wp_add_inline_script( $name, $js );
	}
}

new GhostKit_Assets();
