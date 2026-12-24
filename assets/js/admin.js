/* Scrolls an element to the top of the screen, under the admin bar, in about 0.7 s with a soft start and end (the
   browser's own smooth scroll is too quick). Stops when the user starts scrolling; instant when the system asks for
   less motion. Used by the card views and the Tips tab. */
function hagScrollToTop( element, done ) {
	done = done || function () {};
	var bar = document.getElementById( 'wpadminbar' );
	// On phones WordPress lets the admin bar scroll away with the page: then it does not cover anything.
	var cover = bar && 'fixed' === window.getComputedStyle( bar ).position ? bar.offsetHeight : 0;
	var from = window.pageYOffset;
	var max = document.documentElement.scrollHeight - window.innerHeight;
	var to = Math.max( 0, Math.min( max, element.getBoundingClientRect().top + from - cover - 12 ) );
	var still = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	if ( still || Math.abs( to - from ) < 2 ) {
		window.scrollTo( 0, to );
		done();
		return;
	}
	var start = null;
	var stopped = false;
	var stop = function () {
		if ( ! stopped ) {
			stopped = true;
			done();
		}
	};
	window.addEventListener( 'wheel', stop, { once: true, passive: true } );
	window.addEventListener( 'touchstart', stop, { once: true, passive: true } );
	var step = function ( now ) {
		if ( stopped ) {
			return;
		}
		start = null === start ? now : start;
		var t = Math.min( 1, ( now - start ) / 700 );
		var ease = t < 0.5 ? 4 * t * t * t : 1 - Math.pow( -2 * t + 2, 3 ) / 2;
		window.scrollTo( 0, from + ( to - from ) * ease );
		if ( t < 1 ) {
			window.requestAnimationFrame( step );
		} else {
			window.removeEventListener( 'wheel', stop );
			window.removeEventListener( 'touchstart', stop );
			stopped = true;
			done();
		}
	};
	window.requestAnimationFrame( step );
}

/* One-time messages (a switch, saved, test e-mail, reminder) come from the page address. Once shown, they leave the
   address, so a reload does not show them again. After the load event: the browser scrolls to the anchor first. */
window.addEventListener( 'load', function () {
	if ( ! window.URL || ! window.history.replaceState || ! document.querySelector( '.hag2' ) ) {
		return;
	}
	window.setTimeout( function () {
		var url = new URL( window.location.href );
		[ 'done', 'on', 'settings-updated', 'saved', 'drill', 'reminded' ].forEach( function ( name ) {
			url.searchParams.delete( name );
		} );
		if ( 0 === url.hash.indexOf( '#hag-row-' ) ) {
			url.hash = '';
		}
		if ( url.href !== window.location.href ) {
			window.history.replaceState( window.history.state, '', url.href );
		}
	}, 0 );
} );

/* HelloAdmin Guard settings page: remembers whether the welcome message is folded. */
( function () {
	var box = document.querySelector( '.hag-welcome' );
	var data = window.helloadminGuard;
	if ( ! box || ! data || ! window.fetch ) {
		return;
	}
	box.addEventListener( 'toggle', function () {
		var body = new URLSearchParams( {
			action: data.action,
			_ajax_nonce: data.nonce,
			state: box.open ? 'unfold' : 'fold'
		} );
		window.fetch( data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } );
	} );
	var gotIt = box.querySelector( '.hag-welcome-fold' );
	if ( gotIt ) {
		gotIt.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			box.open = false;
			box.querySelector( 'summary' ).focus();
		} );
	}
}() );

/* Checks what the site answers to visitors: right away when there are no results yet, or on "Check again". */
( function () {
	var data = window.helloadminGuard;
	var button = document.querySelector( '.hag-check-now' );
	if ( ! data || ! button || ! window.fetch ) {
		return;
	}
	var running = false;
	var label = button.textContent;
	var spinner = document.createElement( 'span' );
	spinner.className = 'spinner is-active hag-spinner';
	// Shown when the check could not run (network error, expired nonce, PHP error), so a silent "nothing happened"
	// is not read as "nothing changed".
	var failed = document.createElement( 'span' );
	failed.className = 'hag-check-failed';
	failed.setAttribute( 'role', 'alert' );
	function done() {
		running = false;
		button.disabled = false;
		button.textContent = label;
		spinner.remove();
	}
	function fail() {
		done();
		// Before the first check the line still says "Checking…": it must not look as if the check were running.
		var text = document.querySelector( '.hag-check-text' );
		if ( text && data.checkNeeded && data.notChecked ) {
			text.textContent = data.notChecked;
		}
		failed.textContent = data.checkFailed || '';
		button.after( failed );
	}
	function check() {
		if ( running ) {
			return;
		}
		running = true;
		failed.remove();
		button.disabled = true;
		button.textContent = data.checkingText || label;
		button.after( spinner );
		var body = new URLSearchParams( { action: data.checkAction, _ajax_nonce: data.checkNonce } );
		window.fetch( data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( result && result.success ) {
					window.location.reload();
				} else {
					fail();
				}
			} )
			.catch( fail );
	}
	button.addEventListener( 'click', check );
	if ( data.checkNeeded ) {
		check();
	}
}() );

