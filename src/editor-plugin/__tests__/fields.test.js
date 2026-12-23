import { WEBMENTION_FIELDS, getFieldValue, setFieldValue } from '../fields';
import entityFields from '../../../assets/js/entity-fields';

it( 'keeps both Quick Edit toggles and unrelated meta across consecutive edits', () => {
	let item = { meta: { unrelated: 'keep' } };
	for ( const id of [ 'webmention_receive', 'webmention_send' ] ) {
		const field = entityFields[ id ];
		expect( field.getValue( { item } ) ).toBe( true );
		item = { ...item, ...field.setValue( { item, value: false } ) };
	}
	expect( entityFields.webmention_receive.getValue( { item } ) ).toBe(
		false
	);
	expect(
		entityFields.webmention_receive.setValue( { item, value: true } )
	).toEqual( {
		meta: {
			unrelated: 'keep',
			webmentions_disabled: false,
			webmentions_disabled_pings: true,
		},
	} );
} );

it.each( [
	[ false, false, 'enabled' ],
	[ false, true, 'receive-only' ],
	[ true, false, 'send-only' ],
	[ true, true, 'disabled' ],
] )(
	'summarizes incoming disabled %s and outgoing disabled %s as %s',
	( incoming, outgoing, status ) => {
		const item = {
			meta: {
				webmentions_disabled: incoming,
				webmentions_disabled_pings: outgoing,
			},
		};

		expect( entityFields.webmention_status.getValue( { item } ) ).toBe(
			status
		);
	}
);

it( 'summarizes a post without meta as enabled', () => {
	expect( entityFields.webmention_status.getValue( { item: {} } ) ).toBe(
		'enabled'
	);
} );

describe( 'WEBMENTION_FIELDS', () => {
	it( 'defines the incoming and outgoing toggles', () => {
		expect( WEBMENTION_FIELDS.map( ( field ) => field.metaKey ) ).toEqual( [
			'webmentions_disabled',
			'webmentions_disabled_pings',
		] );
	} );

	it( 'gives every field a label and help text', () => {
		WEBMENTION_FIELDS.forEach( ( field ) => {
			expect( field.label ).toBeTruthy();
			expect( field.help ).toBeTruthy();
		} );
	} );
} );

describe( 'getFieldValue', () => {
	it( 'returns false when the meta or key is unset', () => {
		expect( getFieldValue( {}, 'webmentions_disabled' ) ).toBe( false );
		expect( getFieldValue( undefined, 'webmentions_disabled' ) ).toBe(
			false
		);
	} );

	it( 'coerces truthy meta values to true', () => {
		expect(
			getFieldValue(
				{ webmentions_disabled: true },
				'webmentions_disabled'
			)
		).toBe( true );
		expect(
			getFieldValue( { webmentions_disabled: 1 }, 'webmentions_disabled' )
		).toBe( true );
	} );

	it( 'returns false for falsy meta values', () => {
		expect(
			getFieldValue(
				{ webmentions_disabled: false },
				'webmentions_disabled'
			)
		).toBe( false );
	} );
} );

describe( 'setFieldValue', () => {
	it( 'sets the value without mutating the original meta', () => {
		const meta = { existing: 'x' };
		const next = setFieldValue( meta, 'webmentions_disabled', true );

		expect( next ).toEqual( {
			existing: 'x',
			webmentions_disabled: true,
		} );
		expect( meta ).toEqual( { existing: 'x' } );
	} );

	it( 'preserves the other fields when toggling one', () => {
		const meta = {
			webmentions_disabled: true,
			webmentions_disabled_pings: false,
		};
		const next = setFieldValue( meta, 'webmentions_disabled_pings', true );

		expect( next ).toEqual( {
			webmentions_disabled: true,
			webmentions_disabled_pings: true,
		} );
	} );
} );
