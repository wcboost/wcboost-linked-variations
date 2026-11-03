/**
 * WCBoost Linked Variations - one-screen group builder.
 *
 * The meta box markup is printed by PHP (Group_Builder::render). This script
 * keeps the builder's state, draws the parts that change (attribute list,
 * grid, issues) and puts the state in a hidden field when the post is saved.
 * PHP does the actual writes: create attributes/terms, assign them to products.
 */
( function ( $, settings, wp ) {
	'use strict';

	if ( ! settings ) {
		return;
	}

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;

	var uidCounter = 0;
	var termCache = {}; // taxonomy => term names.

	// ------------------------------------------------------------------
	// Helpers
	// ------------------------------------------------------------------

	// Unique ID for an attribute in this page, so a grid column can be found
	// before the attribute has a taxonomy (new attributes are created on save).
	function uid() {
		uidCounter += 1;
		return 'a' + uidCounter;
	}

	function esc( value ) {
		return String( value === undefined || value === null ? '' : value )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	function lower( value ) {
		return String( value || '' ).trim().toLowerCase();
	}

	function escapeRegExp( value ) {
		return value.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	}

	// The global attribute matching a typed name or slug, e.g. "color" -> pa_color.
	function findGlobalAttribute( label ) {
		var key = lower( label );

		return settings.attributes.find( function ( attribute ) {
			return lower( attribute.label ) === key || lower( attribute.taxonomy.replace( /^pa_/, '' ) ) === key;
		} );
	}

	// ------------------------------------------------------------------
	// Auto-fill helpers (pure functions)
	// ------------------------------------------------------------------

	// The longest name found in the text as a whole word: "Navy Blue" in "Hoodie in Navy Blue".
	function findTermInText( text, names ) {
		var best = '';

		names.forEach( function ( name ) {
			if ( ! name || name.length <= best.length ) {
				return;
			}

			var pattern = new RegExp( '(^|[^\\p{L}\\p{N}])' + escapeRegExp( name ) + '($|[^\\p{L}\\p{N}])', 'iu' );

			if ( pattern.test( text ) ) {
				best = name;
			}
		} );

		return best;
	}

	// Split a SKU at - _ / . or spaces ("TSHIRT-RED-XL"), a title at separators
	// ("iPhone X – Silver / 64GB"), or a title without separators at spaces ("T-Shirt Red XL").
	function splitText( text, source ) {
		var parts;

		if ( 'sku' === source ) {
			parts = text.split( /[-_\/.\s]+/ );
		} else {
			parts = text.split( /\s+[-–—|\/:,]\s+|\s*[\/|,–—()]\s*/ );

			if ( parts.filter( Boolean ).length < 2 ) {
				parts = text.split( /\s+/ );
			}
		}

		return parts.map( function ( part ) {
			return part.trim();
		} ).filter( Boolean );
	}

	// Remove the leading and trailing parts that every list shares, such as the product name "iPhone X".
	function stripSharedParts( lists ) {
		if ( lists.length < 2 ) {
			return lists;
		}

		var allShare = function ( index, fromEnd ) {
			var first = null;

			return lists.every( function ( parts ) {
				var part = fromEnd ? parts[ parts.length - 1 - index ] : parts[ index ];

				if ( undefined === part ) {
					return false;
				}

				first = null === first ? lower( part ) : first;
				return lower( part ) === first;
			} );
		};

		var head = 0;
		var tail = 0;

		while ( allShare( head, false ) ) {
			head += 1;
		}

		while ( allShare( tail, true ) ) {
			tail += 1;
		}

		return lists.map( function ( parts ) {
			return parts.slice( head, Math.max( head, parts.length - tail ) );
		} );
	}

	// Use an existing term's spelling when there is one. Upper-case SKU words
	// become "Red", short codes such as "XL" stay as they are.
	function normalizePart( part, names, source ) {
		var existing = names.find( function ( name ) {
			return lower( name ) === lower( part );
		} );

		if ( existing ) {
			return existing;
		}

		if ( 'sku' === source && part.length > 3 && part === part.toUpperCase() ) {
			return part.charAt( 0 ) + part.slice( 1 ).toLowerCase();
		}

		return part;
	}

	// ------------------------------------------------------------------
	// Builder
	// ------------------------------------------------------------------

	function Builder( $root ) {
		var initial = $root.data( 'state' ) || {};

		this.$root = $root;
		this.$attributes = $root.find( '.wcboost-lv-attributes' );
		this.$grid = $root.find( '.wcboost-lv-grid-wrapper' );
		this.$datalists = $root.find( '.wcboost-lv-datalists' );
		this.$issues = $root.find( '.wcboost-lv-issues' );

		this.groupId = initial.groupId || 0;
		this.attributes = ( initial.attributes || [] ).map( function ( attribute ) {
			return {
				uid: uid(),
				taxonomy: attribute.taxonomy,
				label: attribute.label,
				display: attribute.display || 'auto',
			};
		} );
		this.rows = [];
		this.issues = [];

		this.addRows( initial.rows || [] );
		this.attributes.forEach( this.loadTerms, this );
		this.bind();
		this.render();

		if ( initial.suggested ) {
			this.flash( __( 'Attributes these products share were added as linking attributes. Check them before saving.', 'wcboost-linked-variations' ) );
		}
	}

	Builder.prototype.bind = function () {
		var self = this;
		var $root = this.$root;

		// Attributes.
		$root.on( 'click', '.wcboost-lv-add-attribute', function () {
			var attribute = { uid: uid(), taxonomy: '', label: '', display: 'auto' };

			self.attributes.push( attribute );
			self.render();
			self.$attributes.find( '[data-uid="' + attribute.uid + '"] .wcboost-lv-attribute-name' ).trigger( 'focus' );
		} );

		$root.on( 'change', '.wcboost-lv-attribute-name', function () {
			var attribute = self.getAttribute( $( this ).closest( '[data-uid]' ).data( 'uid' ) );
			var label = $( this ).val().trim();
			var global = findGlobalAttribute( label );

			attribute.label = global ? global.label : label;
			attribute.taxonomy = global ? global.taxonomy : '';

			self.prefill( attribute );
			self.loadTerms( attribute );
			self.render();
		} );

		$root.on( 'change', '.wcboost-lv-attribute-display', function () {
			self.getAttribute( $( this ).closest( '[data-uid]' ).data( 'uid' ) ).display = $( this ).val();
		} );

		$root.on( 'click', '.wcboost-lv-remove-attribute', function () {
			var id = $( this ).closest( '[data-uid]' ).data( 'uid' );

			self.attributes = self.attributes.filter( function ( attribute ) {
				return attribute.uid !== id;
			} );
			self.render();
		} );

		this.$attributes.sortable( {
			handle: '.wcboost-lv-handle',
			axis: 'y',
			update: function () {
				var order = self.$attributes.children().map( function () {
					return $( this ).data( 'uid' );
				} ).get();

				self.attributes.sort( function ( a, b ) {
					return order.indexOf( a.uid ) - order.indexOf( b.uid );
				} );
				self.render();
			},
		} );

		// Products.
		$root.on( 'click', '.wcboost-lv-add-products', function () {
			var $select = $root.find( '.wcboost-lv-product-search' );
			var ids = ( $select.val() || [] ).map( Number ).filter( function ( id ) {
				return ! self.getRow( id );
			} );

			$select.val( null ).trigger( 'change' );

			if ( ! ids.length ) {
				return;
			}

			self.request( { action: 'wcboost_lv_get_products', ids: ids }, $( this ) ).done( function ( response ) {
				if ( response.success ) {
					self.addRows( response.data );
					self.render();
				}
			} );
		} );

		$root.on( 'click', '.wcboost-lv-add-from-terms', function () {
			var $categories = $root.find( '.wcboost-lv-category-search' );
			var $tags = $root.find( '.wcboost-lv-tag-search' );
			var data = {
				action: 'wcboost_lv_get_products_by_terms',
				categories: $categories.val() || [],
				tags: $tags.val() || [],
				exclude: self.rows.map( function ( row ) {
					return row.id;
				} ),
			};

			if ( ! data.categories.length && ! data.tags.length ) {
				return;
			}

			self.request( data, $( this ) ).done( function ( response ) {
				if ( ! response.success ) {
					return;
				}

				var before = self.rows.length;
				var added;

				self.addRows( response.data.rows );
				self.render();

				added = self.rows.length - before;

				if ( ! added ) {
					self.flash( __( 'No new products found.', 'wcboost-linked-variations' ) );
				} else if ( response.data.total > added ) {
					/* translators: 1: products added, 2: matching products, 3: maximum products in a group */
					self.flash( sprintf( __( 'Added %1$d of %2$d matching products (a group holds up to %3$d).', 'wcboost-linked-variations' ), added, response.data.total, settings.maxProducts ) );
				} else {
					/* translators: %d: number of products */
					self.flash( sprintf( __( 'Added %d products.', 'wcboost-linked-variations' ), added ) );
				}

				$categories.val( null ).trigger( 'change' );
				$tags.val( null ).trigger( 'change' );
			} );
		} );

		$root.on( 'click', '.wcboost-lv-remove-row', function () {
			var id = Number( $( this ).closest( 'tr' ).data( 'id' ) );

			self.rows = self.rows.filter( function ( row ) {
				return row.id !== id;
			} );
			self.render();
		} );

		// Typing in a cell only re-validates; re-rendering would lose the focus.
		$root.on( 'input change', '.wcboost-lv-cell input', function () {
			var $cell = $( this ).closest( '.wcboost-lv-cell' );
			var row = self.getRow( Number( $cell.closest( 'tr' ).data( 'id' ) ) );

			row.values[ $cell.data( 'uid' ) ] = $( this ).val();
			self.validate();
		} );

		// Auto-fill menu.
		$root.on( 'click', '.wcboost-lv-autofill-toggle', function () {
			var $menu = $root.find( '.wcboost-lv-autofill-menu' );
			var open = $menu.prop( 'hidden' );

			$menu.prop( 'hidden', ! open );
			$( this ).attr( 'aria-expanded', open ? 'true' : 'false' );
		} );

		$root.on( 'click', '.wcboost-lv-autofill-menu [data-source]', function () {
			var filled;

			$root.find( '.wcboost-lv-autofill-menu' ).prop( 'hidden', true );
			$root.find( '.wcboost-lv-autofill-toggle' ).attr( 'aria-expanded', 'false' );

			filled = self.autofill( $( this ).data( 'source' ) );
			self.render();

			if ( filled ) {
				/* translators: %d: number of cells */
				self.flash( sprintf( __( 'Filled %d cells. Review them before saving.', 'wcboost-linked-variations' ), filled ) );
			} else {
				self.flash( __( 'Nothing to fill: no values could be matched.', 'wcboost-linked-variations' ) );
			}
		} );

		// Saving: put the state in the hidden field, after a confirmation when problems are flagged.
		$( '#post' ).on( 'submit', function ( event ) {
			self.validate();

			var hasErrors = self.issues.some( function ( issue ) {
				return 'error' === issue.type;
			} );

			// eslint-disable-next-line no-alert
			if ( hasErrors && ! window.confirm( __( 'Some problems are still flagged in the grid. Save anyway?', 'wcboost-linked-variations' ) ) ) {
				event.preventDefault();
				$( '#publishing-action .spinner' ).removeClass( 'is-active' );
				$( '#publish, #save-post' ).removeClass( 'disabled' );
				return;
			}

			$( '#wcboost-lv-data' ).val( JSON.stringify( self.serialize() ) );
		} );
	};

	// ------------------------------------------------------------------
	// State
	// ------------------------------------------------------------------

	Builder.prototype.getAttribute = function ( id ) {
		return this.attributes.find( function ( attribute ) {
			return attribute.uid === id;
		} );
	};

	Builder.prototype.getRow = function ( id ) {
		return this.rows.find( function ( row ) {
			return row.id === id;
		} );
	};

	// Attributes that have a name. A just-added attribute has none until the user types one.
	Builder.prototype.namedAttributes = function () {
		return this.attributes.filter( function ( attribute ) {
			return attribute.label || attribute.taxonomy;
		} );
	};

	Builder.prototype.addRows = function ( rows ) {
		var self = this;

		rows.forEach( function ( data ) {
			if ( self.getRow( data.id ) || self.rows.length >= settings.maxProducts ) {
				return;
			}

			var row = $.extend( { values: {}, terms: {} }, data );

			self.attributes.forEach( function ( attribute ) {
				self.prefillCell( row, attribute );
			} );

			self.rows.push( row );
		} );
	};

	// Fill an empty cell with the product's current term, when it has one.
	Builder.prototype.prefillCell = function ( row, attribute ) {
		var current = attribute.taxonomy ? row.terms[ attribute.taxonomy ] : null;

		if ( ! row.values[ attribute.uid ] && current && current.length ) {
			row.values[ attribute.uid ] = current[ 0 ];
		}
	};

	Builder.prototype.prefill = function ( attribute ) {
		this.rows.forEach( function ( row ) {
			this.prefillCell( row, attribute );
		}, this );
	};

	// Existing term names of an attribute: from the server, plus those on the products in the grid.
	Builder.prototype.knownTerms = function ( attribute ) {
		var names = attribute.taxonomy && termCache[ attribute.taxonomy ] ? termCache[ attribute.taxonomy ].slice() : [];

		this.rows.forEach( function ( row ) {
			if ( attribute.taxonomy && row.terms[ attribute.taxonomy ] ) {
				names = names.concat( row.terms[ attribute.taxonomy ] );
			}
		} );

		return names.filter( function ( name, index ) {
			return names.indexOf( name ) === index;
		} );
	};

	// The data sent to Group_Builder::save_group().
	Builder.prototype.serialize = function () {
		var attributes = this.namedAttributes();

		return {
			attributes: attributes.map( function ( attribute ) {
				return {
					taxonomy: attribute.taxonomy,
					label: attribute.label,
					display: attribute.display,
				};
			} ),
			products: this.rows.map( function ( row ) {
				return {
					id: row.id,
					values: attributes.map( function ( attribute ) {
						return ( row.values[ attribute.uid ] || '' ).trim();
					} ),
				};
			} ),
		};
	};

	// ------------------------------------------------------------------
	// Server requests
	// ------------------------------------------------------------------

	// POST to admin-ajax.php, disabling the button while the request runs.
	Builder.prototype.request = function ( data, $button ) {
		$button.prop( 'disabled', true );

		return $.post( settings.ajaxUrl, $.extend( { security: settings.nonce, group_id: this.groupId }, data ) )
			.always( function () {
				$button.prop( 'disabled', false );
			} );
	};

	// Load an attribute's existing terms once, for autocomplete and validation.
	Builder.prototype.loadTerms = function ( attribute ) {
		var self = this;
		var taxonomy = attribute.taxonomy;

		if ( ! taxonomy || termCache[ taxonomy ] ) {
			return;
		}

		termCache[ taxonomy ] = [];

		$.get( settings.ajaxUrl, {
			action: 'wcboost_lv_get_terms',
			security: settings.nonce,
			taxonomy: taxonomy,
		} ).done( function ( response ) {
			if ( response.success ) {
				termCache[ taxonomy ] = response.data;
				self.renderDatalists();
				self.validate();
			}
		} );
	};

	// ------------------------------------------------------------------
	// Auto-fill
	// ------------------------------------------------------------------

	/**
	 * Fill empty cells from product titles or SKUs, in two passes:
	 * 1. a known term of the attribute found in the text ("Navy Blue" in "Hoodie in Navy Blue");
	 * 2. the parts of the text that differ between products, in order
	 *    ("iPhone X – Silver / 64GB" -> "Silver", "64GB").
	 *
	 * @param {string} source "title" or "sku".
	 * @return {number} Number of cells filled.
	 */
	Builder.prototype.autofill = function ( source ) {
		var self = this;
		var attributes = this.namedAttributes();
		var filled = 0;
		var known = {};

		if ( ! attributes.length || ! this.rows.length ) {
			return 0;
		}

		attributes.forEach( function ( attribute ) {
			known[ attribute.uid ] = self.knownTerms( attribute );
		} );

		var isEmpty = function ( row, attribute ) {
			return ! ( row.values[ attribute.uid ] || '' ).trim();
		};

		var fill = function ( row, attribute, value ) {
			if ( value && isEmpty( row, attribute ) ) {
				row.values[ attribute.uid ] = value;
				filled += 1;
			}
		};

		var texts = this.rows.map( function ( row ) {
			return String( ( 'sku' === source ? row.sku : row.title ) || '' );
		} );

		// 1. Known terms.
		this.rows.forEach( function ( row, index ) {
			attributes.forEach( function ( attribute ) {
				fill( row, attribute, findTermInText( texts[ index ], known[ attribute.uid ] ) );
			} );
		} );

		// 2. Parts that differ between products.
		var parts = stripSharedParts( texts.map( function ( text ) {
			return splitText( text, source );
		} ) );

		this.rows.forEach( function ( row, index ) {
			var empty = attributes.filter( function ( attribute ) {
				return isEmpty( row, attribute );
			} );

			// Parts already used in pass 1 are not candidates again.
			var unused = parts[ index ].filter( function ( part ) {
				return ! attributes.some( function ( attribute ) {
					return lower( row.values[ attribute.uid ] ) === lower( part );
				} );
			} );

			// Only fill when the remaining parts and the empty cells match one to one.
			if ( ! empty.length || unused.length !== empty.length ) {
				return;
			}

			empty.forEach( function ( attribute, position ) {
				fill( row, attribute, normalizePart( unused[ position ], known[ attribute.uid ], source ) );
			} );
		} );

		return filled;
	};

	// ------------------------------------------------------------------
	// Validation
	// ------------------------------------------------------------------

	/**
	 * Check the grid, store the issues in this.issues and mark the cells and rows.
	 * The same checks run in PHP after saving (Validator::validate).
	 */
	Builder.prototype.validate = function () {
		var self = this;
		var attributes = this.namedAttributes();
		var issues = [];
		var cellState = {}; // "rowId:uid" => error|warning|new.
		var rowState = {}; // rowId => error|warning.
		var combos = {}; // Combination of values => first row that has it.
		var seenAttributes = {};
		var newTerms = 0;

		var add = function ( type, message ) {
			issues.push( { type: type, message: message } );
		};

		attributes.forEach( function ( attribute ) {
			var key = attribute.taxonomy || lower( attribute.label );

			if ( seenAttributes[ key ] ) {
				/* translators: %s: attribute name */
				add( 'error', sprintf( __( 'The attribute %s is used twice.', 'wcboost-linked-variations' ), attribute.label ) );
			}

			seenAttributes[ key ] = true;

			if ( ! attribute.taxonomy && ! settings.canCreate ) {
				/* translators: %s: attribute name */
				add( 'error', sprintf( __( '"%s" does not exist and you are not allowed to create attributes.', 'wcboost-linked-variations' ), attribute.label ) );
			}
		} );

		if ( 1 === this.rows.length ) {
			add( 'warning', __( 'Add at least two products.', 'wcboost-linked-variations' ) );
		}

		this.rows.forEach( function ( row ) {
			var complete = true;
			var combo = [];

			if ( row.otherGroup ) {
				rowState[ row.id ] = 'error';
				/* translators: 1: product name, 2: group name */
				add( 'error', sprintf( __( '%1$s already belongs to the group "%2$s". Remove it there first.', 'wcboost-linked-variations' ), row.title, row.otherGroup.title ) );
			}

			if ( ! row.canEdit ) {
				rowState[ row.id ] = rowState[ row.id ] || 'warning';
				/* translators: %s: product name */
				add( 'warning', sprintf( __( 'You cannot edit %s; its values will not be saved.', 'wcboost-linked-variations' ), row.title ) );
			}

			attributes.forEach( function ( attribute ) {
				var key = row.id + ':' + attribute.uid;
				var value = ( row.values[ attribute.uid ] || '' ).trim();
				var current = attribute.taxonomy ? row.terms[ attribute.taxonomy ] || [] : [];

				if ( attribute.taxonomy && ( row.variationTaxonomies || [] ).indexOf( attribute.taxonomy ) !== -1 ) {
					cellState[ key ] = 'warning';
					/* translators: 1: product name, 2: attribute name */
					add( 'warning', sprintf( __( '%1$s uses %2$s for its own variations; that cell will not be changed.', 'wcboost-linked-variations' ), row.title, attribute.label ) );
				} else if ( current.length > 1 ) {
					cellState[ key ] = 'warning';
					/* translators: 1: product name, 2: attribute name, 3: current values */
					add( 'warning', sprintf( __( '%1$s currently has several %2$s values (%3$s). Only the value in the grid will be kept.', 'wcboost-linked-variations' ), row.title, attribute.label, current.join( ', ' ) ) );
				}

				if ( ! value ) {
					complete = false;
					cellState[ key ] = 'error';
					/* translators: 1: product name, 2: attribute name */
					add( 'error', sprintf( __( '%1$s: no value for %2$s.', 'wcboost-linked-variations' ), row.title, attribute.label ) );
					return;
				}

				var isKnown = self.knownTerms( attribute ).some( function ( name ) {
					return lower( name ) === lower( value );
				} );

				if ( ! isKnown ) {
					cellState[ key ] = cellState[ key ] || 'new';
					newTerms += 1;
				}

				combo.push( lower( value ) );
			} );

			if ( ! complete || ! attributes.length ) {
				return;
			}

			var comboKey = combo.join( '|' );

			if ( combos[ comboKey ] ) {
				rowState[ row.id ] = 'error';
				rowState[ combos[ comboKey ].id ] = 'error';
				/* translators: 1: product name, 2: product name */
				add( 'error', sprintf( __( '%1$s and %2$s have the same values; only one of them can be reached.', 'wcboost-linked-variations' ), combos[ comboKey ].title, row.title ) );
			} else {
				combos[ comboKey ] = row;
			}
		} );

		if ( newTerms ) {
			/* translators: %d: number of terms */
			add( 'info', sprintf( __( '%d new terms will be created on save.', 'wcboost-linked-variations' ), newTerms ) );
		}

		this.issues = issues;
		this.markGrid( cellState, rowState );
		this.renderIssues();
	};

	Builder.prototype.markGrid = function ( cellState, rowState ) {
		this.$grid.find( '.wcboost-lv-cell' ).each( function () {
			var $cell = $( this );
			var state = cellState[ $cell.closest( 'tr' ).data( 'id' ) + ':' + $cell.data( 'uid' ) ];

			$cell
				.toggleClass( 'has-error', 'error' === state )
				.toggleClass( 'has-warning', 'warning' === state )
				.toggleClass( 'is-new', 'new' === state );
		} );

		this.$grid.find( 'tbody tr' ).each( function () {
			var state = rowState[ $( this ).data( 'id' ) ];

			$( this )
				.toggleClass( 'has-error', 'error' === state )
				.toggleClass( 'has-warning', 'warning' === state );
		} );
	};

	// ------------------------------------------------------------------
	// Rendering
	// ------------------------------------------------------------------

	Builder.prototype.render = function () {
		this.renderAttributes();
		this.renderGrid();
		this.renderDatalists();
		this.validate();
	};

	Builder.prototype.renderAttributes = function () {
		var displayOptions = function ( selected ) {
			return Object.keys( settings.displayStyles ).map( function ( key ) {
				return '<option value="' + esc( key ) + '"' + ( key === selected ? ' selected' : '' ) + '>' + esc( settings.displayStyles[ key ] ) + '</option>';
			} ).join( '' );
		};

		this.$attributes.html( this.attributes.map( function ( attribute ) {
			var isNew = attribute.label && ! attribute.taxonomy;

			return '<li class="wcboost-lv-attribute" data-uid="' + esc( attribute.uid ) + '">' +
				'<span class="wcboost-lv-handle dashicons dashicons-menu" title="' + esc( __( 'Drag to reorder', 'wcboost-linked-variations' ) ) + '"></span>' +
				'<input type="text" class="wcboost-lv-attribute-name" list="wcboost-lv-attribute-list" value="' + esc( attribute.label ) + '" placeholder="' + esc( __( 'Attribute, e.g. Color', 'wcboost-linked-variations' ) ) + '" aria-label="' + esc( __( 'Attribute name', 'wcboost-linked-variations' ) ) + '">' +
				( isNew ? '<span class="wcboost-lv-badge">' + esc( __( 'New', 'wcboost-linked-variations' ) ) + '</span>' : '' ) +
				'<label>' + esc( __( 'Display', 'wcboost-linked-variations' ) ) + ' <select class="wcboost-lv-attribute-display">' + displayOptions( attribute.display ) + '</select></label>' +
				'<button type="button" class="button-link wcboost-lv-remove-attribute" aria-label="' + esc( __( 'Remove', 'wcboost-linked-variations' ) ) + '"><span class="dashicons dashicons-no-alt"></span></button>' +
			'</li>';
		} ).join( '' ) );
	};

	Builder.prototype.renderGrid = function () {
		var self = this;
		var attributes = this.namedAttributes();

		if ( ! this.rows.length ) {
			this.$grid.html( '<p class="wcboost-lv-empty">' + esc( __( 'No products yet. Search above to add the products you want to link.', 'wcboost-linked-variations' ) ) + '</p>' );
			return;
		}

		var head = '<tr>' +
			'<th class="wcboost-lv-col-handle"></th>' +
			'<th class="wcboost-lv-col-product">' + esc( __( 'Product', 'wcboost-linked-variations' ) ) + '</th>' +
			attributes.map( function ( attribute ) {
				return '<th>' + esc( attribute.label ) + '</th>';
			} ).join( '' ) +
			'<th class="wcboost-lv-col-remove"></th>' +
		'</tr>';

		var body = this.rows.map( function ( row ) {
			return '<tr data-id="' + esc( row.id ) + '">' +
				'<td class="wcboost-lv-col-handle"><span class="wcboost-lv-handle dashicons dashicons-menu" title="' + esc( __( 'Drag to reorder', 'wcboost-linked-variations' ) ) + '"></span></td>' +
				self.productCell( row ) +
				attributes.map( function ( attribute ) {
					return self.valueCell( row, attribute );
				} ).join( '' ) +
				'<td class="wcboost-lv-col-remove"><button type="button" class="button-link wcboost-lv-remove-row" aria-label="' + esc( __( 'Remove', 'wcboost-linked-variations' ) ) + '"><span class="dashicons dashicons-no-alt"></span></button></td>' +
			'</tr>';
		} ).join( '' );

		var note = attributes.length ? '' : '<p class="wcboost-lv-empty">' + esc( __( 'Add a linking attribute to start filling the grid.', 'wcboost-linked-variations' ) ) + '</p>';

		this.$grid.html( note + '<table class="widefat wcboost-lv-grid"><thead>' + head + '</thead><tbody>' + body + '</tbody></table>' );

		// The table is new on every render, so its sortable is too.
		this.$grid.find( 'tbody' ).sortable( {
			handle: '.wcboost-lv-handle',
			axis: 'y',
			helper: function ( event, $tr ) {
				// Keep the column widths while dragging.
				$tr.children().each( function () {
					$( this ).width( $( this ).width() );
				} );
				return $tr;
			},
			update: function () {
				var order = self.$grid.find( 'tbody tr' ).map( function () {
					return Number( $( this ).data( 'id' ) );
				} ).get();

				self.rows.sort( function ( a, b ) {
					return order.indexOf( a.id ) - order.indexOf( b.id );
				} );
			},
		} );
	};

	// Thumbnail, name, SKU, type and status of a product.
	Builder.prototype.productCell = function ( row ) {
		var meta = [];
		var error = '';

		if ( row.sku ) {
			/* translators: %s: SKU */
			meta.push( esc( sprintf( __( 'SKU: %s', 'wcboost-linked-variations' ), row.sku ) ) );
		}

		meta.push( esc( row.type ) + ' #' + esc( row.id ) );

		if ( 'publish' !== row.status ) {
			meta.push( '<em>' + esc( __( 'Not published', 'wcboost-linked-variations' ) ) + '</em>' );
		}

		if ( row.otherGroup ) {
			/* translators: %s: group name */
			error = '<span class="wcboost-lv-product-error">' + esc( sprintf( __( 'Already in the group "%s"', 'wcboost-linked-variations' ), row.otherGroup.title ) ) + '</span>';
		}

		return '<td class="wcboost-lv-col-product">' +
			'<img src="' + esc( row.image ) + '" alt="" width="40" height="40">' +
			'<span class="wcboost-lv-product-info">' +
				'<a href="' + esc( row.editUrl ) + '" target="_blank" rel="noopener">' + esc( row.title ) + '</a>' +
				'<span class="wcboost-lv-product-meta">' + meta.join( ' · ' ) + '</span>' +
				error +
			'</span>' +
		'</td>';
	};

	// The input for one attribute value of a product.
	Builder.prototype.valueCell = function ( row, attribute ) {
		var current = attribute.taxonomy ? row.terms[ attribute.taxonomy ] || [] : [];
		var usedForVariations = attribute.taxonomy && ( row.variationTaxonomies || [] ).indexOf( attribute.taxonomy ) !== -1;
		var readonly = usedForVariations || ! row.canEdit;
		var hint = '';

		if ( current.length > 1 ) {
			/* translators: %s: current attribute values */
			hint = '<span class="wcboost-lv-hint">' + esc( sprintf( __( 'Current: %s', 'wcboost-linked-variations' ), current.join( ', ' ) ) ) + '</span>';
		}

		return '<td class="wcboost-lv-cell" data-uid="' + esc( attribute.uid ) + '">' +
			'<input type="text" list="wcboost-lv-terms-' + esc( attribute.uid ) + '" value="' + esc( row.values[ attribute.uid ] || '' ) + '" aria-label="' + esc( row.title + ' – ' + attribute.label ) + '"' + ( readonly ? ' readonly' : '' ) + '>' +
			hint +
		'</td>';
	};

	// One <datalist> of known terms per attribute, for the cell inputs' autocomplete.
	Builder.prototype.renderDatalists = function () {
		var self = this;

		this.$datalists.html( this.attributes.map( function ( attribute ) {
			return '<datalist id="wcboost-lv-terms-' + esc( attribute.uid ) + '">' +
				self.knownTerms( attribute ).map( function ( name ) {
					return '<option value="' + esc( name ) + '"></option>';
				} ).join( '' ) +
			'</datalist>';
		} ).join( '' ) );
	};

	// The issues list: errors first, each message once.
	Builder.prototype.renderIssues = function () {
		var order = { error: 0, warning: 1, info: 2 };
		var seen = {};

		if ( ! this.rows.length && ! this.attributes.length ) {
			this.$issues.empty();
			return;
		}

		var issues = this.issues.filter( function ( issue ) {
			var isFirst = ! seen[ issue.message ];

			seen[ issue.message ] = true;
			return isFirst;
		} ).sort( function ( a, b ) {
			return order[ a.type ] - order[ b.type ];
		} );

		if ( ! issues.length ) {
			this.$issues.html( '<p class="wcboost-lv-ok"><span class="dashicons dashicons-yes-alt"></span> ' + esc( __( 'Everything looks good.', 'wcboost-linked-variations' ) ) + '</p>' );
			return;
		}

		this.$issues.html(
			'<h4>' + esc( __( 'Check before saving', 'wcboost-linked-variations' ) ) + '</h4>' +
			'<ul>' +
				issues.map( function ( issue ) {
					return '<li class="is-' + esc( issue.type ) + '">' + esc( issue.message ) + '</li>';
				} ).join( '' ) +
			'</ul>'
		);
	};

	// A short notice above the grid, also read out by screen readers.
	Builder.prototype.flash = function ( message ) {
		var $notice = $( '<div class="notice notice-info inline wcboost-lv-flash"><p></p></div>' );

		wp.a11y.speak( message );

		$notice.find( 'p' ).text( message );
		this.$root.find( '.wcboost-lv-flash' ).remove();
		this.$grid.before( $notice );

		setTimeout( function () {
			$notice.fadeOut( 300, function () {
				$notice.remove();
			} );
		}, 5000 );
	};

	$( function () {
		var $root = $( '#wcboost-lv-builder' );

		if ( $root.length ) {
			window.wcboostLinkedVariationsBuilder = new Builder( $root );
		}
	} );
} )( jQuery, window.wcboostLinkedVariations, window.wp );
