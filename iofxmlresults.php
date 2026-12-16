<?php
/**
 * Plugin Name: IOF XML Results
 * Plugin URI: https://github.com/mibanescu/iofxmlresults
 * Description: Parses IOF XML 3.0 ResultList files from the WordPress Media Library and renders orienteering results and split-times tables.
 * Version: 1.2.5o
 * Author: Mihai Ibanescu <mihai.ibanescu@gmail.com>
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: iofxmlresults
 *
 * @package IOFXMLResults
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IOFXMLRESULTS_VERSION', '1.2.5o' );
define( 'IOFXMLRESULTS_PLUGIN_FILE', __FILE__ );
define( 'IOFXMLRESULTS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'IOFXMLRESULTS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-db.php';
require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-parser.php';
require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-renderer.php';
require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-publication.php';
require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-course-data.php';
require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-radio.php';
require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/md_renderer.php';
require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-sources.php';
require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-privacy.php';

add_filter( 'pre_move_uploaded_file', array( 'IOFXMLResults_Sources', 'before_move' ), 10, 4 );
add_action( 'add_attachment', array( 'IOFXMLResults_Sources', 'finish_upload' ) );
add_action( 'admin_menu', array( 'IOFXMLResults_Privacy', 'menu' ) );
add_action( 'admin_init', array( 'IOFXMLResults_Privacy', 'policy' ) );
add_action( 'admin_post_iofxmlresults_privacy', array( 'IOFXMLResults_Privacy', 'submit' ) );
add_action( 'admin_post_iofxmlresults_original', array( 'IOFXMLResults_Privacy', 'download' ) );
add_filter( 'media_row_actions', array( 'IOFXMLResults_Privacy', 'media_actions' ), 10, 2 );
add_action( 'attachment_submitbox_misc_actions', array( 'IOFXMLResults_Privacy', 'edit_media' ) );

/**
 * Plugin activation hook: create table and record current version.
 */
function iofxmlresults_activate() {
	if ( IOFXMLResults_DB::create_table() ) {
		update_option( IOFXMLResults_DB::OPTION_VERSION, IOFXMLRESULTS_VERSION );
	}
}
register_activation_hook( __FILE__, 'iofxmlresults_activate' );

/**
 * Check for plugin version changes on load (handles manual or automated upgrades).
 */
add_action( 'plugins_loaded', array( 'IOFXMLResults_DB', 'maybe_upgrade' ) );
add_action( 'delete_attachment', array( 'IOFXMLResults_DB', 'removing' ) );

/**
 * Clear all cached data from <wp-prefix>-iofxmlresults when the plugin is upgraded.
 */
add_action( 'upgrader_process_complete', array( 'IOFXMLResults_DB', 'on_upgrader_process_complete' ), 10, 2 );

// Apply network and site restrictions after the plugin's proposed file types.
add_filter( 'upload_mimes', array( 'IOFXMLResults_Sources', 'upload_mimes' ), 1 );

/**
 * Recognize XML and JSON files in the Media Library.
 *
 * @param array  $data     File data.
 * @param string $file     Full path to the file.
 * @param string $filename The name of the file.
 * @param array  $mimes    Allowed MIME types.
 * @return array
 */
function iofxmlresults_check_filetype_and_ext( $data, $file, $filename, $mimes ) {
	$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
	if ( ! in_array( $ext, array( 'xml', 'json' ), true ) ) {
		return $data;
	}
	$allowed = wp_check_filetype( $filename, $mimes );
	$types = 'xml' === $ext ? IOFXMLResults_Sources::XML : array( 'application/json' );
	// Leave independently registered formats to core and their owning plugin.
	if ( ! in_array( $allowed['type'], $types, true ) ) {
		return $data;
	}
	$bytes = is_readable( $file ) ? IOFXMLResults_Parser::read_file( $file ) : false;
	// A filename is insufficient. Honor the effective MIME policy, including multisite restrictions.
	$valid = IOFXMLResults_Sources::valid( $ext, $bytes );
	if ( ! $valid && IOFXMLResults_Sources::site_allows( $filename ) ) {
		return $data;
	}
	$data['ext'] = $valid ? $ext : false;
	$data['type'] = $valid ? $allowed['type'] : false;
	return $data;
}
add_filter( 'wp_check_filetype_and_ext', 'iofxmlresults_check_filetype_and_ext', 10, 4 );

