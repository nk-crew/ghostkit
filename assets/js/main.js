import rafSchd from 'raf-schd';
import { throttle } from 'throttle-debounce';

const { GHOSTKIT } = window;
const { events } = GHOSTKIT;

events.trigger(document, 'init.gkt');

const initBlocksThrottled = throttle(
	200,
	rafSchd(() => {
		events.trigger(document, 'init.blocks.gkt');
	})
);

function hasElements(records) {
	return records.some(({ addedNodes, removedNodes }) =>
		[...addedNodes, ...removedNodes].some(
			({ nodeType }) => nodeType === window.Node.ELEMENT_NODE
		)
	);
}

// Init blocks.
new window.MutationObserver((records) => {
	// Changed text, such as a countdown tick, cannot bring a new block.
	// While the page loads any change counts, as block scripts may start listening after it.
	if (document.readyState !== 'complete' || hasElements(records)) {
		initBlocksThrottled();
	}
}).observe(document.documentElement, {
	childList: true,
	subtree: true,
});

// A script that optimization plugins delay may start listening after the last added element.
document.addEventListener(
	'load',
	({ target }) => {
		if (
			document.readyState === 'complete' &&
			target.nodeName === 'SCRIPT'
		) {
			initBlocksThrottled();
		}
	},
	true
);
