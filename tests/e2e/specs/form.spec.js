import { expect, test } from '@wordpress/e2e-test-utils-playwright';

const RECAPTCHA_ROUTE = '/ghostkit/v1/update_google_recaptcha_keys';

test.describe('form', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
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
				() => window.wp?.data && window.GHOSTKIT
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
