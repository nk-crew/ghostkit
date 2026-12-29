import { decodeEntities } from '@wordpress/html-entities';

import legacyIconDefaults from '../../utils/legacy-icon-defaults';
import metadata from './block.json';
import save from './save';

// v4.0.3, the label of the link was kept in the block comment and saved in an attribute browsers do not know.
const labelInComment = {
	...metadata,
	attributes: { ...metadata.attributes, ariaLabel: { type: 'string' } },
};
const saveUnknownLabel = (props) =>
	save({ ...props, labelAttribute: 'arialabel', unfilteredIcons: true });

export default [
	// v4.0.3, icon markup was saved as entered.
	legacyIconDefaults(metadata, save),
	{ ...labelInComment, save: saveUnknownLabel },
	// The same post saved by a user without `unfiltered_html`: WordPress removed the attribute
	// and encoded the label in the comment. The markup is valid, so only the comment tells it.
	{
		...labelInComment,
		save: (props) =>
			save({
				...props,
				attributes: { ...props.attributes, ariaLabel: undefined },
				unfilteredIcons: true,
			}),
		isEligible: ({ ariaLabel }) => !!ariaLabel,
		migrate: (attributes) => ({
			...attributes,
			ariaLabel: decodeEntities(attributes.ariaLabel),
		}),
	},
	// v3.9.2
	legacyIconDefaults(labelInComment, saveUnknownLabel, {
		icon: '%3Csvg%20class%3D%22ghostkit-svg-icon%22%20width%3D%2224%22%20height%3D%2224%22%20viewBox%3D%220%200%2024%2024%22%20fill%3D%22none%22%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%3E%3Cpath%20d%3D%22M16.5965%2015.3206C17.0994%2014.6244%2017.4472%2013.8088%2017.5894%2012.9245H21C20.8198%2014.7391%2020.102%2016.3955%2019.0082%2017.7322L16.5965%2015.3206Z%22%20fill%3D%22currentColor%22%2F%3E%3Cpath%20d%3D%22M15.3206%2016.5965C14.6244%2017.0994%2013.8088%2017.4472%2012.9245%2017.5894V21C14.7391%2020.8198%2016.3955%2020.102%2017.7322%2019.0082L15.3206%2016.5965Z%22%20fill%3D%22currentColor%22%2F%3E%3Cpath%20d%3D%22M12.0223%206.38335C14.8295%206.38335%2017.1576%208.43463%2017.5894%2011.12H21C20.5473%206.5608%2016.7006%203%2012.0223%203C7.03941%203%203%207.03941%203%2012.0223C3%2016.7006%206.5608%2020.5473%2011.12%2021V17.5894C8.43463%2017.1576%206.38335%2014.8295%206.38335%2012.0223C6.38335%208.90798%208.90798%206.38335%2012.0223%206.38335Z%22%20fill%3D%22currentColor%22%2F%3E%3C%2Fsvg%3E',
	}),
];
