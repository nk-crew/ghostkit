import { useBlockProps } from '@wordpress/block-editor';
import { applyFilters } from '@wordpress/hooks';
import classnames from 'classnames/dedupe';

import sanitizeIconHtml from '../../components/icon-picker/sanitize-icon-html';
import { maybeDecode } from '../../utils/encode-decode';
import metadata from './block.json';

const { name } = metadata;

/**
 * Block Save Class.
 *
 * @param props
 */
export default function BlockSave(props) {
	const { svg, flipVertical, flipHorizontal } = props.attributes;

	let className = classnames('ghostkit-shape-divider', {
		'ghostkit-shape-divider-flip-vertical': flipVertical,
		'ghostkit-shape-divider-flip-horizontal': flipHorizontal,
	});

	className = applyFilters('ghostkit.blocks.className', className, {
		name,
		...props,
	});

	const shape = maybeDecode(svg);
	const blockProps = useBlockProps.save({
		className,
		dangerouslySetInnerHTML: {
			__html:
				shape && !props.unfilteredIcons
					? sanitizeIconHtml(shape)
					: shape,
		},
	});

	return <div {...blockProps} />;
}