/* Hide user names: the Fix button works without reloading the page; the result shows in the row. */
( function () {
	var data = window.helloadminGuard;
	var box = document.querySelector( '.hag-fix' );
	if ( ! data || ! box || ! window.fetch ) {
		return;
	}
	var table = box.querySelector( '.hag-fix-table' );
	var summary = box.querySelector( '.hag-fix-summary' );
	var total = table.querySelectorAll( 'tbody tr' ).length;
	var fixed = 0;

	function note( cell, text, cls ) {
		var old = cell.querySelector( '.hag-fix-msg' );
		if ( old ) {
			old.remove();
		}
		var p = document.createElement( 'p' );
		p.className = 'hag-fix-msg ' + cls;
		p.textContent = text;
		cell.appendChild( p );
	}

	function done() {
		fixed++;
		if ( fixed < total ) {
			summary.textContent = data.fixCount.replace( '%1$d', fixed ).replace( '%2$d', total );
			return;
		}
		var more = parseInt( summary.getAttribute( 'data-more' ), 10 ) || 0;
		summary.textContent = data.fixAllDone + ( more ? ' ' + data.fixMore : '' );
		summary.classList.add( 'hag-fix-all' );
		table.hidden = true;
	}

	function idle( button ) {
		button.disabled = false;
		button.classList.remove( 'hag-busy' );
		button.removeAttribute( 'aria-label' );
	}

	function fix( button ) {
		var row = button.closest( 'tr' );
		var input = row.querySelector( 'input' );
		var cell = input.parentNode;
		// The label stays (a longer "working" text would widen the button and squeeze the field): the button pulses,
		// screen readers hear the working text.
		button.disabled = true;
		button.classList.add( 'hag-busy' );
		button.setAttribute( 'aria-label', data.fixWorking );
		var body = new URLSearchParams( {
			action: data.fixAction,
			user: button.getAttribute( 'data-user' ),
			nonce: button.getAttribute( 'data-nonce' ),
			name: input.value
		} );
		window.fetch( data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				var message = result && result.data && result.data.message ? result.data.message : data.fixFailed;
				if ( result && result.success ) {
					var td = document.createElement( 'td' );
					var check = document.createElement( 'span' );
					var url = result.data.url || '';
					td.colSpan = 2;
					td.className = 'hag-fix-ok';
					check.className = 'hag-fix-check';
					check.setAttribute( 'aria-hidden', 'true' );
					check.textContent = '✓';
					td.appendChild( check );
					// The new author page address becomes a link; the rest stays plain text.
					var at = url ? message.indexOf( url ) : -1;
					td.appendChild( document.createTextNode( at < 0 ? message : message.slice( 0, at ) ) );
					if ( at >= 0 ) {
						var link = document.createElement( 'a' );
						link.href = url;
						link.target = '_blank';
						link.rel = 'noopener';
						link.textContent = url;
						td.appendChild( link );
						td.appendChild( document.createTextNode( message.slice( at + url.length ) ) );
					}
					button.parentNode.remove();
					cell.replaceWith( td );
					row.classList.add( 'hag-fix-done' );
					done();
					return;
				}
				note( cell, message, 'hag-fix-error' );
				idle( button );
				input.focus();
			} )
			.catch( function () {
				note( cell, data.fixFailed, 'hag-fix-error' );
				idle( button );
			} );
	}

	table.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( 'button[data-user]' );
		if ( button ) {
			event.preventDefault();
			fix( button );
		}
	} );
	// Enter in a name field fixes that user instead of saving the whole settings form.
	table.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key && event.target.matches( 'input' ) ) {
			event.preventDefault();
			var button = event.target.closest( 'tr' ).querySelector( 'button[data-user]' );
			if ( button && ! button.disabled ) {
				fix( button );
			}
		}
	} );
}() );

