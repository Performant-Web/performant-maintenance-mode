( function ( wp, $ ) {
	const { __ } = wp.i18n;
	const apiFetch = wp.apiFetch;
	const base = '/performant-maintenance/v1';

	function $1( sel, root ) {
		return ( root || document ).querySelector( sel );
	}

	function clearErrors( form ) {
		form.querySelectorAll( '[aria-invalid]' ).forEach( ( el ) => el.removeAttribute( 'aria-invalid' ) );
	}

	function status( form, text ) {
		$1( '.perfmaint-status', form ).textContent = text;
	}

	// Send one request for a form: disabled button and spinner while saving, then Saved. or the error.
	async function send( form, request, onDone ) {
		const button = $1( 'button[type="submit"]', form );
		const spinner = $1( '.spinner', form );
		// Disabling the focused button drops focus to the page; a keyboard user gets it back after the save.
		const hadFocus = button.ownerDocument.activeElement === button;
		clearErrors( form );
		status( form, '' );
		button.disabled = true;
		spinner.classList.add( 'is-active' );
		try {
			const result = await apiFetch( request );
			status( form, __( 'Saved.', 'performant-maintenance-mode' ) );
			if ( onDone ) {
				onDone( result );
			}
		} catch ( error ) {
			const field = error && error.data && error.data.field;
			const target = field && $1( '[data-field="' + field + '"]', form );
			status( form, __( "Couldn't save. Nothing was changed; try again.", 'performant-maintenance-mode' ) + ' ' + ( ( error && error.message ) || '' ) );
			if ( target ) {
				target.setAttribute( 'aria-invalid', 'true' );
				target.focus();
			}
		}
		button.disabled = false;
		spinner.classList.remove( 'is-active' );
		const active = button.ownerDocument.activeElement;
		if ( hadFocus && ( ! active || active === button.ownerDocument.body ) ) {
			button.focus();
		}
	}

	function post( path, data ) {
		return { path: base + path, method: 'POST', data };
	}

	function reloadPreview() {
		const frame = $1( '.perfmaint-preview iframe' );
		if ( frame ) {
			frame.src = frame.src;
		}
	}

	function value( form, key ) {
		return $1( '[data-field="' + key + '"]', form );
	}

	const kinds = { working: 'success', could_not_check: 'error' };

	// Fill the result box; text is set with textContent, never as HTML.
	// learn is the guide address; it becomes a "Learn more" link opened in a new tab.
	function showResult( box, notice, title, help, checkedAt, learn ) {
		box.className = 'perfmaint-result' + ( notice ? ' notice inline notice-' + notice : '' );
		box.textContent = '';
		const learnText = learn ? __( 'Learn more', 'performant-maintenance-mode' ) : '';
		const lines = [ [ title, true ], [ help, false ], [ learnText, false, learn ], [ checkedAt, false ] ];
		lines.forEach( ( [ text, strong, href ] ) => {
			if ( ! text ) {
				return;
			}
			const p = document.createElement( 'p' );
			if ( href ) {
				const a = document.createElement( 'a' );
				a.href = href;
				a.target = '_blank';
				a.rel = 'noopener';
				a.textContent = text;
				p.appendChild( a );
			} else if ( strong ) {
				const b = document.createElement( 'strong' );
				b.textContent = text;
				p.appendChild( b );
			} else {
				p.textContent = text;
			}
			box.appendChild( p );
		} );
	}

	const handByHand = () => __( 'Your change is saved. To check by hand, open your site in a private browser window.', 'performant-maintenance-mode' );

	// Ask POST /check and show the answer; a switch is never slowed by it because it runs after the save.
	async function runCheck() {
		const box = $1( '.perfmaint-result' );
		const button = $1( '#perfmaint-check-button' );
		const spinner = $1( '#perfmaint-check .spinner' );
		if ( ! box || button.disabled ) {
			return;
		}
		button.disabled = true;
		spinner.classList.add( 'is-active' );
		showResult( box, '', __( 'Checking your home page as a signed-out visitor…', 'performant-maintenance-mode' ) );
		try {
			const result = await apiFetch( post( '/check', {} ) );
			const notice = kinds[ result.result ] || 'warning';
			showResult( box, notice, result.message.title, result.message.help, __( 'Checked just now.', 'performant-maintenance-mode' ), result.message.learn );
		} catch ( error ) {
			if ( error && ( error.data && ( error.data.status === 401 || error.data.status === 403 ) || /^rest_forbidden/.test( error.code || '' ) ) ) {
				showResult( box, 'error', __( "Couldn't check: you no longer have permission.", 'performant-maintenance-mode' ) );
			} else {
				showResult( box, 'error', __( "Couldn't check what visitors see: the request failed.", 'performant-maintenance-mode' ), handByHand() );
			}
		}
		button.disabled = false;
		spinner.classList.remove( 'is-active' );
	}

	function init() {
		const modeForm = $1( '#perfmaint-mode-form' );
		const pageForm = $1( '#perfmaint-page-form' );
		const accessForm = $1( '#perfmaint-access-form' );
		const scheduleForm = $1( '#perfmaint-schedule-form' );
		if ( ! modeForm || ! pageForm || ! accessForm || ! scheduleForm ) {
			return;
		}

		modeForm.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			const mode = $1( 'input[name="perfmaint_mode"]:checked', modeForm ).value;
			send( modeForm, post( '/mode', { mode } ), () => {
				reloadPreview();
				runCheck();
			} );
		} );
		$1( '#perfmaint-check-button' ).addEventListener( 'click', runCheck );

		$( '.perfmaint-colour', pageForm ).wpColorPicker();

		pageForm.querySelectorAll( '.perfmaint-image' ).forEach( ( cell ) => {
			const thumb = $1( '.perfmaint-thumb', cell );
			const remove = $1( '.perfmaint-remove', cell );
			$1( '.perfmaint-choose', cell ).addEventListener( 'click', () => {
				const frame = wp.media( { library: { type: 'image' }, multiple: false } );
				frame.on( 'select', () => {
					const item = frame.state().get( 'selection' ).first().toJSON();
					const size = item.sizes && item.sizes.thumbnail ? item.sizes.thumbnail : item;
					cell.dataset.id = item.id;
					thumb.innerHTML = '';
					const img = document.createElement( 'img' );
					img.src = size.url;
					img.alt = '';
					thumb.appendChild( img );
					remove.hidden = false;
				} );
				frame.open();
			} );
			remove.addEventListener( 'click', () => {
				cell.dataset.id = '0';
				thumb.innerHTML = '';
				remove.hidden = true;
			} );
		} );

		pageForm.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			const data = {
				heading: value( pageForm, 'heading' ).value,
				text: value( pageForm, 'text' ).value,
				logo_id: parseInt( value( pageForm, 'logo_id' ).dataset.id, 10 ) || 0,
				background_id: parseInt( value( pageForm, 'background_id' ).dataset.id, 10 ) || 0,
				background_color: value( pageForm, 'background_color' ).value.trim(),
				accent_color: value( pageForm, 'accent_color' ).value.trim(),
				sign_in_link: value( pageForm, 'sign_in_link' ).checked,
				login_form: value( pageForm, 'login_form' ).checked,
			};
			send( pageForm, post( '/settings', data ), reloadPreview );
		} );

		// The state line and cron warning are drawn by the server, so reload to show the new state.
		scheduleForm.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			const data = {
				window_start: value( scheduleForm, 'window_start' ).value,
				window_end: value( scheduleForm, 'window_end' ).value,
			};
			send( scheduleForm, post( '/settings', data ), () => window.location.reload() );
		} );

		const link = $1( '#perfmaint-link' );
		$1( '#perfmaint-copy' ).addEventListener( 'click', async () => {
			try {
				await navigator.clipboard.writeText( link.value );
				status( accessForm, __( 'Copied.', 'performant-maintenance-mode' ) );
			} catch ( e ) {
				link.focus();
				link.select();
			}
		} );
		const diagnostics = $1( '#perfmaint-diagnostics' );
		const diagnosticsStatus = $1( '#perfmaint-diagnostics-status' );
		$1( '#perfmaint-copy-diagnostics' ).addEventListener( 'click', async () => {
			try {
				await navigator.clipboard.writeText( diagnostics.value );
				diagnosticsStatus.textContent = __( 'Copied.', 'performant-maintenance-mode' );
			} catch ( e ) {
				diagnostics.focus();
				diagnostics.select();
				diagnosticsStatus.textContent = __( 'Press Ctrl+C (Cmd+C on a Mac) to copy.', 'performant-maintenance-mode' );
			}
		} );
		$1( '#perfmaint-replace' ).addEventListener( 'click', () => {
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( __( 'Anyone using the old link will see the page again. Replace it?', 'performant-maintenance-mode' ) ) ) {
				return;
			}
			send( accessForm, post( '/token', {} ), ( result ) => {
				link.value = result.link;
			} );
		} );

		accessForm.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			const roles = Array.from( accessForm.querySelectorAll( '.perfmaint-role:checked:not(:disabled)' ) ).map( ( el ) => el.value );
			const paths = value( accessForm, 'paths' ).value.split( '\n' ).map( ( line ) => line.trim() ).filter( Boolean );
			send( accessForm, post( '/settings', { roles, paths, keep_data: value( accessForm, 'keep_data' ).checked } ) );
		} );
	}

	wp.domReady( init );
}( window.wp, window.jQuery ) );
