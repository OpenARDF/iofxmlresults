<?php
/**
 * Plugin Name: IOF XML Results
 * Plugin URI: https://github.com/mibanescu/iofxmlresults
 * Description: Parses IOF XML 3.0 ResultList files from the WordPress Media Library and renders orienteering results and split-times tables.
 * Version: 1.1.0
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

define( 'IOFXMLRESULTS_VERSION', '1.1.0' );
define( 'IOFXMLRESULTS_PLUGIN_FILE', __FILE__ );
define( 'IOFXMLRESULTS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'IOFXMLRESULTS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-db.php';
require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-parser.php';
require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/class-iofxmlresults-renderer.php';

/**
 * Plugin activation hook: create table and record current version.
 */
function iofxmlresults_activate() {
	IOFXMLResults_DB::create_table();
	update_option( IOFXMLResults_DB::OPTION_VERSION, IOFXMLRESULTS_VERSION );
}
register_activation_hook( __FILE__, 'iofxmlresults_activate' );

/**
 * Check for plugin version changes on load (handles manual or automated upgrades).
 */
add_action( 'plugins_loaded', array( 'IOFXMLResults_DB', 'maybe_upgrade' ) );

/**
 * Clear all cached data from <wp-prefix>-iofxmlresults when the plugin is upgraded.
 */
add_action( 'upgrader_process_complete', array( 'IOFXMLResults_DB', 'on_upgrader_process_complete' ), 10, 2 );

/**
 * Allow uploading .xml files to the Media Library.
 *
 * @param array $mimes Allowed MIME types.
 * @return array
 */
function iofxmlresults_upload_mimes( $mimes ) {
	if ( ! isset( $mimes['xml'] ) ) {
		$mimes['xml'] = 'application/xml';
	}
	return $mimes;
}
add_filter( 'upload_mimes', 'iofxmlresults_upload_mimes' );

/**
 * Fix WordPress filetype/MIME check for .xml uploads.
 *
 * @param array  $data     File data.
 * @param string $file     Full path to the file.
 * @param string $filename The name of the file.
 * @param array  $mimes    Allowed MIME types.
 * @return array
 */
function iofxmlresults_check_filetype_and_ext( $data, $file, $filename, $mimes ) {
	$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
	if ( 'xml' === $ext ) {
		$data['ext']  = 'xml';
		$data['type'] = 'application/xml';
	}
	return $data;
}
add_filter( 'wp_check_filetype_and_ext', 'iofxmlresults_check_filetype_and_ext', 10, 4 );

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
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
		IOFXMLRESULTS_VERSION,
		true
	);
}
add_action( 'init', 'iofxmlresults_register_assets' );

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
				'attachmentId'       => array(
					'type'    => 'integer',
					'default' => 0,
				),
				'fileUrl'            => array(
					'type'    => 'string',
					'default' => '',
				),
				'fileName'           => array(
					'type'    => 'string',
					'default' => '',
				),
				'courseAttachmentId' => array(
					'type'    => 'integer',
					'default' => 0,
				),
				'courseFileUrl'      => array(
					'type'    => 'string',
					'default' => '',
				),
				'courseFileName'     => array(
					'type'    => 'string',
					'default' => '',
				),
				'showResults'        => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'showSplits'         => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'showAdditional'     => array(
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
	$attachment_id        = ! empty( $attributes['attachmentId'] ) ? (int) $attributes['attachmentId'] : 0;
	$file_url             = ! empty( $attributes['fileUrl'] ) ? $attributes['fileUrl'] : '';
	$course_attachment_id = ! empty( $attributes['courseAttachmentId'] ) ? (int) $attributes['courseAttachmentId'] : 0;
	$course_file_url      = ! empty( $attributes['courseFileUrl'] ) ? $attributes['courseFileUrl'] : '';
	$show_results         = isset( $attributes['showResults'] ) ? (bool) $attributes['showResults'] : true;
	$show_splits          = isset( $attributes['showSplits'] ) ? (bool) $attributes['showSplits'] : true;
	$show_additional      = isset( $attributes['showAdditional'] ) ? (bool) $attributes['showAdditional'] : true;

	return iofxmlresults_process_and_render(
		array(
			'id'              => $attachment_id,
			'file'            => $file_url,
			'course_id'       => $course_attachment_id,
			'course_file'     => $course_file_url,
			'show_results'    => $show_results,
			'show_splits'     => $show_splits,
			'show_additional' => $show_additional,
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
			'id'              => 0,
			'file'            => '',
			'course_id'       => 0,
			'course_file'     => '',
			'show_results'    => 'true',
			'show_splits'     => 'true',
			'show_additional' => 'true',
		),
		$atts,
		'iofxmlresults'
	);

	wp_enqueue_style( 'iofxmlresults-style' );
	wp_enqueue_script( 'iofxmlresults-frontend' );

	return iofxmlresults_process_and_render(
		array(
			'id'              => (int) $atts['id'],
			'file'            => $atts['file'],
			'course_id'       => (int) $atts['course_id'],
			'course_file'     => $atts['course_file'],
			'show_results'    => filter_var( $atts['show_results'], FILTER_VALIDATE_BOOLEAN ),
			'show_splits'     => filter_var( $atts['show_splits'], FILTER_VALIDATE_BOOLEAN ),
			'show_additional' => filter_var( $atts['show_additional'], FILTER_VALIDATE_BOOLEAN ),
		)
	);
}
add_shortcode( 'iofxmlresults', 'iofxmlresults_shortcode' );

