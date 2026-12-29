/**
 * Number of products in the list, for the "Compare counter" block.
 */
import { useCompare } from './store';

export default function CompareCounter() {
	const { loaded, items } = useCompare();
	return loaded ? (
		<span className="viloki-compare-count">{ items.length }</span>
	) : null;
}
