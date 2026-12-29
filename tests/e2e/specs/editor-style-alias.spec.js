import { expect, test } from '@wordpress/e2e-test-utils-playwright';

test.describe('editor style alias', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
	});

	test.afterAll(async ({ requestUtils }) => {
		await Promise.all([
			requestUtils.deleteAllPosts(),
			requestUtils.deleteAllPages(),
		]);
	});

	test('should load only editor stylesheet and keep ghostkit blocks visible in editor', async ({
		admin,
		editor,
		page,
	}) => {
		await admin.createNewPost({
			title: 'Ghost Kit editor stylesheet alias',
			showWelcomeGuide: false,
		});

		await editor.insertBlock({
			name: 'ghostkit/alert',
		});

		const stylesState = await page.evaluate(() => {
			const links = Array.from(
				document.querySelectorAll('link[rel="stylesheet"]')
			);

			return {
				hasEditorStylesheet: links.some((link) =>
					link.href.includes('/build/gutenberg/editor')
				),
				hasFrontendStylesheet: links.some((link) =>
					link.href.includes('/build/gutenberg/style')
				),
				hasEditorHandleNode: Boolean(
					document.getElementById('ghostkit-editor-css')
				),
				hasFrontendHandleNode: Boolean(
					document.getElementById('ghostkit-css')
				),
			};
		});

		await expect(stylesState.hasEditorStylesheet).toBe(true);
		await expect(stylesState.hasFrontendStylesheet).toBe(false);
		await expect(stylesState.hasEditorHandleNode).toBe(true);
		await expect(stylesState.hasFrontendHandleNode).toBe(false);

		const alertBlock = editor.canvas.locator('.ghostkit-alert').first();

		await expect(alertBlock).toBeVisible();

		const displayValue = await alertBlock.evaluate(
			(element) => window.getComputedStyle(element).display
		);

		await expect(displayValue).not.toBe('none');
	});

	test('styles of a block stay text in any parent element', async ({
		admin,
		editor,
	}) => {
		await admin.createNewPost({ showWelcomeGuide: false });

		for (const tagName of ['div', 'math']) {
			await editor.insertBlock({
				name: 'core/group',
				attributes: { tagName },
				innerBlocks: [
					{
						name: 'core/paragraph',
						attributes: {
							content: tagName,
							ghostkit: {
								id: `Z1${tagName}`,
								styles: {
									color: 'rgb(1, 2, 3)',
									custom: 'selector::after{content:"<i>x</i>"}',
								},
							},
						},
					},
				],
			});
		}

		await expect(editor.canvas.getByText('div', { exact: true })).toHaveCSS(
			'color',
			'rgb(1, 2, 3)'
		);
		await expect(editor.canvas.locator('math style')).toHaveText(
			/content:"<i>x<\/i>"/
		);
		await expect(editor.canvas.locator('style *')).toHaveCount(0);
	});
});