/** Keep official labels, names and punctuation intact when WordPress formats block content. */
function iofxmlresults_literal_publication( $tags ) {
	$tags[] = 'iof-published-results';
	return $tags;
}
add_filter( 'no_texturize_tags', 'iofxmlresults_literal_publication' );

/**
 * Register frontend styles.
 */
function iofxmlresults_register_assets() {
	wp_register_style(
		'iofxmlresults-style',
		IOFXMLRESULTS_PLUGIN_URL . 'assets/css/iofxmlresults.css',
		array(),
		IOFXMLRESULTS_VERSION
	);

	wp_register_script(
		'iofxmlresults-frontend',
		IOFXMLRESULTS_PLUGIN_URL . 'assets/js/iofxmlresults.js',
		array(),
		IOFXMLRESULTS_VERSION,
		true
	);

	wp_register_script(
		'iofxmlresults-block',
		IOFXMLRESULTS_PLUGIN_URL . 'assets/js/block.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-core-data', 'wp-data', 'wp-server-side-render', 'wp-i18n' ),
		IOFXMLRESULTS_VERSION,
		true
	);
}
add_action( 'init', 'iofxmlresults_register_assets' );

/** Keep maintenance notices out of public pages and saved block attributes. */
function iofxmlresults_wmm_editor_settings() {
	require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-wmm.php';
	$last = IOFXMLResults_WMM::last_date();
	wp_localize_script( 'iofxmlresults-block', 'iofxmlresultsWmm', array(
		'lastDate' => $last,
		'warning'  => sprintf(
			/* translators: %s is the last supported date of the bundled World Magnetic Model. */
			__( 'The World Magnetic Model (WMM) has expired. Update IOF XML Results to a version with a newer WMM. For events after %s, magnetic north uses the declination from that date.', 'iofxmlresults' ),
			wp_date( 'F j, Y', strtotime( $last . ' UTC' ), new DateTimeZone( 'UTC' ) )
		),
	) );
}
add_action( 'enqueue_block_editor_assets', 'iofxmlresults_wmm_editor_settings' );

/**
 * Register Gutenberg block.
 */
function iofxmlresults_register_block() {
	register_block_type(
		'iofxmlresults/results',
		array(
			'api_version'     => 2,
			'editor_script'   => 'iofxmlresults-block',
			'script'          => 'iofxmlresults-frontend',
			'style'           => 'iofxmlresults-style',
			'render_callback' => 'iofxmlresults_render_block',
			'attributes'      => array(
				'layout'      => array( 'type' => 'string', 'default' => 'classic' ),
				'courseOrder' => array( 'type' => 'string', 'default' => 'auto' ),
				'classOrders' => array( 'type' => 'string', 'default' => '' ),
				'classPresentations' => array( 'type' => 'string', 'default' => '' ),
				'courseDataId' => array( 'type' => 'integer', 'default' => 0 ),
				'courseAttachmentId' => array( 'type' => 'integer', 'default' => 0 ),
				'courseFileUrl' => array( 'type' => 'string', 'default' => '' ),
				'courseFileName' => array( 'type' => 'string', 'default' => '' ),
				'showAdditional' => array( 'type' => 'boolean', 'default' => true ),
				'showCards' => array( 'type' => 'boolean', 'default' => false ),
				'allowXmlDownload' => array( 'type' => 'boolean', 'default' => false ),
				'magneticNorth' => array( 'type' => 'boolean', 'default' => true ),
				'courseType' => array( 'type' => 'string', 'default' => 'auto' ),
				'classTypes' => array( 'type' => 'string', 'default' => '' ),
				'idealOrders' => array( 'type' => 'string', 'default' => '' ),
				'classDiagrams' => array( 'type' => 'string', 'default' => '' ),
				'publicationId' => array( 'type' => 'integer', 'default' => 0 ),
				'presentation' => array( 'type' => 'string', 'default' => 'auto' ),
				'radioPublicationId' => array( 'type' => 'integer', 'default' => 0 ),
				'radioPublicationName' => array( 'type' => 'string', 'default' => '' ),
				'printableId' => array( 'type' => 'integer', 'default' => 0 ),
				'pdfId' => array( 'type' => 'integer', 'default' => 0 ),
				'csvId' => array( 'type' => 'integer', 'default' => 0 ),
				'diagramIds' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'default' => array() ),
				'attachmentId' => array(
					'type'    => 'integer',
					'default' => 0,
				),
				'fileUrl'      => array(
					'type'    => 'string',
					'default' => '',
				),
				'fileName'     => array(
					'type'    => 'string',
					'default' => '',
				),
				'showResults'  => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'showSplits'   => array(
					'type'    => 'boolean',
					'default' => true,
				),
			),
		)
	);
}
add_action( 'init', 'iofxmlresults_register_block' );

