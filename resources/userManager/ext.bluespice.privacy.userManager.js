mw.hook( 'usermanager.userpanel.actions' ).add( ( actions ) => {
	actions.push( {
		label: mw.message( 'bs-privacy-usermanager-anonymize' ).text(),
		data: 'anonymizeuser',
		icon: 'userAnonymous',
		shouldShow: function ( row ) {
			return !/^Anon\d+$/.test( row.user_name );
		},
		callback: function ( row, panel ) {
			OO.ui.confirm(
				mw.message( 'bs-privacy-usermanager-anonymize-confirm', row.user_name ).text()
			).done( ( confirmed ) => {
				if ( !confirmed ) {
					return;
				}
				$.ajax( {
					url: mw.util.wikiScript( 'rest' ) + '/bs/privacy/v1/anonymize-user',
					method: 'POST',
					data: JSON.stringify( { username: row.user_name } ),
					dataType: 'json',
					contentType: 'application/json'
				} ).done( () => {
					panel.store.reloadNoCache();
				} ).fail( ( xhr, status, err ) => {
					const translations = xhr.responseJSON && xhr.responseJSON.messageTranslations;
					const message = translations ?
						( translations[ mw.config.get( 'wgUserLanguage' ) ] || translations[ Object.keys( translations )[ 0 ] ] ) :
						err;
					OO.ui.alert( message );
				} );
			} );
		}
	} );
} );
