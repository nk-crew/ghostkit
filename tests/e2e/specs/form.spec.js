import { expect, test } from '@wordpress/e2e-test-utils-playwright';

const RECAPTCHA_ROUTE = '/ghostkit/v1/update_google_recaptcha_keys';

test.describe('form', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
	});

	test('shows the message about a wrong value as text', async ({
		page,
		requestUtils,
	}) => {
		const { link } = await requestUtils.createPost({
			title: 'Form with a wrong value',
			status: 'publish',
			content:
				'<!-- wp:ghostkit/form {"mailAllow":false} --><!-- wp:ghostkit/form-field-email {"slug":"field_email","label":"Email"} /--><!-- wp:html --><button>Send</button><!-- /wp:html --><!-- /wp:ghostkit/form -->',
		});
		const value = '<b>name</b>';

		await page.goto(link);
		await expect(page.locator('.ghostkit-form-ready')).toBeVisible();
		await page.getByRole('textbox', { name: /^Email/ }).fill(value);
		await page.getByRole('button', { name: 'Send' }).click();

		const error = page.locator('.ghostkit-form-field-error');

		await expect(error).toContainText(value);
		await expect(error.locator('b')).toHaveCount(0);
	});

	test.describe('on a page from an old cache', () => {
		let link;

		test.beforeAll(async ({ requestUtils }) => {
			({ link } = await requestUtils.createPost({
				title: 'Form',
				status: 'publish',
				content:
					'<!-- wp:ghostkit/form {"mailAllow":false} --><!-- wp:ghostkit/form-field-email {"slug":"field_email","label":"Email","required":true} /--><!-- wp:html --><button>Send</button><!-- /wp:html --><!-- /wp:ghostkit/form -->',
			}));
		});

		async function fillCachedForm(page) {
			await page.goto(link);
			await page
				.locator('input[name^="__gkt_form_"]')
				.evaluate((field) => {
					field.value = 'expired';
				});
			await page
				.getByRole('textbox', { name: /^Email/ })
				.fill('visitor@example.org');
		}

		for (const user of ['visitor', 'administrator']) {
			test(`sends the form of the ${user}`, async ({ browser, page }) => {
				const isVisitor = user === 'visitor';
				const userPage = isVisitor
					? await browser.newPage({ storageState: undefined })
					: page;

				await fillCachedForm(userPage);
				await userPage.getByRole('button', { name: 'Send' }).click();
				await expect(
					userPage.locator('.ghostkit-alert-form-success')
				).toBeVisible();
				await expect(userPage.locator('#wpadminbar')).toHaveCount(
					isVisitor ? 0 : 1
				);
				await userPage.close();
			});
		}

		test('keeps the fields when the form cannot be sent', async ({
			page,
		}) => {
			const email = page.getByRole('textbox', { name: /^Email/ });
			const send = page.getByRole('button', { name: 'Send' });

			await fillCachedForm(page);
			await page.route(link, (route) => route.abort());
			await send.click();
			await expect(page.getByRole('alert')).toHaveText(
				'Could not send the form. Check your connection and try again.'
			);
			await expect(email).toHaveValue('visitor@example.org');

			await page.unroute(link);
			await send.click();
			await expect(
				page.locator('.ghostkit-alert-form-success')
			).toBeVisible();
		});
	});

	test('sends a form with a block inside that prints another form ID', async ({
		page,
		requestUtils,
	}) => {
		const { link } = await requestUtils.createPost({
			title: 'Form',
			status: 'publish',
			content:
				'<!-- wp:ghostkit/form {"mailAllow":false} --><!-- wp:html --><input type="hidden" name="ghostkit_form_id" value="gkt_form_other" /><!-- /wp:html --><!-- wp:ghostkit/form-field-email {"slug":"field_email","label":"Email","required":true} /--><!-- wp:html --><button>Send</button><!-- /wp:html --><!-- /wp:ghostkit/form -->',
		});

		await page.goto(link);
		await page
			.getByRole('textbox', { name: /^Email/ })
			.fill('visitor@example.org');
		await page.getByRole('button', { name: 'Send' }).click();
		await expect(
			page.locator('.ghostkit-alert-form-success')
		).toBeVisible();
	});

	test.describe('reCAPTCHA settings', () => {
		let editorUser;

		test.beforeAll(async ({ requestUtils }) => {
			await requestUtils.rest({
				path: RECAPTCHA_ROUTE,
				method: 'POST',
				data: { site_key: 'site-key', secret_key: 'secret-key' },
			});
			editorUser = await requestUtils.createUser({
				username: 'form-editor',
				email: 'form-editor@example.org',
				password: 'form-editor-password',
				roles: ['editor'],
			});
		});

		test.afterAll(async ({ requestUtils }) => {
			await requestUtils.rest({
				path: RECAPTCHA_ROUTE,
				method: 'POST',
				data: { site_key: '', secret_key: '' },
			});
			await requestUtils.rest({
				path: `/wp/v2/users/${editorUser.id}`,
				method: 'DELETE',
				params: { force: true, reassign: 1 },
			});
		});

		// The confirmation settings render together with the reCAPTCHA ones.
		async function openFormSettings({ admin, editor, page }) {
			await admin.createNewPost({ showWelcomeGuide: false });
			await editor.insertBlock({ name: 'ghostkit/form' });
			await editor.openDocumentSettingsSidebar();
			await expect(
				page.getByRole('button', { name: 'Confirmation' })
			).toBeVisible();

			return page.getByRole('button', { name: 'Google reCAPTCHA' });
		}

		test('an administrator edits the saved keys', async ({
			admin,
			editor,
			page,
		}) => {
			const panel = await openFormSettings({ admin, editor, page });

			await panel.click();
			await expect(page.getByLabel('Site Key')).toHaveValue('site-key');
			await expect(page.getByLabel('Secret Key')).toHaveValue(
				'secret-key'
			);
		});

		test('an editor does not see them', async ({ browser, baseURL }) => {
			const context = await browser.newContext({
				baseURL,
				storageState: undefined,
			});
			const page = await context.newPage();

			await page.goto('/wp-login.php');
			await page
				.getByLabel('Username or Email Address')
				.fill('form-editor');
			await page
				.getByLabel('Password', { exact: true })
				.fill('form-editor-password');
			await page.getByRole('button', { name: 'Log In' }).click();
			await page.goto('/wp-admin/post-new.php');
			await page.waitForFunction(
				() =>
					window.GHOSTKIT &&
					window.wp?.data
						?.select('core/editor')
						?.__unstableIsEditorReady()
			);

			const canUser = await page.evaluate(async () => {
				const { dispatch, resolveSelect } = window.wp.data;
				const block = window.wp.blocks.createBlock('ghostkit/form');

				dispatch('core/preferences').set(
					'core/edit-post',
					'welcomeGuide',
					false
				);
				await dispatch('core/block-editor').insertBlock(block);
				await dispatch('core/block-editor').selectBlock(block.clientId);
				await dispatch('core/edit-post').openGeneralSidebar(
					'edit-post/block'
				);

				return resolveSelect('core').canUser('create', 'settings');
			});

			expect(canUser).toBe(false);
			expect(
				await page.evaluate(
					() => window.GHOSTKIT.googleReCaptchaAPISecretKey
				)
			).toBe('');
			await expect(
				page.getByRole('button', { name: 'Confirmation' })
			).toBeVisible();
			await expect(
				page.getByRole('button', { name: 'Google reCAPTCHA' })
			).toHaveCount(0);
			await context.close();
		});
	});
});