/**
 * Gutenberg block render callback.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function iofxmlresults_render_block( $attributes ) {
	$attachment_id = ! empty( $attributes['attachmentId'] ) ? (int) $attributes['attachmentId'] : 0;
	$file_url      = ! empty( $attributes['fileUrl'] ) ? $attributes['fileUrl'] : '';
	$show_results  = isset( $attributes['showResults'] ) ? (bool) $attributes['showResults'] : true;
	$show_splits   = isset( $attributes['showSplits'] ) ? (bool) $attributes['showSplits'] : true;

	return iofxmlresults_process_and_render(
		array(
			'layout'       => $attributes['layout'] ?? 'classic',
			'course_order' => $attributes['courseOrder'] ?? 'auto',
			'class_orders' => $attributes['classOrders'] ?? '',
			'class_presentations' => $attributes['classPresentations'] ?? '',
			'course_data_id' => $attributes['courseDataId'] ?? 0,
			'course_id'    => $attributes['courseAttachmentId'] ?? 0,
			'course_file'  => $attributes['courseFileUrl'] ?? '',
			'show_additional' => $attributes['showAdditional'] ?? true,
			// Existing blocks opt in to neither disclosure. North retains its original default.
			'show_cards' => true === ( $attributes['showCards'] ?? false ),
			'allow_xml_download' => true === ( $attributes['allowXmlDownload'] ?? false ),
			'magnetic_north' => $attributes['magneticNorth'] ?? true,
			'course_type' => $attributes['courseType'] ?? 'auto',
			'class_types' => $attributes['classTypes'] ?? '',
			'ideal_orders' => $attributes['idealOrders'] ?? '',
			'class_diagrams' => $attributes['classDiagrams'] ?? '',
			'publication_id' => ( $attributes['publicationId'] ?? 0 ) ?: ( $attributes['radioPublicationId'] ?? 0 ),
			'radio_publication' => ! empty( $attributes['radioPublicationId'] ),
			'presentation' => $attributes['presentation'] ?? 'auto',
			'printable_id' => $attributes['printableId'] ?? 0,
			'pdf_id' => $attributes['pdfId'] ?? 0,
			'csv_id' => $attributes['csvId'] ?? 0,
			'diagram_ids' => $attributes['diagramIds'] ?? array(),
			'id'           => $attachment_id,
			'file'         => $file_url,
			'show_results' => $show_results,
			'show_splits'  => $show_splits,
		)
	);
}

/**
 * Shortcode handler: [iofxmlresults id="123"] or [iofxmlresults file="..."].
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function iofxmlresults_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'course_data_id' => 0,
			'course_id'    => 0,
			'course_file'  => '',
			'show_additional' => 'true',
			'show_cards' => 'false',
			'allow_xml_download' => 'false',
			'magnetic_north' => 'true',
			'course_type' => 'auto',
			'class_types' => '',
			'ideal_orders' => '',
			'class_diagrams' => '',
			'publication_id' => 0,
			'radio_publication_id' => 0,
			'presentation' => 'auto',
			'printable_id' => 0,
			'pdf_id' => 0,
			'csv_id' => 0,
			'diagram_ids' => '',
			'id'           => 0,
			'file'         => '',
			'show_results' => 'true',
			'show_splits'  => 'true',
			'layout'       => 'classic',
			'course_order' => 'auto',
			'class_orders' => '',
			'class_presentations' => '',
		),
		$atts,
		'iofxmlresults'
	);

	wp_enqueue_style( 'iofxmlresults-style' );
	wp_enqueue_script( 'iofxmlresults-frontend' );

	return iofxmlresults_process_and_render(
		array(
			'layout'       => $atts['layout'],
			'course_order' => $atts['course_order'],
			'class_orders' => $atts['class_orders'],
			'class_presentations' => $atts['class_presentations'],
			'course_data_id' => $atts['course_data_id'],
			'course_id'    => (int) $atts['course_id'],
			'course_file'  => $atts['course_file'],
			'show_additional' => filter_var( $atts['show_additional'], FILTER_VALIDATE_BOOLEAN ),
			'show_cards' => filter_var( $atts['show_cards'], FILTER_VALIDATE_BOOLEAN ),
			'allow_xml_download' => filter_var( $atts['allow_xml_download'], FILTER_VALIDATE_BOOLEAN ),
			'magnetic_north' => filter_var( $atts['magnetic_north'], FILTER_VALIDATE_BOOLEAN ),
			'course_type' => $atts['course_type'],
			'class_types' => $atts['class_types'],
			'ideal_orders' => $atts['ideal_orders'],
			'class_diagrams' => $atts['class_diagrams'],
			'publication_id' => $atts['publication_id'] ?: $atts['radio_publication_id'],
			'radio_publication' => ! empty( $atts['radio_publication_id'] ),
			'presentation' => $atts['presentation'],
			'printable_id' => (int) $atts['printable_id'],
			'pdf_id' => (int) $atts['pdf_id'],
			'csv_id' => (int) $atts['csv_id'],
			'diagram_ids' => wp_parse_id_list( $atts['diagram_ids'] ),
			'id'           => (int) $atts['id'],
			'file'         => $atts['file'],
			'show_results' => filter_var( $atts['show_results'], FILTER_VALIDATE_BOOLEAN ),
			'show_splits'  => filter_var( $atts['show_splits'], FILTER_VALIDATE_BOOLEAN ),
		)
	);
}
add_shortcode( 'iofxmlresults', 'iofxmlresults_shortcode' );

/**
 * Resolve a Media Library attachment ID or URL/path to a local file path and canonical location key.
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $file_input    File URL or path.
 * @return array|WP_Error Array with 'attachment_id', 'path' and 'location' keys, or WP_Error.
 */