/* Card views: the icon buttons switch the view at once and save it for this user; "Details" opens one card. */
( function () {
	var data = window.helloadminGuard;
	// The whole form: every group of the Info tab has its own list of cards.
	var cards = document.querySelector( '.hag2-info-form' );
	var buttons = document.querySelectorAll( '.hag-view' );
	if ( ! data || ! cards ) {
		return;
	}
	Array.prototype.forEach.call( buttons, function ( button ) {
		button.addEventListener( 'click', function () {
			var view = button.getAttribute( 'data-view' );
			Array.prototype.forEach.call( cards.querySelectorAll( '.hag-cards' ), function ( list ) {
				list.className = list.className.replace( /\bhag-view-\w+/, 'hag-view-' + view );
			} );
			Array.prototype.forEach.call( buttons, function ( other ) {
				other.setAttribute( 'aria-pressed', other === button ? 'true' : 'false' );
			} );
			Array.prototype.forEach.call( cards.querySelectorAll( '.hag-open' ), function ( card ) {
				toggle( card, false );
			} );
			if ( window.fetch ) {
				var body = new URLSearchParams( { action: data.viewAction, _ajax_nonce: data.viewNonce, view: view } );
				window.fetch( data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } );
			}
		} );
	} );
	// Cards stand in one column when a card is about as wide as the whole list.
	function oneColumn( card ) {
		return card.offsetWidth > cards.offsetWidth * 0.75;
	}
	// Two columns side by side (short views on a wide screen): cards that stand next to each other get the same
	// height, so the rows line up. An opened card ends on the bottom line of a card in the other column; the rows under
	// it line up again.
	function equalize() {
		var columns = cards.querySelectorAll( '.hag-col' );
		var all = cards.querySelectorAll( '.hag-card' );
		Array.prototype.forEach.call( all, function ( card ) {
			card.style.minHeight = '';
		} );
		if ( 2 !== columns.length || 'flex' !== window.getComputedStyle( columns[ 0 ] ).display ) {
			return;
		}
		var gap = parseFloat( window.getComputedStyle( columns[ 0 ] ).rowGap ) || 0;
		var a = columns[ 0 ].children;
		var b = columns[ 1 ].children;
		var heights = new Map();
		Array.prototype.forEach.call( all, function ( card ) {
			heights.set( card, card.offsetHeight );
		} );
		var i = 0;
		var j = 0;
		// The opened card covers as many cards of the other column as it needs; returns how many it took.
		function cover( card, other, from ) {
			var height = heights.get( other[ from ] );
			var k = from + 1;
			while ( height < heights.get( card ) && k < other.length ) {
				height += gap + heights.get( other[ k ] );
				k++;
			}
			card.style.minHeight = Math.max( height, heights.get( card ) ) + 'px';
			return k - from;
		}
		while ( i < a.length && j < b.length ) {
			if ( a[ i ].classList.contains( 'hag-open' ) ) {
				j += cover( a[ i ], b, j );
				i++;
			} else if ( b[ j ].classList.contains( 'hag-open' ) ) {
				i += cover( b[ j ], a, i );
				j++;
			} else {
				var height = Math.max( heights.get( a[ i ] ), heights.get( b[ j ] ) ) + 'px';
				a[ i ].style.minHeight = height;
				b[ j ].style.minHeight = height;
				i++;
				j++;
			}
		}
	}
	function toggle( card, open ) {
		var link = card.querySelector( '.hag-toggle-body' );
		if ( open ) {
			// One card open at a time.
			Array.prototype.forEach.call( cards.querySelectorAll( '.hag-open' ), function ( other ) {
				if ( other !== card ) {
					toggle( other, false );
				}
			} );
		}
		card.classList.toggle( 'hag-open', open );
		equalize();
		if ( link ) {
			link.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			link.textContent = open ? data.hideText : data.showText;
		}
		if ( ! open ) {
			// Closing the card closes the field help opened inside it too, so it opens next time as it first did.
			Array.prototype.forEach.call( card.querySelectorAll( '.hag-help-toggle[aria-expanded="true"]' ), function ( help ) {
				var more = document.getElementById( help.getAttribute( 'aria-controls' ) );
				if ( more ) {
					more.classList.remove( 'is-open' );
				}
				help.setAttribute( 'aria-expanded', 'false' );
				help.textContent = help.getAttribute( 'data-hag-show' ) || data.showText;
			} );
		}
	}
	var byMouse = true;
	cards.addEventListener( 'click', function ( event ) {
		var link = event.target.closest( '.hag-toggle-body' );
		if ( ! link ) {
			return;
		}
		var card = link.closest( '.hag-card' );
		var open = ! card.classList.contains( 'hag-open' );
		// A mouse click has a click count; Enter or Space on the focused link has none.
		byMouse = event.detail > 0;
		var before = card.getBoundingClientRect().top;
		toggle( card, open );
		if ( open && oneColumn( card ) ) {
			// The card that was open above has just closed: keep this one where it was, so the page does not jump
			// before it slides up.
			window.scrollBy( 0, card.getBoundingClientRect().top - before );
			// One column (phones, tablets, narrow windows): the opened card starts at the top of the screen.
			hagScrollToTop( card );
		} else {
			card.scrollIntoView( { block: 'nearest' } );
		}
	} );
	// A click anywhere outside the opened card closes it.
	document.addEventListener( 'click', function ( event ) {
		var card = cards.querySelector( '.hag-open' );
		if ( card && ! card.contains( event.target ) && ! event.target.closest( '.hag-views' ) ) {
			toggle( card, false );
		}
	} );
	document.addEventListener( 'keydown', function ( event ) {
		var card = cards.querySelector( '.hag-open' );
		if ( 'Escape' === event.key && card ) {
			var link = card.querySelector( '.hag-toggle-body' );
			toggle( card, false );
			// Opened from the keyboard: the focus goes back to its link. Opened with the mouse: no focus frame appears.
			if ( byMouse ) {
				link.blur();
			} else {
				link.focus();
			}
		}
	} );
	// A title cut with "…" shows in full in a hint; only cut titles get one, checked again on resize and view change.
	function hints() {
		Array.prototype.forEach.call( cards.querySelectorAll( '.hag-title' ), function ( title ) {
			if ( title.scrollWidth > title.clientWidth ) {
				title.setAttribute( 'title', title.textContent.trim() );
			} else {
				title.removeAttribute( 'title' );
			}
		} );
	}
	hints();
	equalize();
	var waiting = 0;
	window.addEventListener( 'resize', function () {
		window.clearTimeout( waiting );
		waiting = window.setTimeout( function () {
			hints();
			equalize();
		}, 150 );
	} );
	window.addEventListener( 'load', equalize );
	Array.prototype.forEach.call( buttons, function ( button ) {
		button.addEventListener( 'click', function () {
			hints();
			equalize();
		} );
	} );
	// Help opened inside a card changes its height.
	cards.addEventListener( 'click', function () {
		window.setTimeout( function () {
			hints();
			equalize();
		}, 0 );
	} );
	// A link to a card (#hag-…-card, for example from the gap list) opens it in the short views.
	if ( window.location.hash ) {
		var target = document.getElementById( window.location.hash.slice( 1 ) );
		var card = target && target.closest( '.hag-card' );
		if ( card && cards.contains( card ) ) {
			toggle( card, true );
		}
	}
}() );

