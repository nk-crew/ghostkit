import { expect, test } from '@wordpress/e2e-test-utils-playwright';

const TEST_GIST_URL = 'https://gist.github.com/fake-user/fake-gist';
const TEST_GIST_FILE = 'example.php';
const TEST_GIST_CAPTION =
	'Example <a href="/docs/">gist</a> <a href="#notes">caption</a>';
const TEST_GIST_STYLESHEET_PATH = '/ghostkit-test-gist.css';

function trackRuntimeErrors(page) {
	const errors = [];

	page.on('console', (msg) => {
		if (msg.type() === 'error') {
			errors.push(msg.text());
		}
	});

	page.on('pageerror', (error) => {
		errors.push(error.message);
	});

	return errors;
}

async function mockGistResponses(target, stylesheetUrl) {
	const stats = {
		jsonRequests: 0,
		cssRequests: 0,
	};

	await target.route('**/fake-gist.json*', async (route) => {
		stats.jsonRequests += 1;

		const callbackName =
			new URL(route.request().url()).searchParams.get('callback') ||
			'__gist_simple_jsonp__cb_1';

		const payload = {
			div: `
				<div class="gist">
					<div class="gist-file">
						<div class="gist-data">
							<table class="highlight"><tbody>
								<tr>
									<td class="js-line-number" data-line-number="1">1</td>
									<td class="js-file-line">echo 'Ghost Kit';</td>
								</tr>
							</tbody></table>
						</div>
						<div class="gist-meta"><a href="#">view raw</a></div>
					</div>
				</div>
			`.trim(),
			stylesheet: stylesheetUrl,
		};

		await route.fulfill({
			status: 200,
			contentType: 'application/javascript',
			body: `${callbackName}(${JSON.stringify(payload)});`,
		});
	});

	await target.route(`**${TEST_GIST_STYLESHEET_PATH}`, async (route) => {
		stats.cssRequests += 1;

		await route.fulfill({
			status: 200,
			contentType: 'text/css',
			body: '.gist { border: 0; } .gist-file { border: 1px solid #ddd; }',
		});
	});

	return stats;
}

/**
 * Publishes the post and opens its frontend.
 *
 * `onPageReady` runs against the new page *before* it navigates. That ordering
 * is the whole point: Playwright does not buffer `console` or `pageerror` for
 * listeners attached later, and `goto` resolves on `load`, which already waited
 * for the async plugin scripts to execute. A listener attached after this
 * function returned could never see an error thrown during script evaluation --
 * which is exactly the error these specs exist to catch.
 *
 * @param {Object}   page        Playwright page holding the editor.
 * @param {Object}   editor      Block editor utils.
 * @param {Function} onPageReady Called with the frontend page before it loads.
 * @return {Object} The frontend page.
 */
async function publishAndGetFrontendPage(page, editor, onPageReady) {
	await editor.publishPost();

	const viewPageButton = page
		.locator('.components-button', {
			hasText: 'View Page',
		})
		.first();

	const href = await viewPageButton.getAttribute('href');

	if (href) {
		const frontendPage = await page.context().newPage();
		onPageReady?.(frontendPage);
		// No `waitForLoadState('domcontentloaded')` after this: `goto` resolves
		// on `load`, which is strictly later, so the wait was a no-op.
		await frontendPage.goto(href);
		return frontendPage;
	}

	const popupPromise = page.waitForEvent('popup', { timeout: 3000 });
	await viewPageButton.click();
	const popupPage = await popupPromise;
	onPageReady?.(popupPage);
	await popupPage.waitForLoadState('domcontentloaded');

	return popupPage;
}

