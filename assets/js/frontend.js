/**
 * WCBoost Linked Variations - storefront.
 *
 * Options are plain links. This script only adds dropdown navigation and the
 * quick view modal (links with data-quick-view).
 */
( function () {
	'use strict';

	var params = window.wcboostLinkedVariationsParams || { quickViewUrl: '', i18n: {} };
	var i18n = params.i18n || {};

	// ------------------------------------------------------------------
	// Dropdown
	// ------------------------------------------------------------------

	document.addEventListener( 'change', function ( event ) {
		var select = event.target;

		if ( ! select.classList || ! select.classList.contains( 'wcboost-linked-variations__dropdown' ) ) {
			return;
		}

		var option = select.options[ select.selectedIndex ];

		if ( ! option || ! option.value || option.disabled ) {
			return;
		}

		if ( '_blank' === select.getAttribute( 'data-target' ) ) {
			window.open( option.value, '_blank', 'noopener' );
			resetDropdown( select );
			return;
		}

		select.closest( '.wcboost-linked-variations' ).classList.add( 'is-loading' );
		window.location.href = option.value;
	} );

	function resetDropdown( select ) {
		for ( var i = 0; i < select.options.length; i++ ) {
			if ( select.options[ i ].defaultSelected ) {
				select.selectedIndex = i;
			}
		}
	}

	// Coming back with the browser's back button can restore a stale dropdown value.
	window.addEventListener( 'pageshow', function () {
		document.querySelectorAll( '.wcboost-linked-variations__dropdown' ).forEach( resetDropdown );
		document.querySelectorAll( '.wcboost-linked-variations.is-loading' ).forEach( function ( el ) {
			el.classList.remove( 'is-loading' );
		} );
	} );

	// ------------------------------------------------------------------
	// Quick view
	// ------------------------------------------------------------------

	var dialog = null;
	var request = 0;

	function getDialog() {
		if ( dialog ) {
			return dialog;
		}

		dialog = document.createElement( 'dialog' );
		dialog.className = 'wcboost-lv-modal';
		dialog.setAttribute( 'aria-label', i18n.loading || '' );
		dialog.innerHTML =
			'<button type="button" class="wcboost-lv-modal__close" aria-label="' + ( i18n.close || 'Close' ) + '">&times;</button>' +
			'<div class="wcboost-lv-modal__content"></div>';

		dialog.querySelector( '.wcboost-lv-modal__close' ).addEventListener( 'click', function () {
			dialog.close();
		} );

		// Click on the backdrop closes the modal.
		dialog.addEventListener( 'click', function ( event ) {
			if ( event.target === dialog ) {
				dialog.close();
			}
		} );

		dialog.addEventListener( 'close', function () {
			document.documentElement.classList.remove( 'wcboost-lv-modal-open' );
		} );

		document.body.appendChild( dialog );

		return dialog;
	}

	function openQuickView( productId, fallbackUrl ) {
		var modal = getDialog();
		var content = modal.querySelector( '.wcboost-lv-modal__content' );
		var current = ++request;
		var url = params.quickViewUrl + ( params.quickViewUrl.indexOf( '?' ) === -1 ? '?' : '&' ) + 'product_id=' + encodeURIComponent( productId );

		modal.classList.add( 'is-loading' );

		if ( ! modal.open ) {
			content.innerHTML = '<p class="wcboost-lv-modal__loading">' + ( i18n.loading || '' ) + '</p>';

			if ( typeof modal.showModal === 'function' ) {
				modal.showModal();
			} else {
				window.location.href = fallbackUrl;
				return;
			}

			document.documentElement.classList.add( 'wcboost-lv-modal-open' );
		}

		fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				if ( current !== request ) {
					return;
				}

				if ( ! json || ! json.success ) {
					throw new Error( 'quick view' );
				}

				content.innerHTML = json.data.html;
				modal.setAttribute( 'aria-label', json.data.title );
				modal.classList.remove( 'is-loading' );

				var heading = content.querySelector( '.wcboost-lv-quick-view__title a' );

				if ( heading ) {
					heading.focus( { preventScroll: true } );
				}

				document.body.dispatchEvent( new CustomEvent( 'wcboost_lv_quick_view_loaded', { detail: { productId: productId, element: content } } ) );

				if ( window.jQuery ) {
					window.jQuery( document.body ).trigger( 'wcboost_lv_quick_view_loaded', [ productId, content ] );
				}
			} )
			.catch( function () {
				if ( current !== request ) {
					return;
				}

				content.innerHTML = '<p class="wcboost-lv-modal__loading">' + ( i18n.error || '' ) + '</p>';
				window.location.href = fallbackUrl;
			} );
	}

	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( 'a[data-quick-view]' ) : null;

		// Keep modifier clicks (new tab, new window) as normal links.
		if ( ! link || ! params.quickViewUrl || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || 0 !== event.button ) {
			return;
		}

		var productId = link.getAttribute( 'data-product' );

		if ( ! productId || '0' === productId ) {
			return;
		}

		event.preventDefault();
		openQuickView( productId, link.href );
	} );
} )();
