const { execFileSync } = require('node:child_process');
const { statSync, readFileSync, writeFileSync } = require('node:fs');

const assets = [
	'build/gutenberg/index.js',
	'build/gutenberg/index.asset.php',
	'build/gutenberg/editor.css',
	'build/assets/js/main.js',
	'assets/vendor/lottie-player/lottie-player.js',
	'assets/vendor/lottie-player/lottie-player.MIT.txt',
	'assets/vendor/gist-simple/dist/gist-simple.min.js',
	'assets/vendor/swiper-5-4-5/swiper.min.css',
	'assets/vendor/swiper/swiper-bundle.min.js',
];

if (require.main === module) {
	const stamp = 'node_modules/.built-revision';
	const revision = execFileSync('git', ['rev-parse', 'HEAD'], {
		encoding: 'utf8',
	});
	const missing = assets.find(
		(file) => !statSync(file, { throwIfNoEntry: false })?.size
	);
	if (process.argv[2] === '--record') {
		if (missing) {
			throw new Error(`Missing build output: ${missing}`);
		}
		writeFileSync(stamp, revision);
	} else if (
		missing ||
		!statSync(stamp, { throwIfNoEntry: false }) ||
		readFileSync(stamp, 'utf8') !== revision
	) {
		process.exitCode = 1;
	}
}

module.exports = assets;