test.describe('gist block', () => {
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

	test('gist block renders without load-css errors in editor', async ({
		page,
		admin,
		editor,
	}) => {
		const runtimeErrors = trackRuntimeErrors(page);

		await admin.createNewPost({
			title: 'Ghost Kit Gist editor coverage',
			showWelcomeGuide: false,
		});

		const stylesheetUrl = new URL(
			TEST_GIST_STYLESHEET_PATH,
			page.url()
		).toString();

		const mockStats = await mockGistResponses(
			page.context(),
			stylesheetUrl
		);

		await editor.insertBlock({
			name: 'ghostkit/gist',
			attributes: {
				url: TEST_GIST_URL,
				file: TEST_GIST_FILE,
				caption: TEST_GIST_CAPTION,
			},
		});

		await expect(
			editor.canvas.locator('.ghostkit-gist').first()
		).toBeVisible();
		// `expect.poll`, not `expect`: `mockStats` is a plain object the route
		// handlers mutate, so a bare `expect` reads it once with no retry. That
		// is why a flat 1s sleep used to sit above this -- polling ends as soon
		// as the mock has fired instead.
		await expect.poll(() => mockStats.jsonRequests).toBeGreaterThan(0);
		await expect.poll(() => mockStats.cssRequests).toBeGreaterThan(0);

		const relevantErrors = runtimeErrors.filter(
			(message) =>
				message.includes('querySelector') ||
				message.includes('load-css') ||
				message.includes('gist-simple')
		);

		await expect(relevantErrors).toEqual([]);
		await expect(
			editor.canvas.locator('.gist-simple-caption a[href="/docs/"]')
		).toHaveText('gist');
		await expect(
			editor.canvas.locator('.gist-simple-caption a[href="#notes"]')
		).toHaveText('caption');
	});

	test('gist block renders without load-css errors on frontend', async ({
		page,
		admin,
		editor,
	}) => {
		await admin.createNewPost({
			title: 'Ghost Kit Gist frontend coverage',
			postType: 'page',
			showWelcomeGuide: false,
		});

		const stylesheetUrl = new URL(
			TEST_GIST_STYLESHEET_PATH,
			page.url()
		).toString();

		const mockStats = await mockGistResponses(
			page.context(),
			stylesheetUrl
		);

		await editor.insertBlock({
			name: 'ghostkit/gist',
			attributes: {
				url: TEST_GIST_URL,
				file: TEST_GIST_FILE,
				caption: TEST_GIST_CAPTION,
			},
		});

		// Attached through the callback so the listeners exist before the page
		// navigates. Attaching them to the returned page, as this did, meant the
		// script had already run and any error was long gone -- `runtimeErrors`
		// was always empty and the assertion below could not fail.
		let runtimeErrors = [];
		const frontendPage = await publishAndGetFrontendPage(
			page,
			editor,
			(frontend) => {
				runtimeErrors = trackRuntimeErrors(frontend);
			}
		);

		await expect(
			frontendPage.locator('.ghostkit-gist').first()
		).toBeVisible();
		// `expect.poll`, not `expect`: `mockStats` is a plain object the route
		// handlers mutate, so a bare `expect` reads it once with no retry. That
		// is why a flat 1s sleep used to sit above this -- polling ends as soon
		// as the mock has fired instead.
		await expect.poll(() => mockStats.jsonRequests).toBeGreaterThan(0);
		await expect.poll(() => mockStats.cssRequests).toBeGreaterThan(0);

		const relevantErrors = runtimeErrors.filter(
			(message) =>
				message.includes('querySelector') ||
				message.includes('load-css') ||
				message.includes('gist-simple')
		);

		await expect(relevantErrors).toEqual([]);
	});

	test('gist caption keeps formatting, links and images', async ({
		page,
		requestUtils,
	}) => {
		const caption =
			'<strong class="lead">Read</strong> <a href="https://example.org/">more</a> <button>now</button> <img src="/cat.png" alt="Cat" width="10"><p style="color: red"><q>One</q></p><ol start="3" type="a"><li>Two</li></ol>'
				.replaceAll('"', '&quot;')
				.replaceAll('<', '&lt;')
				.replaceAll('>', '&gt;');
		const { link } = await requestUtils.createPage({
			title: 'Ghost Kit Gist caption',
			status: 'publish',
			content: `<!-- wp:ghostkit/gist -->
<div class="wp-block-ghostkit-gist ghostkit-gist" data-url="${TEST_GIST_URL}?tab=1#file" data-file="a &amp; b.php" data-caption="${caption}" data-show-footer="true" data-show-line-numbers="true"></div>
<!-- /wp:ghostkit/gist -->`,
		});
		let file;

		await mockGistResponses(
			page,
			new URL(TEST_GIST_STYLESHEET_PATH, link).toString()
		);
		page.on('request', (request) => {
			if (request.url().includes('fake-gist.json')) {
				file = new URL(request.url()).searchParams.get('file');
			}
		});
		await page.goto(link);

		const row = page.locator('.gist-simple-caption');

		await expect(row).toHaveText('Read more now OneTwo');
		await expect(row.locator('p > q')).toHaveCSS('color', 'rgb(255, 0, 0)');
		await expect(row.locator('ol[start="3"][type="a"] > li')).toHaveText(
			'Two'
		);
		await expect(row.locator('strong.lead')).toHaveText('Read');
		await expect(row.getByRole('link')).toHaveAttribute(
			'href',
			'https://example.org/'
		);
		await expect(row.getByAltText('Cat')).toHaveAttribute('width', '10');
		await expect(row.locator('button')).toHaveCount(0);
		expect(file).toBe('a & b.php');
	});
});