function iofxmlresults_resolve_file( $attachment_id, $file_input ) {
	$id = IOFXMLResults_Sources::id( $attachment_id, $file_input );
	$file = IOFXMLResults_Sources::path( $id, IOFXMLResults_Sources::XML, true );
	if ( ! $file || 'xml' !== strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) {
		return new WP_Error( 'iofxmlresults_unavailable', __( 'A selected XML attachment is unavailable.', 'iofxmlresults' ) );
	}
	return array( 'attachment_id' => $id, 'path' => $file, 'location' => wp_normalize_path( $file ) );
}

/**
 * Editors number classes from one, in XML order. Normalize equivalent settings
 * before cache lookup so repeated names and mixed-order events are unambiguous.
 */
function iofxmlresults_course_orders( $default, $overrides ) {
	$default = in_array( $default, array( 'fixed', 'any' ), true ) ? $default : 'auto';
	$orders  = 'auto' === $default ? array() : array( '*' => $default );
	foreach ( explode( ',', (string) $overrides ) as $entry ) {
		if ( preg_match( '/^\s*([1-9][0-9]*)\s*=\s*(any|fixed)\s*$/', $entry, $match ) ) {
			$index = (int) $match[1] - 1;
			if ( $match[2] === $default ) {
				unset( $orders[ $index ] );
			} else {
				$orders[ $index ] = $match[2];
			}
		}
	}
	ksort( $orders, SORT_STRING );
	return $orders;
}

/**
 * Load parsed data from cache (<wp-prefix>-iofxmlresults) or parse XML and cache it, then render HTML.
 *
 * @param array $args Arguments ('id', 'file', 'show_results', 'show_splits').
 * @return string
 */
