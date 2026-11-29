/* global slocProviderTest */
/**
 * Test buttons on the API Keys page (#879): each asks the server to test a provider's saved settings, and shows the
 * result next to the button.
 */
jQuery( document ).ready( function( $ ) {
	$( document ).on( 'click', '.sloc-test-provider', function() {
		const $button = $( this );
		const $result = $button.siblings( '.sloc-test-result' );
		$button.prop( 'disabled', true );
		$result.removeClass( 'is-success is-error' ).text( slocProviderTest.testing );
		$.post( slocProviderTest.url, {
			action: slocProviderTest.action,
			_ajax_nonce: slocProviderTest.nonce,
			type: $button.data( 'type' ),
			slug: $button.data( 'slug' ),
			server: $button.data( 'server' ),
		} )
			.done( function( response ) {
				const data = ( response && response.data ) ? response.data : {};
				$result
					.addClass( response && response.success ? 'is-success' : 'is-error' )
					.text( data.message || slocProviderTest.failed );
				if ( data.preview && 0 === String( data.preview ).indexOf( 'data:image/' ) ) {
					$( '<img class="sloc-test-preview" />' )
						.attr( 'src', data.preview )
						.attr( 'alt', slocProviderTest.preview )
						.appendTo( $result );
				}
			} )
			.fail( function( request ) {
				const data = ( request.responseJSON && request.responseJSON.data ) ? request.responseJSON.data : {};
				$result.addClass( 'is-error' ).text( data.message || slocProviderTest.failed );
			} )
			.always( function() {
				$button.prop( 'disabled', false );
			} );
	} );
} );
