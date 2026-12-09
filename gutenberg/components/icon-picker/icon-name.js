const ICON_NAME =
	/^[a-z0-9](?:[a-z0-9_-]*[a-z0-9])?\/[a-z0-9](?:[a-z0-9_-]*[a-z0-9])?$/;

/**
 * Whether an icon value is the name of a registered icon, such as `core/plus`.
 *
 * Other values are SVG markup or icon font class names.
 *
 * @param {string} value decoded icon value.
 * @return {boolean} is a name.
 */
export default function isIconName(value) {
	return typeof value === 'string' && ICON_NAME.test(value);
}

/**
 * Registry SVG styled like the Ghost Kit icons.
 *
 * @param {string} content SVG from the icons registry.
 * @return {string} SVG markup, empty when the content is not an SVG.
 */
export function prepareRegistrySvg(content) {
	const svg = new window.DOMParser().parseFromString(
		content || '',
		'image/svg+xml'
	).documentElement;

	if (svg.localName !== 'svg' || svg.querySelector('parsererror')) {
		return '';
	}

	svg.classList.add('ghostkit-svg-icon');

	// Editor buttons set `fill` on the root SVG, so shapes carry their own.
	const style = document.createElement('span').style;
	style.cssText = svg.getAttribute('style') || '';
	const fill =
		style.getPropertyValue('fill') ||
		svg.getAttribute('fill') ||
		'currentColor';
	svg.querySelectorAll('*').forEach((shape) => {
		if (!shape.hasAttribute('fill')) {
			shape.setAttribute('fill', fill);
		}
	});

	return svg.outerHTML;
}
