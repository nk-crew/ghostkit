import { expect, test } from '@wordpress/e2e-test-utils-playwright';

const BLOCKS = [
	{ name: 'core/paragraph', attributes: { content: 'Text' } },
	{ name: 'ghostkit/progress', attributes: { caption: 'Text' } },
];

const PRO_NOTES = [
	['Effects', 'Mouse Hover', 'Advanced effects are available'],
	['Transform', 'Translate', 'Adding transformations'],
	['Custom CSS', 'Transition', 'Transition and transform configurations'],
];

/**
 * Turn on a tool of an extension panel in the Styles tab.
 *
 * @param {Object} page  Page.
 * @param {string} panel Panel title.
 * @param {string} tool  Tool title.
 */
async function showTool(page, panel, tool) {
	const name = `${panel} options`;

	await page.getByRole('button', { name, exact: true }).click();
	await page
		.getByRole('menu', { name, exact: true })
		.getByRole('menuitemcheckbox', {
			// WordPress changed "Show Margin" to "Margin, show".
			name: new RegExp(`^(Show )?${tool}(, show)?$`),
		})
		.click();
	await page.keyboard.press('Escape');
}

for (const block of BLOCKS) {
	test.describe(`extensions of ${block.name}`, () => {
		test.beforeEach(async ({ admin, editor, page }) => {
			await admin.createNewPost({ title: 'Extensions' });
			await editor.insertBlock(block);
			await editor.openDocumentSettingsSidebar();
			await page
				.getByRole('tab', { name: 'Styles', exact: true })
				.click();
		});

		test('settings from the sidebar reach the page', async ({
			editor,
			page,
		}) => {
			const field = (label) =>
				page
					.locator('.ghostkit-component-input-group-item', {
						hasText: label,
					})
					.getByRole('textbox');

			await showTool(page, 'Effects', 'Reveal');
			await showTool(page, 'Position', 'zIndex');
			await page.getByRole('spinbutton', { name: 'zIndex' }).fill('3');
			await showTool(page, 'Spacings', 'Padding');
			await field('Top').fill('17px');
			await showTool(page, 'Frame', 'Border Radius');
			await field('TL').fill('7px');
			await showTool(page, 'Custom CSS', 'Opacity');
			await page
				.locator('.ghostkit-tools-panel-custom-css')
				.getByRole('spinbutton')
				.fill('0.5');
			await showTool(page, 'Display Conditions', 'Screen Size');
			await page.getByRole('radio', { name: 'Hide' }).click();

			const id = await editor.publishPost();
			const response = await page.goto(`/?p=${id}`);
			const element = page.locator('[class*="ghostkit-custom-"]');

			// The script takes this attribute away when it starts the effect.
			expect(await response.text()).toMatch(
				/<\w+[^>]* data-gkt-effects="[^"]*reveal/
			);
			expect(
				await element.evaluate((node) => {
					const style = window.getComputedStyle(node);

					return {
						zIndex: style.zIndex,
						paddingTop: style.paddingTop,
						borderRadius: style.borderTopLeftRadius,
						opacity: style.opacity,
						display: style.display,
					};
				})
			).toEqual({
				zIndex: '3',
				paddingTop: '17px',
				borderRadius: '7px',
				opacity: '0.5',
				display: 'none',
			});
		});

		test('Pro settings show a notice only without Pro', async ({
			page,
		}) => {
			const count = process.env.CORE ? 0 : 1;

			for (const [panel, tool, text] of PRO_NOTES) {
				await showTool(page, panel, tool);
				await expect(page.getByText(text)).toHaveCount(count);
			}

			await page
				.getByRole('tab', { name: 'Settings', exact: true })
				.click();
			await page.getByRole('button', { name: 'Advanced' }).click();
			await expect(
				page.getByLabel('Additional CSS class(es)')
			).toBeVisible();
			await expect(
				page.getByText('Adding custom attributes to block')
			).toHaveCount(count);
		});
	});
}
