/* Quotagon quote block, editor side. No build step: wp.* globals only. The
 * widget itself is rendered by PHP on the front end; the editor shows a
 * placeholder because the widget's script does not run inside the editor. */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;

	wp.blocks.registerBlockType( 'quotagon/quote', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = be.useBlockProps();
			var summary = a.slug
				? __( 'Workshop:', 'quotagon-instant-quote' ) + ' ' + a.slug
				: __( 'Workshop: from Settings, Quotagon', 'quotagon-instant-quote' );
			return el(
				'div',
				blockProps,
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'Widget', 'quotagon-instant-quote' ) },
						el( c.TextControl, {
							label: __( 'Workshop slug', 'quotagon-instant-quote' ),
							help: __( 'Empty: the slug from Settings, Quotagon.', 'quotagon-instant-quote' ),
							value: a.slug,
							onChange: function ( v ) { set( { slug: String( v ).toLowerCase().trim() } ); },
						} ),
						el( c.TextControl, {
							label: __( 'Language', 'quotagon-instant-quote' ),
							help: __( 'A code such as en, sl or de. Empty: the default from the settings.', 'quotagon-instant-quote' ),
							value: a.lang,
							onChange: function ( v ) { set( { lang: String( v ).trim() } ); },
						} ),
						el( c.TextControl, {
							label: __( 'Reserved height (px)', 'quotagon-instant-quote' ),
							help: __( 'Space kept free until the widget loads; it then sizes itself. 0 for none.', 'quotagon-instant-quote' ),
							type: 'number',
							min: 0,
							max: 5000,
							value: a.height || 0,
							onChange: function ( v ) { set( { height: parseInt( v, 10 ) || 0 } ); },
						} )
					)
				),
				el(
					c.Placeholder,
					{
						icon: 'calculator',
						label: __( 'Quotagon quote', 'quotagon-instant-quote' ),
						instructions: __( 'The instant quote widget shows here on the published page.', 'quotagon-instant-quote' ),
					},
					el( 'p', null, summary )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
