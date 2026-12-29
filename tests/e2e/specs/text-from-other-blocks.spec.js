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
				'<!-- wp:pullquote --><figure class="wp-block-pullquote"><blockquote><p>Use &lt;em&gt; &amp;amp; more</p></blockquote></figure><!-- /wp:pullquote -->'
			);
			const [testimonial] = switchToBlockType(
				quote,
				'ghostkit/testimonial'
			);

			return String(testimonial.innerBlocks[0].attributes.content);
		});

		expect(content).toBe('Use &lt;em> &amp;amp; more');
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
					attributes: { features: 'Use &lt;em&gt; &amp;amp; tags' },
				},
			],
		});
		await editor.canvas.getByText('Use <em> &amp; tags').click();
		await page.keyboard.press('End');
		await page.keyboard.type('!');

		await expect
			.poll(() => editor.getEditedPostContent())
			.toContain('<li>Use &lt;em> &amp;amp; tags!</li>');
	});

	test('a GIF keeps its title as the caption', async ({
		admin,
		editor,
		page,
	}) => {
		const image = { url: 'https://example.org/a.gif', width: 1, height: 1 };

		await page.route('https://api.giphy.com/**', (route) =>
			route.fulfill({
				headers: { 'access-control-allow-origin': '*' },
				json: {
					data: ['a', 'b'].map((id) => ({
						id,
						title: 'Use <em> &amp; tags',
						images: { original: image, downsized_still: image },
					})),
					meta: { status: 200, response_id: 'a' },
				},
			})
		);
		await page.route('https://example.org/**', (route) => route.abort());
		await admin.createNewPost({ showWelcomeGuide: false });
		await editor.insertBlock({ name: 'ghostkit/gif' });
		await editor.canvas.getByPlaceholder(/^Enter search terms/).fill('cat');
		await editor.canvas.getByRole('button', { name: 'Search' }).click();
		await editor.canvas
			.locator('.ghostkit-gif-thumbnail-container')
			.first()
			.click();

		await expect
			.poll(() => editor.getEditedPostContent())
			.toContain('>Use &lt;em> &amp;amp; tags</figcaption>');
	});
});
