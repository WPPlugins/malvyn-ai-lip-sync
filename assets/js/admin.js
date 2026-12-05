/**
 * Malvyn AI Lip Sync — settings page behaviour: colour picker init and
 * the "Test connection" button (AJAX to mals_test_connection).
 */
( function ( $ ) {
	'use strict';

	$( function () {
		if ( $.fn.wpColorPicker ) {
			$( '.mals-color-picker' ).wpColorPicker();
		}

		var $button = $( '#mals-test-connection' );
		var $result = $( '#mals-test-result' );
		if ( ! $button.length || ! window.malsAdmin ) {
			return;
		}

		$button.on( 'click', function () {
			$result
				.removeClass( 'mals-test-ok mals-test-error' )
				.text( window.malsAdmin.strings.testing );
			$button.prop( 'disabled', true );

			$.post( window.malsAdmin.ajaxUrl, {
				action: 'mals_test_connection',
				nonce: window.malsAdmin.nonce
			} )
				.done( function ( payload ) {
					if ( payload && payload.success ) {
						$result
							.addClass( 'mals-test-ok' )
							.text(
								'Connected: ' +
									payload.data.account_name +
									' — ' +
									payload.data.balance_credits +
									' credits'
							);
					} else {
						$result
							.addClass( 'mals-test-error' )
							.text(
								( payload && payload.data && payload.data.message ) ||
									window.malsAdmin.strings.failed
							);
					}
				} )
				.fail( function () {
					$result.addClass( 'mals-test-error' ).text( window.malsAdmin.strings.failed );
				} )
				.always( function () {
					$button.prop( 'disabled', false );
				} );
		} );
	} );
} )( jQuery );