/**
 * Resolve a Media Library attachment ID or URL/path to a local file path and canonical location key.
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $file_input    File URL or path.
 * @return array|WP_Error Array with 'path' and 'location' keys, or WP_Error.
 */
function iofxmlresults_resolve_file( $attachment_id, $file_input ) {
	$attachment_id = (int) $attachment_id;
	$file_input    = trim( (string) $file_input );

	if ( $attachment_id > 0 ) {
		$attached_file = get_attached_file( $attachment_id );
		if ( $attached_file && file_exists( $attached_file ) ) {
			return array(
				'path'     => $attached_file,
				'location' => wp_normalize_path( $attached_file ),
			);
		}
		return new WP_Error( 'iofxmlresults_missing_attachment', __( 'Media Library attachment not found on disk.', 'iofxmlresults' ) );
	}

	if ( '' === $file_input ) {
		return new WP_Error( 'iofxmlresults_no_file', __( 'No XML file specified.', 'iofxmlresults' ) );
	}

	// If a URL was passed, try to resolve it to a Media Library attachment or uploads path.
	if ( preg_match( '#^https?://#i', $file_input ) ) {
		$found_id = attachment_url_to_postid( $file_input );
		if ( $found_id > 0 ) {
			$attached_file = get_attached_file( $found_id );
			if ( $attached_file && file_exists( $attached_file ) ) {
				return array(
					'path'     => $attached_file,
					'location' => wp_normalize_path( $attached_file ),
				);
			}
		}

		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['baseurl'] ) && 0 === strpos( $file_input, $upload_dir['baseurl'] ) ) {
			$rel_path  = substr( $file_input, strlen( $upload_dir['baseurl'] ) );
			$full_path = wp_normalize_path( $upload_dir['basedir'] . $rel_path );
			if ( file_exists( $full_path ) ) {
				return array(
					'path'     => $full_path,
					'location' => $full_path,
				);
			}
		}

		return new WP_Error( 'iofxmlresults_unresolvable_url', __( 'Could not resolve Media Library URL to a local file.', 'iofxmlresults' ) );
	}

	// Relative path inside wp-content/uploads or absolute path.
	$upload_dir = wp_upload_dir();
	$candidate  = wp_normalize_path( $file_input );
	if ( ! file_exists( $candidate ) && ! empty( $upload_dir['basedir'] ) ) {
		$candidate = wp_normalize_path( trailingslashit( $upload_dir['basedir'] ) . ltrim( $file_input, '/' ) );
	}

	if ( file_exists( $candidate ) ) {
		return array(
			'path'     => $candidate,
			'location' => $candidate,
		);
	}

	return new WP_Error( 'iofxmlresults_file_not_found', __( 'Specified XML file was not found.', 'iofxmlresults' ) );
}

/**
 * Load parsed data from cache (<wp-prefix>-iofxmlresults) or parse XML and cache it, then render HTML.
 *
 * @param array $args Arguments ('id', 'file', 'show_results', 'show_splits').
 * @return string
 */
function iofxmlresults_process_and_render( array $args ) {
	$inputs = array(
		array(
			'id'   => isset( $args['id'] ) ? (int) $args['id'] : 0,
			'file' => isset( $args['file'] ) ? trim( (string) $args['file'] ) : '',
		),
		array(
			'id'   => isset( $args['course_id'] ) ? (int) $args['course_id'] : 0,
			'file' => isset( $args['course_file'] ) ? trim( (string) $args['course_file'] ) : '',
		),
	);

	$file_paths     = array();
	$file_locations = array();

	foreach ( $inputs as $input ) {
		if ( $input['id'] <= 0 && '' === $input['file'] ) {
			continue;
		}
		$resolved = iofxmlresults_resolve_file( $input['id'], $input['file'] );
		if ( is_wp_error( $resolved ) ) {
			return '<p class="iofxmlresults-error">' . esc_html( $resolved->get_error_message() ) . '</p>';
		}
		$file_paths[]     = $resolved['path'];
		$file_locations[] = $resolved['location'];
	}

	if ( empty( $file_paths ) ) {
		return '<p class="iofxmlresults-error">' . esc_html__( 'No XML file specified.', 'iofxmlresults' ) . '</p>';
	}

	sort( $file_locations, SORT_STRING );
	$cache_location = implode( '|', $file_locations );
	$parsed_data    = IOFXMLResults_DB::get_cached_data( $cache_location );

	if ( null === $parsed_data ) {
		$parsed_data = IOFXMLResults_Parser::parse_files( $file_paths );
		if ( is_wp_error( $parsed_data ) ) {
			$css_class = ( 'iofxmlresults_missing_result_list' === $parsed_data->get_error_code() )
				? 'iofxmlresults-notice'
				: 'iofxmlresults-error';
			return '<p class="' . esc_attr( $css_class ) . '">' . esc_html( $parsed_data->get_error_message() ) . '</p>';
		}
		IOFXMLResults_DB::save_cached_data( $cache_location, $parsed_data );
	}

	return IOFXMLResults_Renderer::render(
		$parsed_data,
		array(
			'show_results'    => ! empty( $args['show_results'] ),
			'show_splits'     => ! empty( $args['show_splits'] ),
			'show_additional' => ! isset( $args['show_additional'] ) || ! empty( $args['show_additional'] ),
		)
	);
}
