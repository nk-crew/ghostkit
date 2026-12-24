/**
 * Block Google Maps
 */
import { escapeText, InitGoogleMaps } from './gmaps-api';

const {
	GHOSTKIT: { events, googleMapsAPIKey },
} = window;

/**
 * Text of an HTML string, escaped for the info window. Line breaks become spaces.
 *
 * @param {string} html - HTML string.
 *
 * @return {string} - text without tags.
 */
function htmlToText(html) {
	const { body } = new window.DOMParser().parseFromString(
		String(html ?? '').replace(/<br\b/gi, ' <br'),
		'text/html'
	);

	return escapeText(body.textContent);
}

/**
 * Prepare Google Maps.
 */
events.on(document, 'init.blocks.gkt', () => {
	if (!googleMapsAPIKey) {
		return;
	}

	document
		.querySelectorAll(
			'.ghostkit-google-maps:not(.ghostkit-google-maps-ready)'
		)
		.forEach(($this) => {
			$this.classList.add('ghostkit-google-maps-ready');

			let styles = '';
			let markers = '';

			try {
				styles = JSON.parse($this.getAttribute('data-styles'));
			} catch (_evt) {}

			const $markers = $this.querySelectorAll(
				'.ghostkit-google-maps-marker'
			);
			if ($markers.length) {
				markers = [];

				$markers.forEach(($marker) => {
					const $infoWindow = $marker.querySelector(
						':scope .ghostkit-pro-google-maps-marker-info-window-text'
					);

					markers.push({
						...$marker.dataset,
						infoWindowText: $infoWindow?.innerHTML,
					});
				});

				// old way.
			} else if ($this.getAttribute('data-markers')) {
				try {
					markers = JSON.parse(
						$this.getAttribute('data-markers')
					).map((marker) => ({
						...marker,
						infoWindowText: htmlToText(marker.infoWindowText),
					}));
				} catch (_evt) {}
			}

			InitGoogleMaps($this, {
				styles,
				markers,
				center: {
					lat: parseFloat($this.getAttribute('data-lat')),
					lng: parseFloat($this.getAttribute('data-lng')),
				},
				zoom: parseInt($this.getAttribute('data-zoom'), 10),
				zoomControl:
					$this.getAttribute('data-show-zoom-buttons') === 'true',
				zoomControlOpt: {
					style: 'DEFAULT',
					position: 'RIGHT_BOTTOM',
				},
				mapTypeControl:
					$this.getAttribute('data-show-map-type-buttons') === 'true',
				streetViewControl:
					$this.getAttribute('data-show-street-view-button') ===
					'true',
				fullscreenControl:
					$this.getAttribute('data-show-fullscreen-button') ===
					'true',
				scrollwheel:
					$this.getAttribute('data-option-scroll-wheel') === 'true',
				draggable:
					$this.getAttribute('data-option-draggable') === 'true',
			});
		});
});
