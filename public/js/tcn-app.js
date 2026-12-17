/**
 * Three County News — Advertiser Platform front-end app.
 * Vanilla JS, no build step, no dependencies. Every write goes through the
 * REST API with the nonce TCN_CONFIG supplies; every price shown here is a
 * preview only — the server re-derives the real price on every call.
 */
( function () {
	'use strict';

	if ( typeof window.TCN_CONFIG === 'undefined' ) {
		return;
	}
	var cfg = window.TCN_CONFIG;

	/* ---------------------------- helpers ---------------------------- */

	function api( path, opts ) {
		opts = opts || {};
		var headers = opts.headers || {};
		headers['X-WP-Nonce'] = cfg.nonce;
		if ( ! ( opts.body instanceof FormData ) && opts.body ) {
			headers['Content-Type'] = 'application/json';
		}
		return fetch( cfg.restUrl + path, {
			method: opts.method || 'GET',
			headers: headers,
			credentials: 'same-origin',
			body: opts.body,
		} ).then( function ( res ) {
			return res.json().catch( function () {
				return {};
			} ).then( function ( data ) {
				if ( ! res.ok ) {
					var err = new Error( data && data.message ? data.message : cfg.i18n.error );
					err.data = data;
					throw err;
				}
				return data;
			} );
		} );
	}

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
			} else if ( key === 'html' ) {
				node.innerHTML = value;
			} else if ( key.indexOf( 'on' ) === 0 && typeof value === 'function' ) {
				node.addEventListener( key.slice( 2 ).toLowerCase(), value );
			} else {
				node.setAttribute( key, value );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( typeof child === 'string' ) {
				node.appendChild( document.createTextNode( child ) );
			} else if ( child ) {
				node.appendChild( child );
			}
		} );
		return node;
	}

	function money( n ) {
		return cfg.currency + Number( n || 0 ).toFixed( 2 );
	}

	function notice( container, type, message ) {
		container.innerHTML = '';
		container.appendChild( el( 'div', { class: 'tcn-notice tcn-notice-' + type }, [ message ] ) );
	}

	function clearNotice( container ) {
		container.innerHTML = '';
	}

	function badge( status ) {
		var map = {
			publish: [ 'active', 'Active' ],
			draft: [ 'draft', 'Draft' ],
			'tcn-paused': [ 'paused', 'Paused' ],
			'tcn-expired': [ 'expired', 'Expired' ],
			active: [ 'active', 'Active' ],
			expired: [ 'expired', 'Expired' ],
			cancelled: [ 'expired', 'Cancelled' ],
		};
		var m = map[ status ] || [ 'draft', status ];
		return el( 'span', { class: 'tcn-badge tcn-badge-' + m[0] }, [ m[1] ] );
	}

	function formatDate( str ) {
		if ( ! str ) return '';
		var d = new Date( str.replace( ' ', 'T' ) );
		if ( isNaN( d.getTime() ) ) return str;
		return d.toLocaleDateString( undefined, { year: 'numeric', month: 'short', day: 'numeric' } );
	}

	/* ============================== BUILDER ============================== */

	function initBuilder( root ) {
		var grid = root.querySelector( '#tcn-placements-grid' );
		var noticeArea = root.querySelector( '#tcn-notice-area' );
		var summaryBody = root.querySelector( '#tcn-summary-body' );

		var state = { placements: [], durations: [], selected: null, durationId: null, quantity: 1, quoteTimer: null };

		grid.innerHTML = '<p class="tcn-hint">' + cfg.i18n.loading + '</p>';

		api( 'placements' ).then( function ( data ) {
			state.placements = data.placements;
			state.durations = data.durations;
			renderGrid();
		} ).catch( function ( e ) {
			notice( noticeArea, 'error', e.message );
		} );

		function renderGrid() {
			grid.innerHTML = '';
			if ( ! state.placements.length ) {
				grid.appendChild( el( 'p', { class: 'tcn-hint' }, [ 'No placements are available for purchase right now.' ] ) );
				return;
			}
			state.placements.forEach( function ( p ) {
				grid.appendChild( renderCard( p ) );
			} );
		}

		function renderCard( p ) {
			var isSelected = state.selected && state.selected.id === p.id;
			var soldOut = p.remaining !== null && p.remaining <= 0;
			var firstDurationId = state.durations.length ? state.durations[0].id : null;
			var displayPrice = p.prices[ firstDurationId ] !== undefined ? p.prices[ firstDurationId ] : null;

			var card = el( 'div', {
				class: 'tcn-glass tcn-placement-card tcn-card-interactive' + ( isSelected ? ' tcn-card-selected' : '' ),
				tabindex: '0',
				role: 'button',
				'aria-pressed': isSelected ? 'true' : 'false',
				onClick: function () {
					if ( soldOut || isSelected ) return; // already expanded — let clicks on the select/quantity inside it behave normally instead of tearing the card down
					state.selected = p;
					state.durationId = state.durations.length ? state.durations[0].id : null;
					state.quantity = 1;
					renderGrid();
					renderControls();
				},
				onKeydown: function ( e ) {
					if ( e.target !== card ) return; // don't hijack keystrokes inside the duration/quantity controls
					if ( e.key === 'Enter' || e.key === ' ' ) {
						e.preventDefault();
						card.click();
					}
				},
			}, [
				el( 'div', { class: 'tcn-eyebrow' }, [ isSelected ? 'Selected' : 'Placement' ] ),
				el( 'div', { class: 'tcn-name' }, [ p.name ] ),
				el( 'div', { class: 'tcn-meta' }, [ p.width_px + '×' + p.height_px + ' · ' + p.allowed_formats.toUpperCase() + ' · max ' + p.max_file_size_kb + 'KB' ] ),
				displayPrice !== null
					? el( 'div', { class: 'tcn-price' }, [ money( displayPrice ), el( 'small', {}, [ ' / ' + ( state.durations[0] ? state.durations[0].label : '' ) ] ) ] )
					: el( 'div', { class: 'tcn-hint' }, [ 'No pricing configured' ] ),
				p.remaining !== null
					? el( 'div', { class: 'tcn-remaining' }, [ soldOut ? cfg.i18n.soldOut : p.remaining + ' ' + cfg.i18n.remaining ] )
					: null,
			] );

			if ( isSelected ) {
				var controls = el( 'div', { class: 'tcn-stack', style: 'margin-top:16px;', id: 'tcn-card-controls' } );
				card.appendChild( controls );
			}

			return card;
		}

		function renderControls() {
			renderGrid();
			var controls = grid.querySelector( '#tcn-card-controls' );
			if ( ! controls || ! state.selected ) return;

			var durationSelect = el( 'select', { class: 'tcn-select', onChange: function ( e ) {
				state.durationId = parseInt( e.target.value, 10 );
				queueQuote();
			} }, state.durations.map( function ( d ) {
				return el( 'option', { value: d.id, selected: d.id === state.durationId ? 'selected' : null }, [ d.label ] );
			} ) );

			var qtyInput = el( 'input', {
				class: 'tcn-input', type: 'number', min: '1', value: String( state.quantity ),
				style: 'max-width:100px;',
				onInput: function ( e ) {
					state.quantity = Math.max( 1, parseInt( e.target.value, 10 ) || 1 );
					queueQuote();
				},
			} );

			controls.appendChild( el( 'div', { class: 'tcn-field' }, [ el( 'label', { class: 'tcn-label' }, [ 'Duration' ] ), durationSelect ] ) );
			controls.appendChild( el( 'div', { class: 'tcn-field' }, [ el( 'label', { class: 'tcn-label' }, [ 'Quantity' ] ), qtyInput ] ) );

			queueQuote();
		}

		function queueQuote() {
			clearTimeout( state.quoteTimer );
			summaryBody.innerHTML = '<span class="tcn-spinner"></span>';
			state.quoteTimer = setTimeout( fetchQuote, 300 );
		}

		function fetchQuote() {
			if ( ! state.selected || ! state.durationId ) return;
			api( 'quote', {
				method: 'POST',
				body: JSON.stringify( { placement_id: state.selected.id, duration_id: state.durationId, quantity: state.quantity } ),
			} ).then( renderSummary ).catch( function ( e ) {
				summaryBody.innerHTML = '';
				summaryBody.appendChild( el( 'div', { class: 'tcn-notice tcn-notice-error' }, [ e.message ] ) );
			} );
		}

		function renderSummary( quote ) {
			summaryBody.innerHTML = '';
			var duration = state.durations.filter( function ( d ) { return d.id === state.durationId; } )[0];

			summaryBody.appendChild( el( 'div', { class: 'tcn-summary-row' }, [ state.selected.name + ' × ' + quote.quantity, el( 'b', {}, [ money( quote.unit_price * quote.quantity ) ] ) ] ) );
			if ( duration ) {
				summaryBody.appendChild( el( 'div', { class: 'tcn-summary-row' }, [ 'Duration', el( 'b', {}, [ duration.label ] ) ] ) );
			}
			summaryBody.appendChild( el( 'div', { class: 'tcn-summary-row tcn-summary-total' }, [ 'Total due', el( 'b', {}, [ money( quote.total_price ) ] ) ] ) );

			var btn = el( 'button', { class: 'tcn-btn tcn-btn-primary tcn-btn-block', style: 'margin-top:16px;' }, [ cfg.i18n.addToCart ] );
			btn.addEventListener( 'click', function () {
				if ( ! cfg.isLoggedIn ) {
					window.location.href = cfg.loginUrl;
					return;
				}
				btn.disabled = true;
				btn.innerHTML = '<span class="tcn-spinner"></span>';
				api( 'cart/add', {
					method: 'POST',
					body: JSON.stringify( { placement_id: state.selected.id, duration_id: state.durationId, quantity: state.quantity } ),
				} ).then( function ( res ) {
					window.location.href = res.checkout_url;
				} ).catch( function ( e ) {
					btn.disabled = false;
					btn.textContent = cfg.i18n.addToCart;
					notice( noticeArea, 'error', e.message );
				} );
			} );
			summaryBody.appendChild( btn );
		}
	}

	/* ============================= DASHBOARD ============================= */

	function initDashboard( root ) {
		var noticeArea = root.querySelector( '#tcn-notice-area' );
		var tabs = root.querySelectorAll( '.tcn-tab' );
		var panels = {};
		root.querySelectorAll( '.tcn-tab-panel' ).forEach( function ( p ) {
			panels[ p.getAttribute( 'data-panel' ) ] = p;
		} );

		var placementsCache = null;
		function getPlacements() {
			if ( placementsCache ) return Promise.resolve( placementsCache );
			return api( 'placements' ).then( function ( data ) {
				placementsCache = data.placements;
				return placementsCache;
			} );
		}

		var loaders = {
			overview: loadOverview,
			packages: loadPackages,
			ads: loadAds,
			analytics: loadAnalytics,
			orders: loadOrders,
			account: loadAccount,
		};
		var loaded = {};

		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				var name = tab.getAttribute( 'data-tab' );
				tabs.forEach( function ( t ) {
					t.classList.toggle( 'is-active', t === tab );
					t.setAttribute( 'aria-selected', t === tab ? 'true' : 'false' );
				} );
				Object.keys( panels ).forEach( function ( key ) {
					panels[ key ].hidden = key !== name;
				} );
				if ( ! loaded[ name ] ) {
					loaded[ name ] = true;
					loaders[ name ] && loaders[ name ]( panels[ name ] );
				}
			} );
		} );

		loaded.overview = true;
		loadOverview( panels.overview );

		/* ---------- overview ---------- */
		function loadOverview( panel ) {
			panel.innerHTML = '<p class="tcn-hint">' + cfg.i18n.loading + '</p>';
			api( 'dashboard/summary' ).then( function ( s ) {
				panel.innerHTML = '';
				var grid = el( 'div', { class: 'tcn-grid' }, [
					statCard( 'Active packages', s.active_packages ),
					statCard( 'Expiring within 7 days', s.expiring_soon ),
					statCard( 'Total clicks (30d)', s.total_clicks_30d ),
				] );
				panel.appendChild( grid );
			} ).catch( function ( e ) { notice( noticeArea, 'error', e.message ); } );
		}
		function statCard( label, value ) {
			return el( 'div', { class: 'tcn-glass tcn-stat' }, [
				el( 'div', { class: 'tcn-eyebrow' }, [ label ] ),
				el( 'div', { class: 'tcn-num' }, [ String( value ) ] ),
			] );
		}

		/* ---------- packages ---------- */
		function loadPackages( panel ) {
			panel.innerHTML = '<p class="tcn-hint">' + cfg.i18n.loading + '</p>';
			api( 'packages' ).then( function ( list ) {
				panel.innerHTML = '';
				if ( ! list.length ) {
					panel.appendChild( el( 'div', { class: 'tcn-panel tcn-table-empty' }, [ 'No packages yet — build one from the package builder.' ] ) );
					return;
				}
				var rows = list.map( function ( p ) {
					var actions = el( 'div', { class: 'tcn-row', style: 'gap:8px;' } );
					if ( p.renewable ) {
						var renewBtn = el( 'button', { class: 'tcn-btn tcn-btn-ghost tcn-btn-sm' }, [ 'Renew' ] );
						renewBtn.addEventListener( 'click', function () {
							renewBtn.disabled = true;
							api( 'packages/' + p.id + '/renew', { method: 'POST', body: JSON.stringify( {} ) } )
								.then( function ( res ) { window.location.href = res.checkout_url; } )
								.catch( function ( e ) { renewBtn.disabled = false; notice( noticeArea, 'error', e.message ); } );
						} );
						actions.appendChild( renewBtn );
					}
					if ( ! p.ad && 'active' === p.status ) {
						var addAdBtn = el( 'button', { class: 'tcn-btn tcn-btn-primary tcn-btn-sm' }, [ 'Add ad' ] );
						addAdBtn.addEventListener( 'click', function () {
							root.querySelector( '.tcn-tab[data-tab="ads"]' ).click();
							window.setTimeout( function () { startNewAd( panels.ads, p ); }, 50 );
						} );
						actions.appendChild( addAdBtn );
					}
					return el( 'tr', {}, [
						el( 'td', {}, [ p.placement ? p.placement.name : '—' ] ),
						el( 'td', {}, [ ( p.duration || '' ) + ' · ' + formatDate( p.start_date ) + ' – ' + formatDate( p.end_date ) ] ),
						el( 'td', {}, [ badge( p.status ) ] ),
						el( 'td', {}, [ p.ad ? p.ad.title : el( 'em', {}, [ 'none yet' ] ) ] ),
						el( 'td', {}, [ actions ] ),
					] );
				} );
				panel.appendChild( el( 'div', { class: 'tcn-panel' }, [
					el( 'table', { class: 'tcn-table' }, [
						el( 'thead', {}, [ el( 'tr', {}, [ 'Placement', 'Dates', 'Status', 'Ad', '' ].map( function ( h ) { return el( 'th', {}, [ h ] ); } ) ) ] ),
						el( 'tbody', {}, rows ),
					] ),
				] ) );
			} ).catch( function ( e ) { notice( noticeArea, 'error', e.message ); } );
		}

		/* ---------- ads ---------- */
		function loadAds( panel ) {
			renderAdsList( panel );
		}

		function renderAdsList( panel ) {
			panel.innerHTML = '<p class="tcn-hint">' + cfg.i18n.loading + '</p>';
			Promise.all( [ api( 'ads' ), api( 'packages' ) ] ).then( function ( results ) {
				var ads = results[0];
				var packages = results[1];
				panel.innerHTML = '';

				var newBtn = el( 'button', { class: 'tcn-btn tcn-btn-primary', style: 'margin-bottom:16px;' }, [ '+ New ad' ] );
				var unassigned = packages.filter( function ( p ) { return ! p.ad && 'active' === p.status; } );
				newBtn.addEventListener( 'click', function () {
					if ( ! unassigned.length ) {
						notice( noticeArea, 'info', 'All your active packages already have an ad. Purchase a new placement to add another.' );
						return;
					}
					startNewAd( panel, unassigned[0], unassigned );
				} );
				panel.appendChild( newBtn );

				if ( ! ads.length ) {
					panel.appendChild( el( 'div', { class: 'tcn-panel tcn-table-empty' }, [ 'No ads yet.' ] ) );
					return;
				}

				var rows = ads.map( function ( ad ) {
					var actions = el( 'div', { class: 'tcn-row', style: 'gap:8px;' } );
					var editBtn = el( 'button', { class: 'tcn-btn tcn-btn-ghost tcn-btn-sm' }, [ 'Edit' ] );
					editBtn.addEventListener( 'click', function () { renderAdForm( panel, ad ); } );
					actions.appendChild( editBtn );

					if ( 'publish' === ad.status ) {
						var pauseBtn = el( 'button', { class: 'tcn-btn tcn-btn-ghost tcn-btn-sm' }, [ 'Pause' ] );
						pauseBtn.addEventListener( 'click', function () { transitionAd( ad.id, 'pause', panel ); } );
						actions.appendChild( pauseBtn );
					}
					if ( 'tcn-paused' === ad.status ) {
						var resumeBtn = el( 'button', { class: 'tcn-btn tcn-btn-ghost tcn-btn-sm' }, [ 'Resume' ] );
						resumeBtn.addEventListener( 'click', function () { transitionAd( ad.id, 'resume', panel ); } );
						actions.appendChild( resumeBtn );
					}
					if ( 'draft' === ad.status ) {
						var delBtn = el( 'button', { class: 'tcn-btn tcn-btn-danger tcn-btn-sm' }, [ 'Delete' ] );
						delBtn.addEventListener( 'click', function () {
							if ( ! window.confirm( cfg.i18n.confirmDelete ) ) return;
							api( 'ads/' + ad.id, { method: 'DELETE' } ).then( function () { renderAdsList( panel ); } ).catch( function ( e ) { notice( noticeArea, 'error', e.message ); } );
						} );
						actions.appendChild( delBtn );
					}

					return el( 'tr', {}, [
						el( 'td', {}, [ ad.title ] ),
						el( 'td', {}, [ badge( ad.status ) ] ),
						el( 'td', {}, [ ad.destination_url || '—' ] ),
						el( 'td', {}, [ actions ] ),
					] );
				} );

				panel.appendChild( el( 'div', { class: 'tcn-panel' }, [
					el( 'table', { class: 'tcn-table' }, [
						el( 'thead', {}, [ el( 'tr', {}, [ 'Title', 'Status', 'Destination', '' ].map( function ( h ) { return el( 'th', {}, [ h ] ); } ) ) ] ),
						el( 'tbody', {}, rows ),
					] ),
				] ) );
			} ).catch( function ( e ) { notice( noticeArea, 'error', e.message ); } );
		}

		function transitionAd( id, action, panel ) {
			api( 'ads/' + id + '/' + action, { method: 'POST', body: JSON.stringify( {} ) } )
				.then( function () { renderAdsList( panel ); } )
				.catch( function ( e ) { notice( noticeArea, 'error', e.message ); } );
		}

		function startNewAd( panel, defaultPackage, unassignedList ) {
			renderAdForm( panel, null, defaultPackage, unassignedList || [ defaultPackage ] );
		}

		function renderAdForm( panel, existingAd, defaultPackage, unassignedPackages ) {
			panel.innerHTML = '';
			var isNew = ! existingAd;
			var placement = null;
			var selectedPackageId = defaultPackage ? defaultPackage.id : null;

			var form = el( 'div', { class: 'tcn-glass tcn-glass-pad', style: 'max-width:560px;' } );
			var backBtn = el( 'button', { class: 'tcn-btn tcn-btn-ghost tcn-btn-sm', style: 'margin-bottom:14px;' }, [ '← Back to ads' ] );
			backBtn.addEventListener( 'click', function () { renderAdsList( panel ); } );
			panel.appendChild( backBtn );

			form.appendChild( el( 'div', { class: 'tcn-title', style: 'font-size:16px;margin-bottom:16px;' }, [ isNew ? 'New ad' : 'Edit ad' ] ) );

			if ( isNew && unassignedPackages && unassignedPackages.length > 1 ) {
				var pkgSelect = el( 'select', { class: 'tcn-select', onChange: function ( e ) {
					selectedPackageId = parseInt( e.target.value, 10 );
					loadPlacementDims();
				} }, unassignedPackages.map( function ( p ) {
					return el( 'option', { value: p.id }, [ p.placement ? p.placement.name : ( 'Package #' + p.id ) ] );
				} ) );
				form.appendChild( el( 'div', { class: 'tcn-field' }, [ el( 'label', { class: 'tcn-label' }, [ 'Package' ] ), pkgSelect ] ) );
			}

			var titleInput = el( 'input', { class: 'tcn-input', type: 'text', placeholder: 'e.g. Summer sale banner', value: existingAd ? existingAd.title : '' } );
			var urlInput = el( 'input', { class: 'tcn-input', type: 'url', placeholder: 'https://example.com/landing-page', value: existingAd ? existingAd.destination_url || '' : '' } );
			var altInput = el( 'input', { class: 'tcn-input', type: 'text', placeholder: 'Alt text for accessibility', value: existingAd ? existingAd.alt_text || '' : '' } );
			var fileInput = el( 'input', { type: 'file', accept: 'image/png,image/jpeg,image/gif', style: 'display:none;' } );
			var dims = el( 'p', { class: 'tcn-hint' }, [ 'Loading placement requirements…' ] );

			var previewFrame = el( 'div', { class: 'tcn-preview-frame' }, [ el( 'div', { class: 'tcn-preview-placeholder' }, [ 'No image selected yet' ] ) ] );
			var dropzone = el( 'div', { class: 'tcn-dropzone' }, [ 'Click to choose an image, or drag one here' ] );
			dropzone.addEventListener( 'click', function () { fileInput.click(); } );
			[ 'dragover', 'dragleave', 'drop' ].forEach( function ( evt ) {
				dropzone.addEventListener( evt, function ( e ) {
					e.preventDefault();
					dropzone.classList.toggle( 'is-dragover', evt === 'dragover' );
					if ( evt === 'drop' && e.dataTransfer.files.length ) {
						fileInput.files = e.dataTransfer.files;
						handleFilePreview();
					}
				} );
			} );
			fileInput.addEventListener( 'change', handleFilePreview );

			function handleFilePreview() {
				var file = fileInput.files[0];
				if ( ! file ) return;
				var url = URL.createObjectURL( file );
				previewFrame.innerHTML = '';
				previewFrame.appendChild( el( 'img', { src: url, alt: 'Preview' } ) );
			}

			if ( existingAd && existingAd.image_url ) {
				previewFrame.innerHTML = '';
				previewFrame.appendChild( el( 'img', { src: existingAd.image_url, alt: 'Current ad image' } ) );
			}

			function loadPlacementDims() {
				getPlacements().then( function ( placements ) {
					var pkg = ( unassignedPackages || [] ).filter( function ( p ) { return p.id === selectedPackageId; } )[0] || defaultPackage;
					var pid = pkg && pkg.placement ? pkg.placement.id : null;
					placement = placements.filter( function ( p ) { return p.id === pid; } )[0];
					if ( placement ) {
						dims.textContent = 'Requires about ' + placement.width_px + '×' + placement.height_px + 'px (±10%) · ' + placement.allowed_formats.toUpperCase() + ' · max ' + placement.max_file_size_kb + 'KB';
					}
				} );
			}
			if ( isNew ) {
				loadPlacementDims();
			} else {
				dims.textContent = '';
			}

			form.appendChild( el( 'div', { class: 'tcn-field' }, [ el( 'label', { class: 'tcn-label' }, [ 'Title (internal, not shown to visitors)' ] ), titleInput ] ) );
			form.appendChild( el( 'div', { class: 'tcn-field' }, [ el( 'label', { class: 'tcn-label' }, [ 'Destination URL' ] ), urlInput ] ) );
			form.appendChild( el( 'div', { class: 'tcn-field' }, [ el( 'label', { class: 'tcn-label' }, [ 'Alt text' ] ), altInput ] ) );
			form.appendChild( el( 'div', { class: 'tcn-field' }, [ el( 'label', { class: 'tcn-label' }, [ 'Creative image' ] ), dims, dropzone, fileInput, previewFrame ] ) );

			var errorBox = el( 'div' );
			form.appendChild( errorBox );

			var saveBtn = el( 'button', { class: 'tcn-btn tcn-btn-ghost' }, [ 'Save draft' ] );
			var publishBtn = el( 'button', { class: 'tcn-btn tcn-btn-primary' }, [ existingAd && existingAd.status === 'publish' ? 'Save changes' : 'Save & submit' ] );

			saveBtn.addEventListener( 'click', function () { submitForm( false ); } );
			publishBtn.addEventListener( 'click', function () { submitForm( true ); } );

			function submitForm( andPublish ) {
				errorBox.innerHTML = '';
				var fd = new FormData();
				fd.append( 'title', titleInput.value );
				fd.append( 'destination_url', urlInput.value );
				fd.append( 'alt_text', altInput.value );
				if ( fileInput.files[0] ) {
					fd.append( 'image', fileInput.files[0] );
				}
				if ( isNew ) {
					fd.append( 'package_id', selectedPackageId );
				}

				saveBtn.disabled = true;
				publishBtn.disabled = true;

				var request = isNew
					? api( 'ads', { method: 'POST', body: fd } )
					: api( 'ads/' + existingAd.id, { method: 'POST', body: fd } );

				request.then( function ( ad ) {
					if ( andPublish && ad.status !== 'publish' ) {
						return api( 'ads/' + ad.id + '/submit', { method: 'POST', body: JSON.stringify( {} ) } );
					}
					return ad;
				} ).then( function () {
					renderAdsList( panel );
				} ).catch( function ( e ) {
					saveBtn.disabled = false;
					publishBtn.disabled = false;
					errorBox.innerHTML = '';
					errorBox.appendChild( el( 'div', { class: 'tcn-notice tcn-notice-error' }, [ e.message ] ) );
				} );
			}

			form.appendChild( el( 'div', { class: 'tcn-row', style: 'margin-top:8px;' }, [ saveBtn, publishBtn ] ) );
			panel.appendChild( form );
		}

		/* ---------- analytics ---------- */
		function loadAnalytics( panel ) {
			panel.innerHTML = '<p class="tcn-hint">' + cfg.i18n.loading + '</p>';
			Promise.all( [ api( 'analytics?days=30' ), getPlacements() ] ).then( function ( results ) {
				var a = results[0];
				var placements = results[1];
				panel.innerHTML = '';

				panel.appendChild( el( 'div', { class: 'tcn-grid', style: 'margin-bottom:20px;' }, [
					statCard( 'Total clicks (30d)', a.total ),
					statCard( 'Top performer', a.top_performer ? a.top_performer.title : '—' ),
					statCard( 'Lowest performer', a.lowest_performer ? a.lowest_performer.title : '—' ),
				] ) );

				var maxDay = Math.max.apply( null, a.by_date.map( function ( d ) { return parseInt( d.total, 10 ); } ).concat( [ 1 ] ) );
				var chart = el( 'div', { class: 'tcn-chart' }, a.by_date.map( function ( d ) {
					var bar = el( 'div', { class: 'tcn-chart-bar', style: 'height:' + Math.max( 2, ( d.total / maxDay ) * 100 ) + '%', title: d.day + ': ' + d.total } );
					return bar;
				} ) );
				panel.appendChild( el( 'div', { class: 'tcn-glass tcn-glass-pad', style: 'margin-bottom:20px;' }, [
					el( 'div', { class: 'tcn-eyebrow', style: 'margin-bottom:6px;' }, [ 'Clicks by day' ] ),
					a.by_date.length ? chart : el( 'p', { class: 'tcn-hint' }, [ 'No click data yet.' ] ),
				] ) );

				var exportUrl = cfg.restUrl + 'analytics/export?_wpnonce=' + encodeURIComponent( cfg.nonce );
				var exportLink = el( 'a', { class: 'tcn-btn tcn-btn-ghost tcn-btn-sm', href: exportUrl, style: 'margin-bottom:16px;display:inline-flex;' }, [ 'Export CSV' ] );
				panel.appendChild( exportLink );

				var adRows = a.by_ad.map( function ( row ) {
					return el( 'tr', {}, [ el( 'td', {}, [ row.title ] ), el( 'td', {}, [ String( row.total ) ] ) ] );
				} );
				var placementRows = a.by_placement.map( function ( row ) {
					var p = placements.filter( function ( x ) { return x.id === row.placement_id; } )[0];
					return el( 'tr', {}, [ el( 'td', {}, [ p ? p.name : '#' + row.placement_id ] ), el( 'td', {}, [ String( row.total ) ] ) ] );
				} );

				panel.appendChild( el( 'div', { class: 'tcn-grid' }, [
					el( 'div', { class: 'tcn-panel' }, [ el( 'table', { class: 'tcn-table' }, [
						el( 'thead', {}, [ el( 'tr', {}, [ el( 'th', {}, [ 'Ad' ] ), el( 'th', {}, [ 'Clicks' ] ) ] ) ] ),
						el( 'tbody', {}, adRows.length ? adRows : [ el( 'tr', {}, [ el( 'td', { colspan: '2' }, [ 'No data yet.' ] ) ] ) ] ),
					] ) ] ),
					el( 'div', { class: 'tcn-panel' }, [ el( 'table', { class: 'tcn-table' }, [
						el( 'thead', {}, [ el( 'tr', {}, [ el( 'th', {}, [ 'Placement' ] ), el( 'th', {}, [ 'Clicks' ] ) ] ) ] ),
						el( 'tbody', {}, placementRows.length ? placementRows : [ el( 'tr', {}, [ el( 'td', { colspan: '2' }, [ 'No data yet.' ] ) ] ) ] ),
					] ) ] ),
				] ) );
			} ).catch( function ( e ) { notice( noticeArea, 'error', e.message ); } );
		}

		/* ---------- orders ---------- */
		function loadOrders( panel ) {
			panel.innerHTML = '<p class="tcn-hint">' + cfg.i18n.loading + '</p>';
			api( 'orders' ).then( function ( orders ) {
				panel.innerHTML = '';
				if ( ! orders.length ) {
					panel.appendChild( el( 'div', { class: 'tcn-panel tcn-table-empty' }, [ 'No orders yet.' ] ) );
					return;
				}
				var rows = orders.map( function ( o ) {
					return el( 'tr', {}, [
						el( 'td', {}, [ '#' + o.id ] ),
						el( 'td', {}, [ formatDate( o.date ) ] ),
						el( 'td', {}, [ o.items.join( ', ' ) ] ),
						el( 'td', {}, [ o.total + ' ' + o.currency ] ),
						el( 'td', {}, [ badge( o.status ) ] ),
						el( 'td', {}, [ el( 'a', { class: 'tcn-btn tcn-btn-ghost tcn-btn-sm', href: o.view_url }, [ 'View' ] ) ] ),
					] );
				} );
				panel.appendChild( el( 'div', { class: 'tcn-panel' }, [ el( 'table', { class: 'tcn-table' }, [
					el( 'thead', {}, [ el( 'tr', {}, [ 'Order', 'Date', 'Items', 'Total', 'Status', '' ].map( function ( h ) { return el( 'th', {}, [ h ] ); } ) ) ] ),
					el( 'tbody', {}, rows ),
				] ) ] ) );
			} ).catch( function ( e ) { notice( noticeArea, 'error', e.message ); } );
		}

		/* ---------- account ---------- */
		function loadAccount( panel ) {
			panel.innerHTML = '';
			panel.appendChild( el( 'div', { class: 'tcn-glass tcn-glass-pad', style: 'max-width:480px;' }, [
				el( 'div', { class: 'tcn-field' }, [ el( 'span', { class: 'tcn-label' }, [ 'Name' ] ), el( 'div', {}, [ cfg.userName ] ) ] ),
				el( 'div', { class: 'tcn-field' }, [ el( 'span', { class: 'tcn-label' }, [ 'Email' ] ), el( 'div', {}, [ cfg.userEmail ] ) ] ),
				el( 'div', { class: 'tcn-row' }, [
					cfg.accountUrl ? el( 'a', { class: 'tcn-btn tcn-btn-ghost', href: cfg.accountUrl }, [ 'Edit account details' ] ) : null,
					cfg.addressUrl ? el( 'a', { class: 'tcn-btn tcn-btn-ghost', href: cfg.addressUrl }, [ 'Edit billing address' ] ) : null,
				] ),
			] ) );
		}
	}

	/* ------------------------------- boot ------------------------------- */

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '[data-tcn-builder]' ).forEach( initBuilder );
		document.querySelectorAll( '[data-tcn-dashboard]' ).forEach( initDashboard );
	} );
} )();
