import { expect, test } from '@wordpress/e2e-test-utils-playwright';

test('a background image asks for its size and attributes as they are', async ({
	admin,
	page,
	requestUtils,
}) => {
	await requestUtils.activatePlugin(
		process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit'
	);
	await admin.createNewPost({ showWelcomeGuide: false });

	const request = page.waitForRequest(/get_attachment_image/);
	await page.evaluate(() => {
		window.wp.data.select('ghostkit/base/images').getImageTagData({
			id: 1,
			size: 'wide & tall=1',
			attr: { class: 'jarallax-img' },
		});
	});
	const { searchParams } = new URL((await request).url());

	expect(searchParams.get('size')).toBe('wide & tall=1');
	expect(searchParams.get('attr[class]')).toBe('jarallax-img');
	expect([...searchParams.keys()].join()).not.toContain('tall');
});
