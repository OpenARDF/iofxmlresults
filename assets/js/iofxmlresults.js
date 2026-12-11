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