/* Tips: one group and one tip open at a time (the name attribute of <details> does that in the browser). The title
   of the opened one slides to the top of the screen. */
( function () {
	var tips = document.querySelector( '.hag-tips' );
	if ( ! tips ) {
		return;
	}
	// The click opens the block itself. The block that was open stays open while the new title slides to the top,
	// and closes after that, above the screen, with the page held in place: so there is one smooth move and no
	// jump, even when the block that closes is taller than the page was scrolled. Enter and Space send a click too.
	function room( title ) {
		// Enough height under the title for it to stand at the top of the screen at the end of the page.
		tips.style.minHeight = Math.max( 0, title.getBoundingClientRect().top - tips.getBoundingClientRect().top + window.innerHeight ) + 'px';
	}
	tips.addEventListener( 'click', function ( event ) {
		var title = event.target.closest( 'summary' );
		var box = title && title.parentNode;
		if ( ! box || ! tips.contains( box ) || box.tagName !== 'DETAILS' ) {
			return;
		}
		event.preventDefault();
		if ( box.open ) {
			// Closing: the title stays where it is.
			tips.style.minHeight = tips.offsetHeight + 'px';
			box.open = false;
			room( title );
			return;
		}
		var name = box.getAttribute( 'name' );
		var others = Array.prototype.filter.call( tips.querySelectorAll( 'details[open]' ), function ( other ) {
			return other !== box && name && other.getAttribute( 'name' ) === name;
		} );
		// Without the shared name for a moment, opening this block does not close the others yet.
		others.forEach( function ( other ) {
			other.removeAttribute( 'name' );
		} );
		box.open = true;
		room( title );
		hagScrollToTop( title, function () {
			others.forEach( function ( other ) {
				var before = title.getBoundingClientRect().top;
				other.open = false;
				other.setAttribute( 'name', name );
				window.scrollBy( 0, title.getBoundingClientRect().top - before );
			} );
			room( title );
		} );
	} );
}() );

/* Field groups that matter only for one option of a radio field, or while a checkbox is ticked (data-hag-when-name /
   -value): hidden otherwise, shown at once on a switch. The values stay in the form and are saved either way. */
( function () {
	Array.prototype.forEach.call( document.querySelectorAll( '[data-hag-when-name]' ), function ( part ) {
		var card = part.closest( '.hag-card' ) || document;
		var name = part.getAttribute( 'data-hag-when-name' );
		var value = part.getAttribute( 'data-hag-when-value' );
		var radios = Array.prototype.filter.call( card.querySelectorAll( 'input[type="radio"], input[type="checkbox"]' ), function ( radio ) {
			return radio.name === name;
		} );
		if ( ! radios.length ) {
			return;
		}
		var update = function () {
			var chosen = radios.filter( function ( radio ) {
				return radio.checked;
			} )[ 0 ];
			part.hidden = ! chosen || chosen.value !== value;
		};
		radios.forEach( function ( radio ) {
			radio.addEventListener( 'change', update );
		} );
		update();
	} );
}() );

/* Field groups that matter only while the main switch of the card is on (data-hag-when-on = name of the switch):
   hidden while it is off, shown at once when it is turned on. A disabled switch (server rules to copy by hand) does
   not hide anything: the choice still shapes the rules shown on the card. The values are saved either way. */
( function () {
	Array.prototype.forEach.call( document.querySelectorAll( '[data-hag-when-on]' ), function ( part ) {
		var card = part.closest( '.hag-card' ) || document;
		var name = part.getAttribute( 'data-hag-when-on' );
		var box = Array.prototype.filter.call( card.querySelectorAll( 'input[type="checkbox"]' ), function ( input ) {
			return input.name === name;
		} )[ 0 ];
		if ( ! box || box.disabled ) {
			return;
		}
		var update = function () {
			part.hidden = ! box.checked;
		};
		box.addEventListener( 'change', update );
		update();
	} );
}() );

/* A checkbox note with two texts (data-hag-on / data-hag-off): the note follows the box at once. */
( function () {
	Array.prototype.forEach.call( document.querySelectorAll( '.hag-found[data-hag-on]' ), function ( note ) {
		var box = document.querySelector( 'input[type="checkbox"][aria-describedby="' + note.id + '"]' );
		if ( ! box ) {
			return;
		}
		var update = function () {
			note.textContent = note.getAttribute( box.checked ? 'data-hag-on' : 'data-hag-off' );
		};
		box.addEventListener( 'change', update );
		update();
	} );
}() );

