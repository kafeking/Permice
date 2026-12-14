/* KafeKing – stránka pro obsluhu: načtení karty, odečet, vydání permanentky. */
( function () {
	'use strict';
	var cfg = window.KKP_STAFF || { api: '', passes: [] };
	var $ = function ( sel, root ) { return ( root || document ).querySelector( sel ); };
	var $$ = function ( sel, root ) { return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) ); };
	var views = $$( '[data-view]' );
	var errorEl = $( '[data-error]' );
	var current = null; // načtená karta
	var item = ''; // vybraná položka
	var pass = null; // vybraná permanentka k vydání

	function show( name ) {
		views.forEach( function ( v ) { v.hidden = v.getAttribute( 'data-view' ) !== name; } );
		errorEl.hidden = true;
		if ( 'scan' !== name ) {
			stopCamera();
		}
		var tab = /^(issue|issue-form|issued)$/.test( name ) ? 'issue' : 'scan';
		$$( '.tab' ).forEach( function ( t ) {
			var on = t.getAttribute( 'data-tab' ) === tab;
			t.classList.toggle( 'is-on', on );
			t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
		} );
		window.scrollTo( 0, 0 );
	}

	function fail( msg ) {
		errorEl.textContent = msg;
		errorEl.hidden = false;
	}

	function api( path, data ) {
		return fetch( cfg.api + '/' + path, {
			method: 'POST',
			credentials: 'omit',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( data || {} )
		} ).then( function ( res ) {
			return res.json().catch( function () { return {}; } ).then( function ( json ) {
				if ( ! res.ok ) {
					throw new Error( json && json.message ? json.message : 'Něco se nepovedlo. Zkuste to znovu.' );
				}
				return json;
			} );
		}, function () {
			throw new Error( 'Nejde se připojit. Zkontrolujte internet.' );
		} );
	}

	/* ---------------- Fotoaparát ---------------- */
	var camera = $( '[data-camera]' );
	var video = $( '[data-video]' );
	var canvas = $( '[data-canvas]' );
	var camMsg = $( '[data-camera-msg]' );
	var stream = null;
	var detector = null;
	var busy = false;

	function stopCamera() {
		if ( stream ) {
			stream.getTracks().forEach( function ( t ) { t.stop(); } );
			stream = null;
		}
		camera.classList.remove( 'is-live' );
	}

	function startCamera() {
		camMsg.textContent = '';
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia ) {
			camMsg.textContent = 'Tento prohlížeč nepustí fotoaparát. Zadejte kód ručně.';
			return;
		}
		navigator.mediaDevices.getUserMedia( { video: { facingMode: { ideal: 'environment' } }, audio: false } ).then( function ( s ) {
			stream = s;
			video.srcObject = s;
			video.play();
			camera.classList.add( 'is-live' );
			if ( 'BarcodeDetector' in window ) {
				try { detector = new window.BarcodeDetector( { formats: [ 'qr_code' ] } ); } catch ( e ) { detector = null; }
			}
			busy = false;
			requestAnimationFrame( tick );
		}, function () {
			camMsg.textContent = 'Fotoaparát není povolený. Povolte ho v nastavení prohlížeče, nebo zadejte kód ručně.';
		} );
	}

	function tick() {
		if ( ! stream ) {
			return;
		}
		if ( busy || video.readyState < 2 ) {
			requestAnimationFrame( tick );
			return;
		}
		if ( detector ) {
			busy = true;
			detector.detect( video ).then( function ( codes ) {
				busy = false;
				if ( codes.length ) {
					found( codes[ 0 ].rawValue );
				} else {
					requestAnimationFrame( tick );
				}
			}, function () {
				detector = null;
				busy = false;
				requestAnimationFrame( tick );
			} );
			return;
		}
		if ( window.jsQR ) {
			var w = video.videoWidth;
			var h = video.videoHeight;
			var scale = Math.min( 1, 640 / Math.max( w, h ) );
			canvas.width = Math.round( w * scale );
			canvas.height = Math.round( h * scale );
			var ctx = canvas.getContext( '2d', { willReadFrequently: true } );
			ctx.drawImage( video, 0, 0, canvas.width, canvas.height );
			var img = ctx.getImageData( 0, 0, canvas.width, canvas.height );
			var code = window.jsQR( img.data, img.width, img.height, { inversionAttempts: 'dontInvert' } );
			if ( code && code.data ) {
				found( code.data );
				return;
			}
		}
		setTimeout( function () { requestAnimationFrame( tick ); }, 120 );
	}

	function found( text ) {
		stopCamera();
		if ( navigator.vibrate ) {
			navigator.vibrate( 60 );
		}
		lookup( text );
	}

	function lookup( text ) {
		api( 'lookup', { code: text } ).then( function ( json ) {
			showCard( json.card );
		}, function ( err ) {
			show( 'scan' );
			fail( err.message );
		} );
	}

	/* ---------------- Karta a odečet ---------------- */
	function showCard( card ) {
		current = card;
		item = card.items.length === 1 ? card.items[ 0 ] : '';
		$( '[data-c-name]' ).textContent = card.name;
		$( '[data-c-meta]' ).textContent = card.code + ( card.customer ? ' · ' + card.customer : '' ) + ' · ' + card.validity;
		$( '[data-c-remaining]' ).textContent = card.remaining;
		$( '[data-c-total]' ).textContent = card.total;
		var state = $( '[data-c-state]' );
		var bad = ! card.canRedeem;
		state.textContent = card.blocked || card.stateLabel + ( card.lastUsed ? ' · naposledy ' + card.lastUsed : '' );
		state.classList.toggle( 'is-bad', bad );
		var wrapItems = $( '[data-c-items-wrap]' );
		var list = $( '[data-c-items]' );
		list.innerHTML = '';
		wrapItems.hidden = bad || card.items.length < 2;
		card.items.forEach( function ( name ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.textContent = name;
			b.addEventListener( 'click', function () {
				item = name;
				$$( 'button', list ).forEach( function ( x ) { x.classList.toggle( 'is-on', x === b ); } );
				updateRedeem();
			} );
			list.appendChild( b );
		} );
		$( '[data-redeem]' ).hidden = bad;
		updateRedeem();
		show( 'card' );
	}

	function updateRedeem() {
		var btn = $( '[data-redeem]' );
		var needs = current && current.items.length > 1 && ! item;
		btn.disabled = needs;
		btn.textContent = needs ? 'Vyberte položku' : 'Odečíst ' + ( item ? item : '1 položku' );
	}

	$( '[data-redeem]' ).addEventListener( 'click', function () {
		var btn = this;
		if ( ! current || btn.disabled ) {
			return;
		}
		btn.disabled = true;
		api( 'redeem', { card: current.id, item: item } ).then( function ( json ) {
			btn.disabled = false;
			var c = json.card;
			$( '[data-r-text]' ).textContent = c.name + ( item ? ': ' + item : '' ) + ' · ' + c.code;
			$( '[data-r-remaining]' ).textContent = c.remaining;
			$( '[data-r-total]' ).textContent = c.total;
			show( 'redeemed' );
		}, function ( err ) {
			btn.disabled = false;
			fail( err.message );
		} );
	} );

	$$( '[data-next]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			current = null;
			show( 'scan' );
			startCamera();
		} );
	} );

	$( '[data-camera-start]' ).addEventListener( 'click', startCamera );

	$( '[data-manual]' ).addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		var v = $( '[data-code]' ).value.trim();
		if ( v ) {
			stopCamera();
			lookup( v );
		}
	} );

	/* ---------------- Vydání ---------------- */
	var passList = $( '[data-pass-list]' );
	if ( ! cfg.passes.length ) {
		$( '[data-no-passes]' ).hidden = false;
	}
	cfg.passes.forEach( function ( p ) {
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'pass';
		var left = document.createElement( 'span' );
		var name = document.createElement( 'b' );
		name.textContent = p.name;
		var sum = document.createElement( 'small' );
		sum.textContent = p.summary;
		left.appendChild( name );
		left.appendChild( sum );
		var price = document.createElement( 'span' );
		price.className = 'price';
		price.textContent = p.price;
		b.appendChild( left );
		b.appendChild( price );
		b.addEventListener( 'click', function () { openIssue( p ); } );
		passList.appendChild( b );
	} );

	var form = $( '[data-issue-form]' );
	var mailFields = $( '.mail-fields', form );
	var giftFields = $( '.gift-fields', form );

	function syncForm() {
		var email = form.elements.mode.value === 'email';
		mailFields.hidden = ! email;
		giftFields.hidden = ! form.elements.gift.checked;
		$( '[data-issue-submit]' ).textContent = email ? 'Vydat a odeslat e-mail' : 'Vydat permanentku';
	}
	form.addEventListener( 'change', syncForm );

	function openIssue( p ) {
		pass = p;
		form.reset();
		syncForm();
		$( '[data-i-name]' ).textContent = p.name;
		$( '[data-i-meta]' ).textContent = p.price + ' · ' + p.summary + ' · ' + p.validity;
		$( '[data-i-price]' ).textContent = p.price;
		$( '[data-i-error]' ).hidden = true;
		show( 'issue-form' );
	}

	$( '[data-back]' ).addEventListener( 'click', function () { show( 'issue' ); } );

	form.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		var err = $( '[data-i-error]' );
		err.hidden = true;
		var mode = form.elements.mode.value;
		if ( 'email' === mode && ! form.elements.email.value.trim() ) {
			err.textContent = 'Zadejte e-mail příjemce.';
			err.hidden = false;
			form.elements.email.focus();
			return;
		}
		var btn = $( '[data-issue-submit]' );
		btn.disabled = true;
		api( 'issue', {
			pass: pass.id,
			mode: mode,
			email: form.elements.email.value.trim(),
			gift: form.elements.gift.checked,
			from: form.elements.from.value.trim(),
			message: form.elements.message.value.trim(),
			paid: form.elements.paid.checked
		} ).then( function ( json ) {
			btn.disabled = false;
			$( '[data-d-code]' ).textContent = json.card.code;
			var qrBox = $( '[data-d-qr-box]' );
			qrBox.hidden = ! json.qr;
			if ( json.qr ) {
				$( '[data-d-qr]' ).src = json.qr;
			}
			$( '[data-d-text]' ).textContent = json.mail
				? ( json.sent ? 'Odkaz odešel na ' + json.mail + '.' : 'Permanentka je vydaná, ale e-mail na ' + json.mail + ' se nepodařilo odeslat. Majitel ho může poslat znovu v administraci.' )
				: '';
			show( 'issued' );
		}, function ( ex ) {
			btn.disabled = false;
			err.textContent = ex.message;
			err.hidden = false;
		} );
	} );

	$( '[data-again]' ).addEventListener( 'click', function () { show( 'issue' ); } );

	/* ---------------- Záložky ---------------- */
	$$( '.tab' ).forEach( function ( t ) {
		t.addEventListener( 'click', function () {
			if ( 'issue' === t.getAttribute( 'data-tab' ) ) {
				show( 'issue' );
			} else {
				show( 'scan' );
			}
		} );
	} );

	document.addEventListener( 'visibilitychange', function () {
		if ( document.hidden ) {
			stopCamera();
		}
	} );

	show( 'scan' );
} )();
