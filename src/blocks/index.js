/**
 * Editor side of the blocks. They are registered on the server from
 * viloki-compare/blocks/<name>/block.json and rendered by PHP, so only the editor previews
 * are defined here and nothing is saved.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { Placeholder } from '@wordpress/components';
import { CompareIcon } from '../frontend/icons';

const i18n = window.viloki_compare_blocks || {};

registerBlockType( 'viloki/compare-button', {
	edit: () => (
		<div { ...useBlockProps() } title={ i18n.button_help }>
			<span className="viloki-compare-block-button">
				<CompareIcon width="1em" height="1em" />
			</span>
		</div>
	),
	save: () => null,
} );

registerBlockType( 'viloki/compare', {
	edit: () => (
		<div { ...useBlockProps() }>
			<Placeholder
				icon="update"
				label={ i18n.table_label }
				instructions={ i18n.table_help }
			/>
		</div>
	),
	save: () => null,
} );

registerBlockType( 'viloki/compare-counter', {
	edit: () => (
		<div { ...useBlockProps() } title={ i18n.counter_help }>
			<span className="viloki-compare-block-counter">
				<CompareIcon width="1em" height="1em" />
				<span className="viloki-compare-block-count">3</span>
			</span>
		</div>
	),
	save: () => null,
} );
