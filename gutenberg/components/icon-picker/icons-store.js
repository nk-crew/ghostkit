import apiFetch from '@wordpress/api-fetch';
import { useEffect, useSyncExternalStore } from '@wordpress/element';

/**
 * A value fetched once per page load, the first time something needs it.
 *
 * @param {Function} fetchValue returns a promise of the value.
 *
 * @return {Object} `{ load, use }`.
 */
function createLoader(fetchValue) {
	let state = { icons: null, error: false };
	let request = null;
	const listeners = new Set();

	function setState(newState) {
		state = newState;
		listeners.forEach((listener) => {
			listener();
		});
	}

	function subscribe(listener) {
		listeners.add(listener);

		return () => listeners.delete(listener);
	}

	function load() {
		if (!request) {
			request = fetchValue()
				.then((icons) => {
					setState({ icons, error: false });
				})
				.catch((error) => {
					request = null;
					setState({ icons: null, error: true });

					// eslint-disable-next-line no-console
					console.error(error);
				});
		}

		return request;
	}

	function use(shouldLoad = true) {
		const current = useSyncExternalStore(subscribe, () => state);

		useEffect(() => {
			if (shouldLoad && !current.icons) {
				load();
			}
		}, [shouldLoad, current.icons]);

		return current;
	}

	return { load, use };
}

// The full icons list is about 2MB, so it is not printed with the page.
const packs = createLoader(() =>
	apiFetch({ path: '/ghostkit/v1/get_icons/' }).then(
		(result) => result?.response || {}
	)
);

// WordPress before 7.1 has no icons registry, so its routes are missing.
const registry = createLoader(() =>
	Promise.all([
		apiFetch({ path: '/wp/v2/icon-collections' }),
		apiFetch({ path: '/wp/v2/icons' }),
	]).then(
		([collections, icons]) => ({ collections, icons }),
		(error) => {
			if (
				error?.data?.status === 404 ||
				error?.code === 'rest_no_route'
			) {
				return { collections: [], icons: [] };
			}

			throw error;
		}
	)
);

export const loadIcons = packs.load;

/**
 * Ghost Kit icon packs, loaded on demand.
 *
 * @param {boolean} load load the list if it is not loaded yet.
 *
 * @return {Object} `{ icons, error }`, icons is null until loaded.
 */
export const useIcons = packs.use;

/**
 * Icons from the WordPress icons registry, loaded on demand.
 *
 * @param {boolean} load load the list if it is not loaded yet.
 *
 * @return {Object} `{ icons, error }`, icons is `{ collections, icons }` once loaded.
 */
export const useRegistryIcons = registry.use;
