/**
 * Amara booking form: loads free slots and submits bookings via the REST API.
 *
 * No jQuery, no build step. Server data is only ever written with
 * textContent, never innerHTML, so it can't inject markup.
 */
( function () {
	'use strict';

	var cfg = window.amaraBooking || {};
	var t = cfg.i18n || {};

	document.querySelectorAll( '[data-amara-booking]' ).forEach( init );

	function init( root ) {
		var form = root.querySelector( 'form' );
		var service = root.querySelector( '#amara-service' );
		var date = root.querySelector( '#amara-date' );
		var slotsBox = root.querySelector( '[data-amara-slots]' );
		var errorBox = root.querySelector( '[data-amara-error]' );
		var button = form.querySelector( 'button[type="submit"]' );
		var confirmation = root.querySelector( '[data-amara-confirmation]' );
		var pending = null;

		service.addEventListener( 'change', loadSlots );
		date.addEventListener( 'change', loadSlots );
		form.addEventListener( 'submit', submit );

		// Default the date to today so a preselected service shows times at once.
		if ( ! date.value ) {
			date.value = cfg.today;
		}
		loadSlots();

		/** Replace the slot area with one line of text. */
		function message( text ) {
			slotsBox.textContent = '';
			var p = document.createElement( 'p' );
			p.className = 'amara-hint';
			p.textContent = text;
			slotsBox.appendChild( p );
		}

		function showError( text ) {
			errorBox.textContent = text || '';
			errorBox.hidden = ! text;
		}

		/** Turn a fetch Response into JSON, throwing the API's message on error. */
		function parse( res ) {
			return res.json().catch( function () {
				return {};
			} ).then( function ( body ) {
				if ( ! res.ok ) {
					var err = new Error( body.message || t.error );
					err.status = res.status;
					throw err;
				}
				return body;
			} );
		}

		function loadSlots() {
			showError( '' );
			if ( ! service.value || ! date.value ) {
				message( t.pick );
				return;
			}
			if ( date.value < cfg.today ) {
				message( t.past );
				return;
			}
			// Noon avoids timezone edge cases when reading the weekday.
			var weekday = new Date( date.value + 'T12:00:00' ).getDay();
			if ( cfg.closedDays.indexOf( weekday ) !== -1 ) {
				message( t.closed );
				return;
			}

			message( t.loading );
			if ( pending ) {
				pending.abort(); // Ignore answers to older selections.
			}
			pending = new AbortController();

			var url = new URL( cfg.availabilityUrl, window.location.href );
			url.searchParams.set( 'service_id', service.value );
			url.searchParams.set( 'date', date.value );

			fetch( url.toString(), { signal: pending.signal, headers: { Accept: 'application/json' } } )
				.then( parse )
				.then( renderSlots )
				.catch( function ( err ) {
					if ( err.name !== 'AbortError' ) {
						message( err.message || t.error );
					}
				} );
		}

		function renderSlots( data ) {
			if ( data.closed ) {
				message( t.closed );
				return;
			}
			if ( ! data.slots.length ) {
				message( t.none );
				return;
			}
			slotsBox.textContent = '';
			var list = document.createElement( 'div' );
			list.className = 'amara-slots__grid';
			list.setAttribute( 'role', 'radiogroup' );

			data.slots.forEach( function ( slot ) {
				var label = document.createElement( 'label' );
				label.className = 'amara-slot';
				var input = document.createElement( 'input' );
				input.type = 'radio';
				input.name = 'start_time';
				input.value = slot.start;
				var span = document.createElement( 'span' );
				span.textContent = slot.label;
				label.appendChild( input );
				label.appendChild( span );
				list.appendChild( label );
			} );
			slotsBox.appendChild( list );
		}

		function submit( event ) {
			event.preventDefault();
			showError( '' );

			var chosen = form.querySelector( 'input[name="start_time"]:checked' );
			if ( ! service.value || ! date.value || ! chosen ) {
				showError( t.noSlot );
				return;
			}
			var data = new FormData( form );
			if ( ! form.checkValidity() ) {
				showError( t.required );
				form.reportValidity();
				return;
			}

			button.disabled = true;
			button.textContent = t.sending;

			fetch( cfg.bookingsUrl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
					'X-WP-Nonce': cfg.nonce,
				},
				body: JSON.stringify( {
					service_id: parseInt( service.value, 10 ),
					date: date.value,
					start_time: chosen.value,
					customer_name: data.get( 'customer_name' ),
					phone: data.get( 'phone' ),
					email: data.get( 'email' ),
					notes: data.get( 'notes' ) || '',
					website: data.get( 'website' ) || '',
				} ),
			} )
				.then( parse )
				.then( showConfirmation )
				.catch( function ( err ) {
					showError( err.message || t.error );
					if ( err.status === 409 ) {
						loadSlots(); // Someone else took it: show what's still free.
					}
				} )
				.finally( function () {
					button.disabled = false;
					button.textContent = t.submit;
				} );
		}

		function showConfirmation( booking ) {
			confirmation.querySelectorAll( '[data-field]' ).forEach( function ( el ) {
				el.textContent = booking[ el.getAttribute( 'data-field' ) ] || '';
			} );
			confirmation.querySelector( '[data-amara-whatsapp]' ).href = booking.whatsapp_url;
			form.hidden = true;
			confirmation.hidden = false;
			confirmation.focus();
			confirmation.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	}
} )();
