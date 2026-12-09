import { __ } from '@wordpress/i18n';

import getIcon from '../../utils/get-icon';
import metadata from './block.json';
import deprecated from './deprecated';
import edit from './edit';
import save from './save';
import transforms, { hasNativeIcon } from './transforms';

const { name } = metadata;

export { metadata, name };

export const settings = {
	get description() {
		return hasNativeIcon()
			? __(
					'Deprecated. Use the WordPress Icon block for new content.',
					'ghostkit'
				)
			: __('Insert SVG icons', 'ghostkit');
	},
	icon: getIcon('block-icon', true),
	ghostkit: {
		previewUrl: 'https://www.ghostkit.io/docs/settings/icons/',
		customStylesCallback(attributes) {
			const {
				justify,
				width,
				color,
				backgroundColor,
				backgroundGradient,
			} = attributes;
			const styles = {
				'--gkt-icon__color': color || undefined,
				'--gkt-icon__background':
					backgroundColor || backgroundGradient || undefined,
				'--gkt-icon__width': undefined,
				'--gkt-icon__justify': undefined,
			};

			if (justify === 'start') {
				styles['--gkt-icon__justify'] = 'flex-start';
			} else if (justify === 'end') {
				styles['--gkt-icon__justify'] = 'flex-end';
			}

			if (typeof width !== 'undefined' && width !== '') {
				styles['--gkt-icon__width'] = width;
			}

			return styles;
		},
	},
	edit,
	save,
	deprecated,
	transforms,
};
