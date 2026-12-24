import { expect, test } from '@wordpress/e2e-test-utils-playwright';

// Opens every info window at once and prints its content on the page, like the real API does on click.
const MAPS_API = `
	window.google = { maps: {
		Map: class { setOptions() {} addListener() {} },
		LatLng: class {},
		Size: class {},
		Marker: class { addListener(name, callback) { callback(); } },
		InfoWindow: class {
			constructor({ content }) { this.content = content; }
			open() {
				const element = document.createElement('div');
				element.className = 'test-info-window';
				element.innerHTML = this.content;
				document.body.append(element);
			}
		},
	} };
`;

const TITLE = 'Tom & Jerry <Café>';

function escapeAttribute(value) {
	return value
		.replaceAll('&', '&amp;')
		.replaceAll('"', '&quot;')
		.replaceAll('<', '&lt;')
		.replaceAll('>', '&gt;');
}

test.describe('google maps', () => {
	test.beforeAll(async ({ requestUtils }) => {
		const pluginName = process.env.CORE ? 'ghost-kit-pro' : 'ghost-kit';
		await requestUtils.activatePlugin(pluginName);
		await requestUtils.rest({
			path: '/ghostkit/v1/update_google_maps_api_key',
			method: 'POST',
			data: { key: 'test-key' },
		});
	});

	test.afterAll(async ({ requestUtils }) => {
		await requestUtils.rest({
			path: '/ghostkit/v1/update_google_maps_api_key',
			method: 'POST',
			data: { key: '' },
		});
		await requestUtils.deleteAllPages();
	});

	async function openMap(
		page,
		requestUtils,
		attributes,
		markers = '',
		script = ''
	) {
		const { link } = await requestUtils.createPage({
			title: 'Google Maps',
			status: 'publish',
			content: `<!-- wp:ghostkit/google-maps --><div class="wp-block-ghostkit-google-maps ghostkit-google-maps" data-lat="40" data-lng="-74" data-zoom="10" ${attributes}>${markers}</div><!-- /wp:ghostkit/google-maps -->`,
		});

		await page.route('https://maps.googleapis.com/**', (route) =>
			route.fulfill({
				contentType: 'text/javascript',
				body: MAPS_API + script,
			})
		);
		await page.goto(link);

		return page.locator('.test-info-window');
	}

	test('info window shows the title as typed and keeps formatted text', async ({
		page,
		requestUtils,
	}) => {
		const infoWindow = await openMap(
			page,
			requestUtils,
			'',
			`<div class="ghostkit-google-maps-marker" data-title="${escapeAttribute(TITLE)}" data-lat="40" data-lng="-74"><div class="ghostkit-pro-google-maps-marker-info-window-text" style="display:none">Open <strong>daily</strong></div></div>`
		);

		await expect(infoWindow.locator('h3')).toHaveText(TITLE);
		await expect(infoWindow.locator('strong')).toHaveText('daily');
	});

	test('a script can change a marker before the map appears', async ({
		page,
		requestUtils,
	}) => {
		const infoWindow = await openMap(
			page,
			requestUtils,
			'',
			'<div class="ghostkit-google-maps-marker" data-title="Paris" data-lat="40" data-lng="-74"></div>',
			`window.GHOSTKIT.events.on(document, 'prepare.googleMaps.gkt', ({ target }) => {
				target.querySelector('.ghostkit-google-maps-marker').dataset.title = 'Paris, France';
			});`
		);

		await expect(infoWindow).toHaveText('Paris, France');
	});

	test('info window text comes from the marker content only', async ({
		page,
		requestUtils,
	}) => {
		const infoWindow = await openMap(
			page,
			requestUtils,
			'',
			'<div class="ghostkit-google-maps-marker" data-title="Paris" data-info-window-text="Other text" data-lat="40" data-lng="-74"></div>'
		);

		await expect(infoWindow).toHaveText('Paris');
	});

	test('a map with markers in its attribute shows their titles', async ({
		page,
		requestUtils,
	}) => {
		const markers = JSON.stringify([
			{ title: TITLE, lat: 40, lng: -74, infoWindowText: 'Other text' },
		]);
		const infoWindow = await openMap(
			page,
			requestUtils,
			`data-markers="${escapeAttribute(markers)}"`
		);

		await expect(infoWindow).toHaveText(TITLE);
	});
});
