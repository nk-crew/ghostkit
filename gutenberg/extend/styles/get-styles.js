import camelCaseToDash from '../../utils/camel-case-to-dash';
import { maybeDecode } from '../../utils/encode-decode';

const cssPropsWithPixels = [
	'border-top-width',
	'border-right-width',
	'border-bottom-width',
	'border-left-width',
	'border-width',
	'border-bottom-left-radius',
	'border-bottom-right-radius',
	'border-top-left-radius',
	'border-top-right-radius',
	'border-radius',
	'bottom',
	'top',
	'left',
	'right',
	'font-size',
	'height',
	'width',
	'min-height',
	'min-width',
	'max-height',
	'max-width',
	'margin-left',
	'margin-right',
	'margin-top',
	'margin-bottom',
	'margin',
	'padding-left',
	'padding-right',
	'padding-top',
	'padding-bottom',
	'padding',
	'outline-width',
];

// Most text that repeated selectors can add to the CSS of one block, as in `index.php`.
const MAX_SELECTORS_LENGTH = 200000;

function addSelectors(length, selectors) {
	if (selectors.length + length > MAX_SELECTORS_LENGTH) {
		return false;
	}

	selectors.length += length;

	return true;
}

/**
 * Get styles from object.
 *
 * @param {Object}  data     - styles data.
 * @param {string}  selector - current styles selector (useful for nested styles).
 * @param {boolean} shouldEscape - escape strings to save in database.
 * @param {Object}  selectors - length of the selectors the block has added so far.
 * @return {string} - ready to use styles string.
 */
export default function getStyles(
	data = {},
	selector = '',
	shouldEscape = true,
	selectors = { length: 0 }
) {
	const result = {};
	let resultCSS = '';

	// add styles.
	Object.keys(data).forEach((key) => {
		// object values.
		if (data[key] !== null && typeof data[key] === 'object') {
			const repeats = Math.max(1, key.split('&').length - 1);

			if (
				!addSelectors(key.length + repeats * selector.length, selectors)
			) {
				return;
			}

			// media for different screens
			if (/^media_/.test(key)) {
				resultCSS += `${
					resultCSS ? ' ' : ''
				}@media #{ghostkitvar:${key}} { ${getStyles(
					data[key],
					selector,
					shouldEscape,
					selectors
				)} }`;

				// @supports css
			} else if (/^@supports/.test(key)) {
				resultCSS += `${resultCSS ? ' ' : ''}${key} { ${getStyles(
					data[key],
					selector,
					shouldEscape,
					selectors
				)} }`;

				// nested selectors.
			} else {
				let nestedSelector = selector;

				if (nestedSelector) {
					if (key.indexOf('&') !== -1) {
						const parentSelector = nestedSelector;

						nestedSelector = key.replace(
							/&/g,
							() => parentSelector
						);
					} else {
						nestedSelector = `${nestedSelector} ${key}`;
					}
				} else {
					nestedSelector = key;
				}

				resultCSS +=
					(resultCSS ? ' ' : '') +
					getStyles(
						data[key],
						nestedSelector,
						shouldEscape,
						selectors
					);
			}

			// style properties and values.
		} else if (typeof data[key] !== 'undefined' && data[key] !== false) {
			// fix selector > and < usage.
			if (shouldEscape) {
				selector = selector.replace(/>/g, '&gt;');
				selector = selector.replace(/</g, '&lt;');
			}

			if (!result[selector]) {
				result[selector] = '';
			}

			const isCustom = key === 'custom';
			const propName = camelCaseToDash(key);
			let propValue = data[key];

			// Prepare custom styles as text.
			if (isCustom) {
				if (
					typeof propValue !== 'undefined' &&
					propValue !== '' &&
					selector
				) {
					const customCSS = maybeDecode(propValue);
					const repeats = customCSS.split('selector').length - 1;

					if (!addSelectors(repeats * selector.length, selectors)) {
						return;
					}

					if (!result.custom) {
						result.custom = '';
					} else {
						result.custom += ' ';
					}

					result.custom += customCSS.replace(
						/selector/g,
						() => selector
					);
				}

				// Prepare styles from props.
			} else {
				const withImportant = / !important$/.test(propValue);
				if (withImportant) {
					propValue = propValue.replace(/ !important$/, '');
				}

				// add pixels.
				if (
					// Ensure that value is number, or string, which contains numbers.
					((typeof propValue === 'number' && propValue !== 0) ||
						(typeof propValue === 'string' &&
							propValue &&
							/^[0-9.-]*$/.test(propValue))) &&
					// Unsure that property support units.
					// For example, we should not add pixes to z-index.
					cssPropsWithPixels.includes(propName)
				) {
					propValue += 'px';
				}

				// add custom css.
				if (typeof propValue !== 'undefined' && propValue !== '') {
					if (withImportant) {
						propValue += ' !important';
					}

					result[selector] += ` ${propName}: ${propValue};`;
				}
			}
		}
	});

	// add styles to selectors.
	Object.keys(result).forEach((key) => {
		if (key === 'custom') {
			resultCSS = `${result[key]}${resultCSS ? ` ${resultCSS}` : ''}`;
		} else {
			resultCSS = `${key} {${result[key]} }${
				resultCSS ? ` ${resultCSS}` : ''
			}`;
		}
	});

	return resultCSS;
}
