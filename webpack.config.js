const { writeFileSync } = require('node:fs');
const scopeSwiperCss = require('./build-tools/scope-swiper-css');
const path = require('path');

const glob = require('glob');
const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const CopyWebpackPlugin = require('copy-webpack-plugin');
const RemoveEmptyScriptsPlugin = require('webpack-remove-empty-scripts');
const RtlCssPlugin = require('rtlcss-webpack-plugin');
const TerserPlugin = require('terser-webpack-plugin');

const isProduction = process.env.NODE_ENV === 'production';
const FileManagerPlugin = require('filemanager-webpack-plugin');
const { getProjectSourcePath } = require('@wordpress/scripts/utils');

const swiperCssPattern = /[\\/]node_modules[\\/]swiper[\\/].*\.css$/;
const cssRule = defaultConfig.module.rules.find((rule) =>
	rule.test?.test('style.css')
);
const scopedSwiperCssRule = {
	...cssRule,
	test: swiperCssPattern,
	use: [
		...cssRule.use,
		{
			loader: require.resolve('postcss-loader'),
			options: {
				postcssOptions: {
					config: false,
					plugins: [scopeSwiperCss('ghostkit-swiper')],
				},
			},
		},
	],
};
cssRule.exclude = swiperCssPattern;
defaultConfig.module.rules.push(scopedSwiperCssRule);

const vendorFiles = [
	{
		source: 'node_modules/swiper/swiper-bundle.min.js',
		destination: 'assets/vendor/swiper/swiper-bundle.min.js',
	},
	{
		source: 'node_modules/swiper/swiper-bundle.min.js.map',
		destination: 'assets/vendor/swiper/swiper-bundle.min.js.map',
	},
	{
		source: 'node_modules/swiper/swiper-bundle.min.css',
		destination: 'assets/vendor/swiper/swiper-bundle.min.css',
	},
	{
		source: 'node_modules/gist-simple/dist/gist-simple.css',
		destination: 'assets/vendor/gist-simple/dist/gist-simple.css',
	},
	{
		source: 'node_modules/gist-simple/dist/gist-simple.min.js',
		destination: 'assets/vendor/gist-simple/dist/gist-simple.min.js',
	},
	{
		source: 'node_modules/gist-simple/dist/gist-simple.min.js.map',
		destination: 'assets/vendor/gist-simple/dist/gist-simple.min.js.map',
	},
	{
		source: 'node_modules/ivent/dist/ivent.min.js',
		destination: 'assets/vendor/ivent/dist/ivent.min.js',
	},
	{
		source: 'node_modules/ivent/dist/ivent.min.js.map',
		destination: 'assets/vendor/ivent/dist/ivent.min.js.map',
	},
	{
		source: 'node_modules/jarallax/dist/jarallax-video.min.js',
		destination: 'assets/vendor/jarallax/dist/jarallax-video.min.js',
	},
	{
		source: 'node_modules/jarallax/dist/jarallax-video.min.js.map',
		destination: 'assets/vendor/jarallax/dist/jarallax-video.min.js.map',
	},
	{
		source: 'node_modules/jarallax/dist/jarallax.min.js',
		destination: 'assets/vendor/jarallax/dist/jarallax.min.js',
	},
	{
		source: 'node_modules/jarallax/dist/jarallax.min.js.map',
		destination: 'assets/vendor/jarallax/dist/jarallax.min.js.map',
	},
	{
		source: 'node_modules/luxon/build/global/luxon.min.js',
		destination: 'assets/vendor/luxon/build/global/luxon.min.js',
	},
	{
		source: 'node_modules/luxon/build/global/luxon.min.js.map',
		destination: 'assets/vendor/luxon/build/global/luxon.min.js.map',
	},
	{
		source: 'node_modules/motion/dist/motion.js',
		destination: 'assets/vendor/motion/dist/motion.min.js',
	},
];

cssRule.use[1].options.url = false;

