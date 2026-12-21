import { expect, test } from '@wordpress/e2e-test-utils-playwright';

// Saved with markdown-it 14. Version 15 writes the inline code into the alt text,
// so a renderer update that changes the markup invalidates blocks like this one.
const SAVED_MARKDOWN = `<!-- wp:ghostkit/markdown {"content":"![Run \`wp cli info\`](/image.png)"} -->
<div class="ghostkit-markdown"><p><img src="/image.png" alt="Run "></p>
</div>
<!-- /wp:ghostkit/markdown -->`;

test.describe('markdown', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
	});

	test('saved blocks stay valid and serialize byte for byte', async ({
		page,
		admin,
	}) => {
		await admin.createNewPost();

		const result = await page.evaluate((content) => {
			const blocks = wp.blocks.parse(content);

			return {
				valid: blocks.every((block) => block.isValid),
				serialized: wp.blocks.serialize(blocks),
			};
		}, SAVED_MARKDOWN);

		expect(result.valid).toBe(true);
		expect(result.serialized).toBe(SAVED_MARKDOWN);
	});
});
