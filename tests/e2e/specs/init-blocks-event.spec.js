import { expect, test } from '@wordpress/e2e-test-utils-playwright';

test.describe('init.blocks.gkt event', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
	});

	test.afterAll(async ({ requestUtils }) => {
		await requestUtils.deleteAllPages();
	});

	test('fires for elements and scripts added after load, not for text', async ({
		page,
		requestUtils,
	}) => {
		const { link } = await requestUtils.createPage({
			title: 'Init blocks event',
			status: 'publish',
			content:
				'<!-- wp:ghostkit/progress {"caption":"Progress"} --><div class="ghostkit-progress"><div class="ghostkit-progress-caption">Progress</div><div class="ghostkit-progress-wrap"><div class="ghostkit-progress-bar" role="progressbar" aria-valuenow="75" aria-valuemin="0" aria-valuemax="100"></div></div></div><!-- /wp:ghostkit/progress -->',
		});

		await page.goto(link);

		// Let the events of the page load pass.
		await page.waitForTimeout(1000);

		const countEvents = (change) =>
			page.evaluate(async (changeName) => {
				let events = 0;
				const count = () => {
					events += 1;
				};
				const changes = {
					text() {
						window.gktTestNode.textContent = 'Changed';
					},
					element() {
						window.gktTestNode = document.createElement('p');
						window.gktTestNode.textContent = 'Added';
						document.body.append(window.gktTestNode);
					},
					// A new `src` loads the script without adding an element.
					async script() {
						const script = document.createElement('script');
						document.body.append(script);
						await new Promise((resolve) => {
							setTimeout(resolve, 600);
						});
						events = 0;
						script.src = 'data:text/javascript,void 0';
					},
				};

				document.addEventListener('init.blocks.gkt', count);
				await changes[changeName]();
				await new Promise((resolve) => {
					setTimeout(resolve, 600);
				});
				document.removeEventListener('init.blocks.gkt', count);

				return events;
			}, change);

		expect(await countEvents('element')).toBeGreaterThan(0);
		expect(await countEvents('text')).toBe(0);
		expect(await countEvents('script')).toBeGreaterThan(0);
	});
});
