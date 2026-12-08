/**
 * Voice Narrator Player – block editor script (no build step).
 *
 * The block is rendered on the server (ServerSideRender) so the editor shows the
 * real player with the site's design settings.
 */
( function ( blocks, element, blockEditor, components, i18n, serverSideRender ) {
	'use strict';

	var el                = element.createElement;
	var __                = i18n.__;
	var useBlockProps     = blockEditor.useBlockProps;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody         = components.PanelBody;
	var TextControl       = components.TextControl;
	var SelectControl     = components.SelectControl;
	var Fragment          = element.Fragment;
	var SSR               = serverSideRender;

	// FlowRead brand icon in the inserter: plugins/flowread/blocks/voice-narrator/index.js
	// → plugins/flowread/assets/admin/images/icon.png
	var script   = document.currentScript && document.currentScript.src;
	var iconUrl  = script ? script.replace( /blocks\/voice-narrator\/index\.js.*$/, 'assets/admin/images/icon.png' ) : '';
	var settings = {};
	if ( iconUrl && iconUrl !== script ) {
		settings.icon = el( 'img', { src: iconUrl, width: 24, height: 24, alt: '', style: { borderRadius: '6px' } } );
	}

	blocks.registerBlockType( 'flowread/voice-player', Object.assign( settings, {
		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps    = useBlockProps();

			var inspector = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Player', 'flowread' ), initialOpen: true },
					el( SelectControl, {
						label: __( 'Design', 'flowread' ),
						value: attributes.skin,
						options: [
							{ value: '', label: __( 'Use site setting', 'flowread' ) },
							{ value: 'card', label: __( 'Card', 'flowread' ) },
							{ value: 'minimal', label: __( 'Minimal', 'flowread' ) },
							{ value: 'bar', label: __( 'Bar', 'flowread' ) },
							{ value: 'pill', label: __( 'Pill', 'flowread' ) }
						],
						onChange: function ( val ) { setAttributes( { skin: val } ); }
					} ),
					el( TextControl, {
						label: __( 'Heading', 'flowread' ),
						help: __( 'Leave empty to use the site setting.', 'flowread' ),
						value: attributes.label,
						onChange: function ( val ) { setAttributes( { label: val } ); }
					} )
				)
			);

			var preview = SSR
				? el( SSR, { block: 'flowread/voice-player', attributes: { skin: attributes.skin, label: attributes.label }, urlQueryArgs: { post_id: props.context && props.context.postId } } )
				: el( 'p', null, __( 'Voice Narrator Player', 'flowread' ) );

			return el( Fragment, null, inspector, el( 'div', blockProps, el( 'div', { style: { pointerEvents: 'none' } }, preview ) ) );
		},

		save: function () {
			return null;
		}
	} ) );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n,
	window.wp.serverSideRender
);
