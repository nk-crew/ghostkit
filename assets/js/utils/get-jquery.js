export default function getjQuery() {
	// An element with `id="jQuery"` is `window.jQuery` too when the library is not loaded.
	if (typeof window.jQuery === 'function') {
		return window.jQuery;
	}

	return null;
}
