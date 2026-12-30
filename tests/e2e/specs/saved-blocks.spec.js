import { readFileSync } from 'node:fs';
import path from 'node:path';

import { expect, test } from '@wordpress/e2e-test-utils-playwright';

// Every block as Ghost Kit 4.0.3 saved it. Posts on sites have this markup, so leave it as it is:
// a changed `save` needs a block deprecation, and a new block needs its markup added here.
const SAVED = readFileSync(
	path.join(__dirname, '../fixtures/saved-blocks-4.0.3.html'),
	'utf8'
).trim();

test.describe('saved blocks', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
	});

	test('markup of every block opens without recovery', async ({
		admin,
		page,
	}) => {
		await admin.createNewPost();

		const { invalid, names, registered, saved } = await page.evaluate(
			(content) => {
				const { getBlockTypes, parse, serialize } = window.wp.blocks;
				const flat = (blocks) =>
					blocks.flatMap((block) => [
						block,
						...flat(block.innerBlocks),
					]);
				const blocks = parse(content);

				return {
					invalid: flat(blocks)
						.filter((block) => !block.isValid)
						.map((block) => block.originalContent),
					names: flat(blocks).map((block) => block.name),
					registered: getBlockTypes()
						.map(({ name }) => name)
						.filter((name) => name.startsWith('ghostkit/')),
					saved: serialize(blocks),
				};
			},
			SAVED
		);

		expect(invalid).toEqual([]);
		expect(names).not.toContain('core/missing');

		// Pro adds its own blocks.
		if (!process.env.CORE) {
			expect(names).toEqual(expect.arrayContaining(registered));
			// The label of the icon link moved from the comment and `arialabel` to `aria-label` after 4.0.3.
			expect(saved).toBe(
				SAVED.replace(
					/(<!-- wp:ghostkit\/icon .*),"ariaLabel":"[^"]*"(.*\n.*) arialabel=/,
					'$1$2 aria-label='
					// A shape is saved as the browser writes it.
				).replace(
					/(<div class="[^"]*ghostkit-shape-divider.*<path [^>]*)\/>/,
					'$1></path>'
				)
			);
		}
	});

	test('blocks print no elements from values that should be text', async ({
		admin,
		page,
	}) => {
		await admin.createNewPost();

		const { elements, text } = await page.evaluate(() => {
			const { createBlock, serialize, switchToBlockType } =
				window.wp.blocks;
			const read = (blocks) =>
				new DOMParser().parseFromString(serialize(blocks), 'text/html');
			const video = { type: 'video', props: { children: ['Text'] } };
			const getBlocks = (value) => [
				createBlock('ghostkit/tabs-v2', {
					tabsData: [{ slug: 'a', title: value }],
				}),
				createBlock('ghostkit/google-maps', {
					markers: [{ infoWindowText: value }],
				}),
			];

			return {
				elements: read([
					...getBlocks([video]),
					...getBlocks(video),
					createBlock('ghostkit/countdown', { units: [video] }),
					createBlock('ghostkit/button-single', { tagName: 'video' }),
					createBlock('ghostkit/accordion-item', {
						titleTag: 'video',
					}),
					...switchToBlockType(
						createBlock(
							'ghostkit/tabs-v2',
							{ tabsData: [{ slug: 'a', title: [video] }] },
							[createBlock('ghostkit/tabs-tab-v2')]
						),
						'ghostkit/accordion'
					),
				]).querySelectorAll('video').length,
				text: read(getBlocks('<em>Text</em>')).querySelectorAll('em')
					.length,
			};
		});

		expect(elements).toBe(0);
		expect(text).toBe(2);
	});

	test('shapes and background images keep only their own elements', async ({
		admin,
		page,
	}) => {
		await admin.createNewPost();

		const { elements, shape, images } = await page.evaluate(() => {
			const { createBlock, serialize } = window.wp.blocks;
			const read = (value) => {
				const image = {
					awb_type: 'image',
					awb_image: 1,
					awb_imageTag: encodeURIComponent(value),
				};

				return new DOMParser().parseFromString(
					serialize([
						createBlock('ghostkit/shape-divider', {
							svg: encodeURIComponent(value),
						}),
						createBlock('ghostkit/grid', image),
						createBlock('ghostkit/grid-column', image),
					]),
					'text/html'
				);
			};

			return {
				elements: read(
					'<video src="/a.mp4" onplay="play()"></video><svg onclick="open()"></svg>'
				).querySelectorAll('video, [onclick]').length,
				shape: read(
					'<svg viewBox="0 0 9 9"><path d="M0 0h9"/></svg>'
				).querySelectorAll('svg[viewBox] > path').length,
				images: read(
					'<div style="background-image: url(&quot;/a.png&quot;);"></div><img src="/a.jpg" srcset="/a.jpg 9w" alt="A &amp; B">'
				).querySelectorAll(
					'[style*="/a.png"] + img[srcset="/a.jpg 9w"][alt="A & B"]'
				).length,
			};
		});

		expect(elements).toBe(0);
		expect(shape).toBe(3);
		expect(images).toBe(3);
	});
});
