/**
 * Get text from a value inside an object or array attribute, whose type WordPress does not check.
 *
 * @param {*} value - saved value.
 *
 * @return {*} the value, empty text for an object or array.
 */
export default function getText(value) {
	return typeof value === 'object' ? '' : value;
}
