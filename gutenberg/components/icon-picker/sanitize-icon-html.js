const HTML_TAGS = new Set(['span', 'i']);

// The icon field takes any HTML, so a saved icon can be text and images, not
// only an icon font element. These carry no script, and a link is checked below.
const SAVED_HTML_TAGS = new Set([
	'a',
	'abbr',
	'b',
	'bdi',
	'bdo',
	'blockquote',
	'br',
	'cite',
	'code',
	'data',
	'dd',
	'del',
	'dfn',
	'div',
	'dl',
	'dt',
	'em',
	'figcaption',
	'figure',
	'h1',
	'h2',
	'h3',
	'h4',
	'h5',
	'h6',
	'hr',
	'img',
	'ins',
	'kbd',
	'label',
	'li',
	'mark',
	'ol',
	'p',
	'picture',
	'q',
	's',
	'samp',
	'small',
	'source',
	'strong',
	'sub',
	'sup',
	'time',
	'u',
	'ul',
	'var',
	'wbr',
]);

const SVG_TAGS = new Set([
	'svg',
	'g',
	'path',
	'circle',
	'ellipse',
	'line',
	'polyline',
	'polygon',
	'rect',
	'image',
	'a',
	'title',
	'desc',
	'style',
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
	'animate',
	'animatemotion',
	'animatetransform',
	'mpath',
	'set',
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
	'feimage',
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

const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

function isAllowedTag(element, isPreview) {
	const tag = element.localName.toLowerCase();

	if (element.namespaceURI !== SVG_NAMESPACE) {
		return HTML_TAGS.has(tag) || (!isPreview && SAVED_HTML_TAGS.has(tag));
	}

	// An animation can set links and event handlers too.
	if (/^\s*on|href\s*$/i.test(element.getAttribute('attributeName') || '')) {
		return false;
	}

	// Styles of an SVG apply to the whole page, so the editor does without them.
	return SVG_TAGS.has(tag) && !(isPreview && tag === 'style');
}

function isAllowedLink(element, value) {
	const link = value.trim();

	if (link.startsWith('#')) {
		return true;
	}

	let url;
	try {
		url = new URL(link, window.location.href);
	} catch {
		return false;
	}

	const isWeb = url.protocol === 'https:' || url.protocol === 'http:';

	switch (element.localName.toLowerCase()) {
		case 'a':
			return isWeb || ['mailto:', 'tel:'].includes(url.protocol);
		case 'image':
		case 'feimage':
			return isWeb || /^data:image\//i.test(link);
		case 'use':
			// A sprite file. Browsers load it from the site of the page only, and
			// that site can have another address than the admin.
			return isWeb;
		default:
			return false;
	}
}

function isAllowedAttribute(element, { name, value }) {
	const attr = name.toLowerCase();

	if (attr === 'href' || attr.endsWith(':href')) {
		return isAllowedLink(element, value);
	}

	return !attr.startsWith('on');
}

function rebuild(html, isPreview) {
	// Nothing loads or runs in a document without a window.
	const { body } = document.implementation.createHTMLDocument('');
	body.innerHTML = html;

	const comments = document.createTreeWalker(
		body,
		window.NodeFilter.SHOW_COMMENT
	);
	const found = [];
	while (comments.nextNode()) {
		found.push(comments.currentNode);
	}
	found.forEach((comment) => {
		comment.remove();
	});

	body.querySelectorAll('*').forEach((element) => {
		if (!isAllowedTag(element, isPreview)) {
			element.remove();
			return;
		}

		Array.from(element.attributes).forEach((attribute) => {
			if (!isAllowedAttribute(element, attribute)) {
				element.removeAttributeNode(attribute);
			}
		});
	});

	return body.innerHTML;
}

/**
 * Icon markup with only the elements and attributes an icon needs: SVG shapes,
 * styles and animations, an image, or the element of an icon font.
 *
 * The result is always built from the parsed elements. The parser drops some
 * of its input silently, such as an unclosed tag, so the input itself is never
 * known to be clean.
 *
 * @param {string}  html      icon markup.
 * @param {boolean} isPreview whether the editor shows the icon, which takes fewer elements.
 * @return {string} markup, empty when the browser would read it differently the next time.
 */
export default function sanitizeIconHtml(html, isPreview) {
	const result = rebuild(html, isPreview);

	return rebuild(result, isPreview) === result ? result : '';
}