// The minifier options of @wordpress/scripts, with SWC in place of Terser.
const minimizer = [
	new TerserPlugin({
		minify: TerserPlugin.swcMinify,
		// SWC runs in threads of its own.
		parallel: false,
		terserOptions: {
			// Keeps SWC from adding syntax that Babel compiled away. The default follows
			// the browserslist and turns `catch (e) {}` into `catch {}`.
			ecma: 5,
			compress: { passes: 2 },
			format: { comments: { regex: '[Tt]ranslators:' } },
			mangle: { reserved: ['__', '_n', '_nx', '_x'] },
		},
		extractComments: false,
	}),
];

// Prepare JS for assets.
const entryAssetsJs = glob
	.sync([
		'./assets/js/**.js',
		'./assets/admin/js/**.js',
		'./assets/js/utils/**.js',
		'./gutenberg/index.js',
		'./gutenberg/plugins.js',
		'./gutenberg/blocks/**/frontend.js',
		'./gutenberg/extend/**/frontend.js',
		'./gutenberg/style-variants/**/frontend.js',
		'./settings/index.js',
	])
	.reduce((entries, entry) => {
		const name = entry.replace('.js', '');
		entries[name] = path.resolve(process.cwd(), entry);
		return entries;
	}, {});

// Prepare CSS for assets.
const entryAssetsCss = glob
	.sync([
		'./assets/**/**.scss',
		'./gutenberg/style.scss',
		'./gutenberg/editor.scss',
		'./gutenberg/blocks/**/styles/style.scss',
		'./settings/style.scss',
	])
	.filter((entry) => {
		const filename = path.basename(entry);

		// Exclude file names started with _
		return !/^_/.test(filename);
	})
	.reduce((entries, entry) => {
		const name = entry.replace('.scss', '');

		entries[name] = path.resolve(process.cwd(), entry);

		return entries;
	}, {});

const newConfig = {
	...defaultConfig,
	entry: {
		// Assets JS.
		...entryAssetsJs,
		// Assets CSS.
		...entryAssetsCss,
	},

	// Display minimum info in terminal.
	stats: 'minimal',

	performance: {
		// Disable performance hints in console about too large chunks for Gutenberg assets.
		assetFilter(assetFilename) {
			return !assetFilename.startsWith('gutenberg/');
		},
	},

	module: {
		...defaultConfig.module,
		rules: [...defaultConfig.module.rules],
	},
	plugins: [
		...defaultConfig.plugins,
		new RtlCssPlugin({
			filename: `[name]-rtl.css`,
		}),
		new CopyWebpackPlugin({
			patterns: [
				{
					from: '**/block.json',
					context: getProjectSourcePath(),
					noErrorOnMissing: true,
					transform(content, absoluteFrom) {
						const convertExtension = (p) => {
							return p.replace(/\.(j|t)sx?$/, '.js');
						};

						if (path.basename(absoluteFrom) === 'block.json') {
							const blockJson = JSON.parse(content.toString());
							['viewScript', 'script', 'editorScript'].forEach(
								(key) => {
									if (Array.isArray(blockJson[key])) {
										blockJson[key] =
											blockJson[key].map(
												convertExtension
											);
									} else if (
										typeof blockJson[key] === 'string'
									) {
										blockJson[key] = convertExtension(
											blockJson[key]
										);
									}
								}
							);

							return JSON.stringify(blockJson, null, 2);
						}

						return content;
					},
				},
			],
		}),
		new FileManagerPlugin({
			events: {
				onEnd: {
					copy: [...vendorFiles],
				},
			},
			runOnceInWatchMode: false,
			runTasksInSeries: true,
		}),
	].filter(Boolean),
	watchOptions: {
		ignored: ['**/vendor/**'],
	},
	optimization: {
		...defaultConfig.optimization,
		minimizer,
		splitChunks: {
			cacheGroups: {
				...defaultConfig.optimization.splitChunks.cacheGroups,
				style: {
					type: 'css/mini-extract',
					test: /[\\/]style(\.module)?\.(sc|sa|c)ss$/,
					chunks: 'all',
					enforce: true,
					name(_, chunks, cacheGroupKey) {
						const chunkName =
							chunks[chunks.length > 1 ? 1 : 0].name;
						let cssOutput = `${path.dirname(chunkName)}/${cacheGroupKey}-${path.basename(
							chunkName
						)}`;
						const foundingChunk = chunkName
							.split(path.win32.sep)
							.join(path.posix.sep);

						if (
							(foundingChunk.indexOf('admin/css/') > -1 ||
								foundingChunk.indexOf('gutenberg/') > -1 ||
								foundingChunk.indexOf('settings/') > -1) &&
							cacheGroupKey === 'style'
						) {
							cssOutput = `${path.dirname(chunkName)}/${path.basename(chunkName)}`;
						}

						if (
							chunkName.indexOf('settings/index') > -1 &&
							cacheGroupKey === 'style'
						) {
							cssOutput = `${path.dirname(chunkName)}/${cacheGroupKey}-${path.basename(chunkName)}`;
						}
						return cssOutput;
					},
				},
			},
		},
	},
};

