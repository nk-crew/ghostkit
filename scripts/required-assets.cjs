const { createHash } = require('node:crypto');
const {
	existsSync,
	statSync,
	readFileSync,
	writeFileSync,
} = require('node:fs');
const { globSync } = require('glob');

const assets = [
	'assets/vendor/gist-simple/dist/gist-simple.css',
	'assets/vendor/gist-simple/dist/gist-simple.min.js',
	'assets/vendor/ivent/dist/ivent.min.js',
	'assets/vendor/jarallax/dist/jarallax-video.min.js',
	'assets/vendor/jarallax/dist/jarallax.min.js',
	'assets/vendor/lottie-player/lottie-player.MIT.txt',
	'assets/vendor/lottie-player/lottie-player.js',
	'assets/vendor/luxon/build/global/luxon.min.js',
	'assets/vendor/motion/dist/motion.min.js',
	'assets/vendor/swiper-5-4-5/swiper.min.css',
	'assets/vendor/swiper/swiper-bundle.min.css',
	'assets/vendor/swiper/swiper-bundle.min.js',
	'build/assets/js/main.asset.php',
	'build/assets/js/main.js',
	'build/gutenberg/editor.css',
	'build/gutenberg/index.asset.php',
	'build/gutenberg/index.js',
	'build/gutenberg/style-rtl.css',
	'build/gutenberg/style.css',
];

async function checkBuild() {
	const recording = process.argv[2] === '--record';
	const missing = assets.find(
		(file) => !statSync(file, { throwIfNoEntry: false })?.size
	);
	if (missing && recording) {
		throw new Error(`Missing build output: ${missing}`);
	}

	const stamp = 'node_modules/.build-inputs';
	const previous = existsSync(stamp) ? readFileSync(stamp, 'utf8') : '';
	// Requesting the runtime waits for webpack's first compilation. Another checkout can reuse its port.
	const marker = 'node_modules/.webpack-watch';
	if (!recording && existsSync(marker)) {
		const watch = /^watch:(\d+):([a-f0-9-]+)$/.exec(
			readFileSync(marker, 'utf8')
		);
		if (watch) {
			const [, port, id] = watch;
			// Node can bind localhost to ::1 while fetch resolves only IPv4.
			for (const host of ['127.0.0.1', '[::1]']) {
				const response = await fetch(
					`http://${host}:${port}/runtime.js`,
					{
						method: 'HEAD',
						redirect: 'error',
					}
				).catch(() => null);
				if (
					response?.ok &&
					response.headers.get('X-Webpack-Build') === id
				)
					return;
			}
		}
	}
	const hash = createHash('sha256');
	for (const file of globSync(
		[
			'package.json',
			'package-lock.json',
			'webpack.config.js',
			'babel.config.js',
			'{assets,gutenberg,settings,blocks,components,store,build-tools}/**/*.{js,jsx,mjs,cjs,ts,tsx,json,scss,svg}',
		],
		{
			nodir: true,
			ignore: [
				'**/node_modules/**',
				'**/vendor/**',
				'**/vendors/**',
				'**/build/**',
			],
		}
	).sort()) {
		hash.update(file).update(readFileSync(file));
	}
	if (existsSync('build/runtime.js'))
		hash.update(readFileSync('build/runtime.js'));
	const inputs = hash.digest('hex');
	if (recording) {
		writeFileSync(stamp, inputs);
	} else if (missing || previous !== inputs) {
		process.exitCode = 1;
	}
}

if (require.main === module) {
	checkBuild();
}

module.exports = assets;
