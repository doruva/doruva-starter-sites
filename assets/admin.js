/**
 * Doruva Starter Sites – admin screen.
 * Plain JavaScript; uses wp.apiFetch and wp.i18n only.
 */
( function ( wp, data ) {
	'use strict';

	if ( ! wp || ! data ) {
		return;
	}

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var apiFetch = wp.apiFetch;

	var state = {
		filter: 'all',
		demos: data.demos || [],
		summary: data.state || {},
		settings: data.settings || {},
		busy: false
	};

	/* ------------------------------------------------------------ helpers */
	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		attrs = attrs || {};
		Object.keys( attrs ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( value === null || value === undefined || value === false ) {
				return;
			}
			if ( key === 'class' ) {
				node.className = value;
			} else if ( key === 'text' ) {
				node.textContent = value;
			} else if ( key.indexOf( 'on' ) === 0 && typeof value === 'function' ) {
				node.addEventListener( key.slice( 2 ), value );
			} else {
				node.setAttribute( key, value === true ? '' : value );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child === null || child === undefined || child === false ) {
				return;
			}
			node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
		} );
		return node;
	}

	function icon( name ) {
		var paths = {
			eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			download: '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>',
			check: '<path d="M20 6 9 17l-5-5"/>',
			x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
			alert: '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
			monitor: '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/>',
			phone: '<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/>',
			trash: '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/>',
			external: '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>'
		};
		var span = el( 'span', { class: 'dss-icon', 'aria-hidden': 'true' } );
		span.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + ( paths[ name ] || '' ) + '</svg>';
		return span;
	}

	function demoBySlug( slug ) {
		for ( var i = 0; i < state.demos.length; i++ ) {
			if ( state.demos[ i ].slug === slug ) {
				return state.demos[ i ];
			}
		}
		return null;
	}

	/* -------------------------------------------------------------- state */
	function renderState() {
		var box = document.getElementById( 'dss-state' );
		if ( ! box ) {
			return;
		}
		box.innerHTML = '';
		var s = state.summary || {};
		if ( s.items > 0 ) {
			var demo = demoBySlug( s.demo );
			box.appendChild( el( 'span', { class: 'dss-chip dss-chip--ok' }, [
				icon( 'check' ),
				demo ? sprintf( /* translators: %s: demo name */ __( 'Imported: %s', 'doruva-starter-sites' ), demo.title ) : __( 'Demo content present', 'doruva-starter-sites' )
			] ) );
			box.appendChild( el( 'button', { type: 'button', class: 'dss-btn dss-btn--ghost', onclick: confirmReset }, [ icon( 'trash' ), __( 'Remove imported content', 'doruva-starter-sites' ) ] ) );
		} else {
			box.appendChild( el( 'span', { class: 'dss-chip' }, [ __( 'No demo content imported', 'doruva-starter-sites' ) ] ) );
		}
	}

	/* ------------------------------------------------------------ gallery */
	function render() {
		var app = document.getElementById( 'dss-app' );
		app.innerHTML = '';

		if ( ! data.theme.installed ) {
			app.appendChild( el( 'div', { class: 'dss-notice dss-notice--warn' }, [
				icon( 'alert' ),
				el( 'p', {}, [ __( 'Doruva Thema is not installed. The starter sites are built for it.', 'doruva-starter-sites' ), ' ', el( 'a', { href: data.theme.install, text: __( 'Install the theme', 'doruva-starter-sites' ) } ) ] )
			] ) );
		}

		var cats = data.categories || {};
		var filters = el( 'div', { class: 'dss-filters', role: 'group', 'aria-label': __( 'Filter by category', 'doruva-starter-sites' ) } );
		var all = [ [ 'all', __( 'All', 'doruva-starter-sites' ) ] ];
		Object.keys( cats ).forEach( function ( key ) {
			all.push( [ key, cats[ key ] ] );
		} );
		all.forEach( function ( pair ) {
			var count = pair[ 0 ] === 'all' ? state.demos.length : state.demos.filter( function ( d ) {
				return d.category === pair[ 0 ];
			} ).length;
			filters.appendChild( el( 'button', {
				type: 'button',
				class: 'dss-filter' + ( state.filter === pair[ 0 ] ? ' is-active' : '' ),
				'aria-pressed': state.filter === pair[ 0 ] ? 'true' : 'false',
				onclick: function () {
					state.filter = pair[ 0 ];
					render();
					var btn = document.querySelector( '.dss-filter.is-active' );
					if ( btn ) {
						btn.focus();
					}
				}
			}, [ pair[ 1 ], el( 'span', { class: 'dss-filter__count', text: String( count ) } ) ] ) );
		} );

		var toolbar = el( 'div', { class: 'dss-toolbar' }, [
			filters,
			el( 'p', { class: 'dss-toolbar__note', text: __( 'Each starter site sets the matching style variation, creates its pages, posts and menus, and imports optimised images.', 'doruva-starter-sites' ) } )
		] );
		app.appendChild( toolbar );

		var grid = el( 'ul', { class: 'dss-grid' } );
		state.demos.filter( function ( d ) {
			return state.filter === 'all' || d.category === state.filter;
		} ).forEach( function ( demo ) {
			grid.appendChild( card( demo ) );
		} );
		app.appendChild( grid );
		app.appendChild( settingsPanel() );
		renderState();
	}

	function card( demo ) {
		var imported = state.summary && state.summary.demo === demo.slug && state.summary.items > 0;
		var meta = [];
		if ( demo.pages ) {
			meta.push( sprintf( /* translators: %d: number of pages */ __( '%d pages', 'doruva-starter-sites' ), demo.pages ) );
		}
		if ( demo.posts ) {
			meta.push( sprintf( /* translators: %d: number of posts */ __( '%d posts', 'doruva-starter-sites' ), demo.posts ) );
		}
		if ( demo.images ) {
			meta.push( sprintf( /* translators: %d: number of images */ __( '%d images', 'doruva-starter-sites' ), demo.images ) );
		}
		return el( 'li', { class: 'dss-card' + ( imported ? ' is-imported' : '' ) }, [
			el( 'button', { type: 'button', class: 'dss-card__shot', onclick: function () {
				openPreview( demo );
			}, 'aria-label': sprintf( /* translators: %s: demo name */ __( 'Preview %s', 'doruva-starter-sites' ), demo.title ) }, [
				demo.thumb ? el( 'img', { src: demo.thumb, alt: '', loading: 'lazy', width: '600', height: '420' } ) : el( 'span', { class: 'dss-card__placeholder', text: demo.title } ),
				imported ? el( 'span', { class: 'dss-badge' }, [ icon( 'check' ), __( 'Imported', 'doruva-starter-sites' ) ] ) : null
			] ),
			el( 'div', { class: 'dss-card__body' }, [
				el( 'p', { class: 'dss-card__meta' }, [ el( 'span', { class: 'dss-chip', text: demo.categoryLbl } ) ] ),
				el( 'h2', { class: 'dss-card__title', text: demo.title } ),
				el( 'p', { class: 'dss-card__name', text: demo.name } ),
				el( 'p', { class: 'dss-card__desc', text: demo.description } ),
				meta.length ? el( 'p', { class: 'dss-card__counts', text: meta.join( ' · ' ) } ) : null,
				el( 'div', { class: 'dss-card__actions' }, [
					el( 'button', { type: 'button', class: 'dss-btn', onclick: function () {
						openPreview( demo );
					} }, [ icon( 'eye' ), __( 'Preview', 'doruva-starter-sites' ) ] ),
					el( 'button', { type: 'button', class: 'dss-btn dss-btn--primary', onclick: function () {
						openImport( demo );
					} }, [ icon( 'download' ), __( 'Import', 'doruva-starter-sites' ) ] )
				] )
			] )
		] );
	}

	/* ------------------------------------------------------------- dialogs */
	function dialog( labelId, children, extraClass ) {
		var dlg = el( 'dialog', { class: 'dss-dialog ' + ( extraClass || '' ), 'aria-labelledby': labelId }, children );
		dlg.addEventListener( 'close', function () {
			dlg.remove();
		} );
		dlg.addEventListener( 'cancel', function ( e ) {
			if ( state.busy ) {
				e.preventDefault();
			}
		} );
		document.body.appendChild( dlg );
		dlg.showModal();
		return dlg;
	}

	function closeButton( dlg ) {
		return el( 'button', { type: 'button', class: 'dss-dialog__close', 'aria-label': __( 'Close', 'doruva-starter-sites' ), onclick: function () {
			if ( ! state.busy ) {
				dlg.close();
			}
		} }, [ icon( 'x' ) ] );
	}

	function openPreview( demo ) {
		var mode = 'desktop';
		var frame = el( 'div', { class: 'dss-preview__frame is-desktop', tabindex: '0', 'aria-label': __( 'Scrollable page preview', 'doruva-starter-sites' ) } );
		function paint() {
			frame.innerHTML = '';
			frame.className = 'dss-preview__frame is-' + mode;
			var src = mode === 'mobile' && demo.mobile ? demo.mobile : ( demo.full || demo.thumb );
			if ( src ) {
				var img = el( 'img', { src: src, alt: sprintf( /* translators: %s: demo name */ __( 'Full-page preview of %s', 'doruva-starter-sites' ), demo.title ) } );
				// Full-page previews load from the media host; fall back to the bundled thumbnail.
				img.addEventListener( 'error', function () {
					if ( demo.thumb && img.getAttribute( 'src' ) !== demo.thumb ) {
						img.setAttribute( 'src', demo.thumb );
						frame.appendChild( el( 'p', { class: 'dss-muted dss-small dss-preview__note', text: __( 'The full-page preview could not be loaded; showing the thumbnail.', 'doruva-starter-sites' ) } ) );
					}
				} );
				frame.appendChild( img );
			}
		}
		var toggles = el( 'div', { class: 'dss-seg', role: 'group', 'aria-label': __( 'Device', 'doruva-starter-sites' ) } );
		[ [ 'desktop', __( 'Desktop', 'doruva-starter-sites' ), 'monitor' ], [ 'mobile', __( 'Mobile', 'doruva-starter-sites' ), 'phone' ] ].forEach( function ( m ) {
			var b = el( 'button', { type: 'button', 'aria-pressed': m[ 0 ] === mode ? 'true' : 'false', onclick: function () {
				mode = m[ 0 ];
				Array.prototype.forEach.call( toggles.children, function ( c ) {
					c.setAttribute( 'aria-pressed', 'false' );
				} );
				b.setAttribute( 'aria-pressed', 'true' );
				paint();
			} }, [ icon( m[ 2 ] ), m[ 1 ] ] );
			toggles.appendChild( b );
		} );
		var dlg;
		var head = el( 'div', { class: 'dss-dialog__head' }, [
			el( 'div', {}, [ el( 'p', { class: 'dss-eyebrow', text: demo.categoryLbl } ), el( 'h2', { id: 'dss-preview-title', class: 'dss-dialog__title', text: demo.title + ' — ' + demo.name } ) ] ),
			el( 'div', { class: 'dss-dialog__tools' }, [
				toggles,
				demo.previewUrl ? el( 'a', { class: 'dss-btn', href: demo.previewUrl, target: '_blank', rel: 'noopener' }, [ icon( 'external' ), __( 'Live demo', 'doruva-starter-sites' ) ] ) : null,
				el( 'button', { type: 'button', class: 'dss-btn dss-btn--primary', onclick: function () {
					dlg.close();
					openImport( demo );
				} }, [ icon( 'download' ), __( 'Import', 'doruva-starter-sites' ) ] )
			] )
		] );
		dlg = dialog( 'dss-preview-title', [ head, frame ], 'dss-dialog--preview' );
		head.appendChild( closeButton( dlg ) );
		paint();
	}

	function openImport( demo ) {
		var hasContent = state.summary && state.summary.items > 0;
		var resetBox = el( 'input', { type: 'checkbox', id: 'dss-reset', checked: hasContent ? true : null } );
		var steps = data.steps || {};
		var stepKeys = Object.keys( steps );
		var list = el( 'ol', { class: 'dss-steps' } );
		stepKeys.forEach( function ( key ) {
			list.appendChild( el( 'li', { 'data-step': key, class: 'is-pending' }, [ el( 'span', { class: 'dss-steps__dot', 'aria-hidden': 'true' } ), el( 'span', { class: 'dss-steps__label', text: steps[ key ] } ), el( 'span', { class: 'dss-steps__msg' } ) ] ) );
		} );
		var bar = el( 'div', { class: 'dss-progress', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': '0', 'aria-label': __( 'Import progress', 'doruva-starter-sites' ) }, [ el( 'span', { class: 'dss-progress__fill' } ) ] );
		var status = el( 'p', { class: 'dss-status', 'aria-live': 'polite' } );
		var startBtn = el( 'button', { type: 'button', class: 'dss-btn dss-btn--primary dss-btn--lg' }, [ icon( 'download' ), __( 'Start import', 'doruva-starter-sites' ) ] );
		var cancelBtn = el( 'button', { type: 'button', class: 'dss-btn dss-btn--lg', text: __( 'Cancel', 'doruva-starter-sites' ) } );
		var footer = el( 'div', { class: 'dss-dialog__foot' }, [ cancelBtn, startBtn ] );

		var intro = el( 'div', { class: 'dss-import__intro' }, [
			el( 'p', { text: __( 'The import will:', 'doruva-starter-sites' ) } ),
			el( 'ul', { class: 'dss-list' }, [
				el( 'li', { text: __( 'activate Doruva Thema and apply this style variation,', 'doruva-starter-sites' ) } ),
				el( 'li', { text: __( 'create pages, blog posts, categories and the navigation menu,', 'doruva-starter-sites' ) } ),
				el( 'li', { text: __( 'add the photos and videos to your media library,', 'doruva-starter-sites' ) } ),
				el( 'li', { text: __( 'set the site title, logo, homepage and posts page.', 'doruva-starter-sites' ) } )
			] ),
			el( 'p', { class: 'dss-media-note' }, [ demo.mediaLocal ?
				__( 'The photos and videos are taken from the media pack in wp-content/uploads/doruva-demo-assets/; nothing is downloaded.', 'doruva-starter-sites' ) :
				sprintf( /* translators: 1: download size, 2: host name */ __( 'The photos and videos (%1$s) are downloaded from %2$s when you click Start import. Only the file is requested; no personal data is sent.', 'doruva-starter-sites' ), demo.mediaSize || '?', demo.mediaHost || 'doruva.com' ) ] ),
			el( 'p', { class: 'dss-muted', text: __( 'Your existing posts and pages are not changed. Everything the importer creates is tracked and can be removed again.', 'doruva-starter-sites' ) } ),
			el( 'label', { class: 'dss-check', for: 'dss-reset' }, [ resetBox, el( 'span', {}, [ el( 'strong', { text: __( 'Remove previously imported demo content first', 'doruva-starter-sites' ) } ), el( 'small', { text: __( 'Only removes items created by this plugin. Recommended when switching demos.', 'doruva-starter-sites' ) } ) ] ) ] )
		] );

		var body = el( 'div', { class: 'dss-dialog__body' }, [ intro, el( 'div', { class: 'dss-import__run', hidden: true }, [ bar, list, status ] ) ] );
		var dlg = dialog( 'dss-import-title', [
			el( 'div', { class: 'dss-dialog__head' }, [ el( 'div', {}, [ el( 'p', { class: 'dss-eyebrow', text: __( 'Import starter site', 'doruva-starter-sites' ) } ), el( 'h2', { id: 'dss-import-title', class: 'dss-dialog__title', text: demo.title + ' — ' + demo.name } ) ] ) ] ),
			body,
			footer
		], 'dss-dialog--import' );
		dlg.querySelector( '.dss-dialog__head' ).appendChild( closeButton( dlg ) );

		cancelBtn.addEventListener( 'click', function () {
			if ( ! state.busy ) {
				dlg.close();
			}
		} );

		function mark( step, cls, msg ) {
			var li = list.querySelector( '[data-step="' + step + '"]' );
			if ( li ) {
				li.className = cls;
				if ( msg !== undefined ) {
					li.querySelector( '.dss-steps__msg' ).textContent = msg;
				}
			}
		}
		function setProgress( step, offset ) {
			var idx = stepKeys.indexOf( step );
			var pct = Math.round( 100 * Math.max( idx, 0 ) / stepKeys.length );
			if ( step === 'images' && offset && demo.images ) {
				pct += Math.round( ( 100 / stepKeys.length ) * Math.min( offset / demo.images, 1 ) );
			}
			if ( step === '' ) {
				pct = 100;
			}
			bar.setAttribute( 'aria-valuenow', String( pct ) );
			bar.firstChild.style.width = pct + '%';
		}

		startBtn.addEventListener( 'click', function () {
			state.busy = true;
			intro.hidden = true;
			body.querySelector( '.dss-import__run' ).hidden = false;
			startBtn.disabled = true;
			cancelBtn.disabled = true;
			status.textContent = __( 'Importing… please keep this window open.', 'doruva-starter-sites' );
			wantReset = !! resetBox.checked;
			run( stepKeys[ 0 ], 0 );
		} );

		var retryBtn = el( 'button', { type: 'button', class: 'dss-btn dss-btn--primary dss-btn--lg', hidden: true }, [ __( 'Try again', 'doruva-starter-sites' ) ] );
		footer.appendChild( retryBtn );
		var failed = null;
		var wantReset = false;
		retryBtn.addEventListener( 'click', function () {
			if ( ! failed ) {
				return;
			}
			state.busy = true;
			retryBtn.hidden = true;
			cancelBtn.disabled = true;
			status.textContent = __( 'Importing… please keep this window open.', 'doruva-starter-sites' );
			status.className = 'dss-status';
			var again = failed;
			failed = null;
			run( again.step, again.offset, again.reset );
		} );

		function run( step, offset, reset ) {
			mark( step, 'is-active', step === 'media' ? ( demo.mediaLocal ?
				__( 'Unpacking the local media pack…', 'doruva-starter-sites' ) :
				sprintf( /* translators: %s: download size */ __( 'Downloading %s… this can take a minute.', 'doruva-starter-sites' ), demo.mediaSize || '' ) ) : undefined );
			setProgress( step, offset );
			apiFetch( {
				path: '/doruva-ss/v1/import',
				method: 'POST',
				data: { demo: demo.slug, step: step, offset: offset || 0, reset: step === 'prepare' && wantReset }
			} ).then( function ( res ) {
				if ( res.next === step ) {
					mark( step, 'is-active', res.message );
					run( step, res.offset, false );
					return;
				}
				mark( step, 'is-done', res.message );
				if ( res.done ) {
					finished( res );
					return;
				}
				run( res.next, 0, false );
			} ).catch( function ( err ) {
				state.busy = false;
				failed = { step: step, offset: offset, reset: reset };
				mark( step, 'is-error', ( err && err.message ) || __( 'Something went wrong.', 'doruva-starter-sites' ) );
				status.textContent = step === 'media' ?
					__( 'Nothing on your site was changed. Fix the problem above and click Try again.', 'doruva-starter-sites' ) :
					__( 'The import stopped. Click Try again to continue from this step, or close this window and remove the imported content.', 'doruva-starter-sites' );
				status.className = 'dss-status is-error';
				cancelBtn.disabled = false;
				cancelBtn.textContent = __( 'Close', 'doruva-starter-sites' );
				retryBtn.hidden = false;
				retryBtn.focus();
				refresh();
			} );
		}

		function finished( res ) {
			state.busy = false;
			setProgress( '', 0 );
			status.textContent = __( 'Done! Your new site is ready.', 'doruva-starter-sites' );
			status.className = 'dss-status is-ok';
			footer.innerHTML = '';
			footer.appendChild( el( 'a', { class: 'dss-btn dss-btn--lg', href: ( res.links && res.links.editor ) || data.links.editor }, [ __( 'Customize in the Site Editor', 'doruva-starter-sites' ) ] ) );
			footer.appendChild( el( 'a', { class: 'dss-btn dss-btn--primary dss-btn--lg', href: ( res.links && res.links.site ) || data.links.site, target: '_blank', rel: 'noopener' }, [ icon( 'external' ), __( 'View your site', 'doruva-starter-sites' ) ] ) );
			refresh();
		}
	}

	function confirmReset() {
		var dlg;
		var go = el( 'button', { type: 'button', class: 'dss-btn dss-btn--danger dss-btn--lg' }, [ icon( 'trash' ), __( 'Remove imported content', 'doruva-starter-sites' ) ] );
		var no = el( 'button', { type: 'button', class: 'dss-btn dss-btn--lg', text: __( 'Keep it', 'doruva-starter-sites' ) } );
		var msg = el( 'p', { class: 'dss-status', 'aria-live': 'polite' } );
		dlg = dialog( 'dss-reset-title', [
			el( 'div', { class: 'dss-dialog__head' }, [ el( 'h2', { id: 'dss-reset-title', class: 'dss-dialog__title', text: __( 'Remove imported demo content?', 'doruva-starter-sites' ) } ) ] ),
			el( 'div', { class: 'dss-dialog__body' }, [
				el( 'p', { text: sprintf( /* translators: %d: number of items */ __( '%d items created by the importer (pages, posts, images, menus, header and footer) will be permanently deleted. Site title, homepage and logo settings are restored. Content you created yourself is not touched.', 'doruva-starter-sites' ), state.summary.items || 0 ) } ),
				msg
			] ),
			el( 'div', { class: 'dss-dialog__foot' }, [ no, go ] )
		], 'dss-dialog--small' );
		no.addEventListener( 'click', function () {
			dlg.close();
		} );
		go.addEventListener( 'click', function () {
			state.busy = true;
			go.disabled = true;
			no.disabled = true;
			msg.textContent = __( 'Removing…', 'doruva-starter-sites' );
			apiFetch( { path: '/doruva-ss/v1/reset', method: 'POST' } ).then( function ( res ) {
				state.busy = false;
				state.summary = res.state;
				msg.textContent = sprintf( /* translators: %d: number of items */ __( 'Removed %d items.', 'doruva-starter-sites' ), res.removed );
				msg.className = 'dss-status is-ok';
				render();
				window.setTimeout( function () {
					dlg.close();
				}, 900 );
			} ).catch( function ( err ) {
				state.busy = false;
				no.disabled = false;
				msg.textContent = ( err && err.message ) || __( 'Something went wrong.', 'doruva-starter-sites' );
				msg.className = 'dss-status is-error';
			} );
		} );
	}

	function refresh() {
		apiFetch( { path: '/doruva-ss/v1/demos' } ).then( function ( res ) {
			state.summary = res.state;
			state.demos = res.demos;
			render();
		} );
	}

	/* ------------------------------------------------------------ settings */
	function toggle( key, label, help ) {
		var id = 'dss-set-' + key;
		var input = el( 'input', { type: 'checkbox', id: id, role: 'switch', class: 'dss-switch__input', checked: state.settings[ key ] ? true : null } );
		var note = el( 'span', { class: 'dss-switch__saved', 'aria-live': 'polite' } );
		input.addEventListener( 'change', function () {
			var payload = {};
			payload[ key ] = input.checked;
			note.textContent = __( 'Saving…', 'doruva-starter-sites' );
			apiFetch( { path: '/doruva-ss/v1/settings', method: 'POST', data: payload } ).then( function ( res ) {
				state.settings.purge = res.purge;
				note.textContent = __( 'Saved', 'doruva-starter-sites' );
			} ).catch( function () {
				input.checked = ! input.checked;
				note.textContent = __( 'Could not save', 'doruva-starter-sites' );
			} );
		} );
		return el( 'div', { class: 'dss-switch' }, [
			input,
			el( 'label', { for: id, class: 'dss-switch__label' }, [ el( 'span', { class: 'dss-switch__track', 'aria-hidden': 'true' } ), el( 'span', {}, [ el( 'strong', { text: label } ), el( 'small', { text: help } ) ] ) ] ),
			note
		] );
	}

	function settingsPanel() {
		return el( 'details', { class: 'dss-settings' }, [
			el( 'summary', {}, [ __( 'Settings', 'doruva-starter-sites' ) ] ),
			el( 'div', { class: 'dss-settings__body' }, [
				toggle( 'purge', __( 'Delete imported demo content when the plugin is deleted', 'doruva-starter-sites' ), __( 'Off by default: deleting the plugin removes only its settings and tracking data, and your imported pages stay.', 'doruva-starter-sites' ) ),
				el( 'p', { class: 'dss-muted dss-small', text: sprintf( /* translators: %s: URL */ __( 'Demo photos and videos are downloaded from %s only when you start an import, or taken from wp-content/uploads/doruva-demo-assets/ when a pack is there. They come from Unsplash and Pexels under their free licences (see demos/CREDITS.md); replace them with your own images before launch.', 'doruva-starter-sites' ), data.assetBase || '' ) } )
			] )
		] );
	}

	wp.domReady( render );
}( window.wp, window.doruvaSS ) );
