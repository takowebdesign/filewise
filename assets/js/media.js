/**
 * Tako Folders: folder filter for the media modal and the media grid,
 * plus "upload into the selected folder".
 *
 * Runs immediately (not on DOM ready) so the view override is in place
 * before any media frame is created.
 */
( function ( $, _, wp ) {
	'use strict';

	if ( ! wp || ! wp.media || ! wp.media.view || ! wp.media.view.AttachmentsBrowser ) {
		return;
	}

	var __ = wp.i18n.__;
	var cfg = window.takoFoldersMedia || {};
	var PARAM = cfg.param || 'tkf_folder';
	var ENDPOINT = '/tako-folders/v1/folders/attachment';

	/**
	 * Tiny shared store so the sidebar and the modal filter stay in sync.
	 */
	var store = window.takoFoldersStore = window.takoFoldersStore || {
		data: cfg.data || { folders: [], total: 0, uncategorized: 0 },
		listeners: [],
		set: function ( data ) {
			this.data = data;
			this.listeners.forEach( function ( fn ) {
				fn( data );
			} );
		},
		subscribe: function ( fn ) {
			this.listeners.push( fn );
		},
		refresh: function () {
			var self = this;
			return wp.apiFetch( { path: ENDPOINT } ).then( function ( data ) {
				self.set( data );
				return data;
			} );
		},
	};

	/**
	 * Folders in tree order with depth.
	 *
	 * @param {Array}  folders Folder rows.
	 * @param {number} parent  Parent ID.
	 * @param {number} depth   Depth.
	 * @param {Array}  out     Accumulator.
	 * @return {Array} Flattened folders.
	 */
	function flatten( folders, parent, depth, out ) {
		out = out || [];
		folders.forEach( function ( folder ) {
			if ( folder.parent === parent ) {
				out.push( _.extend( {}, folder, { depth: depth } ) );
				if ( depth < 20 ) {
					flatten( folders, folder.id, depth + 1, out );
				}
			}
		} );
		return out;
	}

	/**
	 * Send the selected folder with uploads made in this frame.
	 *
	 * @param {Object} controller Media frame.
	 * @param {*}      folder     Folder ID, -1, or null.
	 */
	function setUploadFolder( controller, folder ) {
		var value = folder && folder > 0 ? folder : '';
		var uploader = controller && controller.uploader && controller.uploader.uploader;

		if ( uploader && uploader.uploader && uploader.uploader.settings ) {
			uploader.param( PARAM, value );
		}
		if ( wp.Uploader && wp.Uploader.defaults && wp.Uploader.defaults.multipart_params ) {
			wp.Uploader.defaults.multipart_params[ PARAM ] = value;
		}
	}

	var FolderFilter = wp.media.view.AttachmentFilters.extend( {
		id: 'tkf-media-folder-filter',
		className: 'attachment-filters tkf-media-filter',

		initialize: function () {
			wp.media.view.AttachmentFilters.prototype.initialize.apply( this, arguments );
			var self = this;
			store.subscribe( function () {
				self.rebuild();
			} );
		},

		createFilters: function () {
			var filters = {};
			var prop;

			prop = {};
			prop[ PARAM ] = null;
			filters.all = { text: _.escape( __( 'All folders', 'tako-folders' ) ), props: prop, priority: 10 };

			prop = {};
			prop[ PARAM ] = -1;
			filters.none = { text: _.escape( __( 'No folder', 'tako-folders' ) ), props: prop, priority: 20 };

			flatten( store.data.folders || [], 0, 0 ).forEach( function ( folder, index ) {
				var p = {};
				p[ PARAM ] = folder.id;
				filters[ 'f' + folder.id ] = {
					text: new Array( folder.depth + 1 ).join( '— ' ) + _.escape( folder.name ),
					props: p,
					priority: 30 + index,
				};
			} );

			this.filters = filters;
		},

		rebuild: function () {
			this.createFilters();
			this.$el.html(
				_.chain( this.filters )
					.map( function ( filter, value ) {
						return { el: $( '<option></option>' ).val( value ).html( filter.text )[ 0 ], priority: filter.priority || 50 };
					} )
					.sortBy( 'priority' )
					.pluck( 'el' )
					.value()
			);
			this.select();
		},
	} );

	var Browser = wp.media.view.AttachmentsBrowser;

	wp.media.view.AttachmentsBrowser = Browser.extend( {
		createToolbar: function () {
			Browser.prototype.createToolbar.apply( this, arguments );

			// Only for server-queried libraries (not gallery/playlist editing of a fixed selection).
			if ( ! this.collection || ! this.collection.props || ! this.collection.props.get( 'query' ) ) {
				return;
			}

			this.toolbar.set(
				'tkfFolderLabel',
				new wp.media.view.Label( {
					value: __( 'Filter by folder', 'tako-folders' ),
					attributes: { for: 'tkf-media-folder-filter' },
					priority: -71,
				} ).render()
			);
			this.toolbar.set(
				'tkfFolderFilter',
				new FolderFilter( {
					controller: this.controller,
					model: this.collection.props,
					priority: -70,
				} ).render()
			);

			var controller = this.controller;
			this.listenTo( this.collection.props, 'change:' + PARAM, function ( model, value ) {
				setUploadFolder( controller, value );
			} );

			this.addDownloadButton();
		},

		/**
		 * Media Library grid: "Download" button while in bulk select mode.
		 */
		addDownloadButton: function () {
			var dl = cfg.download || {};
			var controller = this.controller;
			if ( ! dl.enabled || ! wp.media.view.MediaFrame.Manage || ! ( controller instanceof wp.media.view.MediaFrame.Manage ) ) {
				return;
			}

			var button = new wp.media.view.Button( {
				text: __( 'Download', 'tako-folders' ),
				className: 'tkf-download-selected',
				disabled: true,
				priority: -55,
				controller: controller,
				click: function () {
					var ids = controller.state().get( 'selection' ).pluck( 'id' );
					if ( ids.length && window.takoFoldersDownload ) {
						window.takoFoldersDownload( { ids: ids } );
					}
				},
			} ).render();

			this.toolbar.set( 'tkfDownload', button );

			var selection = controller.state().get( 'selection' );
			var update = function () {
				button.model.set( 'disabled', ! selection.length );
			};
			this.listenTo( selection, 'add remove reset', update );
			// Core hides toolbar items when bulk select starts; show ours again after it.
			// Outside bulk select the button is hidden by CSS (.media-frame:not(.mode-select)).
			this.listenTo( controller, 'select:activate', function () {
				_.defer( function () {
					button.$el.show();
					update();
				} );
			} );
		},
	} );

	// Refresh folder counts after uploads finish.
	$( function () {
		if ( wp.Uploader && wp.Uploader.queue ) {
			wp.Uploader.queue.on( 'reset', function () {
				store.refresh();
			} );
		}
	} );
}( jQuery, _, window.wp ) );
