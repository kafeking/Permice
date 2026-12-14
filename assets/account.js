/* KafeKing – Moje permanentky: administrace v Můj účet. */
( function () {
	var wrap = document.querySelector( '.kkp-wrap' );
	if ( ! wrap ) {
		return;
	}
	wrap.classList.add( 'kkp-js' );

	// Potvrzení před nevratnou akcí.
	wrap.addEventListener( 'submit', function ( e ) {
		var btn = e.submitter || e.target.querySelector( '[data-kkp-confirm]' );
		var msg = btn && btn.getAttribute( 'data-kkp-confirm' );
		if ( msg && ! window.confirm( msg ) ) {
			e.preventDefault();
		}
	} );

	// Kopírování odkazu pro obsluhu.
	var copyBtn = wrap.querySelector( '[data-kkp-copy]' );
	if ( copyBtn ) {
		copyBtn.addEventListener( 'click', function () {
			var input = wrap.querySelector( '[data-kkp-copy-src]' );
			var done = function () {
				var old = copyBtn.textContent;
				copyBtn.textContent = 'Zkopírováno';
				setTimeout( function () { copyBtn.textContent = old; }, 1800 );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( input.value ).then( done, function () { input.select(); } );
			} else {
				input.select();
				try { document.execCommand( 'copy' ); done(); } catch ( err ) {}
			}
		} );
	}

	// Položky jako štítky (zapisují se do skrytého textového pole).
	var chips = wrap.querySelector( '[data-kkp-chips]' );
	var raw = wrap.querySelector( '[data-kkp-items]' );
	var addRow = wrap.querySelector( '[data-kkp-add-row]' );
	if ( chips && raw && addRow ) {
		addRow.hidden = false;
		var newInput = addRow.querySelector( '[data-kkp-new-item]' );
		var sync = function () {
			raw.value = Array.prototype.map.call( chips.querySelectorAll( '.kkp-chip' ), function ( c ) {
				return c.firstChild.nodeValue;
			} ).join( '\n' );
		};
		var add = function () {
			var v = newInput.value.trim();
			if ( ! v ) {
				return;
			}
			var exists = Array.prototype.some.call( chips.querySelectorAll( '.kkp-chip' ), function ( c ) {
				return c.firstChild.nodeValue === v;
			} );
			if ( ! exists ) {
				var chip = document.createElement( 'span' );
				chip.className = 'kkp-chip';
				chip.appendChild( document.createTextNode( v ) );
				var del = document.createElement( 'button' );
				del.type = 'button';
				del.setAttribute( 'aria-label', 'Odebrat položku' );
				del.setAttribute( 'data-kkp-chip-del', '' );
				del.textContent = '×';
				chip.appendChild( del );
				chips.appendChild( chip );
				sync();
			}
			newInput.value = '';
			newInput.focus();
		};
		addRow.querySelector( '[data-kkp-add-item]' ).addEventListener( 'click', add );
		newInput.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				add();
			}
		} );
		chips.addEventListener( 'click', function ( e ) {
			if ( e.target.hasAttribute( 'data-kkp-chip-del' ) ) {
				e.target.parentNode.remove();
				sync();
			}
		} );
	}

	// Živý náhled karty.
	var card = wrap.querySelector( '[data-kkp-card]' );
	if ( ! card ) {
		return;
	}
	var val = function ( name ) {
		var el = wrap.querySelector( '[data-kkp-bind="' + name + '"]' );
		return el ? el.value : '';
	};
	var render = function () {
		var count = Math.max( 1, parseInt( val( 'count' ), 10 ) || 1 );
		var bonus = Math.max( 0, parseInt( val( 'bonus' ), 10 ) || 0 );
		var total = count + bonus;
		var used = Math.min( 3, total - 1 );
		wrap.querySelectorAll( '[data-kkp-total]' ).forEach( function ( el ) { el.textContent = total; } );
		var left = wrap.querySelector( '[data-kkp-left]' );
		if ( left ) {
			left.textContent = total - used;
		}
		var name = val( 'name' ).trim();
		card.querySelector( '[data-kkp-out="name"]' ).textContent = name || 'Název permanentky';
		var dots = card.querySelector( '[data-kkp-dots]' );
		dots.innerHTML = '';
		for ( var i = 0; i < Math.min( total, 30 ); i++ ) {
			var d = document.createElement( 'i' );
			if ( i < used ) {
				d.className = 'is-full';
			}
			dots.appendChild( d );
		}
		var look = wrap.querySelector( '[data-kkp-look]:checked' );
		if ( look ) {
			card.style.background = look.getAttribute( 'data-bg' );
			card.style.color = look.getAttribute( 'data-ink' );
		}
		var validity = wrap.querySelector( '[data-kkp-validity]:checked' );
		var vt = wrap.querySelector( '[data-kkp-validity-text]' );
		if ( vt ) {
			vt.textContent = validity && 'none' === validity.value
				? 'Platí bez omezení.'
				: 'Platí ' + ( parseInt( val( 'days' ), 10 ) || 0 ) + ' dní od prvního použití.';
		}
	};
	wrap.addEventListener( 'input', render );
	wrap.addEventListener( 'change', render );
	render();
} )();