/* Hide user names: typing another blog address selects "Other address" in the Blog page choice. */
( function () {
	var field = document.getElementById( 'hag-user-enumeration-blog-custom' );
	if ( ! field ) {
		return;
	}
	field.addEventListener( 'input', function () {
		var custom = document.querySelector( 'input[type="radio"][name="helloadmin_guard_settings[fields][user_enumeration][blog_page]"][value="custom"]' );
		if ( custom && '' !== field.value.trim() ) {
			custom.checked = true;
		}
	} );
}() );

// Field help with a "Details" button (description_more): opens and closes the lines after it.
( function () {
	var data = window.helloadminGuard || {};
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.hag-help-toggle' );
		if ( ! button ) {
			return;
		}
		var more = document.getElementById( button.getAttribute( 'aria-controls' ) );
		if ( ! more ) {
			return;
		}
		var open = ! more.classList.contains( 'is-open' );
		more.classList.toggle( 'is-open', open );
		button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		// A button may carry its own two texts (data-hag-show / data-hag-hide), for example "Full list".
		button.textContent = open ? ( button.getAttribute( 'data-hag-hide' ) || data.hideText || button.textContent ) : ( button.getAttribute( 'data-hag-show' ) || data.showText || button.textContent );
	} );
}() );

/* File check: "Check now" runs the check in short steps and fills the progress bar, then reloads the card.
   Without JavaScript the button is a plain link that runs the check on the server and comes back. */
( function () {
	var data = window.helloadminGuard;
	var button = document.querySelector( '.hag-checksums-run' );
	if ( ! data || ! button || ! window.fetch || ! data.filesAction ) {
		return;
	}
	var box = button.closest( '.hag-check-result' ).querySelector( '.hag-check-progress' );
	var bar = box.querySelector( 'progress' );
	var text = box.querySelector( '.hag-check-progress-text' );
	var running = false;
	var live = null;
	function fill( p ) {
		if ( live && p.total ) {
			live.textContent = data.filesRunning.replace( '%1$d', String( p.left ) ).replace( '%2$d', String( p.total ) );
		}
		if ( ! p.total ) {
			bar.removeAttribute( 'value' );
			text.textContent = data.filesCore;
			return;
		}
		bar.max = p.total;
		bar.value = p.total - p.left;
		text.textContent = data.filesPlugin.replace( '%1$s', String( p.total - p.left ) ).replace( '%2$s', String( p.total ) ).replace( '%3$s', p.next || '' );
	}
	function fail() {
		running = false;
		button.removeAttribute( 'aria-disabled' );
		bar.value = 0;
		text.textContent = data.filesFailed;
	}
	function step( start ) {
		var body = new URLSearchParams( { action: data.filesAction, nonce: data.filesNonce } );
		if ( start ) {
			body.append( 'start', '1' );
		}
		window.fetch( data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( ! result || ! result.success ) {
					fail();
					return;
				}
				if ( result.data.done ) {
					bar.max = 1;
					bar.value = 1;
					text.textContent = data.filesDone;
					window.location.hash = 'hag-checksums';
					window.location.reload();
					return;
				}
				fill( result.data );
				// Another run (a second tab or WP-Cron) holds the check: ask again in a moment instead of at once.
				if ( result.data.busy ) {
					window.setTimeout( function () {
						step( false );
					}, 3000 );
					return;
				}
				step( false );
			} )
			.catch( fail );
	}
	// Shows the progress bar and hides what is out of date while a check runs.
	function begin() {
		running = true;
		button.setAttribute( 'aria-disabled', 'true' );
		box.hidden = false;
		// The findings of the last check are out of date while a new one runs: hidden until the page reloads.
		var card = button.closest( '.hag-card' ) || button.closest( '.hag-checksums-tab' );
		Array.prototype.forEach.call( card ? card.querySelectorAll( '.hag-warning' ) : [], function ( line ) {
			line.hidden = true;
		} );
		// The bar ends where the button ends: the same width, whatever the length of its translated text.
		bar.style.width = button.offsetWidth + 'px';
		bar.removeAttribute( 'value' );
		text.textContent = data.filesCore;
	}
	button.addEventListener( 'click', function ( event ) {
		event.preventDefault();
		if ( running ) {
			return;
		}
		begin();
		step( true );
	} );
	// A check left halfway (the page was closed, WP-Cron waits for a visitor): the page goes on with it from where
	// it stopped. The static "running in the background" line gives way to the live progress bar.
	var result = button.closest( '.hag-check-result' );
	if ( result && '1' === result.getAttribute( 'data-hag-running' ) ) {
		var state = result.querySelector( '.hag-check-state' );
		if ( state ) {
			if ( state.parentNode.querySelector( '.hag-checksums-run' ) ) {
				state.hidden = true;
			} else {
				// On the card the line stays (the compact view shows only it) and counts down with the steps.
				live = state;
			}
		}
		begin();
		fill( {
			total: parseInt( result.getAttribute( 'data-hag-total' ), 10 ) || 0,
			left: parseInt( result.getAttribute( 'data-hag-left' ), 10 ) || 0,
			next: ''
		} );
		step( false );
	}
}() );

