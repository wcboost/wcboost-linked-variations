( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { __ } = wp.i18n;
	const { useBlockProps, InspectorControls } = wp.blockEditor;
	const { PanelBody, TextControl, Placeholder } = wp.components;
	const ServerSideRender = wp.serverSideRender;

	const preview = function () {
		return el(
			Placeholder,
			{
				icon: 'networking',
				label: __( 'Linked Variations', 'wcboost-linked-variations' ),
				instructions: __( 'The attribute selector of linked products appears here on product pages that belong to a group.', 'wcboost-linked-variations' ),
			}
		);
	};

	registerBlockType( 'wcboost/linked-variations', {
		edit: function ( props ) {
			const { attributes, setAttributes, context } = props;
			const blockProps = useBlockProps();
			const productId = attributes.productId || ( context && 'product' === context.postType ? context.postId : 0 );

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Settings', 'wcboost-linked-variations' ) },
						el( TextControl, {
							label: __( 'Product ID', 'wcboost-linked-variations' ),
							help: __( 'Leave empty to use the current product.', 'wcboost-linked-variations' ),
							type: 'number',
							value: attributes.productId || '',
							onChange: function ( value ) {
								setAttributes( { productId: parseInt( value, 10 ) || 0 } );
							},
						} )
					)
				),
				el(
					'div',
					blockProps,
					productId
						? el( ServerSideRender, {
							block: 'wcboost/linked-variations',
							attributes: { productId: productId },
							EmptyResponsePlaceholder: preview,
						} )
						: preview()
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
