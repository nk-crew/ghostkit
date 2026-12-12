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

if (require.main === module) {
	const recording = process.argv[2] === '--record';
	const missing = assets.find(
		(file) => !statSync(file, { throwIfNoEntry: false })?.size
	);
	if (missing && recording) {
		throw new Error(`Missing build output: ${missing}`);
	}
	if (!recording && existsSync('build/runtime.js')) {
		// WordPress uses this file to detect the hot reload server.
		process.exit(0);
	}

	const stamp = 'node_modules/.build-inputs';
	const hash = createHash('sha256');
	for (const file of globSync(
		[
			'package.json',
			'package-lock.json',
			'webpack.config.js',
			'{assets,gutenberg,settings,blocks,components,store,build-tools}/**/*.{js,jsx,ts,tsx,json,scss,svg}',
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
	const inputs = hash.digest('hex');
	if (recording) {
		writeFileSync(stamp, inputs);
	} else if (
		missing ||
		!existsSync(stamp) ||
		readFileSync(stamp, 'utf8') !== inputs
	) {
		process.exitCode = 1;
	}
}

module.exports = assets;