// Production only.
if (isProduction) {
	// Remove JS files created for styles
	// to prevent enqueue it on production.
	newConfig.plugins = [new RemoveEmptyScriptsPlugin(), ...newConfig.plugins];
}

// Development only.
if (!isProduction) {
	const buildId = require('node:crypto').randomUUID();
	newConfig.devServer = {
		...newConfig.devServer,
		headers: { ...newConfig.devServer.headers, 'X-Webpack-Build': buildId },
		onListening({ server }) {
			writeFileSync(
				'node_modules/.webpack-watch',
				`watch:${server.address().port}:${buildId}`
			);
		},
		// Support for dev server on all domains.
		allowedHosts: 'all',
	};

	// Fix HMR is not working with multiple entries.
	// @thanks https://github.com/webpack/webpack-dev-server/issues/2792#issuecomment-806983882
	newConfig.optimization.runtimeChunk = 'single';
}

newConfig.module.rules = newConfig.module.rules.map((rule) => {
	if (/svg/.test(rule.test)) {
		return { ...rule, exclude: /\.svg$/i };
	}

	return rule;
});

newConfig.module.rules.push({
	test: /\.svg$/,
	use: [
		{
			loader: '@svgr/webpack',
			options: {
				svgoConfig: {
					plugins: [
						{
							name: 'preset-default',
							params: {
								overrides: {
									removeViewBox: false,
								},
							},
						},
					],
				},
			},
		},
		{
			loader: 'url-loader',
		},
	],
});

const lottieConfig = {
	name: 'lottie-player',
	mode: defaultConfig.mode,
	target: defaultConfig.target,
	devtool: false,
	stats: 'minimal',
	entry: {
		'lottie-player': require.resolve(
			'@lottiefiles/lottie-player/dist/lottie-player.esm.js'
		),
	},
	output: {
		path: path.resolve(__dirname, 'assets/vendor/lottie-player'),
		filename: '[name].js',
	},
	optimization: {
		minimizer: [
			new TerserPlugin({
				minify: TerserPlugin.swcMinify,
				parallel: false,
				terserOptions: { ecma: 5, compress: { passes: 2 } },
			}),
		],
	},
	module: {
		rules: [
			{
				test: /[\\/]@lottiefiles[\\/]lottie-player[\\/]dist[\\/]lottie-player\.esm\.js$/,
				use: path.resolve(
					__dirname,
					'build-tools/lottie-player-loader.js'
				),
			},
		],
	},
	plugins: [
		new CopyWebpackPlugin({
			patterns: [
				{
					from: require.resolve('@lottiefiles/lottie-player/LICENSE'),
					to: 'lottie-player.MIT.txt',
				},
				{
					from: require.resolve('lottie-web/LICENSE.md'),
					to: 'lottie-web.MIT.txt',
				},
				{
					from: 'node_modules/lit-html/LICENSE',
					to: 'lit.BSD.txt',
				},
			],
		}),
	],
};

// In CI only the jobs that restore this cache keep it. A release builds without it.
if (isProduction && (!process.env.CI || process.env.WEBPACK_CACHE)) {
	for (const config of [newConfig, lottieConfig]) {
		config.cache = {
			type: 'filesystem',
			buildDependencies: {
				config: [__filename, require.resolve('./pnpm-lock.yaml')],
			},
		};
	}
}

module.exports = [newConfig, lottieConfig];
