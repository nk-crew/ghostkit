import { request } from '@playwright/test';

import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

async function globalSetup(config) {
	const { storageState, baseURL } = config.projects[0].use;
	const storageStatePath =
		typeof storageState === 'string' ? storageState : undefined;
	const sites = Number(process.env.E2E_SITES) || 1;

	// playwright.config.js gives each worker the next port and its own login file.
	await Promise.all(
		Array.from({ length: sites }, (_, index) =>
			setUpSite(
				baseURL.replace(/\d+$/, (port) => Number(port) + index),
				storageStatePath?.replace(/-0\.json$/, `-${index}.json`)
			)
		)
	);
}

async function setUpSite(baseURL, storageStatePath) {
	const requestContext = await request.newContext({
		baseURL,
	});

	const requestUtils = new RequestUtils(requestContext, {
		baseURL,
		storageStatePath,
	});

	// Authenticate and save the storageState to disk.
	await requestUtils.setupRest();

	// WordPress saves a new theme in two steps, and a request between them loads the
	// default theme as a child of this one, which is a fatal error.
	await requestUtils.activateTheme('empty-theme');

	// Reset the test environment before running the tests.
	await Promise.all([
		// Disable this test plugin as it's conflicting with some of the tests.
		// We already have reduced motion enabled and Playwright will wait for most of the animations anyway.
		requestUtils.deactivatePlugin(
			'gutenberg-test-plugin-disables-the-css-animations'
		),
		requestUtils.deleteAllPosts(),
		requestUtils.deleteAllBlocks(),
		requestUtils.resetPreferences(),
	]);

	await requestContext.dispose();
}

export default globalSetup;
