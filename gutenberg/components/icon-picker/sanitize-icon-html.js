const ALLOWED_TAGS = new Set([
	'span',
	'i',
	'svg',
	'g',
	'path',
	'circle',
	'ellipse',
	'line',
	'polyline',
	'polygon',
	'rect',
	'title',
	'desc',
	'defs',
	'symbol',
	'use',
	'clippath',
	'mask',
	'pattern',
	'lineargradient',
	'radialgradient',
	'stop',
	'text',
	'tspan',
	'textpath',
	'marker',
	'switch',
	'metadata',
	'filter',
	'feblend',
	'fecolormatrix',
	'fecomponenttransfer',
	'fecomposite',
	'feconvolvematrix',
	'fediffuselighting',
	'fedisplacementmap',
	'fedistantlight',
	'fedropshadow',
	'feflood',
	'fefunca',
	'fefuncb',
	'fefuncg',
	'fefuncr',
	'fegaussianblur',
	'femerge',
	'femergenode',
	'femorphology',
	'feoffset',
	'fepointlight',
	'fespecularlighting',
	'fespotlight',
	'fetile',
	'feturbulence',
]);

/**
 * Keep only icon markup that cannot run script.
 *
 * The editor previews icon attributes that no server filter has checked as
 * HTML, so a contributor could otherwise run script in an editor's session.
 *
 * @param {string} html - icon markup.
 * @return {string} - markup with other elements, event handlers and external links removed.
 */
export default function sanitizeIconHtml(html) {
	const { body } = new window.DOMParser().parseFromString(html, 'text/html');

	body.querySelectorAll('*').forEach((element) => {
		if (!ALLOWED_TAGS.has(element.localName.toLowerCase())) {
			element.remove();
			return;
		}

		Array.from(element.attributes).forEach(({ name, value }) => {
			const attr = name.toLowerCase();
			const isLink = attr === 'href' || attr.endsWith(':href');

			if (
				attr.startsWith('on') ||
				(isLink && !value.trim().startsWith('#'))
			) {
				element.removeAttribute(name);
			}
		});
	});

	return body.innerHTML;
}
