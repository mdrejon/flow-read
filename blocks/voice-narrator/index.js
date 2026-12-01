/**
 * FlowVoice Player – Gutenberg Block
 *
 * Uses wp.element.createElement — no build step required.
 */
( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	var el               = element.createElement;
	var __               = i18n.__;
	var useBlockProps    = blockEditor.useBlockProps;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody        = components.PanelBody;
	var TextControl      = components.TextControl;
	var ToggleControl    = components.ToggleControl;
	var Fragment         = element.Fragment;

	blocks.registerBlockType( 'flowread/voice-player', {

		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;

			var blockProps = useBlockProps( { className: 'flowread-vn-block-wrap' } );

			// Simple player preview — matches frontend markup
			var preview = el(
				'div',
				{ className: 'flowread-vn-player flowread-vn-player--minimal' },
				el(
					'div',
					{ className: 'flowread-vn-player__header' },
					el( 'span', { className: 'flowread-vn-player__icon', 'aria-hidden': 'true' }, '🎙' ),
					el( 'span', { className: 'flowread-vn-player__label' },
						attributes.label || __( 'Listen to this article', 'flowread' )
					)
				),
				el(
					'div',
					{ className: 'flowread-vn-player__controls' },
					el(
						'button',
						{ className: 'flowread-vn-play-btn', type: 'button', disabled: true },
						el( 'span', { className: 'flowread-vn-icon-play' }, '▶' )
					),
					el(
						'div',
						{ className: 'flowread-vn-progress-wrap' },
						el( 'div', { className: 'flowread-vn-progress-bar' },
							el( 'div', { className: 'flowread-vn-progress-fill', style: { width: '0%' } } )
						),
						el( 'div', { className: 'flowread-vn-time-wrap' },
							el( 'span', { className: 'flowread-vn-time-current' }, '0:00' ),
							el( 'span', { className: 'flowread-vn-time-sep' }, ' / ' ),
							el( 'span', { className: 'flowread-vn-time-total' }, '–:––' )
						)
					)
				),
				! attributes.audioUrl && el(
					'p',
					{ style: { fontSize: '12px', color: '#757575', background: '#f6f7f7', padding: '8px 10px', borderRadius: '4px', margin: '8px 0 0' } },
					__( 'No audio yet — use the FlowVoice meta box in the sidebar to generate audio for this post.', 'flowread' )
				)
			);

			var inspector = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'FlowVoice Player', 'flowread' ), initialOpen: true },
					el( TextControl, {
						label:    __( 'Player Label', 'flowread' ),
						value:    attributes.label,
						onChange: function ( val ) { setAttributes( { label: val } ); },
					} ),
					el( ToggleControl, {
						label:    __( 'Show download button', 'flowread' ),
						checked:  attributes.showDownload,
						onChange: function ( val ) { setAttributes( { showDownload: val } ); },
					} ),
					el( TextControl, {
						label:    __( 'Custom audio URL (optional)', 'flowread' ),
						value:    attributes.audioUrl,
						help:     __( 'Leave blank to use this post\'s generated audio.', 'flowread' ),
						onChange: function ( val ) { setAttributes( { audioUrl: val } ); },
					} )
				)
			);

			return el( Fragment, null, inspector, el( 'div', blockProps, preview ) );
		},

		// Server-side rendered
		save: function () { return null; },
	} );

} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n
);
