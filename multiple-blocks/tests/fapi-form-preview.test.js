import React from 'react';
import { act, create } from 'react-test-renderer';

jest.mock(
	'@wordpress/i18n',
	() => ( {
		__: ( text ) => text,
		sprintf: jest.requireActual( 'util' ).format,
	} ),
	{ virtual: true }
);
jest.mock( '@wordpress/components', () => ( { SelectControl: 'select' } ), {
	virtual: true,
} );
jest.mock(
	'@wordpress/block-editor',
	() => ( { InspectorControls: 'aside', useBlockProps: () => ( {} ) } ),
	{ virtual: true }
);
jest.mock(
	'@wordpress/api-fetch',
	() =>
		( { path } ) =>
			Promise.resolve(
				path.endsWith( '/list-users' )
					? '[]'
					: [ { value: 'course', label: 'Členský kurz' } ]
			),
	{ virtual: true }
);

test( 'shows the selected form name in the block preview', async () => {
	global.wp = { element: React };
	const Edit =
		require( '../includes/block-editor/blocks/fapi-form-block/edit' ).default;
	const setAttributes = jest.fn();
	const block = ( path ) => (
		<Edit attributes={ { path } } setAttributes={ setAttributes } />
	);

	let editor;
	await act( async () => {
		editor = create( block( '' ) );
	} );
	expect( editor.toJSON().children ).toContain(
		'<<< Vyberte prodejní formulář z bočního menu >>>'
	);

	act( () => editor.update( block( 'course' ) ) );
	expect( editor.toJSON().children ).toContain(
		'<<< Zde bude prodejní formulář "Členský kurz" >>>'
	);
	act( () => editor.unmount() );
} );
