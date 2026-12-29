import { expect, test } from '@wordpress/e2e-test-utils-playwright';

test.describe('text from other blocks', () => {
	test.beforeAll(async ({ requestUtils }) => {
		await requestUtils.activatePlugin(
			process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit'
		);
	});

	test('a pullquote keeps its text as a testimonial', async ({
		admin,
		page,
	}) => {
		await admin.createNewPost({ showWelcomeGuide: false });

		const content = await page.evaluate(() => {
			const { parse, switchToBlockType } = window.wp.blocks;
			const [quote] = parse(
				'<!-- wp:pullquote --><figure class="wp-block-pullquote"><blockquote><p>Use &lt;em&gt; &amp; more</p></blockquote></figure><!-- /wp:pullquote -->'
			);
			const [testimonial] = switchToBlockType(
				quote,
				'ghostkit/testimonial'
			);

			return String(testimonial.innerBlocks[0].attributes.content);
		});

		expect(content).toBe('Use &lt;em> &amp; more');
	});

	test('the first feature of a pricing table keeps its text', async ({
		admin,
		editor,
		page,
	}) => {
		await admin.createNewPost({ showWelcomeGuide: false });
		await editor.insertBlock({
			name: 'ghostkit/pricing-table',
			innerBlocks: [
				{
					name: 'ghostkit/pricing-table-item',
					attributes: { features: 'Use &lt;em&gt; tags' },
				},
			],
		});
		await editor.canvas.getByText('Use <em> tags').click();
		await page.keyboard.press('End');
		await page.keyboard.type('!');

		await expect
			.poll(() => editor.getEditedPostContent())
			.toContain('<li>Use &lt;em> tags!</li>');
	});
});