/* Easy logins: "Rename" works without reloading the page; the result shows in the row. */
( function () {
	var data = window.helloadminGuard;
	var box = document.querySelector( '.hag-rename' );
	if ( ! data || ! box || ! window.fetch || ! data.renameAction ) {
		return;
	}
	function note( row, text, ok ) {
		var cell = row.querySelector( 'input' ).parentNode;
		var old = cell.querySelector( '.hag-fix-msg' );
		if ( old ) {
			old.remove();
		}
		var p = document.createElement( 'p' );
		p.className = 'hag-fix-msg ' + ( ok ? 'hag-fix-ok' : 'hag-fix-error' );
		p.textContent = text;
		cell.appendChild( p );
	}
	box.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( 'button[data-user]' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		var row = button.closest( 'tr' );
		var input = row.querySelector( 'input' );
		button.disabled = true;
		button.classList.add( 'hag-busy' );
		button.setAttribute( 'aria-label', data.renameWorking );
		var body = new URLSearchParams( { action: data.renameAction, user: button.getAttribute( 'data-user' ), nonce: button.getAttribute( 'data-nonce' ), login: input.value } );
		window.fetch( data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				var message = result && result.data && result.data.message ? result.data.message : data.renameFailed;
				button.classList.remove( 'hag-busy' );
				button.removeAttribute( 'aria-label' );
				if ( result && result.success ) {
					note( row, message, true );
					input.readOnly = true;
					button.hidden = true;
				} else {
					button.disabled = false;
					note( row, message, false );
				}
			} )
			.catch( function () {
				button.disabled = false;
				button.classList.remove( 'hag-busy' );
				button.removeAttribute( 'aria-label' );
				note( row, data.renameFailed, false );
			} );
	} );
}() );

