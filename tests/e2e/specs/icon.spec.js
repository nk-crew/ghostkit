import { expect, test } from '@wordpress/e2e-test-utils-playwright';

// Markup saved by Ghost Kit 4.0.3, `label` is how the link of the icon was labelled.
const getIcon = (label) =>
	`<!-- wp:ghostkit/icon {"icon":"fa-brands fa-instagram","url":"#more","ariaLabel":"Read more"} --><div class="wp-block-ghostkit-icon ghostkit-icon"><a href="#more"${label} class="ghostkit-icon-inner"><span class="fa-brands fa-instagram"></span></a></div><!-- /wp:ghostkit/icon -->`;

// Before 3.9.2 the default icon was not saved in the block comment.
const defaultIcon =
	'<svg class="ghostkit-svg-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M16.5965 15.3206C17.0994 14.6244 17.4472 13.8088 17.5894 12.9245H21C20.8198 14.7391 20.102 16.3955 19.0082 17.7322L16.5965 15.3206Z" fill="currentColor"/><path d="M15.3206 16.5965C14.6244 17.0994 13.8088 17.4472 12.9245 17.5894V21C14.7391 20.8198 16.3955 20.102 17.7322 19.0082L15.3206 16.5965Z" fill="currentColor"/><path d="M12.0223 6.38335C14.8295 6.38335 17.1576 8.43463 17.5894 11.12H21C20.5473 6.5608 16.7006 3 12.0223 3C7.03941 3 3 7.03941 3 12.0223C3 16.7006 6.5608 20.5473 11.12 21V17.5894C8.43463 17.1576 6.38335 14.8295 6.38335 12.0223C6.38335 8.90798 8.90798 6.38335 12.0223 6.38335Z" fill="currentColor"/></svg>';
const getOldIcon = (label) =>
	`<!-- wp:ghostkit/icon {"url":"#more","ariaLabel":"Read more"} --><div class="wp-block-ghostkit-icon ghostkit-icon"><a href="#more"${label} class="ghostkit-icon-inner">${defaultIcon}</a></div><!-- /wp:ghostkit/icon -->`;

test.describe('icon', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
	});

	test.afterAll(async ({ requestUtils }) => {
		await requestUtils.deleteAllPosts();
	});

	test('saves the label of its link as aria-label', async ({
		admin,
		page,
		requestUtils,
	}) => {
		const { id } = await requestUtils.createPost({
			title: 'Icon labels',
			status: 'publish',
			// WordPress removes `arialabel` when a user without `unfiltered_html` saves the post.
			content: [
				getIcon(' arialabel="Read more"'),
				getIcon(''),
				getOldIcon(' arialabel="Read more"'),
				getOldIcon(''),
			].join(''),
		});

		await admin.editPost(id);

		const getBlocks = () =>
			page.evaluate(() =>
				window.wp.data
					.select('core/block-editor')
					.getBlocks()
					.map((block) => ({
						isValid: block.isValid,
						label: new DOMParser()
							.parseFromString(
								window.wp.blocks.getBlockContent(block),
								'text/html'
							)
							.querySelector('a')
							.getAttribute('aria-label'),
					}))
			);

		await expect
			.poll(getBlocks)
			.toEqual(Array(4).fill({ isValid: true, label: 'Read more' }));
	});
});
