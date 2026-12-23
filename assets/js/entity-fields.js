// The meta keys store "disabled", the fields show "enabled".
function invertedMetaField( key ) {
	return {
		getValue: ( { item } ) => ! item.meta?.[ key ],
		// Quick Edit replaces the whole meta object in its pending edits.
		setValue: ( { item, value } ) => ( {
			meta: { ...item.meta, [ key ]: ! value },
		} ),
	};
}

// The summary of both settings. The labels of the values are registered in PHP.
function getStatus( { item } ) {
	const receive = ! item.meta?.webmentions_disabled;
	const send = ! item.meta?.webmentions_disabled_pings;

	if ( receive && send ) {
		return 'enabled';
	}

	if ( receive ) {
		return 'receive-only';
	}

	return send ? 'send-only' : 'disabled';
}

export default {
	webmention_receive: invertedMetaField( 'webmentions_disabled' ),
	webmention_send: invertedMetaField( 'webmentions_disabled_pings' ),
	webmention_status: { getValue: getStatus },
};