function iofxmlresults_process_and_render( array $args ) {
	$inputs = array(
		array( $args['id'] ?? 0, $args['file'] ?? '' ),
		array( $args['course_id'] ?? 0, $args['course_file'] ?? '' ),
	);
	$inputs = array_filter( $inputs, static function ( $input ) {
		return (int) $input[0] > 0 || '' !== trim( (string) $input[1] );
	} );
	if ( ! $inputs ) {
		return '<p class="iofxmlresults-error">' . esc_html__( 'No XML file specified.', 'iofxmlresults' ) . '</p>';
	}

	$sources = array();
	foreach ( $inputs as list( $id, $file ) ) {
		$source = iofxmlresults_resolve_file( $id, $file );
		if ( is_wp_error( $source ) ) {
			return '<p class="iofxmlresults-error">' . esc_html( $source->get_error_message() ) . '</p>';
		}
		$bytes = IOFXMLResults_Sources::read( $source['attachment_id'], $source['path'] );
		if ( is_wp_error( $bytes ) ) {
			return '<p class="iofxmlresults-error">' . esc_html( $bytes->get_error_message() ) . '</p>';
		}
		$source['bytes'] = $bytes;
		$source['hash'] = hash( 'sha256', $bytes );
		$sources[ $source['location'] ] = $source;
	}

	$presentation = IOFXMLResults_Radio::presentation( $args['presentation'] ?? 'auto' );
	$radio = in_array( $presentation, array( 'radio', 'classic', 'foxoring', 'sprint' ), true );
	$legacy = ! empty( $args['radio_publication'] ) || count( $inputs ) > 1;
	$modern = 'modern' === ( $args['layout'] ?? 'classic' ) || $radio || 'score' === $presentation;
	// A searchable embed can attach CourseData for its class diagrams without opting into runner routes.
	$auto_radio = 'auto' === $presentation && ( ! empty( $args['radio_publication'] ) || ( $legacy && ! $modern ) );
	$orders = $modern ? iofxmlresults_course_orders( $args['course_order'] ?? 'auto', $args['class_orders'] ?? '' ) : array();
	if ( 'fixed' === $presentation || 'score' === $presentation ) {
		$orders = array( '*' => 'score' === $presentation ? 'any' : 'fixed' );
	}
	$overrides = $modern ? IOFXMLResults_Radio::class_presentations( $args['class_presentations'] ?? '' ) : array();
	// Fixed and Score-O require their respective ranking modes. A radio class
	// defaults to free order unless the editor already specified its order.
	foreach ( $overrides as $index => $format ) {
		if ( in_array( $format, array( 'fixed', 'score' ), true ) ) {
			$orders[ $index ] = 'fixed' === $format ? 'fixed' : 'any';
		} elseif ( ! isset( $orders[ $index ] ) && ! isset( $orders['*'] ) ) {
			$orders[ $index ] = 'any';
		}
	}
	ksort( $orders, SORT_STRING );
	ksort( $sources, SORT_STRING );
	$locations = array_keys( $sources );
	$cache_location = count( $locations ) > 1 ? wp_json_encode( $locations ) : $locations[0];
	$source_hashes = array_column( $sources, 'hash' );
	$parsed_data = IOFXMLResults_DB::get_cached_data( $cache_location, $orders );

	if ( $source_hashes !== ( $parsed_data['source_hashes'] ?? null ) ) {
		$parsed_data = IOFXMLResults_Parser::parse_xml_strings( array_column( $sources, 'bytes' ), $orders );
		if ( is_wp_error( $parsed_data ) ) {
			$class = 'iofxmlresults_missing_result_list' === $parsed_data->get_error_code() ? 'iofxmlresults-notice' : 'iofxmlresults-error';
			return '<p class="' . esc_attr( $class ) . '">' . esc_html( $parsed_data->get_error_message() ) . '</p>';
		}
		$parsed_data['source_hashes'] = $source_hashes;
		IOFXMLResults_DB::save_cached_data( $cache_location, $parsed_data, $orders );
	}

	$course_bytes  = null;
	foreach ( $sources as $source ) {
		if ( $source['hash'] !== $parsed_data['xml_hash'] ) {
			$course_bytes = $source['bytes'];
		}
	}

	$publication = null;
	$warning     = '';
	// A publication can deliberately omit entrants. A layout change, stale cache or
	// unavailable attachment must never turn that selection into an XML-only embed.
	if ( ! empty( $args['publication_id'] ) ) {
		$publication = iofxmlresults_load_publication( $args['publication_id'], $parsed_data );
		if ( is_wp_error( $publication ) ) {
			if ( empty( $args['show_results'] ) && empty( $args['show_splits'] ) ) {
				return '';
			}
			if ( current_user_can( 'edit_post', get_the_ID() ) ) {
				return '<p class="iofxmlresults-publication-warning" role="status">' .
					esc_html( $publication->get_error_message() ) . ' ' .
					esc_html__( 'Results are hidden. Select a matching publication. Remove the JSON selection only if all XML entrants may be shown.', 'iofxmlresults' ) . '</p>';
			}
			return '<p class="iofxmlresults-publication-unavailable" role="status">' .
				esc_html__( 'Published results are temporarily unavailable.', 'iofxmlresults' ) . '</p>';
		}
		// Only the searchable renderer uses the rows, splits and awards in the publication.
		$modern = true;
	}
	// Saved diagram-only attachments need the same checks as the paired XML input.
	$visible = ! empty( $args['show_results'] ) || ! empty( $args['show_splits'] );
	if ( $visible && null === $course_bytes && ! empty( $args['course_data_id'] ) ) {
		$file = IOFXMLResults_Sources::path( $args['course_data_id'], array( 'application/xml', 'text/xml' ), true );
		$course_bytes = $file && 'xml' === strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ? IOFXMLResults_Sources::read( $args['course_data_id'], $file ) : null;
		if ( is_string( $course_bytes ) ) {
			$checked = IOFXMLResults_Course_Data::read( $course_bytes, $parsed_data );
			if ( is_wp_error( $checked ) ) {
				$parsed_data['course_error'] = $checked->get_error_message();
			}
		}
	}
	$has_course = $visible && ( ! empty( $args['course_data_id'] ) || null !== $course_bytes );
	$use_course = $has_course && empty( $parsed_data['course_error'] );
	$radio_presentation = $radio ? $presentation : ( $auto_radio ? 'auto' : '' );
	$radio_courses = array();
	$radio_overrides = array_intersect( $overrides, array( 'radio', 'classic', 'foxoring', 'sprint' ) );
	if ( $use_course && ( $radio_presentation || $radio_overrides ) && is_string( $course_bytes ) ) {
		$trusted = $radio || '' !== IOFXMLResults_Radio::format( $publication ) || IOFXMLResults_Radio::is_exporter( $parsed_data['creator'] );
		$radio_courses = IOFXMLResults_Course_Data::radio_courses( $course_bytes, $parsed_data, $trusted, $radio_overrides );
	}
	if ( $auto_radio ) {
		$modern = $modern || '' !== IOFXMLResults_Radio::format( $publication );
		foreach ( $radio_courses as $course ) {
			$modern = $modern || ( empty( $course['scored_course'] ) && in_array( 'FinishBeacon', array_column( $course['visits'], 'role' ), true ) );
		}
	}
	$assets = $modern ? iofxmlresults_public_assets( $args ) : array();
	$diagrams = array();
	if ( $use_course ) {
		$args['format'] = $publication->event->format ?? '';
		foreach ( $publication->categories ?? array() as $category ) {
			// Classic publications may explicitly publish the fox sequence in the category heading.
			if ( preg_match( '/ - Ideal route: (.+) \(EL: [0-9.]+ km\)$/D', $category->heading ?? '', $match ) ) {
				$index = IOFXMLResults_Publication::class_index( $category, $parsed_data['classes'] );
				if ( null !== $index ) {
					$args['published_orders'][ $index ] = $match[1];
				}
			}
		}
		$diagrams = iofxmlresults_course_diagrams( $args, $parsed_data, $course_bytes );
		if ( is_wp_error( $diagrams ) ) {
			$parsed_data['course_error'] = $diagrams->get_error_message();
			$diagrams = array();
		}
	}
	// Keep the switch local to this embed, even when two blocks share warm caches.
	$north_issues = array();
	if ( $use_course && ! empty( $args['magnetic_north'] ) && empty( $parsed_data['course_error'] ) ) {
		$north_issues = IOFXMLResults_North::apply( $parsed_data, $diagrams, $radio_courses );
	}
	if ( $has_course && current_user_can( 'edit_post', get_the_ID() ) ) {
		$warning .= iofxmlresults_course_warnings( $parsed_data, $diagrams );
		$groups = array();
		foreach ( $north_issues as $i => $reason ) {
			$groups[ $reason ][] = $parsed_data['classes'][ $i ]['name'];
		}
		foreach ( $groups as $reason => $names ) {
			$warning .= '<p class="iofxmlresults-course-warning" role="status"><strong>' .
				esc_html( implode( ', ', $names ) ) . '</strong> ' . esc_html( $reason ) . '</p>';
		}
	}
	return $warning . IOFXMLResults_Renderer::render(
		$parsed_data,
		array(
			'layout'       => $modern ? 'modern' : 'classic',
			'publication'  => $publication,
			'radio_presentation' => $radio_presentation,
			'class_presentations' => $overrides,
			'radio_courses' => $radio_courses,
			'show_additional' => $args['show_additional'] ?? true,
			'assets'       => $assets,
			'diagrams'     => $diagrams,
			'show_cards' => ! empty( $args['show_cards'] ),
			'allow_xml_download' => ! empty( $args['allow_xml_download'] ),
			'show_results' => ! empty( $args['show_results'] ),
			'show_splits'  => ! empty( $args['show_splits'] ),
		)
	);
}

