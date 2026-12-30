/* cvrkode – CVR lookup in the classic WooCommerce checkout. */
( function ( $ ) {
	'use strict';

	if ( typeof cvrkodeKasse === 'undefined' ) {
		return;
	}

	var cfg = cvrkodeKasse;
	var sidst = '';
	var igang = null;
	var ventetid = null;

	function rens( tekst ) {
		var n = String( tekst || '' ).replace( /[\s.\-]/g, '' ).replace( /^DK/i, '' );
		return /^\d{8}$/.test( n ) ? n : '';
	}

	function besked( tekst, type ) {
		var $felt = $( '#billing_cvr_field' );
		var $b = $felt.find( '.cvrkode-besked' );
		if ( ! $b.length ) {
			$b = $( '<span class="cvrkode-besked" role="status" aria-live="polite"></span>' ).css( { display: 'block', marginTop: '4px', fontSize: '0.9em' } );
			$felt.append( $b );
		}
		$b.text( tekst || '' ).attr( 'data-type', type || '' );
		$b.css( 'color', type === 'fejl' ? '#b32d2e' : ( type === 'advarsel' ? '#996800' : '' ) );
	}

	function saet( id, vaerdi ) {
		var $f = $( '#' + id );
		if ( $f.length && typeof vaerdi === 'string' && vaerdi !== '' ) {
			$f.val( vaerdi ).trigger( 'change' );
		}
	}

	/* The field only makes sense for Danish addresses. */
	function visKunIDanmark() {
		var land = $( '#billing_country' ).val();
		var dansk = ! land || land === 'DK';
		$( '#billing_cvr_field' ).toggle( dansk );
		if ( ! dansk ) {
			$( '#billing_cvr' ).val( '' );
			besked( '' );
			sidst = '';
		}
	}

	function slaaOp() {
		var cvr = rens( $( '#billing_cvr' ).val() );
		if ( ! cvr ) {
			if ( $.trim( $( '#billing_cvr' ).val() ) !== '' ) {
				besked( cfg.tekst.ugyldigt, 'fejl' );
			} else {
				besked( '' );
			}
			sidst = '';
			return;
		}
		if ( cvr === sidst ) {
			return;
		}
		sidst = cvr;

		if ( igang ) {
			igang.abort();
		}
		besked( cfg.tekst.henter, '' );

		igang = $.ajax( {
			url: cfg.ajax,
			method: 'POST',
			dataType: 'json',
			data: { action: cfg.action, nonce: cfg.nonce, cvr: cvr }
		} ).done( function ( svar ) {
			if ( svar && svar.ok ) {
				saet( 'billing_company', svar.navn );
				saet( 'billing_address_1', svar.adresse );
				saet( 'billing_postcode', svar.postnummer );
				saet( 'billing_city', svar.by );
				if ( svar.aktiv ) {
					besked( cfg.tekst.fundet, 'ok' );
				} else {
					besked( cfg.tekst.ikke_aktiv, 'advarsel' );
				}
				$( document.body ).trigger( 'update_checkout' );
			} else if ( svar && svar.fejl === 'ikke_fundet' ) {
				besked( cfg.tekst.ikke_fundet, 'fejl' );
			} else {
				besked( cfg.tekst.fejl, 'fejl' );
			}
		} ).fail( function ( xhr, status ) {
			if ( status !== 'abort' ) {
				besked( cfg.tekst.fejl, 'fejl' );
				sidst = '';
			}
		} ).always( function () {
			igang = null;
		} );
	}

	$( function () {
		visKunIDanmark();
		$( document.body ).on( 'change', '#billing_country', visKunIDanmark );

		/* Look up as soon as 8 digits are typed, and again when the field is left. */
		$( document.body ).on( 'input', '#billing_cvr', function () {
			clearTimeout( ventetid );
			ventetid = setTimeout( function () {
				if ( rens( $( '#billing_cvr' ).val() ) ) {
					slaaOp();
				}
			}, 400 );
		} );
		/* Enter in the CVR field looks up the number instead of sending the order. */
		$( document.body ).on( 'keydown', '#billing_cvr', function ( e ) {
			if ( e.key === 'Enter' || e.keyCode === 13 ) {
				e.preventDefault();
				clearTimeout( ventetid );
				slaaOp();
			}
		} );
		$( document.body ).on( 'blur', '#billing_cvr', function () {
			clearTimeout( ventetid );
			slaaOp();
		} );
	} );
}( jQuery ) );
