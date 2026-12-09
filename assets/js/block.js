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
	var ServerSideRender = serverSideRender;

	blocks.registerBlockType( 'iofxmlresults/results', {
		title: __( 'IOF XML Results', 'iofxmlresults' ),
		icon: 'list-view',
		category: 'widgets',
		attributes: {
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
			courseAttachmentId: {
				type: 'number',
				default: 0
			},
			courseFileUrl: {
				type: 'string',
				default: ''
			},
			courseFileName: {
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
			},
			showAdditional: {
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

			function onSelectCourseMedia( media ) {
				props.setAttributes( {
					courseAttachmentId: media.id || 0,
					courseFileUrl: media.url || '',
					courseFileName: media.filename || media.title || ''
				} );
			}

			function onClearCourseMedia() {
				props.setAttributes( {
					courseAttachmentId: 0,
					courseFileUrl: '',
					courseFileName: ''
				} );
			}

			var inspector = el(
				InspectorControls,
				{},
				el(
					PanelBody,
					{ title: __( 'XML Sources & Display', 'iofxmlresults' ), initialOpen: true },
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
											? __( 'Change XML File 1', 'iofxmlresults' )
											: __( 'Select XML File 1 (ResultList or CourseData)', 'iofxmlresults' )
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
					el(
						MediaUploadCheck,
						{},
						el( MediaUpload, {
							onSelect: onSelectCourseMedia,
							allowedTypes: [ 'application/xml', 'text/xml', 'xml' ],
							value: attributes.courseAttachmentId,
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
										attributes.courseAttachmentId
											? __( 'Change XML File 2', 'iofxmlresults' )
											: __( 'Select XML File 2 (Optional CourseData / ResultList)', 'iofxmlresults' )
									),
									attributes.courseFileName
										? el( 'p', { style: { marginTop: '6px', fontSize: '12px' } }, attributes.courseFileName )
										: null,
									attributes.courseAttachmentId
										? el(
											Button,
											{
												variant: 'link',
												isDestructive: true,
												onClick: onClearCourseMedia
											},
											__( 'Remove file', 'iofxmlresults' )
										)
										: null
								);
							}
						} )
					),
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
					} ),
					el( ToggleControl, {
						label: __( 'Show Additional Punches', 'iofxmlresults' ),
						checked: attributes.showAdditional,
						onChange: function ( val ) {
							props.setAttributes( { showAdditional: val } );
						}
					} )
				)
			);

			var hasAnyFile = attributes.attachmentId || attributes.fileUrl || attributes.courseAttachmentId || attributes.courseFileUrl;
			var content;
			if ( ! hasAnyFile ) {
				content = el(
					Placeholder,
					{
						icon: 'list-view',
						label: __( 'IOF XML Results', 'iofxmlresults' ),
						instructions: __( 'Select an IOF XML 3.0 ResultList file (and optionally a CourseData file, in any order) from the Media Library.', 'iofxmlresults' )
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
