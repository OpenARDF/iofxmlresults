( function () {
	document.addEventListener( 'click', function ( event ) {
		var cumButton = event.target.closest( '.iofxmlresults-toggle-cum' );
		if ( cumButton ) {
			var section = cumButton.closest( '.iofxmlresults-course-splits' );
			if ( ! section ) {
				return;
			}

			var isHidden = section.classList.toggle( 'iofxmlresults-hide-cum' );
			cumButton.setAttribute( 'aria-pressed', isHidden ? 'true' : 'false' );
			cumButton.textContent = isHidden
				? ( cumButton.getAttribute( 'data-show-label' ) || 'Show cumulative times' )
				: ( cumButton.getAttribute( 'data-hide-label' ) || 'Hide cumulative times' );
			return;
		}

		var splitsButton = event.target.closest( '.iofxmlresults-tap-splits' );
		if ( splitsButton ) {
			var paneId = splitsButton.getAttribute( 'aria-controls' );
			if ( ! paneId ) {
				return;
			}

			var pane = document.getElementById( paneId );
			if ( ! pane ) {
				return;
			}

			var willOpen = pane.hasAttribute( 'hidden' );
			if ( willOpen ) {
				pane.removeAttribute( 'hidden' );
			} else {
				pane.setAttribute( 'hidden', '' );
			}

			splitsButton.setAttribute( 'aria-expanded', willOpen ? 'true' : 'false' );
			splitsButton.textContent = willOpen
				? ( splitsButton.getAttribute( 'data-close-label' ) || 'Hide splits' )
				: ( splitsButton.getAttribute( 'data-open-label' ) || 'Tap here' );
		}
	} );
}() );

