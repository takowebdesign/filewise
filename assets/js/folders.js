/**
 * Tako Folders: folder sidebar for the Media Library and post list screens.
 */
( function ( wp ) {
	'use strict';

	var cfg = window.takoFolders;
	if ( ! cfg || ! wp || ! wp.apiFetch ) {
		return;
	}

	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;

	var ENDPOINT = '/tako-folders/v1/folders/' + cfg.postType;
	var PARAM = cfg.param;
	var IS_GRID = 'grid' === cfg.mode;
	var DRAG_TYPE = 'application/x-tako-folders';
	var STORE_COLLAPSED = 'takoFolders.collapsed.' + cfg.postType;
	var STORE_HIDDEN = 'takoFolders.hidden';

	var data = cfg.data;
	var current = parseInt( cfg.current, 10 ) || 0;
	var collapsed = readStorage( STORE_COLLAPSED, [] );
	var searchTerm = '';
	var editing = null; // { mode: 'create', parent: n } or { mode: 'rename', id: n }
	var dragPayload = null;
	var sharedStore = window.takoFoldersStore || null;

	var root, treeEl, specialEl, liveEl;

	/* ---------- helpers ---------- */

	function readStorage( key, fallback ) {
		try {
			var value = window.localStorage.getItem( key );
			return null === value ? fallback : JSON.parse( value );
		} catch ( e ) {
			return fallback;
		}
	}

	function writeStorage( key, value ) {
		try {
			window.localStorage.setItem( key, JSON.stringify( value ) );
		} catch ( e ) {}
	}

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( null === value || undefined === value || false === value ) {
				return;
			}
			if ( 'text' === key ) {
				node.textContent = value;
			} else if ( 'className' === key ) {
				node.className = value;
			} else if ( 0 === key.indexOf( 'on' ) ) {
				node.addEventListener( key.slice( 2 ).toLowerCase(), value );
			} else {
				node.setAttribute( key, true === value ? '' : value );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( 'string' === typeof child ? document.createTextNode( child ) : child );
			}
		} );
		return node;
	}

	function icon( name ) {
		return el( 'span', { className: 'dashicons dashicons-' + name, 'aria-hidden': 'true' } );
	}

	function announce( message, isError ) {
		liveEl.textContent = message;
		liveEl.className = 'tkf-notice' + ( isError ? ' is-error' : '' ) + ( message ? ' is-visible' : '' );
		window.clearTimeout( announce.timer );
		announce.timer = window.setTimeout( function () {
			liveEl.className = 'tkf-notice';
		}, 4000 );
	}

	function errorMessage( error ) {
		return ( error && error.message ) || __( 'Something went wrong. Please try again.', 'tako-folders' );
	}

	function setData( next ) {
		data = next;
		render();
		if ( sharedStore && 'attachment' === cfg.postType && sharedStore.data !== next ) {
			sharedStore.set( next );
		}
	}

	function children( parent ) {
		return data.folders.filter( function ( folder ) {
			return folder.parent === parent;
		} );
	}

	function findFolder( id ) {
		for ( var i = 0; i < data.folders.length; i++ ) {
			if ( data.folders[ i ].id === id ) {
				return data.folders[ i ];
			}
		}
		return null;
	}

	function folderName( id ) {
		if ( -1 === id || 0 === id ) {
			return __( 'No folder', 'tako-folders' );
		}
		var folder = findFolder( id );
		return folder ? folder.name : '';
	}

	/** IDs of folders that match the search, plus their ancestors. */
	function visibleBySearch() {
		if ( ! searchTerm ) {
			return null;
		}
		var visible = {};
		var term = searchTerm.toLowerCase();
		data.folders.forEach( function ( folder ) {
			if ( -1 !== folder.name.toLowerCase().indexOf( term ) ) {
				var walker = folder;
				var guard = 0;
				while ( walker && guard++ < 50 ) {
					visible[ walker.id ] = true;
					walker = findFolder( walker.parent );
				}
			}
		} );
		return visible;
	}

	function folderUrl( id ) {
		var url = new URL( window.location.href );
		url.searchParams.delete( 'paged' );
		url.searchParams.delete( 'tkf_moved' );
		if ( id ) {
			url.searchParams.set( PARAM, id );
		} else {
			url.searchParams.delete( PARAM );
		}
		return url.toString();
	}

	/* ---------- media grid integration ---------- */

	function gridLibrary() {
		var frame = wp.media && wp.media.frame;
		if ( ! frame || ! frame.state || ! frame.state() ) {
			return null;
		}
		return frame.state().get( 'library' ) || null;
	}

	function gridShowFolder( id ) {
		var library = gridLibrary();
		if ( ! library ) {
			return;
		}
		var props = {};
		props[ PARAM ] = id ? id : null;
		library.props.set( props );
	}

	function gridRefresh() {
		var library = gridLibrary();
		if ( library ) {
			// A changing dummy prop forces a fresh query from the server.
			library.props.set( { ignore: Date.now() } );
		}
	}

	/* ---------- navigation ---------- */

	function openFolder( id, event ) {
		if ( IS_GRID ) {
			if ( event ) {
				event.preventDefault();
			}
			current = id;
			window.history.replaceState( null, '', folderUrl( id ) );
			gridShowFolder( id );
			render();
		}
		// List mode: the link navigates normally (server-side filtering).
	}

	/* ---------- ZIP download ---------- */

	/**
	 * Submit a hidden POST form so the browser downloads the ZIP.
	 *
	 * @param {Object} fields Extra fields (folder or ids).
	 */
	function downloadZip( fields ) {
		var dl = cfg.download || {};
		if ( ! dl.enabled ) {
			return;
		}
		var form = el( 'form', { method: 'post', action: dl.url, className: 'tkf-hidden-form' } );
		var add = function ( name, value ) {
			form.appendChild( el( 'input', { type: 'hidden', name: name, value: String( value ) } ) );
		};
		add( 'action', dl.action );
		add( '_wpnonce', dl.nonce );
		Object.keys( fields ).forEach( function ( key ) {
			[].concat( fields[ key ] ).forEach( function ( value ) {
				add( Array.isArray( fields[ key ] ) ? key + '[]' : key, value );
			} );
		} );
		document.body.appendChild( form );
		form.submit();
		form.remove();
		announce( __( 'Preparing your download…', 'tako-folders' ) );
	}

	window.takoFoldersDownload = downloadZip;

	/* ---------- API actions ---------- */

	function request( options ) {
		root.classList.add( 'is-busy' );
		return wp.apiFetch( options ).finally( function () {
			root.classList.remove( 'is-busy' );
		} );
	}

	function createFolder( name, parent ) {
		return request( { path: ENDPOINT, method: 'POST', data: { name: name, parent: parent } } ).then( function ( res ) {
			if ( parent ) {
				collapsed = collapsed.filter( function ( id ) {
					return id !== parent;
				} );
				writeStorage( STORE_COLLAPSED, collapsed );
			}
			setData( res.tree );
			/* translators: %s: folder name. */
			announce( sprintf( __( 'Folder “%s” created.', 'tako-folders' ), name ) );
		} );
	}

	function updateFolder( id, changes ) {
		return request( { path: ENDPOINT + '/' + id, method: 'POST', data: changes } ).then( function ( res ) {
			setData( res.tree );
		} );
	}

	function deleteFolder( folder ) {
		var message = sprintf(
			/* translators: %s: folder name. */
			__( 'Delete the folder “%s”?\n\nNothing inside it is deleted: its items move to “No folder” and its subfolders move up one level.', 'tako-folders' ),
			folder.name
		);
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( message ) ) {
			return;
		}
		request( { path: ENDPOINT + '/' + folder.id, method: 'DELETE' } )
			.then( function ( res ) {
				setData( res.tree );
				/* translators: %s: folder name. */
				announce( sprintf( __( 'Folder “%s” deleted.', 'tako-folders' ), folder.name ) );
				if ( current === folder.id ) {
					if ( IS_GRID ) {
						openFolder( 0 );
					} else {
						window.location.href = folderUrl( 0 );
					}
				} else if ( IS_GRID && 0 !== current ) {
					gridRefresh();
				}
			} )
			.catch( function ( error ) {
				announce( errorMessage( error ), true );
			} );
	}

	function moveItems( ids, folder ) {
		request( { path: ENDPOINT + '/assign', method: 'POST', data: { folder: folder, ids: ids } } )
			.then( function ( res ) {
				setData( res.tree );
				announce(
					sprintf(
						/* translators: 1: number of items, 2: folder name. */
						_n( '%1$d item moved to “%2$s”.', '%1$d items moved to “%2$s”.', res.moved, 'tako-folders' ),
						res.moved,
						folderName( folder )
					)
				);
				afterItemsMoved( ids, folder );
			} )
			.catch( function ( error ) {
				announce( errorMessage( error ), true );
			} );
	}

	function afterItemsMoved( ids, folder ) {
		var stillVisible = 0 === current || current === folder || ( -1 === current && 0 === folder );
		if ( stillVisible ) {
			return;
		}
		if ( IS_GRID ) {
			gridRefresh();
			return;
		}
		ids.forEach( function ( id ) {
			var row = document.getElementById( 'post-' + id );
			if ( row ) {
				row.classList.add( 'tkf-row-removed' );
				window.setTimeout( function () {
					row.remove();
				}, 300 );
			}
		} );
	}

	/* ---------- rendering ---------- */

	function renderEditor( initial, onSave ) {
		var input = el( 'input', {
			type: 'text',
			className: 'tkf-edit-input',
			value: initial,
			'aria-label': __( 'Folder name', 'tako-folders' ),
			maxlength: '200',
		} );
		var done = false;

		function finish( save ) {
			if ( done ) {
				return;
			}
			done = true;
			var value = input.value.trim();
			if ( save && value && value !== initial ) {
				onSave( value ).then(
					function () {
						editing = null;
						render();
					},
					function ( error ) {
						editing = null;
						render();
						announce( errorMessage( error ), true );
					}
				);
			} else {
				editing = null;
				render();
			}
		}

		input.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				finish( true );
			} else if ( 'Escape' === event.key ) {
				event.preventDefault();
				finish( false );
			}
		} );
		input.addEventListener( 'blur', function () {
			finish( true );
		} );
		window.setTimeout( function () {
			input.focus();
			input.select();
		}, 0 );
		return el( 'div', { className: 'tkf-row tkf-row-editing' }, [ icon( 'category' ), input ] );
	}

	function renderFolder( folder, depth, visible ) {
		if ( visible && ! visible[ folder.id ] ) {
			return null;
		}

		var kids = children( folder.id );
		var isCollapsed = ! visible && -1 !== collapsed.indexOf( folder.id );
		var isEditing = editing && 'rename' === editing.mode && editing.id === folder.id;
		var row;
		/* translators: %s: folder name. */
		var expandLabel = __( 'Expand %s', 'tako-folders' );
		/* translators: %s: folder name. */
		var collapseLabel = __( 'Collapse %s', 'tako-folders' );

		if ( isEditing ) {
			row = renderEditor( folder.name, function ( name ) {
				return updateFolder( folder.id, { name: name } );
			} );
		} else {
			row = el(
				'div',
				{
					className: 'tkf-row' + ( current === folder.id ? ' is-current' : '' ),
					'data-drop': folder.id,
					'data-folder': folder.id,
					draggable: 'true',
				},
				[
					kids.length
						? el(
							'button',
							{
								type: 'button',
								className: 'tkf-caret',
								'aria-label': sprintf( isCollapsed ? expandLabel : collapseLabel, folder.name ),
								onClick: function () {
									toggleCollapsed( folder.id );
								},
							},
							[ icon( isCollapsed ? 'arrow-right' : 'arrow-down' ) ]
						)
						: el( 'span', { className: 'tkf-caret-spacer' } ),
					el(
						'a',
						{
							className: 'tkf-link',
							href: folderUrl( folder.id ),
							'aria-current': current === folder.id ? 'page' : null,
							onClick: function ( event ) {
								openFolder( folder.id, event );
							},
						},
						[
							icon( current === folder.id ? 'open-folder' : 'category' ),
							el( 'span', { className: 'tkf-name', text: folder.name } ),
							el( 'span', { className: 'tkf-count', text: String( folder.count ) } ),
						]
					),
					el( 'span', { className: 'tkf-actions' }, [
						actionButton( 'plus-alt2', sprintf( /* translators: %s: folder name. */ __( 'New subfolder in %s', 'tako-folders' ), folder.name ), function () {
							editing = { mode: 'create', parent: folder.id };
							collapsed = collapsed.filter( function ( id ) {
								return id !== folder.id;
							} );
							render();
						} ),
						actionButton( 'edit', sprintf( /* translators: %s: folder name. */ __( 'Rename %s', 'tako-folders' ), folder.name ), function () {
							editing = { mode: 'rename', id: folder.id };
							render();
						} ),
						cfg.download && cfg.download.enabled
							? actionButton( 'download', sprintf( /* translators: %s: folder name. */ __( 'Download %s as ZIP', 'tako-folders' ), folder.name ), function () {
								downloadZip( { folder: folder.id } );
							} )
							: null,
						actionButton( 'trash', sprintf( /* translators: %s: folder name. */ __( 'Delete %s', 'tako-folders' ), folder.name ), function () {
							deleteFolder( folder );
						} ),
					] ),
				]
			);
		}

		var item = el(
			'li',
			{
				role: 'treeitem',
				'aria-level': String( depth + 1 ),
				'aria-expanded': kids.length ? String( ! isCollapsed ) : null,
				'aria-selected': String( current === folder.id ),
			},
			[ row ]
		);
		item.style.setProperty( '--tkf-depth', depth );

		var childNodes = [];
		if ( ! isCollapsed ) {
			kids.forEach( function ( kid ) {
				var node = renderFolder( kid, depth + 1, visible );
				if ( node ) {
					childNodes.push( node );
				}
			} );
		}
		if ( editing && 'create' === editing.mode && editing.parent === folder.id ) {
			childNodes.push( createEditorItem( folder.id, depth + 1 ) );
		}
		if ( childNodes.length ) {
			item.appendChild( el( 'ul', { role: 'group' }, childNodes ) );
		}
		return item;
	}

	function createEditorItem( parent, depth ) {
		var item = el( 'li', { className: 'tkf-new-item' }, [
			renderEditor( '', function ( name ) {
				return createFolder( name, parent );
			} ),
		] );
		item.style.setProperty( '--tkf-depth', depth );
		return item;
	}

	function actionButton( iconName, label, onClick ) {
		return el( 'button', { type: 'button', className: 'tkf-action', 'aria-label': label, title: label, onClick: onClick }, [ icon( iconName ) ] );
	}

	function specialRow( id, label, count, iconName ) {
		return el( 'li', {}, [
			el(
				'div',
				{ className: 'tkf-row' + ( current === id ? ' is-current' : '' ), 'data-drop': id },
				[
					el( 'span', { className: 'tkf-caret-spacer' } ),
					el(
						'a',
						{
							className: 'tkf-link',
							href: folderUrl( id ),
							'aria-current': current === id ? 'page' : null,
							onClick: function ( event ) {
								openFolder( id, event );
							},
						},
						[ icon( iconName ), el( 'span', { className: 'tkf-name', text: label } ), el( 'span', { className: 'tkf-count', text: String( count ) } ) ]
					),
				]
			),
		] );
	}

	function render() {
		specialEl.replaceChildren(
			specialRow( 0, cfg.typeLabel, data.total, 'portfolio' ),
			specialRow( -1, __( 'No folder', 'tako-folders' ), data.uncategorized, 'marker' )
		);

		var visible = visibleBySearch();
		var nodes = [];
		children( 0 ).forEach( function ( folder ) {
			var node = renderFolder( folder, 0, visible );
			if ( node ) {
				nodes.push( node );
			}
		} );
		if ( editing && 'create' === editing.mode && 0 === editing.parent ) {
			nodes.push( createEditorItem( 0, 0 ) );
		}
		if ( ! nodes.length ) {
			nodes.push(
				el( 'li', {
					className: 'tkf-empty',
					text: searchTerm ? __( 'No folders found.', 'tako-folders' ) : __( 'No folders yet. Create one to get started.', 'tako-folders' ),
				} )
			);
		}
		treeEl.replaceChildren.apply( treeEl, nodes );
	}

	function toggleCollapsed( id ) {
		if ( -1 === collapsed.indexOf( id ) ) {
			collapsed.push( id );
		} else {
			collapsed = collapsed.filter( function ( c ) {
				return c !== id;
			} );
		}
		writeStorage( STORE_COLLAPSED, collapsed );
		render();
	}

	/* ---------- drag and drop ---------- */

	function selectedListIds() {
		return Array.prototype.map.call(
			document.querySelectorAll( '#the-list input[type="checkbox"]:checked' ),
			function ( input ) {
				return parseInt( input.value, 10 );
			}
		).filter( Boolean );
	}

	function selectedGridIds() {
		var frame = wp.media && wp.media.frame;
		if ( ! frame || ! frame.isModeActive || ! frame.isModeActive( 'select' ) ) {
			return [];
		}
		var selection = frame.state().get( 'selection' );
		return selection ? selection.pluck( 'id' ) : [];
	}

	function dragBadge( count ) {
		var badge = el( 'div', {
			className: 'tkf-drag-badge',
			/* translators: %d: number of items. */
			text: sprintf( _n( 'Move %d item', 'Move %d items', count, 'tako-folders' ), count ),
		} );
		document.body.appendChild( badge );
		window.setTimeout( function () {
			badge.remove();
		}, 0 );
		return badge;
	}

	function startItemDrag( event, id, selected ) {
		var ids = -1 !== selected.indexOf( id ) ? selected : [ id ];
		dragPayload = { kind: 'items', ids: ids };
		event.dataTransfer.effectAllowed = 'move';
		event.dataTransfer.setData( DRAG_TYPE, JSON.stringify( dragPayload ) );
		event.dataTransfer.setData( 'text/plain', ids.join( ',' ) );
		if ( event.dataTransfer.setDragImage ) {
			event.dataTransfer.setDragImage( dragBadge( ids.length ), 10, 10 );
		}
		document.body.classList.add( 'tkf-dragging' );
	}

	function bindItemDragging() {
		if ( IS_GRID ) {
			var grid = document.getElementById( 'wp-media-grid' ) || document.body;
			// Attachments are rendered dynamically, so make them draggable on hover.
			grid.addEventListener( 'mouseover', function ( event ) {
				var item = event.target.closest && event.target.closest( '.attachments-browser .attachment[data-id]' );
				if ( item && ! item.hasAttribute( 'draggable' ) ) {
					item.setAttribute( 'draggable', 'true' );
				}
			} );
			grid.addEventListener( 'dragstart', function ( event ) {
				var item = event.target.closest && event.target.closest( '.attachment[data-id]' );
				if ( item ) {
					startItemDrag( event, parseInt( item.getAttribute( 'data-id' ), 10 ), selectedGridIds() );
				}
			} );
			return;
		}

		var list = document.getElementById( 'the-list' );
		if ( ! list ) {
			return;
		}
		var markRows = function () {
			list.querySelectorAll( 'tr[id^="post-"]:not([draggable])' ).forEach( function ( row ) {
				row.setAttribute( 'draggable', 'true' );
			} );
		};
		markRows();
		new window.MutationObserver( markRows ).observe( list, { childList: true } );

		list.addEventListener( 'dragstart', function ( event ) {
			var row = event.target.closest && event.target.closest( 'tr[id^="post-"]' );
			if ( row ) {
				startItemDrag( event, parseInt( row.id.replace( 'post-', '' ), 10 ), selectedListIds() );
			}
		} );
	}

	function canDrop( target, payload ) {
		payload = payload || dragPayload;
		if ( ! payload ) {
			return false;
		}
		if ( 'items' === payload.kind ) {
			return target !== 0; // Items go into a folder or "No folder" (-1).
		}
		// Folders: onto another folder or onto "All" (move to top level). Not into itself or a descendant.
		if ( -1 === target ) {
			return false;
		}
		var walker = findFolder( target );
		var guard = 0;
		while ( walker && guard++ < 50 ) {
			if ( walker.id === payload.id ) {
				return false;
			}
			walker = findFolder( walker.parent );
		}
		return true;
	}

	function bindDropTargets() {
		root.addEventListener( 'dragstart', function ( event ) {
			var row = event.target.closest && event.target.closest( '.tkf-row[data-folder]' );
			if ( ! row ) {
				return;
			}
			dragPayload = { kind: 'folder', id: parseInt( row.getAttribute( 'data-folder' ), 10 ) };
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData( DRAG_TYPE, JSON.stringify( dragPayload ) );
			document.body.classList.add( 'tkf-dragging' );
		} );

		/*
		 * Internal drags are handled in the capture phase on window and then
		 * stopped, so the core media uploader never mistakes them for a file
		 * upload (it would cover the screen with "Drop files to upload").
		 * File drags from the desktop (no dragPayload) pass through untouched.
		 */
		function dropRow( event ) {
			var target = event.target;
			var row = target && target.closest ? target.closest( '.tkf-row[data-drop]' ) : null;
			return row && root.contains( row ) ? row : null;
		}

		function clearTargets( except ) {
			root.querySelectorAll( '.is-drop-target' ).forEach( function ( node ) {
				if ( node !== except ) {
					node.classList.remove( 'is-drop-target' );
				}
			} );
		}

		function onDragOver( event ) {
			if ( ! dragPayload ) {
				return;
			}
			event.stopPropagation();
			var row = dropRow( event );
			if ( row && canDrop( parseInt( row.getAttribute( 'data-drop' ), 10 ) ) ) {
				event.preventDefault();
				event.dataTransfer.dropEffect = 'move';
				clearTargets( row );
				row.classList.add( 'is-drop-target' );
			} else {
				clearTargets( null );
			}
		}

		window.addEventListener( 'dragenter', onDragOver, true );
		window.addEventListener( 'dragover', onDragOver, true );

		window.addEventListener(
			'dragleave',
			function ( event ) {
				if ( dragPayload ) {
					event.stopPropagation();
				}
			},
			true
		);

		window.addEventListener(
			'drop',
			function ( event ) {
				if ( ! dragPayload ) {
					return;
				}
				event.stopPropagation();
				event.preventDefault();

				var row = dropRow( event );
				var payload = dragPayload;
				dragPayload = null;
				endDrag();

				if ( ! row ) {
					return;
				}
				var target = parseInt( row.getAttribute( 'data-drop' ), 10 );
				if ( ! canDrop( target, payload ) ) {
					return;
				}

				if ( 'items' === payload.kind ) {
					moveItems( payload.ids, -1 === target ? 0 : target );
				} else if ( payload.id !== target ) {
					var folder = findFolder( payload.id );
					if ( folder && folder.parent !== target ) {
						updateFolder( payload.id, { parent: target } ).catch( function ( error ) {
							announce( errorMessage( error ), true );
						} );
					}
				}
			},
			true
		);

		document.addEventListener( 'dragend', function () {
			endDrag();
			dragPayload = null;
		} );
	}

	function endDrag() {
		document.body.classList.remove( 'tkf-dragging' );
		if ( root ) {
			root.querySelectorAll( '.is-drop-target' ).forEach( function ( node ) {
				node.classList.remove( 'is-drop-target' );
			} );
		}
	}

	/* ---------- layout ---------- */

	function setHidden( hidden ) {
		document.body.classList.toggle( 'tkf-sidebar-open', ! hidden );
		writeStorage( STORE_HIDDEN, hidden );
	}

	function build() {
		liveEl = el( 'div', { className: 'tkf-notice', role: 'status', 'aria-live': 'polite' } );
		specialEl = el( 'ul', { className: 'tkf-special' } );
		treeEl = el( 'ul', { className: 'tkf-tree', role: 'tree', 'aria-label': __( 'Folders', 'tako-folders' ) } );

		var searchInput = el( 'input', {
			type: 'search',
			className: 'tkf-search',
			placeholder: __( 'Search folders…', 'tako-folders' ),
			'aria-label': __( 'Search folders', 'tako-folders' ),
		} );
		searchInput.addEventListener( 'input', function () {
			searchTerm = searchInput.value.trim();
			render();
		} );

		root = el( 'aside', { id: 'tkf-sidebar', className: 'tkf-sidebar', 'aria-label': __( 'Folders', 'tako-folders' ) }, [
			el( 'div', { className: 'tkf-header' }, [
				el( 'h2', { className: 'tkf-title', text: __( 'Folders', 'tako-folders' ) } ),
				el(
					'button',
					{
						type: 'button',
						className: 'button button-small tkf-new',
						onClick: function () {
							editing = { mode: 'create', parent: 0 };
							searchTerm = '';
							searchInput.value = '';
							render();
						},
					},
					[ icon( 'plus-alt2' ), __( 'New folder', 'tako-folders' ) ]
				),
				el(
					'button',
					{
						type: 'button',
						className: 'tkf-hide',
						'aria-label': __( 'Hide folders', 'tako-folders' ),
						title: __( 'Hide folders', 'tako-folders' ),
						onClick: function () {
							setHidden( true );
						},
					},
					[ icon( 'arrow-left-alt2' ) ]
				),
			] ),
			searchInput,
			specialEl,
			treeEl,
			el( 'p', {
				className: 'tkf-hint',
				text: __( 'Drag items onto a folder to move them. Drag folders to nest them.', 'tako-folders' ),
			} ),
			liveEl,
		] );

		var showButton = el(
			'button',
			{
				type: 'button',
				className: 'button tkf-show',
				onClick: function () {
					setHidden( false );
				},
			},
			[ icon( 'category' ), __( 'Folders', 'tako-folders' ) ]
		);

		var container = document.getElementById( 'wpbody-content' );
		container.insertBefore( showButton, container.firstChild );
		container.insertBefore( root, container.firstChild );

		setHidden( !! readStorage( STORE_HIDDEN, false ) );
		render();
		bindDropTargets();
		bindItemDragging();
	}

	function initGrid( attempt ) {
		var library = gridLibrary();
		if ( ! library ) {
			if ( attempt < 100 ) {
				window.setTimeout( function () {
					initGrid( attempt + 1 );
				}, 50 );
			}
			return;
		}
		build();
		if ( current ) {
			gridShowFolder( current );
		}
		// Keep the sidebar in sync with the toolbar dropdown.
		library.props.on( 'change:' + PARAM, function ( model, value ) {
			var next = value ? parseInt( value, 10 ) : 0;
			if ( next !== current ) {
				current = next;
				window.history.replaceState( null, '', folderUrl( current ) );
				render();
			}
		} );
		if ( sharedStore ) {
			sharedStore.subscribe( function ( next ) {
				if ( next !== data ) {
					data = next;
					render();
				}
			} );
		}
	}

	wp.domReady( function () {
		if ( IS_GRID ) {
			initGrid( 0 );
		} else {
			build();
		}
	} );
}( window.wp ) );
