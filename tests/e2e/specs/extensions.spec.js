import { expect, test } from '@wordpress/e2e-test-utils-playwright';

test.describe('extensions', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
	});

	test('deprecated blocks should migrate and keep Ghost Kit extensions', async ({
		page,
		admin,
	}) => {
		await admin.createNewPost();

		const padding = await page.evaluate(() => {
			const { rawHandler } = wp.blocks;
			const parsedBlocks = rawHandler({
				HTML: `<!-- wp:list {"className":"ghostkit-custom-2b5h3i","ghostkit":{"styles":{"padding-left":"60"},"id":"2b5h3i"}} -->
<ul class="ghostkit-custom-2b5h3i"><li>test</li></ul>
<!-- /wp:list -->`,
			});

			return parsedBlocks[0]?.attributes?.ghostkit?.styles?.[
				'padding-left'
			];
		});

		await expect(padding).toBe('60');
	});

	test('saved styles look the same in the editor and on the page', async ({
		admin,
		editor,
		page,
		requestUtils,
	}) => {
		const styles = {
			'min-height': 17,
			paddingLeft: '5.5',
			'z-index': 3,
			width: 'calc(100px + 20px)',
			'border-top-width': '4 !important',
			'&::before': { height: 7 },
			custom: 'selector%20%7B%20color%3A%20rgb(1%2C%202%2C%203)%3B%20%7D',
		};
		const { id, link } = await requestUtils.createPost({
			title: 'Styles',
			status: 'publish',
			content: `<!-- wp:paragraph ${JSON.stringify({
				className: 'ghostkit-custom-Z1abc',
				ghostkit: { id: 'Z1abc', styles },
			})} -->\n<p class="ghostkit-custom-Z1abc">Styled text</p>\n<!-- /wp:paragraph -->`,
		});
		const getStyles = (element) => {
			// Without these a browser reports other values for the width, the border and the layer.
			element.style.cssText +=
				'position:relative;border-style:solid;box-sizing:border-box';
			const style = window.getComputedStyle(element);

			return {
				minHeight: style.minHeight,
				paddingLeft: style.paddingLeft,
				zIndex: style.zIndex,
				width: style.width,
				borderTopWidth: style.borderTopWidth,
				color: style.color,
				before: window.getComputedStyle(element, '::before').height,
			};
		};
		const expected = {
			minHeight: '17px',
			paddingLeft: '5.5px',
			zIndex: '3',
			width: '120px',
			borderTopWidth: '4px',
			color: 'rgb(1, 2, 3)',
			before: '7px',
		};

		await admin.editPost(id);
		expect(
			await editor.canvas
				.locator('p.ghostkit-custom-Z1abc')
				.evaluate(getStyles)
		).toEqual(expected);

		await page.goto(link);
		expect(
			await page.locator('p.ghostkit-custom-Z1abc').evaluate(getStyles)
		).toEqual(expected);
	});
});
