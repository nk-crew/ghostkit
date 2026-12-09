/**
 * Deprecation for blocks saved while their default icons were SVG markup.
 *
 * Such blocks omit the icon from their attributes, so they parse with
 * the current default name and need the old default to validate.
 *
 * @param {Object}   metadata block.json of the block.
 * @param {Function} save     current save, which renders markup values unchanged.
 * @param {Object}   defaults old default value of each icon attribute.
 * @return {Object} deprecation.
 */
export default function legacyIconDefaults(metadata, save, defaults) {
	const attributes = { ...metadata.attributes };

	Object.entries(defaults).forEach(([key, value]) => {
		attributes[key] = { ...attributes[key], default: value };
	});

	return { ...metadata, attributes, save };
}
