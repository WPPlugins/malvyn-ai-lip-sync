/**
 * Malvyn AI Lip Sync — widget behaviour.
 *
 * Vanilla JS (no dependencies beyond the WordPress media modal).
 * Handles: the upload / Media Library pick buttons (the native
 * wp.media modal, filtered to video or audio; a picked or freshly
 * uploaded file's attachment URL simply fills the matching URL
 * field, so every route converges on the same submit), AJAX job
 * submission, and polling the plugin's local job status endpoint
 * so the job list updates without a page reload. Server-side
 * WP-Cron does the actual service polling/import. Lip Sync has no
 * on-screen cost estimate: the service measures the audio and
 * confirms the exact charge (2 credits per 10 seconds) when the
 * job is accepted.
 */
( function () {
	'use strict';

	var TERMINAL = { imported: true, failed: true, import_failed: true };

	function onReady( fn ) {
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	}

	function post( data ) {
		var body = new URLSearchParams();
		Object.keys( data ).forEach( function ( key ) {
			var value = data[ key ];
			if ( Array.isArray( value ) ) {
				value.forEach( function ( v ) {
					body.append( key + '[]', v );
				} );
			} else {
				body.append( key, value );
			}
		} );
		return fetch( window.malsWidget.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function sprintf( template, value ) {
		return template.replace( '%d', String( value ) );
	}

	function initWidget( root ) {
		var form = root.querySelector( '.mals-form-lipsync' );
		var message = root.querySelector( '.mals-message' );
		var jobList = root.querySelector( '.mals-job-list' );
		var pollTimer = null;

		function setMessage( text, kind ) {
			if ( ! message ) {
				return;
			}
			message.textContent = text || '';
			message.className = 'mals-message' + ( kind ? ' mals-message-' + kind : '' );
		}

		function pendingIds() {
			var ids = [];
			if ( ! jobList ) {
				return ids;
			}
			jobList.querySelectorAll( '.mals-job' ).forEach( function ( item ) {
				var status = item.getAttribute( 'data-status' );
				if ( status && ! TERMINAL[ status ] ) {
					ids.push( item.getAttribute( 'data-local-id' ) );
				}
			} );
			return ids;
		}

		function statusLabel( status ) {
			var strings = window.malsWidget.strings;
			switch ( status ) {
				case 'queued':
					return strings.queued;
				case 'running':
					return strings.running;
				case 'completed':
					return strings.completed;
				case 'imported':
					return strings.imported;
				case 'failed':
					return strings.failed;
				case 'import_failed':
					return strings.importFailed;
				default:
					return status;
			}
		}

		function applyJobUpdate( job ) {
			if ( ! jobList ) {
				return;
			}
			var item = jobList.querySelector(
				'.mals-job[data-local-id="' + job.local_id + '"]'
			);
			if ( ! item ) {
				return;
			}
			item.setAttribute( 'data-status', job.status );
			item.className = 'mals-job mals-job-' + job.status;
			var statusEl = item.querySelector( '.mals-job-status' );
			if ( statusEl ) {
				statusEl.textContent = statusLabel( job.status );
			}
			if ( job.status === 'failed' ) {
				var refund = item.querySelector( '.mals-job-refund' );
				if ( ! refund ) {
					refund = document.createElement( 'p' );
					refund.className = 'mals-job-refund';
					item.appendChild( refund );
				}
				refund.textContent = sprintf(
					window.malsWidget.strings.refunded,
					job.credits_refunded
				);
			}
			if ( job.status === 'imported' && job.media_url ) {
				if ( ! item.querySelector( 'video' ) ) {
					var video = document.createElement( 'video' );
					video.className = 'mals-job-video';
					video.controls = true;
					video.preload = 'metadata';
					video.src = job.media_url;
					item.appendChild( video );
				}
			}
		}

		function schedulePolling() {
			if ( pollTimer ) {
				window.clearTimeout( pollTimer );
				pollTimer = null;
			}
			if ( pendingIds().length > 0 ) {
				pollTimer = window.setTimeout( pollOnce, window.malsWidget.pollInterval );
			}
		}

		function pollOnce() {
			var ids = pendingIds();
			if ( ids.length === 0 ) {
				return;
			}
			post( {
				action: 'mals_job_status',
				nonce: window.malsWidget.nonce,
				ids: ids
			} )
				.then( function ( payload ) {
					if ( payload && payload.success && payload.data.jobs ) {
						payload.data.jobs.forEach( applyJobUpdate );
					}
					schedulePolling();
				} )
				.catch( function () {
					schedulePolling();
				} );
		}

		if ( form ) {
			// Upload / pick buttons: open the native WordPress media
			// modal restricted to the source's type. Its Upload Files
			// tab and Media Library tab cover both routes; whichever
			// file the user lands on, its attachment URL fills the
			// matching URL input and the submit below runs unchanged.
			form.querySelectorAll( '.mals-pick-button' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					if ( ! window.wp || ! window.wp.media ) {
						return;
					}
					var kind = btn.getAttribute( 'data-mals-pick' ) === 'audio' ? 'audio' : 'video';
					var input = form.querySelector(
						kind === 'audio' ? '.mals-audio-url' : '.mals-source-url'
					);
					if ( ! input ) {
						return;
					}
					if ( ! btn._malsFrame ) {
						var strings = window.malsWidget.strings;
						btn._malsFrame = window.wp.media( {
							title: kind === 'audio' ? strings.pickAudioTitle : strings.pickVideoTitle,
							button: {
								text: kind === 'audio' ? strings.pickAudioButton : strings.pickVideoButton
							},
							library: { type: kind },
							multiple: false
						} );
						btn._malsFrame.on( 'select', function () {
							var attachment = btn._malsFrame
								.state()
								.get( 'selection' )
								.first()
								.toJSON();
							if ( attachment && attachment.url ) {
								input.value = attachment.url;
								input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
							}
						} );
					}
					btn._malsFrame.open();
				} );
			} );

			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				var source = form.querySelector( '.mals-source-url' ).value.trim();
				var audio = form.querySelector( '.mals-audio-url' ).value.trim();
				if ( ! source || ! audio ) {
					setMessage( window.malsWidget.strings.needUrls, 'error' );
					return;
				}
				var button = form.querySelector( '.mals-submit' );
				var originalLabel = button ? button.textContent : '';
				if ( button ) {
					button.disabled = true;
					button.textContent = window.malsWidget.strings.submitting;
				}
				setMessage( '', '' );

				post( {
					action: 'mals_submit_job',
					nonce: window.malsWidget.nonce,
					source_url: source,
					audio_url: audio
				} )
					.then( function ( payload ) {
						if ( button ) {
							button.disabled = false;
							button.textContent = originalLabel;
						}
						if ( ! payload || ! payload.success ) {
							var dataErr = ( payload && payload.data ) || {};
							if ( dataErr.code === 'insufficient_credits' ) {
								setMessage(
									dataErr.message +
										' (Balance: ' +
										dataErr.balance +
										', required: ' +
										dataErr.required +
										')',
									'error'
								);
							} else {
								setMessage(
									dataErr.message || window.malsWidget.strings.networkError,
									'error'
								);
							}
							return;
						}
						setMessage( window.malsWidget.strings.queued, 'success' );
						if ( jobList && payload.data.html ) {
							var empty = jobList.querySelector( '.mals-job-empty' );
							if ( empty ) {
								empty.remove();
							}
							var wrapper = document.createElement( 'div' );
							wrapper.innerHTML = payload.data.html;
							var newItem = wrapper.querySelector( '.mals-job' );
							if ( newItem ) {
								jobList.insertBefore( newItem, jobList.firstChild );
							}
						}
						schedulePolling();
					} )
					.catch( function () {
						if ( button ) {
							button.disabled = false;
							button.textContent = originalLabel;
						}
						setMessage( window.malsWidget.strings.networkError, 'error' );
					} );
			} );
		}

		schedulePolling();
	}

	onReady( function () {
		if ( ! window.malsWidget ) {
			return;
		}
		document.querySelectorAll( '.mals-widget' ).forEach( initWidget );
	} );
} )();
