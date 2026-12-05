/* Sigla font library: Google Fonts browser. Previews come from this site
 * (cut and cached server-side), never from Google. */
( function () {
	'use strict';
	var root = document.getElementById( 'sigla-browser' );
	var cfg = window.siglaLibrary;
	if ( ! root || ! cfg || ! window.fetch ) {
		return;
	}
	var t = cfg.i18n;
	var PAGE = 24;
	var all = [];
	var list = [];
	var shown = 0;
	var queue = [];
	var running = 0;
	var aliasN = 0;
	var loaded = {};

	function el( tag, attrs, text ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( 'className' === k ) {
				n.className = attrs[ k ];
			} else {
				n.setAttribute( k, attrs[ k ] );
			}
		} );
		if ( text !== undefined && text !== null ) {
			n.textContent = text;
		}
		return n;
	}
	function fmt( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return s.replace( /%(\d)\$d|%d/g, function ( m, n ) {
			return n ? args[ n - 1 ] : args[ i++ ];
		} );
	}
	function variantLabel( v ) {
		var italic = 'i' === v.slice( -1 );
		return parseInt( v, 10 ) + ( italic ? ' ' + t.italic : '' );
	}

	/* Previews: one request per family/variant set, three at a time. */
	function preview( family, variants, done ) {
		var key = family + '|' + variants.join( ',' );
		if ( loaded[ key ] ) {
			done( loaded[ key ] );
			return;
		}
		queue.push( { family: family, variants: variants, key: key, done: done } );
		pump();
	}
	function pump() {
		while ( running < 3 && queue.length ) {
			run( queue.shift() );
		}
	}
	function run( job ) {
		running++;
		var body = new window.FormData();
		body.append( 'action', 'sigla_library_preview' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'family', job.family );
		body.append( 'variants', job.variants.join( ',' ) );
		window.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( r ) {
				if ( ! r || ! r.success || ! window.FontFace ) {
					return null;
				}
				var alias = 'sigla-pv-' + ( ++aliasN );
				var faces = r.data.map( function ( f ) {
					var ff = new window.FontFace( alias, 'url(' + JSON.stringify( f.url ) + ')', { weight: f.weight, style: f.style } );
					document.fonts.add( ff );
					return ff.load().catch( function () {} );
				} );
				return Promise.all( faces ).then( function () {
					return alias;
				} );
			} )
			.catch( function () {
				return null;
			} )
			.then( function ( alias ) {
				if ( alias ) {
					loaded[ job.key ] = alias;
					job.done( alias );
				}
				running--;
				pump();
			} );
	}

	/* Controls. */
	var controls = el( 'div', { className: 'sigla-browser-controls' } );
	var search = el( 'input', { type: 'search', className: 'regular-text', placeholder: t.search, 'aria-label': t.search } );
	var cat = el( 'select', { 'aria-label': t.category } );
	cat.appendChild( el( 'option', { value: '' }, '— ' + t.allCats + ' —' ) );
	Object.keys( cfg.categories ).forEach( function ( k ) {
		cat.appendChild( el( 'option', { value: k }, cfg.categories[ k ] ) );
	} );
	var sub = el( 'select', { 'aria-label': t.subsets } );
	var sort = el( 'select', { 'aria-label': t.sort } );
	sort.appendChild( el( 'option', { value: 'pop' }, t.popular ) );
	sort.appendChild( el( 'option', { value: 'az' }, t.az ) );
	controls.appendChild( search );
	controls.appendChild( cat );
	controls.appendChild( sub );
	controls.appendChild( sort );
	var count = el( 'p', { className: 'description sigla-browser-count', 'aria-live': 'polite' }, t.loading );
	var grid = el( 'div', { className: 'sigla-grid' } );
	var more = el( 'button', { type: 'button', className: 'button sigla-more' }, t.more );
	more.hidden = true;
	root.appendChild( controls );
	root.appendChild( count );
	root.appendChild( grid );
	root.appendChild( more );

	var io = window.IntersectionObserver ? new window.IntersectionObserver( function ( entries ) {
		entries.forEach( function ( e ) {
			if ( e.isIntersecting ) {
				io.unobserve( e.target );
				e.target.siglaLoad();
			}
		} );
	}, { rootMargin: '200px' } ) : null;

	function card( f ) {
		var family = f[ 0 ];
		var variants = f[ 2 ] ? f[ 2 ].split( ',' ) : [];
		var c = el( 'div', { className: 'sigla-card' } );
		var head = el( 'div', { className: 'sigla-card-head' } );
		var name = el( 'strong', { className: 'sigla-card-name' }, family );
		head.appendChild( name );
		if ( cfg.owned[ family ] ) {
			head.appendChild( el( 'span', { className: 'sigla-badge' }, t.inLibrary ) );
		}
		c.appendChild( head );
		var meta = ( cfg.categories[ f[ 1 ] ] || f[ 1 ] ) + ' · ' + fmt( t.nStyles, variants.length ) + ( f[ 4 ] ? ' · ' + t.variable : '' );
		c.appendChild( el( 'span', { className: 'description' }, meta ) );
		var sample = el( 'p', { className: 'sigla-sample' }, cfg.sample.split( ' 0123' )[ 0 ] );
		c.appendChild( sample );
		var btn = el( 'button', { type: 'button', className: 'button' }, t.choose );
		c.appendChild( btn );
		var def = variants.indexOf( '400' ) > -1 ? '400' : variants[ 0 ];
		c.siglaLoad = function () {
			preview( family, [ def ], function ( alias ) {
				name.style.fontFamily = sample.style.fontFamily = "'" + alias + "', sans-serif";
				name.style.fontWeight = sample.style.fontWeight = parseInt( def, 10 );
				name.style.fontStyle = sample.style.fontStyle = 'i' === def.slice( -1 ) ? 'italic' : 'normal';
			} );
		};
		if ( io ) {
			io.observe( c );
		} else {
			c.siglaLoad();
		}
		btn.addEventListener( 'click', function () {
			var open = grid.querySelector( '.sigla-detail' );
			var was = open && open.siglaFor === c;
			if ( open ) {
				open.parentNode.removeChild( open );
			}
			if ( ! was ) {
				c.parentNode.insertBefore( detail( f, c ), c.nextSibling );
			}
		} );
		return c;
	}

	function detail( f, forCard ) {
		var family = f[ 0 ];
		var variants = f[ 2 ] ? f[ 2 ].split( ',' ) : [];
		var subsets = f[ 3 ] || [];
		var owned = cfg.owned[ family ];
		var d = el( 'div', { className: 'sigla-detail' } );
		d.siglaFor = forCard;
		var form = el( 'form', { method: 'post', action: cfg.addAction, className: 'sigla-add-form' } );
		[ [ 'action', 'sigla_library_add' ], [ '_wpnonce', cfg.addNonce ], [ 'family', family ] ].forEach( function ( p ) {
			form.appendChild( el( 'input', { type: 'hidden', name: p[ 0 ], value: p[ 1 ] } ) );
		} );
		form.appendChild( el( 'h3', {}, family ) );
		form.appendChild( el( 'p', { className: 'sigla-detail-label' }, t.styles ) );
		var vbox = el( 'div', { className: 'sigla-variants' } );
		var labels = [];
		variants.forEach( function ( v ) {
			var lab = el( 'label', { className: 'sigla-variant' } );
			var cb = el( 'input', { type: 'checkbox', name: 'variants[]', value: v } );
			cb.checked = owned ? owned.variants.indexOf( v ) > -1 : ( '400' === v || '700' === v || ( variants.length === 1 ) );
			lab.appendChild( cb );
			var span = el( 'span', {}, variantLabel( v ) + ' — ' + family );
			lab.appendChild( span );
			labels.push( [ span, v ] );
			vbox.appendChild( lab );
		} );
		form.appendChild( vbox );
		preview( family, variants.slice( 0, 18 ), function ( alias ) {
			labels.forEach( function ( l ) {
				l[ 0 ].style.fontFamily = "'" + alias + "', sans-serif";
				l[ 0 ].style.fontWeight = parseInt( l[ 1 ], 10 );
				l[ 0 ].style.fontStyle = 'i' === l[ 1 ].slice( -1 ) ? 'italic' : 'normal';
			} );
		} );
		if ( subsets.length ) {
			form.appendChild( el( 'p', { className: 'sigla-detail-label' }, t.subsets ) );
			var sbox = el( 'div', { className: 'sigla-subsets' } );
			var defaults = subsets.filter( function ( s ) {
				return 'latin' === s || 'latin-ext' === s;
			} );
			if ( ! defaults.length ) {
				defaults = subsets.slice();
			}
			subsets.forEach( function ( s ) {
				var lab = el( 'label', { className: 'sigla-chip' } );
				var cb = el( 'input', { type: 'checkbox', name: 'subsets[]', value: s } );
				cb.checked = owned ? owned.subsets.indexOf( s ) > -1 : defaults.indexOf( s ) > -1;
				lab.appendChild( cb );
				lab.appendChild( document.createTextNode( ' ' + s ) );
				sbox.appendChild( lab );
			} );
			form.appendChild( sbox );
			form.appendChild( el( 'p', { className: 'description' }, t.subsetHelp ) );
		}
		var actions = el( 'p', { className: 'sigla-actions' } );
		var submit = el( 'button', { type: 'submit', className: 'button button-primary' }, owned ? t.update : t.add );
		var close = el( 'button', { type: 'button', className: 'button-link' }, t.close );
		actions.appendChild( submit );
		actions.appendChild( close );
		var msg = el( 'span', { className: 'sigla-detail-msg', role: 'status' } );
		actions.appendChild( msg );
		form.appendChild( actions );
		close.addEventListener( 'click', function () {
			d.parentNode.removeChild( d );
			forCard.querySelector( 'button' ).focus();
		} );
		form.addEventListener( 'submit', function ( e ) {
			if ( ! form.querySelector( 'input[name="variants[]"]:checked' ) ) {
				e.preventDefault();
				msg.textContent = t.pickStyle;
				return;
			}
			submit.textContent = t.working;
			form.classList.add( 'sigla-busy' );
		} );
		d.appendChild( form );
		return d;
	}

	function filter() {
		var q = search.value.trim().toLowerCase();
		var c = cat.value;
		var s = sub.value;
		list = all.filter( function ( f ) {
			return ( ! q || f[ 0 ].toLowerCase().indexOf( q ) > -1 ) && ( ! c || f[ 1 ] === c ) && ( ! s || ( f[ 3 ] || [] ).indexOf( s ) > -1 );
		} );
		if ( 'az' === sort.value ) {
			list = list.slice().sort( function ( a, b ) {
				return a[ 0 ].localeCompare( b[ 0 ] );
			} );
		}
		grid.innerHTML = '';
		shown = 0;
		page();
	}
	function page() {
		var next = list.slice( shown, shown + PAGE );
		next.forEach( function ( f ) {
			grid.appendChild( card( f ) );
		} );
		shown += next.length;
		count.textContent = list.length ? fmt( t.count, shown, list.length ) : t.noResults;
		more.hidden = shown >= list.length;
	}
	var timer;
	search.addEventListener( 'input', function () {
		window.clearTimeout( timer );
		timer = window.setTimeout( filter, 200 );
	} );
	[ cat, sub, sort ].forEach( function ( s ) {
		s.addEventListener( 'change', filter );
	} );
	more.addEventListener( 'click', page );

	window.fetch( cfg.catalogUrl, { credentials: 'same-origin' } )
		.then( function ( r ) {
			return r.json();
		} )
		.then( function ( data ) {
			all = data.fonts || [];
			var subs = {};
			all.forEach( function ( f ) {
				( f[ 3 ] || [] ).forEach( function ( s ) {
					subs[ s ] = true;
				} );
			} );
			sub.appendChild( el( 'option', { value: '' }, '— ' + t.subsets + ' —' ) );
			Object.keys( subs ).sort().forEach( function ( s ) {
				sub.appendChild( el( 'option', { value: s }, s ) );
			} );
			filter();
		} )
		.catch( function () {
			count.textContent = t.failed;
		} );

	/* Confirm before removing a library family. */
	document.querySelectorAll( '.sigla-library-table form' ).forEach( function ( f ) {
		f.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( t.confirmRemove ) ) {
				e.preventDefault();
			}
		} );
	} );
}() );
