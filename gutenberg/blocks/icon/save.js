import classnames from 'classnames/dedupe';

import IconPicker from '../../components/icon-picker';
import metadata from './block.json';

const { name } = metadata;

import { useBlockProps } from '@wordpress/block-editor';
import { applyFilters } from '@wordpress/hooks';

/**
 * Block Save Class.
 *
 * @param props
 */
export default function BlockSave(props) {
	const { attributes, labelAttribute, unfilteredIcons } = props;
	const { flipV, flipH } = attributes;

	let className = classnames('ghostkit-icon', {
		'ghostkit-icon-flip-vertical': flipV,
		'ghostkit-icon-flip-horizontal': flipH,
	});

	className = applyFilters('ghostkit.blocks.className', className, {
		...{ name },
		...props,
	});

	const blockProps = useBlockProps.save({ className });

	return (
		<div {...blockProps}>
			<Icon
				attributes={attributes}
				labelAttribute={labelAttribute}
				unfiltered={unfilteredIcons}
			/>
		</div>
	);
}

function Icon({ attributes, labelAttribute = 'aria-label', unfiltered }) {
	const { icon, url, target, ariaLabel, rel } = attributes;

	const tag = url ? 'a' : 'div';
	const attrs = {};

	if (tag === 'a') {
		attrs.href = url;
		attrs.target = target || null;
		attrs.rel = rel || null;
		attrs[labelAttribute] = ariaLabel || null;
	}

	return (
		<IconPicker.Render
			{...attrs}
			name={icon}
			unfiltered={unfiltered}
			tag={tag}
			className="ghostkit-icon-inner"
		/>
	);
}