( function () {
	'use strict';
	var nextId = 0;

	// Use the server's leg identity and places. Filtering standings must never
	// change a comparison, mix classes or rerank ties.
	function prepareLegs( view, rows ) {
		var groups = new Map();
		rows.forEach( function ( item ) {
			if ( !item.detail ) { return; }
			item.detail.querySelectorAll( 'tr[data-iof-leg]' ).forEach( function ( leg ) {
				var key = leg.dataset.iofLeg;
				if ( !groups.has( key ) ) { groups.set( key, [] ); }
				groups.get( key ).push( {
					name: item.button.textContent, cells: leg.cells,
					place: leg.cells[ 5 ].textContent, time: leg.cells[ 3 ].textContent
				} );
			} );
		} );
		groups.forEach( function ( entries ) {
			if ( entries.length < 2 ) { return; }
			entries.sort( function ( a, b ) { return Number( a.place ) - Number( b.place ); } );
			entries.forEach( function ( entry ) {
				var cell = entry.cells[ 5 ];
				var button = document.createElement( 'button' );
				button.type = 'button';
				button.className = 'iof-leg-place';
				button.textContent = entry.place;
				button.setAttribute( 'aria-label', cell.dataset.label + ' ' + entry.place + ' · ' + view.dataset.compare );
				button.setAttribute( 'aria-expanded', 'false' );
				cell.replaceChildren( button );
				cell.addEventListener( 'pointerenter', function ( event ) {
					if ( event.pointerType === 'mouse' ) { compare( view, entries, entry, button, false ); }
				} );
				button.addEventListener( 'click', function () { compare( view, entries, entry, button, true ); } );
			} );
		} );
	}

	// One on-demand table, even for a large event. The browser handles Escape,
	// outside clicks and stacking above a theme's scrolling table container.
	var current;
	function compare( view, entries, entry, button, pin ) {
		if ( current && current.panel.isConnected ) {
			if ( !pin && current.pinned ) { return; }
			if ( current.button === button && !current.pinned ) {
				current.pinned = pin;
				return;
			}
			var same = current.button === button;
			current.panel.hidePopover();
			if ( same ) { return; }
		}
		var panel = document.createElement( 'div' );
		panel.className = 'iof-leg-comparison';
		panel.id = 'iof-leg-comparison-' + ++nextId;
		panel.popover = 'auto';
		panel.tabIndex = 0;
		var table = document.createElement( 'table' );
		table.createCaption().textContent = entry.cells[ 0 ].textContent + ' → ' + entry.cells[ 1 ].textContent;
		var head = table.createTHead().insertRow();
		[ entry.cells[ 5 ].dataset.label, view.dataset.competitor, entry.cells[ 3 ].dataset.label ].forEach( function ( label ) {
			var th = document.createElement( 'th' );
			th.scope = 'col';
			th.textContent = label;
			head.appendChild( th );
		} );
		var body = table.createTBody();
		entries.forEach( function ( other ) {
			var row = body.insertRow();
			if ( other === entry ) { row.setAttribute( 'aria-current', 'true' ); }
			[ other.place, other.name, other.time ].forEach( function ( value ) { row.insertCell().textContent = value; } );
		} );
		panel.appendChild( table );
		view.appendChild( panel );
		button.setAttribute( 'aria-controls', panel.id );
		button.setAttribute( 'aria-expanded', 'true' );
		current = { panel: panel, button: button, pinned: pin };
		var cell = button.parentNode;
		var rect = cell.getBoundingClientRect();
		function leave( event ) {
			if ( current && current.panel === panel && !current.pinned && !panel.contains( event.relatedTarget ) && !cell.contains( event.relatedTarget ) ) {
				panel.hidePopover();
			}
		}
		// A pending scroll event can arrive after the pointer enters a newly visible cell.
		function dismiss( event ) {
			var now = cell.getBoundingClientRect();
			if ( event.type === 'resize' || now.top !== rect.top || now.left !== rect.left ) { panel.hidePopover(); }
		}
		cell.addEventListener( 'pointerleave', leave );
		panel.addEventListener( 'pointerleave', leave );
		window.addEventListener( 'scroll', dismiss );
		window.addEventListener( 'resize', dismiss );
		panel.addEventListener( 'beforetoggle', function ( event ) {
			if ( event.newState !== 'closed' ) { return; }
			cell.removeEventListener( 'pointerleave', leave );
			window.removeEventListener( 'scroll', dismiss );
			window.removeEventListener( 'resize', dismiss );
			button.setAttribute( 'aria-expanded', 'false' );
			button.removeAttribute( 'aria-controls' );
			if ( current && current.panel === panel ) { current = null; }
			panel.remove();
		} );
		panel.showPopover( { source: button } );
		var below = window.innerHeight - rect.bottom;
		var above = rect.top > below;
		panel.style.maxHeight = Math.max( 80, ( above ? rect.top : below ) - 8 ) + 'px';
		panel.style.left = Math.max( 8, Math.min( rect.left, document.documentElement.clientWidth - panel.offsetWidth - 8 ) ) + 'px';
		panel.style.top = ( above ? rect.top - panel.offsetHeight : rect.bottom ) + 'px';
	}

	function prepare( view ) {
		if ( view.dataset.iofReady ) {
			return;
		}
		view.dataset.iofReady = '1';
		var search = view.querySelector( 'input[type=search]' );
		var clear = view.querySelector( '.iof-clear' );
		var categories = Array.from( view.querySelectorAll( '.iof-category' ) ).map( function ( section ) {
			var rows = Array.from( section.querySelectorAll( '.iof-result' ) ).map( function ( row ) {
				var button = row.querySelector( '.iof-expand' );
				var detail = null;
				if ( button ) {
					detail = row.nextElementSibling;
					// Server-side previews may be inserted independently. Allocate IDs in the live document.
					var id;
					do { id = 'iof-splits-' + ++nextId; } while ( document.getElementById( id ) );
					detail.id = id;
					detail.hidden = true;
					button.setAttribute( 'aria-controls', detail.id );
					button.setAttribute( 'aria-expanded', 'false' );
					button.hidden = false;
					row.querySelector( '.iof-static-name' ).hidden = true;
				}
				var text = [ section.dataset.className, row.textContent, detail ? detail.textContent : '' ].join( ' ' );
				// Match whole, consecutive control codes in the displayed order (52,31 must not match 152,310).
				var order = section.hasAttribute( 'data-iof-order' ) ? row.lastElementChild.textContent : '';
				return { row: row, detail: detail, button: button, text: text.toLocaleLowerCase(), order: ',' + order.replace( /\s*,\s*/g, ',' ) + ',' };
			} );
			if ( HTMLElement.prototype.showPopover ) { prepareLegs( view, rows ); }
			return { section: section, rows: rows, comparison: section.querySelector( '.iof-comparison' ) };
		} );

		// A shared course has one figure. Move it with the first visible class when filtering.
		var diagrams = new Map();
		categories.forEach( function ( category ) {
			var figure = category.section.querySelector( '.iof-course-diagram' );
			if ( figure ) { diagrams.set( category.section.dataset.diagramGroup, figure ); }
		} );

		function filter() {
			var visibleGroups = new Set();
			var term = search.value.trim().toLocaleLowerCase();
			var pair = /^\d+\s*,\s*\d+$/.test( term ) ? ',' + term.replace( /\s/g, '' ) + ',' : '';
			if ( current && view.contains( current.panel ) ) { current.panel.hidePopover(); }
			var visible = 0;
			categories.forEach( function ( category ) {
				var matches = 0;
				category.rows.forEach( function ( item ) {
					var show = pair ? item.order.includes( pair ) : !term || item.text.includes( term );
					item.row.hidden = !show;
					if ( item.detail ) {
						item.detail.hidden = !show || item.button.getAttribute( 'aria-expanded' ) !== 'true';
					}
					if ( show ) { matches++; }
				} );
				category.section.hidden = Boolean( term && !matches );
				if ( category.comparison ) { category.comparison.hidden = Boolean( term ); }
				var group = category.section.dataset.diagramGroup;
				if ( !category.section.hidden && diagrams.has( group ) && !visibleGroups.has( group ) ) {
					visibleGroups.add( group );
					var figure = diagrams.get( group );
					if ( figure.parentNode !== category.section ) {
						category.section.insertBefore( figure, category.section.querySelector( '.iof-standings' ) );
					}
				}
				visible += matches;
			} );
			view.querySelector( '.iof-empty' ).hidden = !term || visible !== 0;
			clear.disabled = search.value === '';
		}

		view.addEventListener( 'click', function ( event ) {
			var row = event.target.closest( '.iof-result' );
			if ( !row || row.closest( '.iofxmlresults-modern' ) !== view ) { return; }
			var button = row.querySelector( '.iof-expand' );
			if ( !button ) { return; }
			var open = button.getAttribute( 'aria-expanded' ) === 'false';
			button.setAttribute( 'aria-expanded', String( open ) );
			row.nextElementSibling.hidden = !open;
		} );
		search.addEventListener( 'input', filter );
		clear.addEventListener( 'click', function () {
			search.value = '';
			filter();
			search.focus();
		} );
		view.querySelector( '.iof-filter' ).hidden = false;
		clear.disabled = true;
	}

	function scan( root ) {
		if ( root.nodeType !== 1 && root !== document ) { return; }
		if ( root.matches && root.matches( '.iofxmlresults-modern' ) ) { prepare( root ); }
		root.querySelectorAll( '.iofxmlresults-modern' ).forEach( prepare );
	}
	scan( document );
	// Gutenberg can replace a server-rendered block after the page has loaded.
	new MutationObserver( function ( changes ) {
		changes.forEach( function ( change ) { change.addedNodes.forEach( scan ); } );
	} ).observe( document.documentElement, { childList: true, subtree: true } );
}() );
