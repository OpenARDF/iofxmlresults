( function () {
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.iofxmlresults-toggle-cum' );
		if ( ! button ) {
			return;
		}

		var section = button.closest( '.iofxmlresults-course-splits' );
		if ( ! section ) {
			return;
		}

		var isHidden = section.classList.toggle( 'iofxmlresults-hide-cum' );
		button.setAttribute( 'aria-pressed', isHidden ? 'true' : 'false' );
		button.textContent = isHidden
			? ( button.getAttribute( 'data-show-label' ) || 'Show cumulative times' )
			: ( button.getAttribute( 'data-hide-label' ) || 'Hide cumulative times' );
	} );
}() );
