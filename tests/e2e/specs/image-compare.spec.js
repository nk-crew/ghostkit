import { expect, test } from '@wordpress/e2e-test-utils-playwright';

test.describe('image compare', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
	});

	test.afterAll(async ({ requestUtils }) => {
		await requestUtils.deleteAllPages();
	});

	test('touching the divider does not scroll a page that never fires init.blocks.gkt', async ({
		page,
		requestUtils,
	}) => {
		const { link } = await requestUtils.createPage({
			title: 'Image Compare',
			status: 'publish',
			content:
				'<!-- wp:ghostkit/image-compare --><div class="ghostkit-image-compare" style="--gkt-image-compare__position:50%"><div class="ghostkit-image-compare-images"><div class="ghostkit-image-compare-image-before"></div><div class="ghostkit-image-compare-image-after"></div><div class="ghostkit-image-compare-images-divider"></div></div></div><!-- /wp:ghostkit/image-compare -->',
		});

		// The same happens with deferred scripts on a page that does not change after them.
		await page.addInitScript(() => {
			window.addEventListener(
				'init.blocks.gkt',
				(e) => e.stopImmediatePropagation(),
				true
			);
		});
		await page.goto(link);

		const isScrollPrevented = (selector) =>
			page.locator(selector).evaluate((element) => {
				const touch = new window.Touch({
					identifier: 1,
					target: element,
				});

				return !element.dispatchEvent(
					new window.TouchEvent('touchstart', {
						bubbles: true,
						cancelable: true,
						touches: [touch],
						targetTouches: [touch],
						changedTouches: [touch],
					})
				);
			});

		expect(
			await isScrollPrevented('.ghostkit-image-compare-image-before')
		).toBe(false);
		expect(
			await isScrollPrevented('.ghostkit-image-compare-images-divider')
		).toBe(true);
	});
});