/** Selected media belong to this embed. Never follow paths or download URLs supplied by the JSON. */
function iofxmlresults_media_url( $id, array $types ) {
	$file = IOFXMLResults_Sources::path( $id, $types );
	if ( ! $file || ! IOFXMLResults_Sources::valid_asset( $file, get_post_mime_type( $id ) ) ) {
		return '';
	}
	return wp_get_attachment_url( $id );
}

function iofxmlresults_load_publication( $id, array $xml ) {
	$file = preg_match( '/^[1-9][0-9]*$/D', (string) $id ) ? IOFXMLResults_Sources::path( (int) $id, IOFXMLResults_Sources::JSON, true ) : null;
	$bytes = $file && 'json' === strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ? IOFXMLResults_Sources::read( $id, $file ) : false;
	if ( ! is_string( $bytes ) ) {
		return new WP_Error( 'iof_missing_publication', __( 'The selected public results JSON attachment is unavailable.', 'iofxmlresults' ) );
	}
	// A replacement at the same ID, path, size and modification time must still be revalidated.
	$key = 'iof_public_' . hash( 'sha256', IOFXMLResults_Parser::DATA_FORMAT . ':' . $xml['xml_hash'] . ':' . hash( 'sha256', $bytes ) );
	$publication = get_transient( $key );
	if ( false === $publication ) {
		$publication = IOFXMLResults_Publication::parse( $bytes, $xml );
		if ( ! is_wp_error( $publication ) ) {
			IOFXMLResults_DB::remember( $key, $publication );
		}
	}
	return $publication;
}

