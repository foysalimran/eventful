import { registerBlockType } from '@wordpress/blocks';
import './style.scss';
import Edit from './edit';

registerBlockType( 'the-events-calendar/shortcode-block', {
	edit: Edit,
	save: () => null,
} );
