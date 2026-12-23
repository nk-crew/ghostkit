import { fileURLToPath } from 'node:url';
import { createPlaywrightConfig } from '@nk-crew/plugin-toolkit/playwright';
import { defineConfig } from '@playwright/test';

// CI serves one WordPress site per worker, on consecutive ports. Playwright loads this
// file again in each worker, so a worker gets its own site and login here.
const sites = Number(process.env.E2E_SITES);
if (sites) {
	const worker = process.env.TEST_PARALLEL_INDEX || 0;
	process.env.WP_BASE_URL = `http://localhost:${8889 + Number(worker)}`;
	process.env.STORAGE_STATE_PATH = fileURLToPath(
		new URL(
			`../../artifacts/storage-states/admin-${worker}.json`,
			`file:${__filename}`
		).href
	);
}

const config = defineConfig(
	createPlaywrightConfig({
		testDir: fileURLToPath(new URL('./specs', `file:${__filename}`).href),
		globalSetup: fileURLToPath(
			new URL('./config/global-setup.js', `file:${__filename}`).href
		),
		timeout: 100_000,
		reporters: [
			'./config/flaky-tests-reporter.js',
			...(process.env.PLAYWRIGHT_JSON_OUTPUT_FILE ? ['json'] : []),
		],
		overrides: {
			workers: sites || 1,
			// Shards get whole spec files otherwise, and one long file unbalances them.
			fullyParallel:
				sites > 0 ||
				process.argv.some((arg) => arg.startsWith('--shard')),
		},
	})
);

export default config;
