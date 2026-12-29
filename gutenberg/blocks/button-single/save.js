import { RichText, useBlockProps } from '@wordpress/block-editor';
import { applyFilters } from '@wordpress/hooks';
import classnames from 'classnames/dedupe';

import IconPicker from '../../components/icon-picker';
import metadata from './block.json';

const { name } = metadata;

// Elements that a button can be.
export const TAGS = ['a', 'button', 'div', 'span'];

/**
 * Block Save Class.
 *
 * @param props
 */
export default function BlockSave(props) {
	const {
		tagName,
		text,
		icon,
		iconPosition,
		hideText,
		url,
		ariaLabel,
		target,
		rel,
		size,
		focusOutlineWeight,
		focusOutlineColor,
	} = props.attributes;

	let className = classnames(
		'ghostkit-button',
		size && `ghostkit-button-${size}`,
		hideText && 'ghostkit-button-icon-only'
	);

	// focus outline
	if (focusOutlineWeight && focusOutlineColor) {
		className = classnames(className, 'ghostkit-button-with-outline');
	}

	className = applyFilters('ghostkit.blocks.className', className, {
		name,
		...props,
	});

	const result = [];

	if (!hideText) {
		result.push(
			<RichText.Content
				tagName="span"
				className="ghostkit-button-text"
				value={text}
				key="button-text"
			/>
		);
	}

	// add icon.
	if (icon) {
		result.unshift(
			<IconPicker.Render
				name={icon}
				unfiltered={props.unfilteredIcons}
				tag="span"
				className={`ghostkit-button-icon ghostkit-button-icon-${
					iconPosition === 'right' ? 'right' : 'left'
				}`}
				key="button-icon"
			/>
		);
	}

	const Tag = TAGS.includes(tagName) ? tagName : url ? 'a' : 'span';

	const blockProps = useBlockProps.save({
		className,
		...(Tag === 'a'
			? {
					href: url,
					target: target || null,
					rel: rel || null,
					'aria-label': ariaLabel || null,
				}
			: {}),
	});

	return <Tag {...blockProps}>{result}</Tag>;
}
