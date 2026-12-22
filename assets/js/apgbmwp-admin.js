/**
 * APG Backup Suite for MainWP: runs actions site by site from the browser.
 *
 * One AJAX request per site, at most `concurrency` at the same time. Every value that
 * comes back is written with .text(), never as HTML.
 */
/* global jQuery, apgbmwpAdmin */
( function ( $ ) {
	'use strict';

	if ( typeof apgbmwpAdmin === 'undefined' ) {
		return;
	}

	var settings = apgbmwpAdmin;
	var strings = settings.strings || {};
	var running = false;

	function format( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return String( template ).replace( /%(\d+)\$[ds]/g, function ( match, index ) {
			var value = args[ parseInt( index, 10 ) - 1 ];
			return typeof value === 'undefined' ? match : String( value );
		} );
	}

	/**
	 * Run one action on a list of sites with limited concurrency.
	 *
	 * @param {Array}  siteIds  Site IDs.
	 * @param {string} action   Action.
	 * @param {Object} params   Parameters.
	 * @param {Object} handlers onStart( siteId ), onDone( siteId, response ), onProgress( done, total ), onEnd( totals ).
	 */
	function runQueue( siteIds, action, params, handlers ) {
		var queue = siteIds.slice();
		var active = 0;
		var finished = 0;
		var totals = { done: 0, skipped: 0, errors: 0, total: siteIds.length };
		var limit = Math.max( 1, Math.min( 10, parseInt( settings.concurrency, 10 ) || 3 ) );

		running = true;

		function next() {
			while ( active < limit && queue.length ) {
				start( queue.shift() );
			}
			if ( 0 === active && 0 === queue.length ) {
				running = false;
				if ( handlers.onEnd ) {
					handlers.onEnd( totals );
				}
			}
		}

		function start( siteId ) {
			active++;
			if ( handlers.onStart ) {
				handlers.onStart( siteId );
			}
			$.ajax( {
				url: settings.ajaxUrl,
				type: 'POST',
				dataType: 'json',
				data: {
					action: 'apgbmwp_site_action',
					nonce: settings.nonce,
					site_id: siteId,
					apgbmwp_action: action,
					params: params
				}
			} ).done( function ( response ) {
				var result = response && response.data ? response.data : { ok: false, message: strings.requestFailed };
				if ( response && response.success && result.ok ) {
					totals.done++;
				} else if ( result.skipped ) {
					totals.skipped++;
				} else {
					totals.errors++;
				}
				if ( handlers.onDone ) {
					handlers.onDone( siteId, result );
				}
			} ).fail( function ( xhr ) {
				var message = strings.requestFailed;
				if ( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) {
					message = xhr.responseJSON.data.message;
				}
				totals.errors++;
				if ( handlers.onDone ) {
					handlers.onDone( siteId, { ok: false, skipped: false, message: message } );
				}
			} ).always( function () {
				active--;
				finished++;
				if ( handlers.onProgress ) {
					handlers.onProgress( finished, totals.total );
				}
				next();
			} );
		}

		next();
	}

	/**
	 * Translate the UI choice into the protocol action and parameters.
	 *
	 * @param {string} choice Value of the selector.
	 * @return {Object|null}
	 */
	function toRequest( choice ) {
		switch ( choice ) {
			case 'status':
			case 'cancel':
			case 'list':
			case 'test_latest':
				return { action: choice, params: {} };
			case 'backup_full':
				return { action: 'backup_now', params: { what: 'full' } };
			case 'backup_files':
				return { action: 'backup_now', params: { what: 'files' } };
			case 'backup_db':
				return { action: 'backup_now', params: { what: 'db' } };
			default:
				return null;
		}
	}

	function resultClass( result ) {
		if ( result.ok ) {
			return 'apgbmwp-ok';
		}
		return result.skipped ? 'apgbmwp-skipped' : 'apgbmwp-error';
	}

	function fillRow( $container, row ) {
		if ( ! row ) {
			return;
		}
		$container.find( '[data-col]' ).each( function () {
			var $cell = $( this );
			var col = $cell.data( 'col' );
			if ( 'result' === col || ! Object.prototype.hasOwnProperty.call( row, col ) ) {
				return;
			}
			if ( 'state_label' === col && $cell.find( '.apgbmwp-state' ).length ) {
				$cell.find( '.apgbmwp-state' )
					.text( row.state_label )
					.attr( 'class', 'apgbmwp-state apgbmwp-state-' + row.state )
					.attr( 'title', row.running || row.warnings || '' );
				return;
			}
			$cell.text( row[ col ] );
			if ( 'running' === col ) {
				$cell.prop( 'hidden', ! row.running );
			}
		} );
		if ( $container.is( 'tr' ) ) {
			$container.attr( 'data-state', row.state );
		}
		$container.toggleClass( 'apgbmwp-not-installed', ! row.installed );
		$container.find( '[data-needs="installed"]' ).prop( 'hidden', ! row.installed );
		$container.find( '[data-needs="missing"]' ).prop( 'hidden', !! row.installed );
		$container.find( '[data-needs="idle"]' ).prop( 'hidden', ! row.installed || row.busy );
		$container.find( '[data-needs="busy"]' ).prop( 'hidden', ! row.busy );
		$container.find( '[data-needs="test"]' ).prop( 'hidden', ! row.complete || row.busy );
	}

	/**
	 * Read the aggregate figures again once a queue has finished.
	 */
	function refreshSummary() {
		if ( ! $( '[data-stat]' ).length ) {
			return;
		}
		$.ajax( {
			url: settings.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: { action: 'apgbmwp_summary', nonce: settings.nonce }
		} ).done( function ( response ) {
			if ( ! response || ! response.success || ! response.data ) {
				return;
			}
			$.each( response.data, function ( key, value ) {
				$( '[data-stat="' + key + '"]' ).text( value );
			} );
		} );
	}

	/* Extension page ---------------------------------------------------------------- */

	$( function () {
		if ( $.fn.dropdown ) {
			// placeholder: false keeps the '' options («Every site», «Choose an action») choosable.
			$( '#apgbmwp-bulk select.ui.dropdown' ).dropdown( { placeholder: false } );
		}
	} );

	function applyFilter() {
		var state = $( '#apgbmwp-filter' ).val() || '';
		$( '#apgbmwp-sites-table tbody tr' ).each( function () {
			var current = $( this ).attr( 'data-state' );
			var hide = '' !== state && ( 'attention' === state ? ( settings.attention || [] ).indexOf( current ) === -1 : current !== state );
			this.hidden = hide;
			if ( hide ) {
				$( this ).find( '.apgbmwp-select' ).prop( 'checked', false );
			}
		} );
	}

	$( document ).on( 'change', '#apgbmwp-filter', applyFilter );
	$( applyFilter ); // The cards of the Overview widget open the page already filtered.

	function chooseAction( value ) {
		var $select = $( '#apgbmwp-bulk-action' );
		if ( $.fn.dropdown && $select.parent().hasClass( 'dropdown' ) ) {
			$select.parent().dropdown( 'set selected', value );
		} else {
			$select.val( value ).trigger( 'change' );
		}
	}

	// «Detect APG Backup Suite now»: «Refresh status» on the sites that never synced since the
	// extension was installed, the same request a sync makes for our data.
	$( document ).on( 'click', '#apgbmwp-detect', function () {
		var ids = String( $( this ).data( 'sites' ) || '' ).split( ',' );
		if ( running ) {
			$( '#apgbmwp-progress' ).text( strings.busy );
			return;
		}
		$( '#apgbmwp-sites-table .apgbmwp-select' ).each( function () {
			this.checked = ids.indexOf( this.value ) !== -1;
		} );
		chooseAction( 'status' );
		$( '#apgbmwp-bulk-apply' ).trigger( 'click' );
		if ( running ) {
			$( '#apgbmwp-unsynced' ).slideUp();
		}
	} );

	$( document ).on( 'change', '#apgbmwp-select-all', function () {
		$( '#apgbmwp-sites-table tbody tr:not([hidden]) .apgbmwp-select' ).prop( 'checked', this.checked );
	} );

	$( document ).on( 'click', '#apgbmwp-bulk-apply', function () {
		var $progress = $( '#apgbmwp-progress' );
		var request = toRequest( $( '#apgbmwp-bulk-action' ).val() );
		var siteIds = $( '#apgbmwp-sites-table tbody tr:not([hidden]) .apgbmwp-select:checked' ).map( function () {
			return this.value;
		} ).get();

		if ( running ) {
			$progress.text( strings.busy );
			return;
		}
		if ( ! request ) {
			$progress.text( strings.noAction );
			return;
		}
		if ( ! siteIds.length ) {
			$progress.text( strings.noSelection );
			return;
		}
		// eslint-disable-next-line no-alert -- Cancelling throws away the work of the job: it needs an explicit yes.
		if ( 'cancel' === request.action && ! window.confirm( strings.confirmCancel ) ) {
			return;
		}

		var $button = $( this ).prop( 'disabled', true );
		$.each( siteIds, function ( i, siteId ) {
			$( '#apgbmwp-sites-table tr[data-site-id="' + siteId + '"] .apgbmwp-result' )
				.attr( 'class', 'apgbmwp-result apgbmwp-queued' )
				.text( strings.queued );
		} );

		runQueue( siteIds, request.action, request.params, {
			onStart: function ( siteId ) {
				$( '#apgbmwp-sites-table tr[data-site-id="' + siteId + '"] .apgbmwp-result' )
					.attr( 'class', 'apgbmwp-result apgbmwp-running' )
					.text( strings.running );
			},
			onDone: function ( siteId, result ) {
				var $row = $( '#apgbmwp-sites-table tr[data-site-id="' + siteId + '"]' );
				fillRow( $row, result.row );
				$row.find( '.apgbmwp-result' )
					.attr( 'class', 'apgbmwp-result ' + resultClass( result ) )
					.text( result.message || '' );
			},
			onProgress: function ( done, total ) {
				$progress.text( format( strings.progress, done, total ) );
			},
			onEnd: function ( totals ) {
				$progress.text( format( strings.finished, totals.done, totals.skipped, totals.errors ) );
				$button.prop( 'disabled', false );
				refreshSummary();
			}
		} );
	} );

	/* Site widget ----------------------------------------------------------------------- */

	function renderList( $box, list ) {
		$box.empty().prop( 'hidden', false );
		if ( ! list || ! list.items || ! list.items.length ) {
			$( '<p>' ).text( strings.noBackups ).appendTo( $box );
			return;
		}
		var $table = $( '<table class="ui mini very compact table"><tbody></tbody></table>' );
		$.each( list.items, function ( i, item ) {
			var $tr = $( '<tr>' );
			var $when = $( '<td>' ).text( item.when );
			if ( item.note ) {
				$( '<div class="apgbmwp-muted">' ).text( item.note ).appendTo( $when );
			}
			$tr.append( $when );
			$( '<td class="right aligned">' ).text( item.size + ( item.kept ? ' · ' + strings.kept : '' ) ).appendTo( $tr );
			$table.find( 'tbody' ).append( $tr );
		} );
		$box.append( $table );
		if ( list.total > list.items.length ) {
			$( '<p class="apgbmwp-muted">' ).text( format( strings.more, list.total - list.items.length ) ).appendTo( $box );
		}
	}

	$( document ).on( 'click', '.apgbmwp-site-action', function () {
		var $button = $( this );
		var $widget = $button.closest( '.apgbmwp-widget' );
		var $result = $widget.find( '.apgbmwp-widget-result' );
		var action = $button.data( 'action' );
		var params = {};

		if ( running ) {
			$result.text( strings.busy );
			return;
		}
		if ( 'backup_now' === action ) {
			params.what = $button.data( 'what' ) || 'full';
		}
		// eslint-disable-next-line no-alert -- Cancelling throws away the work of the job: it needs an explicit yes.
		if ( 'cancel' === action && ! window.confirm( strings.confirmCancel ) ) {
			return;
		}

		$widget.find( '.apgbmwp-site-action' ).prop( 'disabled', true );
		$result.attr( 'class', 'apgbmwp-widget-result apgbmwp-running' ).text( strings.running );

		runQueue( [ String( $widget.data( 'site-id' ) ) ], action, params, {
			onDone: function ( siteId, result ) {
				fillRow( $widget, result.row );
				$result.attr( 'class', 'apgbmwp-widget-result ' + resultClass( result ) ).text( 'list' === action && result.ok ? '' : ( result.message || '' ) );
				if ( 'list' === action && result.ok ) {
					renderList( $widget.find( '.apgbmwp-list' ), result.list );
				}
			},
			onEnd: function () {
				$widget.find( '.apgbmwp-site-action' ).prop( 'disabled', false );
			}
		} );
	} );

	/* Notice before updating a site without a recent backup ---------------------------------- */

	// MainWP links «Backup Now» only to the extensions it knows by name, and leaves the button
	// without an address for any other one.
	$( function () {
		var original = window.mainwp_managesites_prepare_backup_popup;
		if ( 'function' !== typeof original ) {
			return;
		}
		window.mainwp_managesites_prepare_backup_popup = function ( response, names, sites, prefix ) {
			var title = original.apply( this, arguments );
			if ( response && response.result && response.result.primary_backup === settings.primary ) {
				$( '#' + ( prefix || 'managesites' ) + '-backup-now' ).attr( 'href', settings.pageUrl );
			}
			return title;
		};
	} );

	/* Manage Sites bulk actions ------------------------------------------------------------ */

	var bulkMap = {
		apgbmwp_status: 'status',
		apgbmwp_backup_full: 'backup_full'
	};

	$( document ).on( 'click', '#mainwp-do-sites-bulk-actions', function () {
		var $menu = $( '#mainwp-sites-bulk-actions-menu' );
		var choice = $menu.length && $menu.dropdown ? $menu.dropdown( 'get value' ) : '';
		if ( ! Object.prototype.hasOwnProperty.call( bulkMap, choice ) ) {
			return;
		}

		var request = toRequest( bulkMap[ choice ] );
		var $box = $( '#apgbmwp-bulk-result' );
		if ( ! $box.length ) {
			$box = $( '<div id="apgbmwp-bulk-result" class="ui message" aria-live="polite"><p class="apgbmwp-bulk-progress"></p><ul class="apgbmwp-bulk-lines"></ul></div>' );
			$( '#mainwp-manage-sites-content' ).prepend( $box );
		}
		var $progress = $box.find( '.apgbmwp-bulk-progress' );
		var $lines = $box.find( '.apgbmwp-bulk-lines' );

		if ( running ) {
			$progress.text( strings.busy );
			return false;
		}

		var siteIds = $( '#mainwp-manage-sites-body-table .check-column input:checkbox:checked, #mainwp-manage-sites-body-table tr[siteid] input:checkbox:checked' )
			.map( function () {
				return $( this ).closest( 'tr' ).attr( 'siteid' );
			} ).get().filter( function ( id, index, all ) {
				return id && all.indexOf( id ) === index;
			} );

		$lines.empty();
		if ( ! siteIds.length ) {
			$progress.text( strings.noSelection );
			return false;
		}

		runQueue( siteIds, request.action, request.params, {
			onDone: function ( siteId, result ) {
				var name = result.row && result.row.name ? result.row.name : '#' + siteId;
				$( '<li>' ).addClass( resultClass( result ) ).text( name + ': ' + ( result.message || '' ) ).appendTo( $lines );
				if ( result.row && typeof result.column === 'string' ) {
					$( '.apgbmwp-col[data-site-id="' + siteId + '"]' ).text( result.column );
				}
			},
			onProgress: function ( done, total ) {
				$progress.text( format( strings.progress, done, total ) );
			},
			onEnd: function ( totals ) {
				$progress.text( format( strings.finished, totals.done, totals.skipped, totals.errors ) );
			}
		} );
		return false;
	} );
}( jQuery ) );
