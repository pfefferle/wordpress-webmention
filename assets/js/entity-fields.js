function postMetaField( key ) {
	return {
		getValue: ( { item } ) => Boolean( item.meta?.[ key ] ),
		// Quick Edit replaces the whole meta object in its pending edits.
		setValue: ( { item, value } ) => ( {
			meta: { ...item.meta, [ key ]: value },
		} ),
	};
}

export default {
	webmentions_disabled: postMetaField( 'webmentions_disabled' ),
	webmentions_disabled_pings: postMetaField( 'webmentions_disabled_pings' ),
};
