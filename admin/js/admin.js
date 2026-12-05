( function () {
	'use strict';
	var tabs = document.querySelectorAll( '.sigla-tab' );
	function show( id ) {
		var panel = document.getElementById( 'sigla-tab-' + id );
		if ( ! panel ) {
			return;
		}
		tabs.forEach( function ( t ) {
			t.classList.toggle( 'is-active', t.getAttribute( 'data-tab' ) === id );
		} );
		document.querySelectorAll( '.sigla-panel' ).forEach( function ( p ) {
			p.classList.toggle( 'is-active', p === panel );
		} );
	}
	tabs.forEach( function ( t ) {
		t.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			var id = t.getAttribute( 'data-tab' );
			show( id );
			if ( window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', '#sigla-tab-' + id );
			}
		} );
	} );
	if ( window.location.hash && 0 === window.location.hash.indexOf( '#sigla-tab-' ) ) {
		show( window.location.hash.replace( '#sigla-tab-', '' ) );
		window.scrollTo( 0, 0 );
	}
	document.querySelectorAll( '.sigla-busy-form' ).forEach( function ( f ) {
		f.addEventListener( 'submit', function () {
			var b = f.querySelector( 'button[type=submit]' );
			if ( b && window.siglaAdmin ) {
				b.textContent = window.siglaAdmin.working;
			}
			f.classList.add( 'sigla-busy' );
		} );
	} );
	var dismiss = document.getElementById( 'sigla-dismiss-upsell' );
	if ( dismiss && window.siglaAdmin ) {
		dismiss.addEventListener( 'click', function () {
			var body = new window.FormData();
			body.append( 'action', 'sigla_dismiss_upsell' );
			body.append( 'nonce', dismiss.getAttribute( 'data-nonce' ) );
			window.fetch( window.siglaAdmin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } );
			var box = document.getElementById( 'sigla-upsell' );
			if ( box ) {
				box.parentNode.removeChild( box );
			}
		} );
	}
}() );