/* Links that change files ask first (data-hag-confirm holds the question). */
( function () {
	Array.prototype.forEach.call( document.querySelectorAll( 'a.hag-confirm[data-hag-confirm]' ), function ( link ) {
		link.addEventListener( 'click', function ( event ) {
			if ( ! window.confirm( link.getAttribute( 'data-hag-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );
}() );

/* "Keep open" in the log of blocked requests: adds the route to the "Open for visitors" field; the admin saves. */
( function () {
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.hag-keep-open' );
		if ( ! button ) {
			return;
		}
		var field = document.querySelector( 'input[name="' + button.getAttribute( 'data-hag-target' ) + '"]' );
		var route = button.getAttribute( 'data-hag-route' );
		if ( ! field || ! route ) {
			return;
		}
		var list = field.value.split( /[\s,]+/ ).filter( function ( item ) {
			return item !== '';
		} );
		if ( list.indexOf( route ) === -1 ) {
			list.push( route );
			field.value = list.join( ', ' );
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		var note = document.createElement( 'span' );
		note.className = 'hag-log-done';
		note.setAttribute( 'role', 'status' );
		note.textContent = button.getAttribute( 'data-hag-added' );
		button.replaceWith( note );
	} );
}() );

/* Status tab: the strip after a toggle closes with its button; a plain one hides by itself after 10 seconds. */
( function () {
	function fold( line ) {
		line.style.setProperty( '--hag-h', line.offsetHeight + 'px' );
		line.classList.add( 'hag2-snack-out' );
		// A little longer than the animation in the CSS.
		window.setTimeout( function () {
			line.remove();
		}, 230 );
	}
	function strip( root ) {
		root.querySelectorAll( '.hag2-snack' ).forEach( function ( line ) {
			// The real height, measured without the animation, which starts from zero.
			line.style.animation = 'none';
			line.style.setProperty( '--hag-h', line.offsetHeight + 'px' );
			line.style.animation = '';
			if ( ! line.classList.contains( 'hag2-snack-keep' ) ) {
				window.setTimeout( fold, 10000, line );
			}
		} );
	}
	strip( document );
	document.addEventListener( 'click', function ( event ) {
		var x = event.target.closest( '.hag2-snack .hag2-x' );
		if ( x ) {
			fold( x.closest( '.hag2-snack' ) );
		}
	} );

	/*
	 * The switches work without reloading the page. The form goes in the background to the same address as without
	 * JavaScript; the answer is the fresh tab, and the changed parts are taken from it. The row stays in its place (it
	 * moves to its list on the next visit), so several settings can be switched one after another. Requests go one by
	 * one: each save reads the option and writes it back, two at once would lose one of the changes.
	 */
	if ( ! window.fetch || ! window.DOMParser || ! document.querySelector( '.hag-tab-status' ) ) {
		return;
	}
	var queue = [];
	var busy = false;
	var leaving = false;

	function waits( id ) {
		return queue.some( function ( job ) {
			return job.row === id;
		} );
	}
	function swap( fresh, selector ) {
		var now = document.querySelector( selector );
		var then = fresh.querySelector( selector );
		if ( now && then && now.outerHTML !== then.outerHTML ) {
			now.replaceWith( document.importNode( then, true ) );
		}
	}
	function heading( section ) {
		var h3 = section.querySelector( 'summary h3' );
		return h3 ? h3.textContent : '';
	}
	function show( fresh, id ) {
		// Rows: also those that changed along with the switched one. A row that waits for its own request stays.
		fresh.querySelectorAll( '.hag2-row[id]' ).forEach( function ( then ) {
			var now = document.getElementById( then.id );
			if ( ! now || waits( then.id ) || now.outerHTML === then.outerHTML ) {
				return;
			}
			var focused = now.contains( document.activeElement );
			var row = document.importNode( then, true );
			var old = now.querySelector( '.hag2-snack' );
			var line = row.querySelector( '.hag2-snack' );
			now.replaceWith( row );
			if ( old && line ) {
				// The same row again: the open strip only changes its text, the rows below do not move.
				line.classList.add( 'hag2-snack-still' );
			} else if ( old ) {
				// Another row was switched: the strip of this one folds instead of vanishing.
				row.appendChild( old );
				fold( old );
			}
			if ( focused ) {
				row.querySelector( '.hag2-tg' ).focus( { preventScroll: true } );
			}
			if ( then.id === id ) {
				strip( row );
			}
		} );
		// Numbers in the list headings; a list missing from the answer is empty now.
		var sections = Array.prototype.slice.call( fresh.querySelectorAll( '.hag2-sec' ) );
		document.querySelectorAll( '.hag2-sec' ).forEach( function ( section ) {
			var same = sections.filter( function ( other ) {
				return heading( other ) === heading( section );
			} )[ 0 ];
			[ '.hag2-n', '.hag2-cnt' ].forEach( function ( selector ) {
				var now = section.querySelector( 'summary ' + selector );
				var then = same && same.querySelector( 'summary ' + selector );
				if ( now ) {
					now.textContent = then ? then.textContent : '0';
				}
			} );
		} );
		var scores = Array.prototype.map.call( document.querySelectorAll( '.hag2-score .hag2-ring text' ), function ( text ) {
			return parseInt( text.textContent, 10 ) || 0;
		} );
		// Score, menu of the page, number and dot in the admin menu.
		[ '.hag2-score', '.hag2-classic-sum', '.hag2-nav', '#toplevel_page_helloadmin-guard .wp-menu-name', '#admin-menu-inline-css' ].forEach( function ( selector ) {
			swap( fresh, selector );
		} );
		document.querySelectorAll( '.hag2-score .hag2-ring' ).forEach( function ( svg, i ) {
			hagRing( svg, scores[ i ] || 0 );
		} );
		document.querySelectorAll( '.hag2-toast' ).forEach( function ( old ) {
			old.remove();
		} );
		fresh.querySelectorAll( '.hag2-toast' ).forEach( function ( toast ) {
			document.querySelector( '.hag2-cont' ).appendChild( document.importNode( toast, true ) );
		} );
		// Messages of the save (server rules, another plugin that does the same).
		document.querySelectorAll( '.hag-notice' ).forEach( function ( old ) {
			old.remove();
		} );
		var end = document.querySelector( '.hag2 .wp-header-end' );
		var notices = fresh.querySelectorAll( '.hag-notice' );
		Array.prototype.slice.call( notices ).reverse().forEach( function ( notice ) {
			end.after( document.importNode( notice, true ) );
		} );
		if ( notices.length && window.jQuery ) {
			// WordPress adds the close buttons.
			window.jQuery( document ).trigger( 'wp-updates-notice-added' );
		}
	}
	function next() {
		if ( busy || ! queue.length ) {
			return;
		}
		var job = queue.shift();
		busy = true;
		window.fetch( job.url, { method: 'POST', credentials: 'same-origin', body: job.body } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'HTTP ' + response.status );
				}
				return response.text().then( function ( html ) {
					var fresh = new DOMParser().parseFromString( html, 'text/html' );
					busy = false;
					if ( fresh.querySelector( '.hag-tab-status' ) ) {
						show( fresh, job.row );
						if ( ! queue.length && fresh.querySelector( '.hag-check-now' ) && ! document.querySelector( '.hag-check-now' ) ) {
							// The check results ran out while the page was open: the reload runs the check.
							leaving = true;
							window.location.reload();
							return;
						}
						next();
					} else if ( fresh.querySelector( '.hag2' ) ) {
						// The login address needs a slug first: the server sends to its card.
						leaving = true;
						window.location.href = response.url.split( '#' )[ 0 ] + '#hag-login-url-card';
					} else {
						throw new Error( 'Not the plugin page' );
					}
				} );
			} )
			.catch( function () {
				// Signed out, a server error, a page open for too long: the reload shows the real state or the login form.
				if ( ! leaving ) {
					leaving = true;
					window.location.reload();
				}
			} );
	}
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( ! leaving && queue.length ) {
			event.preventDefault();
			return;
		}
		leaving = true;
	} );
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		var row = form.closest( '.hag2-row' );
		var action = form.querySelector( 'input[name="action"]' );
		if ( ! row || ! action || 'helloadmin_guard_toggle' !== action.value ) {
			return;
		}
		event.preventDefault();
		if ( row.hasAttribute( 'aria-busy' ) ) {
			return;
		}
		row.setAttribute( 'aria-busy', 'true' );
		// The switch moves at once, the rest follows the answer.
		var on = '1' === form.querySelector( 'input[name="on"]' ).value;
		var button = row.querySelector( '.hag2-tg' );
		button.classList.toggle( 'hag2-tg-on', on );
		button.setAttribute( 'aria-checked', on ? 'true' : 'false' );
		queue.push( { row: row.id, url: form.getAttribute( 'action' ), body: new URLSearchParams( new FormData( form ) ) } );
		next();
	} );
}() );

