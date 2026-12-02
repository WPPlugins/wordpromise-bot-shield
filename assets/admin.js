/* WordPromise Bot Shield: collect admin notices into the tray behind the header's notices button. */
( function () {
	var tray = document.getElementById( 'wbs-tray' ), chip = document.querySelector( '.wbs-notice-chip' ), body = document.getElementById( 'wpbody-content' ), sel = '.notice,.updated,.error,.update-nag';
	if ( ! tray || ! chip ) {
		return;
	}
	function count() {
		// Empty placeholders (for example Jetpack's, filled in only when it has something to say) do not count.
		var n = Array.prototype.filter.call( tray.querySelectorAll( sel ), function ( el ) {
			return el.textContent.trim();
		} ).length;
		chip.hidden = ! n;
		chip.querySelector( '.lbl' ).textContent = ( 1 === n ? chip.getAttribute( 'data-one' ) : chip.getAttribute( 'data-many' ) ).replace( '%d', n );
		chip.classList.toggle( 'has-error', !! tray.querySelector( '.notice-error,.error' ) );
		if ( ! n ) {
			tray.classList.remove( 'is-open' );
			chip.setAttribute( 'aria-expanded', 'false' );
		}
	}
	function sweep() {
		if ( body ) {
			Array.prototype.slice.call( body.children ).forEach( function ( el ) {
				if ( el.matches( sel ) ) {
					tray.appendChild( el );
				}
			} );
		}
		count();
	}
	chip.addEventListener( 'click', function () {
		chip.setAttribute( 'aria-expanded', tray.classList.toggle( 'is-open' ) ? 'true' : 'false' );
	} );
	sweep();
	if ( window.jQuery ) {
		window.jQuery( sweep );
	}
	window.addEventListener( 'load', sweep );
	if ( window.MutationObserver ) {
		new MutationObserver( count ).observe( tray, { childList: true, subtree: true } );
	}
}() );

/* Country picker: search box and "N countries chosen". */
Array.prototype.forEach.call( document.querySelectorAll( '.wbs-countries' ), function ( b ) {
	var f = b.querySelector( '.wbs-countries-find' ), c = b.querySelector( '.wbs-countries-count' );
	if ( ! f || ! c ) {
		return;
	}
	function n() {
		var k = b.querySelectorAll( 'input[type=checkbox]:checked' ).length;
		c.textContent = 1 === k ? c.getAttribute( 'data-one' ) : c.getAttribute( 'data-many' ).replace( '%d', k );
	}
	f.addEventListener( 'input', function () {
		var q = f.value.toLowerCase().trim();
		Array.prototype.forEach.call( b.querySelectorAll( '.wbs-countries-list label' ), function ( l ) {
			l.style.display = ! q || l.getAttribute( 'data-name' ).indexOf( q ) > -1 ? '' : 'none';
		} );
	} );
	b.addEventListener( 'change', n );
	n();
} );
