/**
 * Get all available headings.
 *
 * Goes through the block order, because the tree of `getBlocks` leaves out the blocks
 * inside synced patterns.
 *
 * @param {Object} blockEditor    selectors of the block editor store.
 * @param {Array}  allowedHeaders allowed headers list.
 * @param {string} rootClientId   block to look in, the whole editor by default.
 * @param {Object} overrides      values the pattern instance around sets, by block name.
 * @return {Array} headings array.
 */
export default function getAllHeadings(
	blockEditor,
	allowedHeaders,
	rootClientId = '',
	overrides = {}
) {
	if (!allowedHeaders || !allowedHeaders.length) {
		return [];
	}

	return blockEditor.getBlockOrder(rootClientId).flatMap((clientId) => {
		const name = blockEditor.getBlockName(clientId);
		const attributes = blockEditor.getBlockAttributes(clientId);
		const headings = [];

		if (
			name === 'core/heading' &&
			allowedHeaders.indexOf(attributes.level) > -1 &&
			attributes.anchor
		) {
			const { name: blockName, bindings } = attributes.metadata || {};
			const { source } = bindings?.content || bindings?.__default || {};
			const override =
				source === 'core/pattern-overrides'
					? overrides[blockName]?.content
					: undefined;
			const content =
				(override ?? attributes.content)?.toString?.() || '';

			if (content) {
				headings.push({
					level: attributes.level,
					content,
					// in preview we don't need to create proper anchors
					// anchor: attributes.anchor,
					anchor: '',
				});
			}
		}

		return [
			...headings,
			...getAllHeadings(
				blockEditor,
				allowedHeaders,
				clientId,
				name === 'core/block' ? attributes.content : overrides
			),
		];
	});
}