/* Info tab: search, group list and state filters hide the cards in the browser; nothing is sent. */
( function () {
	var search = document.getElementById( 'hag2-search' );
	var group = document.getElementById( 'hag2-group' );
	var chips = document.querySelectorAll( '.hag2-f' );
	if ( ! search || ! group ) {
		return;
	}
	var state = '';
	var apply = function () {
		var q = search.value.trim().toLowerCase();
		var shown = 0;
		document.querySelectorAll( '.hag2-grp' ).forEach( function ( box ) {
			var inGroup = ! group.value || box.getAttribute( 'data-group' ) === group.value;
			var visible = 0;
			box.querySelectorAll( '.hag2-item' ).forEach( function ( item ) {
				var ok = inGroup && ( ! state || item.getAttribute( 'data-state' ) === state ) && ( ! q || item.getAttribute( 'data-text' ).indexOf( q ) !== -1 );
				item.hidden = ! ok;
				visible += ok ? 1 : 0;
			} );
			box.hidden = 0 === visible;
			if ( visible && ( q || state ) ) {
				box.open = true;
			}
			shown += visible;
		} );
		var none = document.querySelector( '.hag2-nothing' );
		if ( none ) {
			none.hidden = shown > 0;
		}
	};
	search.addEventListener( 'input', apply );
	group.addEventListener( 'change', apply );
	chips.forEach( function ( chip ) {
		chip.addEventListener( 'click', function () {
			state = chip.getAttribute( 'data-state' );
			chips.forEach( function ( c ) {
				c.classList.toggle( 'hag2-f-on', c === chip );
				c.setAttribute( 'aria-pressed', c === chip ? 'true' : 'false' );
			} );
			apply();
		} );
	} );
}() );

/* A score ring moves from one number to its own and the number counts along; at once when the visitor asks for less
   motion. */
function hagRing( svg, from ) {
	var arc = svg.querySelector( '.hag2-arc' );
	var text = svg.querySelector( 'text' );
	var end = parseInt( text ? text.textContent : '', 10 );
	if ( ! arc || isNaN( end ) || from === end || ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) ) {
		return;
	}
	var circ = parseFloat( arc.getAttribute( 'stroke-dasharray' ).split( ' ' )[ 1 ] );
	var start = null;
	var draw = function ( value ) {
		arc.setAttribute( 'stroke-dasharray', ( circ * value / 100 ).toFixed( 1 ) + ' ' + circ );
		text.textContent = Math.round( value );
	};
	var step = function ( now ) {
		start = start || now;
		var t = Math.min( 1, ( now - start ) / 900 );
		draw( from + ( end - from ) * ( 1 - Math.pow( 1 - t, 3 ) ) );
		if ( t < 1 ) {
			window.requestAnimationFrame( step );
		}
	};
	draw( from );
	window.requestAnimationFrame( step );
}

/* Status and Info tabs: rings fill once on load. */
document.querySelectorAll( '.hag2 .hag2-ring' ).forEach( function ( svg ) {
	hagRing( svg, 0 );
} );

/* Share the result: a picture drawn in the browser (score, rank, plugin name; no site address), downloaded. */
( function () {
	// On the document: the score card is replaced after a switch.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.hag2-share' );
		if ( ! button ) {
			return;
		}
		var score = parseInt( button.getAttribute( 'data-score' ), 10 );
		var color = button.getAttribute( 'data-color' );
		var c = document.createElement( 'canvas' );
		c.width = 1200;
		c.height = 630;
		var x = c.getContext( '2d' );
		x.fillStyle = '#ffffff';
		x.fillRect( 0, 0, 1200, 630 );
		x.lineWidth = 22;
		x.strokeStyle = '#e8eaed';
		x.beginPath();
		x.arc( 300, 315, 170, 0, Math.PI * 2 );
		x.stroke();
		x.strokeStyle = color;
		x.lineCap = 'round';
		x.beginPath();
		x.arc( 300, 315, 170, -Math.PI / 2, -Math.PI / 2 + Math.PI * 2 * score / 100 );
		x.stroke();
		x.fillStyle = '#1d2327';
		x.textAlign = 'center';
		x.font = '600 130px -apple-system, Segoe UI, Roboto, sans-serif';
		x.fillText( String( score ), 300, 360 );
		x.textAlign = 'left';
		x.font = '600 64px -apple-system, Segoe UI, Roboto, sans-serif';
		x.fillText( button.getAttribute( 'data-rank' ), 560, 290 );
		x.font = '400 34px -apple-system, Segoe UI, Roboto, sans-serif';
		x.fillStyle = '#50575e';
		x.fillText( 'HelloAdmin Guard', 560, 360 );
		var a = document.createElement( 'a' );
		a.download = 'helloadmin-guard-' + score + '.png';
		a.href = c.toDataURL( 'image/png' );
		a.click();
	} );
}() );
