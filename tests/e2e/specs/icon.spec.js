import { expect, test } from '@wordpress/e2e-test-utils-playwright';

const getIcon = (comment, link) =>
	`<!-- wp:ghostkit/icon {${comment}} --><div class="wp-block-ghostkit-icon ghostkit-icon"><a href="#more"${link}</a></div><!-- /wp:ghostkit/icon -->`;
const icon =
	' class="ghostkit-icon-inner" data-ghostkit-icon="ghostkit/ghostkit">';

// Before 3.9.2 the default icon was not saved in the block comment.
const oldIcon =
	' class="ghostkit-icon-inner"><svg class="ghostkit-svg-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M16.5965 15.3206C17.0994 14.6244 17.4472 13.8088 17.5894 12.9245H21C20.8198 14.7391 20.102 16.3955 19.0082 17.7322L16.5965 15.3206Z" fill="currentColor"/><path d="M15.3206 16.5965C14.6244 17.0994 13.8088 17.4472 12.9245 17.5894V21C14.7391 20.8198 16.3955 20.102 17.7322 19.0082L15.3206 16.5965Z" fill="currentColor"/><path d="M12.0223 6.38335C14.8295 6.38335 17.1576 8.43463 17.5894 11.12H21C20.5473 6.5608 16.7006 3 12.0223 3C7.03941 3 3 7.03941 3 12.0223C3 16.7006 6.5608 20.5473 11.12 21V17.5894C8.43463 17.1576 6.38335 14.8295 6.38335 12.0223C6.38335 8.90798 8.90798 6.38335 12.0223 6.38335Z" fill="currentColor"/></svg>';

// WordPress encodes the comment when a user without `unfiltered_html` saves the post.
const contents = {
	'saved now': getIcon(
		'"url":"#more"',
		` aria-label="Q&amp;A &lt;new&gt;"${icon}`
	),
	'saved by 4.0.3': getIcon(
		'"url":"#more","ariaLabel":"Q\\u0026A \\u003cnew\\u003e"',
		` arialabel="Q&amp;A &lt;new&gt;"${icon}`
	),
	'saved by 4.0.3 without unfiltered_html': getIcon(
		'"url":"#more","ariaLabel":"Q\\u0026amp;A \\u0026lt;new\\u0026gt;"',
		icon
	),
	'saved before 3.9.2': getIcon(
		'"url":"#more","ariaLabel":"Q\\u0026A \\u003cnew\\u003e"',
		` arialabel="Q&amp;A &lt;new&gt;"${oldIcon}`
	),
};

test.describe('icon', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
	});

	test('saves the label of its link as aria-label', async ({
		admin,
		page,
	}) => {
		await admin.createNewPost();

		// Parse twice: the block has to keep its label once it is saved again.
		const labels = await page.evaluate((posts) => {
			const { getBlockContent, parse, serialize } = window.wp.blocks;
			const read = (content) => {
				const [block] = parse(content);
				const link = new DOMParser()
					.parseFromString(getBlockContent(block), 'text/html')
					.querySelector('a');

				return [
					block.isValid,
					block.attributes.ariaLabel,
					link.getAttribute('aria-label'),
				];
			};

			return Object.fromEntries(
				Object.entries(posts).map(([name, content]) => [
					name,
					[read(content), read(serialize(parse(content)))],
				])
			);
		}, contents);

		const saved = [true, 'Q&A <new>', 'Q&A <new>'];
		for (const name of Object.keys(contents)) {
			expect(labels[name], name).toEqual([saved, saved]);
		}
	});
});
