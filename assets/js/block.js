( function ( blocks, element, blockEditor, components, serverSideRender, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;
	var MediaUpload = blockEditor.MediaUpload;
	var MediaUploadCheck = blockEditor.MediaUploadCheck;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = components.PanelBody;
	var Button = components.Button;
	var ToggleControl = components.ToggleControl;
	var Placeholder = components.Placeholder;
	var ServerSideRender = serverSideRender.ServerSideRender || serverSideRender.default || serverSideRender;

	blocks.registerBlockType( 'iofxmlresults/results', {
		title: __( 'IOF XML Results', 'iofxmlresults' ),
		icon: 'list-view',
		category: 'widgets',
		attributes: {
			layout: { type: 'string', default: 'classic' },
			courseOrder: { type: 'string', default: 'fixed' },
			classOrders: { type: 'string', default: '' },
			attachmentId: {
				type: 'number',
				default: 0
			},
			fileUrl: {
				type: 'string',
				default: ''
			},
			fileName: {
				type: 'string',
				default: ''
			},
			showResults: {
				type: 'boolean',
				default: true
			},
			showSplits: {
				type: 'boolean',
				default: true
			}
		},
		edit: function ( props ) {
			var attributes = props.attributes;
			var blockProps = useBlockProps();

			function onSelectMedia( media ) {
				props.setAttributes( {
					attachmentId: media.id || 0,
					fileUrl: media.url || '',
					fileName: media.filename || media.title || ''
				} );
			}

			function onClearMedia() {
				props.setAttributes( {
					attachmentId: 0,
					fileUrl: '',
					fileName: ''
				} );
			}

			var inspector = el(
				InspectorControls,
				{},
				el(
					PanelBody,
					{ title: __( 'XML Source & Display', 'iofxmlresults' ), initialOpen: true },
					el(
						MediaUploadCheck,
						{},
						el( MediaUpload, {
							onSelect: onSelectMedia,
							allowedTypes: [ 'application/xml', 'text/xml', 'xml' ],
							value: attributes.attachmentId,
							render: function ( obj ) {
								return el(
									'div',
									{ style: { marginBottom: '12px' } },
									el(
										Button,
										{
											variant: 'secondary',
											onClick: obj.open
										},
										attributes.attachmentId
											? __( 'Change XML File', 'iofxmlresults' )
											: __( 'Select XML File from Media Library', 'iofxmlresults' )
									),
									attributes.fileName
										? el( 'p', { style: { marginTop: '6px', fontSize: '12px' } }, attributes.fileName )
										: null,
									attributes.attachmentId
										? el(
											Button,
											{
												variant: 'link',
												isDestructive: true,
												onClick: onClearMedia
											},
											__( 'Remove file', 'iofxmlresults' )
										)
										: null
								);
							}
						} )
					),
					el( components.SelectControl, {
						label: __( 'Results layout', 'iofxmlresults' ), value: attributes.layout,
						options: [
							{ label: __( 'Classic tables', 'iofxmlresults' ), value: 'classic' },
							{ label: __( 'Searchable results', 'iofxmlresults' ), value: 'modern' }
						],
						onChange: function ( layout ) { props.setAttributes( { layout: layout } ); }
					} ),
					attributes.layout === 'modern' && el( components.SelectControl, {
						label: __( 'Course order', 'iofxmlresults' ), value: attributes.courseOrder,
						options: [
							{ label: __( 'Fixed order', 'iofxmlresults' ), value: 'fixed' },
							{ label: __( 'Competitor-selected order', 'iofxmlresults' ), value: 'any' }
						],
						onChange: function ( courseOrder ) { props.setAttributes( { courseOrder: courseOrder } ); }
					} ),
					attributes.layout === 'modern' && el( components.TextControl, {
						label: __( 'Class order overrides', 'iofxmlresults' ), value: attributes.classOrders,
						help: __( 'Number classes in XML order, starting at 1. Example: 2=any, 3=fixed', 'iofxmlresults' ),
						onChange: function ( classOrders ) { props.setAttributes( { classOrders: classOrders } ); }
					} ),
					el( ToggleControl, {
						label: __( 'Show Results Tables', 'iofxmlresults' ),
						checked: attributes.showResults,
						onChange: function ( val ) {
							props.setAttributes( { showResults: val } );
						}
					} ),
					el( ToggleControl, {
						label: __( 'Show Split Times Tables', 'iofxmlresults' ),
						checked: attributes.showSplits,
						onChange: function ( val ) {
							props.setAttributes( { showSplits: val } );
						}
					} )
				)
			);

			var content;
			if ( ! attributes.attachmentId && ! attributes.fileUrl ) {
				content = el(
					Placeholder,
					{
						icon: 'list-view',
						label: __( 'IOF XML Results', 'iofxmlresults' ),
						instructions: __( 'Select an IOF XML 3.0 ResultList file from the Media Library.', 'iofxmlresults' )
					},
					el(
						MediaUploadCheck,
						{},
						el( MediaUpload, {
							onSelect: onSelectMedia,
							allowedTypes: [ 'application/xml', 'text/xml', 'xml' ],
							value: attributes.attachmentId,
							render: function ( obj ) {
								return el(
									Button,
									{ variant: 'primary', onClick: obj.open },
									__( 'Select XML File', 'iofxmlresults' )
								);
							}
						} )
					)
				);
			} else {
				content = el( ServerSideRender, {
					block: 'iofxmlresults/results',
					attributes: attributes
				} );
			}

			return el( 'div', blockProps, inspector, content );
		},
		save: function () {
			return null;
		}
	} );
}(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.serverSideRender,
	window.wp.i18n
) );