/** Respect site upload policy. Selected SVGs are displayed only in an img context. */
function iofxmlresults_diagram_image_types() {
	return array( 'image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/avif', 'image/svg+xml' );
}

function iofxmlresults_public_assets( array $args ) {
	$assets = array();
	$reports = array(
		'printable_id' => array( 'text/html', __( 'Printable HTML', 'iofxmlresults' ) ),
		'pdf_id'       => array( 'application/pdf', __( 'Split results PDF', 'iofxmlresults' ) ),
		'csv_id'       => array( 'text/csv', __( 'Split results CSV', 'iofxmlresults' ) ),
	);
	foreach ( $reports as $key => $report ) {
		$id = $args[ $key ] ?? 0;
		$url = iofxmlresults_media_url( $id, array( $report[0] ) );
		if ( $url ) {
			$assets[] = array( 'label' => $report[1], 'url' => $url, 'image' => false );
		}
	}
	foreach ( wp_parse_id_list( $args['diagram_ids'] ?? array() ) as $id ) {
		$url = iofxmlresults_media_url( $id, iofxmlresults_diagram_image_types() );
		if ( $url ) {
			$label = sprintf( __( 'Course diagram — %s', 'iofxmlresults' ), get_the_title( $id ) );
			$assets[] = array( 'label' => $label, 'url' => $url, 'image' => true, 'image_only' => 'image/svg+xml' === get_post_mime_type( $id ) );
		}
	}
	return $assets;
}

