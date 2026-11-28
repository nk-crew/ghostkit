const { readFileSync } = require('node:fs');

const engineStart = 'var lottie$1={exports:{}};';
const engineEnd = 'var lottie=lottie$1.exports,';

module.exports = function loadLottiePlayer(source) {
	const main = require.resolve('lottie-web/player/js/modules/main.js');
	const svg = require.resolve('lottie-web/player/js/modules/svg.js');

	this.addDependency(main);
	this.addDependency(svg);

	if (
		readFileSync(main, 'utf8').includes(
			'lottie.searchAnimations = searchAnimations'
		) ||
		readFileSync(svg, 'utf8').includes('setExpressionsPlugin(Expressions)')
	) {
		throw new Error(
			'The Ghost Kit Lottie patch is missing. Run npm run postinstall before building.'
		);
	}

	const start = source.indexOf(engineStart);
	const end = source.indexOf(engineEnd);

	if (
		start === -1 ||
		end <= start ||
		start !== source.lastIndexOf(engineStart) ||
		end !== source.lastIndexOf(engineEnd)
	) {
		throw new Error('The Lottie Player bundle has an unexpected layout.');
	}

	// LottieFiles ships a prebundled engine, so a module alias cannot replace it.
	return [
		"import ghostkitLottie from 'lottie-web/player/js/modules/svg.js';",
		source.slice(0, start),
		'var lottie$1={exports:ghostkitLottie};',
		source.slice(end),
	].join('');
};
