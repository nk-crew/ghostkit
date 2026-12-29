/**
 * Get the ID of a gist from its URL.
 *
 * @param {string} url - gist url.
 *
 * @return {string} gist ID.
 */
export default function getGistId(url) {
	const match = /^https:\/\/gist.github.com?[^?#]+\/([\w-]+)/.exec(url);

	return match ? match[1] : '';
}