/** Only editors see file details. Cached results and diagrams are shared with visitors. */
function iofxmlresults_course_warnings( $results, $diagrams ) {
	$error = $results['course_error'] ?? '';
	$items = '';
	foreach ( $results['classes'] as $i => $class ) {
		$issue = $results['course_issues'][ $i ] ?? '';
		if ( '' === $issue && '' === $error && ! isset( $diagrams[ $i ] ) ) {
			$issue = __( 'No course overview is available. Check the start, finish and control coordinates.', 'iofxmlresults' );
		}
		if ( '' !== $issue ) {
			$items .= '<li><strong>' . esc_html( ( $i + 1 ) . '. ' . $class['name'] ) . '</strong> ' . esc_html( $issue ) . '</li>';
		}
	}
	if ( '' === $error && '' === $items ) {
		return '';
	}
	$notice = $error ?: __( 'Results remain available for the categories below.', 'iofxmlresults' );
	return '<div class="iofxmlresults-course-warning" role="status"><strong>' . esc_html__( 'CourseData checks', 'iofxmlresults' ) .
		'</strong> ' . esc_html( $notice ) . ( $items ? '<ul>' . $items . '</ul>' : '' ) . '</div>';
}

/** Revalidate file access even on a cache hit; terrain integrations may change independently of the XML. */
function iofxmlresults_course_diagrams( $args, $results, $bytes = null ) {
	if ( ! is_string( $bytes ) ) {
		return new WP_Error( 'iof_course_missing', __( 'The selected CourseData attachment is unavailable.', 'iofxmlresults' ) );
	}
	$options = array_intersect_key( $args, array_flip( array( 'course_type', 'class_types', 'ideal_orders', 'format', 'published_orders' ) ) );
	$cache = 'iof_diagram_' . hash( 'sha256', serialize( array(
		IOFXMLRESULTS_VERSION, $results['xml_hash'], hash( 'sha256', $bytes ), $options,
		array_column( $results['classes'], 'course_order' ), array_keys( $results['course_issues'] ?? array() ),
	) ) );
	$cacheable = ! has_filter( 'iofxmlresults_leg_profiles' );
	$diagrams = $cacheable ? get_transient( $cache ) : false;
	if ( false === $diagrams ) {
		$diagrams = IOFXMLResults_Course_Data::diagrams( $bytes, $results, $options );
		if ( is_wp_error( $diagrams ) ) {
			return $diagrams;
		}
		if ( $cacheable ) {
			IOFXMLResults_DB::remember( $cache, $diagrams );
		}
	}
	$image_types = iofxmlresults_diagram_image_types();
	$assigned = IOFXMLResults_Course_Data::settings( $args['class_diagrams'] ?? '' );
	$selected = wp_parse_id_list( $args['diagram_ids'] ?? array() );
	$course_images = array();
	foreach ( $results['classes'] as $i => $class ) {
		if ( isset( $results['course_issues'][ $i ] ) ) {
			continue;
		}
		$id = isset( $assigned[ $i ] ) && ctype_digit( $assigned[ $i ] ) ? (int) $assigned[ $i ] : 0;
		$name = $diagrams[ $i ]['name'] ?? ( $class['course_name'] ?: $class['name'] );
		if ( ! $id && $selected ) {
			// Older posts contain an unordered gallery. A title or explicit class mapping establishes ownership.
			$matching = array();
			foreach ( $selected as $image_id ) {
				$title = preg_replace( '/\.(png|jpe?g|webp|gif|avif|svg)$/i', '', get_the_title( $image_id ) );
				if ( $title === $name || ( 1 === count( $selected ) && 1 === count( $results['classes'] ) ) ) {
					$matching[] = $image_id;
				}
			}
			$id = 1 === count( $matching ) ? $matching[0] : 0;
		}
		$url = $id ? iofxmlresults_media_url( $id, $image_types ) : '';
		if ( $url ) {
			$diagrams[ $i ] = $diagrams[ $i ] ?? array( 'key' => 'image-' . $id, 'name' => $name );
			$course_images[ $diagrams[ $i ]['key'] ] = $url;
		}
	}
	// One course can serve several classes. A supplied image wins even if assigned to a later class.
	foreach ( $diagrams as $i => $diagram ) {
		if ( isset( $course_images[ $diagram['key'] ] ) ) {
			$diagrams[ $i ]['image'] = $course_images[ $diagram['key'] ];
		}
	}
	return $diagrams;
}
