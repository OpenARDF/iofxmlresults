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

	// Store Media Library IDs so a changed URL or a removed file is resolved at render time.
	function AttachmentPicker( props ) {
		var multiple = !! props.multiple;
		var ids = multiple ? props.value : ( props.value ? [ props.value ] : [] );
		var files = window.wp.data.useSelect( function ( select ) {
			return ids.map( function ( id ) {
				var media = select( 'core' ).getMedia( id );
				return media && media.source_url ? media.source_url.split( '/' ).pop() : '#' + id;
			} ).join( ', ' );
		}, [ ids.join( ',' ) ] );
		return el( MediaUploadCheck, {}, el( MediaUpload, {
			value: props.value, multiple: multiple, allowedTypes: props.types,
			onSelect: function ( media ) {
				props.onChange( multiple ? media.map( function ( item ) { return item.id; } ) : media.id );
			},
			render: function ( dialog ) {
				return el( 'div', { style: { marginBottom: '14px' } },
					el( Button, { variant: 'secondary', onClick: dialog.open }, props.selectLabel ),
					files && el( 'p', {}, files ),
					files && el( Button, { variant: 'link', onClick: function () { props.onChange( multiple ? [] : 0 ); } }, props.removeLabel )
				);
			}
		} ) );
	}

	blocks.registerBlockType( 'iofxmlresults/results', {
		title: __( 'IOF XML Results', 'iofxmlresults' ),
		icon: 'list-view',
		category: 'widgets',
		attributes: {
			layout: { type: 'string', default: 'classic' },
			courseOrder: { type: 'string', default: 'fixed' },
			classOrders: { type: 'string', default: '' },
			courseDataId: { type: 'number', default: 0 },
			courseType: { type: 'string', default: 'auto' },
			classTypes: { type: 'string', default: '' },
			idealOrders: { type: 'string', default: '' },
			classDiagrams: { type: 'string', default: '' },
			publicationId: { type: 'number', default: 0 },
			printableId: { type: 'number', default: 0 },
			pdfId: { type: 'number', default: 0 },
			csvId: { type: 'number', default: 0 },
			diagramIds: { type: 'array', default: [] },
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

			var emptyFiles = { courseDataId: 0, courseType: 'auto', classTypes: '', idealOrders: '', classDiagrams: '', publicationId: 0, printableId: 0, pdfId: 0, csvId: 0, diagramIds: [] };
			function onSelectMedia( media ) {
				props.setAttributes( Object.assign( {}, media.id === attributes.attachmentId ? {} : emptyFiles, {
					attachmentId: media.id || 0,
					fileUrl: media.url || '',
					fileName: media.filename || media.title || ''
				} ) );
			}

			function onClearMedia() {
				props.setAttributes( Object.assign( {}, emptyFiles, {
					attachmentId: 0,
					fileUrl: '',
					fileName: ''
				} ) );
			}

			function picker( key, types, selectLabel, removeLabel, multiple ) {
				return el( AttachmentPicker, { value: attributes[ key ], types: types, selectLabel: selectLabel,
					removeLabel: removeLabel, multiple: multiple, onChange: function ( value ) {
						var change = {};
						change[ key ] = value;
						props.setAttributes( change );
					} } );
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
				),
				el( PanelBody, { title: __( 'Course diagrams', 'iofxmlresults' ), initialOpen: false },
					picker( 'courseDataId', [ 'application/xml', 'text/xml' ], __( 'Select CourseData XML', 'iofxmlresults' ), __( 'Remove CourseData XML', 'iofxmlresults' ) ),
					!! attributes.courseDataId && el( components.SelectControl, {
						label: __( 'Diagram course type', 'iofxmlresults' ), value: attributes.courseType,
						options: [
							{ value: 'auto', label: __( 'Detect from course data', 'iofxmlresults' ) },
							{ value: 'radio', label: __( 'Radio orienteering', 'iofxmlresults' ) },
							{ value: 'regular', label: __( 'Regular orienteering', 'iofxmlresults' ) },
							{ value: 'score', label: __( 'Score-O', 'iofxmlresults' ) }
						],
						onChange: function ( value ) { props.setAttributes( { courseType: value } ); }
					} ),
					!! attributes.courseDataId && el( components.TextControl, {
						label: __( 'Class diagram type overrides', 'iofxmlresults' ), value: attributes.classTypes,
						help: __( 'Number classes in results XML order, for example 1=radio, 3=score.', 'iofxmlresults' ),
						onChange: function ( value ) { props.setAttributes( { classTypes: value } ); }
					} ),
					!! attributes.courseDataId && el( components.TextControl, {
						label: __( 'Organizer’s ideal radio orders', 'iofxmlresults' ), value: attributes.idealOrders,
						help: __( 'Enter every intermediate control ID in visit order, including the beacon. For example 1=42 41 B, 2=41 B.', 'iofxmlresults' ),
						onChange: function ( value ) { props.setAttributes( { idealOrders: value } ); }
					} ),
					!! attributes.courseDataId && el( components.TextControl, {
						label: __( 'Supplied diagram image IDs by class', 'iofxmlresults' ), value: attributes.classDiagrams,
						help: __( 'For example 2=456 uses Media Library image 456 for the second class.', 'iofxmlresults' ),
						onChange: function ( value ) { props.setAttributes( { classDiagrams: value } ); }
					} )
				),
				attributes.layout === 'modern' && el( PanelBody, { title: __( 'Radio-Oracle publication and event files', 'iofxmlresults' ), initialOpen: true },
					el( 'p', {}, __( 'Choose files for the same event as the XML. A matching public results JSON supplies the published standings and splits.', 'iofxmlresults' ) ),
					picker( 'publicationId', [ 'application/json' ], __( 'Select public results JSON', 'iofxmlresults' ), __( 'Remove public results JSON', 'iofxmlresults' ) ),
					picker( 'printableId', [ 'text/html' ], __( 'Select printable HTML', 'iofxmlresults' ), __( 'Remove printable HTML', 'iofxmlresults' ) ),
					picker( 'pdfId', [ 'application/pdf' ], __( 'Select split results PDF', 'iofxmlresults' ), __( 'Remove split results PDF', 'iofxmlresults' ) ),
					picker( 'csvId', [ 'text/csv' ], __( 'Select split results CSV', 'iofxmlresults' ), __( 'Remove split results CSV', 'iofxmlresults' ) ),
					picker( 'diagramIds', [ 'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/svg+xml' ], __( 'Select course diagrams', 'iofxmlresults' ), __( 'Remove course diagrams', 'iofxmlresults' ), true )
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
