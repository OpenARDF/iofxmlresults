<?php
// Isolated WP-CLI rehearsal only. Use separate attachments so the rollback fixture stays intact.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once __DIR__ . '/fixtures.php';

function staging_privacy_check( $ok, $message ) {
	if ( ! $ok ) {
		WP_CLI::error( $message );
	}
}

$raw = file_get_contents( __DIR__ . '/../fixture-results.xml' );
$id = browser_fixture( 'storage-check.xml', $raw );
$path = get_attached_file( $id );
$parent = results_page( 'storage-check', results_block( $id ) );
wp_update_post( array( 'ID' => $id, 'post_parent' => $parent ) );
wp_set_current_user( 0 );
staging_privacy_check( ! IOFXMLResults_Sources::protect( $id ) && file_get_contents( $path ) === $raw, 'Anonymous protection denied' );
staging_privacy_check( is_wp_error( iofxmlresults_resolve_file( 0, $path ) ), 'Absolute server path denied' );
staging_privacy_check( is_wp_error( iofxmlresults_resolve_file( 0, 'missing-attachment.xml' ) ), 'Unregistered media denied' );
staging_privacy_check( ! is_wp_error( iofxmlresults_resolve_file( 0, _wp_relative_upload_path( $path ) ) ), 'Relative registered media allowed' );
foreach ( array( 'draft', 'private', 'publish' ) as $status ) {
	wp_update_post( array( 'ID' => $parent, 'post_status' => $status, 'post_password' => 'publish' === $status ? 'locked' : '' ) );
	staging_privacy_check( is_wp_error( iofxmlresults_resolve_file( $id, '' ) ), 'Non-public parent denied' );
}
wp_update_post( array( 'ID' => $parent, 'post_status' => 'publish', 'post_password' => '' ) );
wp_set_current_user( 1 );
$duplicate = wp_insert_attachment( array( 'post_title' => 'Copy', 'post_mime_type' => 'application/xml' ), $path );
staging_privacy_check( ! IOFXMLResults_Sources::protect( $id ) && $raw === file_get_contents( $path ), 'Shared file preserved' );
delete_post_meta( $duplicate, '_wp_attached_file' );
staging_privacy_check( IOFXMLResults_Sources::protect( $id ) && IOFXMLResults_Sources::protect( $id ), 'Repeatable source protection' );
staging_privacy_check( IOFXMLResults_Sources::XML_MARKER === file_get_contents( $path ) && IOFXMLResults_Sources::read( $id, $path ) === $raw, 'Protected original mismatch' );
wp_set_current_user( 0 );
staging_privacy_check( false !== strpos( do_blocks( results_block( $id ) ), 'Runner Alpha' ), 'Protected source failed to render' );
// Compare all visitor-facing text across migration, on cold and warm caches.
foreach ( array( 'eno-2m', 'eno-score', 'gray-owl' ) as $event ) {
	$results = browser_fixture( $event . '-results.xml', file_get_contents( __DIR__ . '/../fixtures/events/' . $event . '-results.xml' ) );
	$courses = browser_fixture( $event . '-courses.xml', file_get_contents( __DIR__ . '/../fixtures/events/' . $event . '-courses.xml' ) );
	$block = results_block( $results, array( 'courseAttachmentId' => $courses ) );
	$view = static function () use ( $block ) {
		return wp_strip_all_tags( do_blocks( $block ) );
	};
	$before = $view();
	staging_privacy_check( false !== strpos( $before, 'Magnetic north up' ), $event . ' diagram missing' );
	wp_set_current_user( 1 );
	staging_privacy_check( IOFXMLResults_Sources::protect( $results ) && IOFXMLResults_Sources::protect( $courses ), $event . ' protection failed' );
	IOFXMLResults_DB::clear_all_data();
	wp_set_current_user( 0 );
	staging_privacy_check( $before === $view() && $before === $view(), $event . ' changed after protection' );
}
WP_CLI::success( 'Eno 2m, Eno Score-O and Gray Owl paired source migrations passed' );
// Legacy sample JSON is eligible only for protection, never for a new upload or public rendering.
$sample = json_decode( file_get_contents( __DIR__ . '/../fixtures/radio-eno-public.json' ) );
unset( $sample->resultCount );
foreach ( $sample->categories as $category ) {
	foreach ( $category->results as $row ) {
		unset( $row->bib );
	}
}
$legacy = wp_json_encode( $sample );
wp_set_current_user( 1 );
foreach ( array( $legacy, '{}', str_replace( '"competitor":', '"other":', $legacy ) ) as $index => $json ) {
	$upload = wp_upload_bits( 'earlier-publication.json', null, $json );
	$source = wp_insert_attachment( array( 'post_title' => 'Earlier publication', 'post_mime_type' => 'application/json' ), $upload['file'] );
	staging_privacy_check( ! IOFXMLResults_Sources::valid( 'json', $json ), 'Unexpected upload acceptance' );
	staging_privacy_check( ( 0 === $index ) === IOFXMLResults_Sources::protect( $source ), 'Unexpected migration decision' );
	staging_privacy_check( file_get_contents( $upload['file'] ) === ( 0 === $index ? IOFXMLResults_Sources::JSON_MARKER : $json ), 'Unexpected file replacement' );
	staging_privacy_check( $json === IOFXMLResults_Sources::read( $source, $upload['file'] ), 'Changed original JSON' );
	staging_privacy_check( is_wp_error( iofxmlresults_load_publication( $source, array( 'event_name' => $sample->event->name, 'event_start' => $sample->event->start ) ) ), 'Unexpected display change' );
}
wp_set_current_user( 0 );
WP_CLI::success( 'Legacy JSON migration, exact preservation and strict publication checks passed' );
// A site may already allow unrelated XML/JSON through another plugin's upload_mimes filter.
$register = static function ( $mimes ) {
	$mimes['xml'] = 'application/xml';
	$mimes['json'] = 'application/json';
	return $mimes;
};
foreach ( array( 'xml' => '<catalog/>', 'json' => '{"theme":"example"}' ) as $ext => $bytes ) {
	$name = 'unrelated.' . $ext;
	$file = wp_tempnam( $name );
	file_put_contents( $file, $bytes );
	$type = 'application/' . $ext;
	$accepted = array( 'ext' => $ext, 'type' => $type, 'proper_filename' => false );
	$denied = array( 'ext' => false, 'type' => false, 'proper_filename' => false );
	staging_privacy_check( $denied === iofxmlresults_check_filetype_and_ext( $accepted, $file, $name, null ), 'Only IOF data gains permission' );
	add_filter( 'upload_mimes', $register );
	staging_privacy_check( $accepted === iofxmlresults_check_filetype_and_ext( $accepted, $file, $name, null ), 'Site upload permission lost' );
	staging_privacy_check( $denied === iofxmlresults_check_filetype_and_ext( $denied, $file, $name, null ), 'Site upload rejection lost' );
	staging_privacy_check( null === IOFXMLResults_Sources::before_move( null, array( 'tmp_name' => $file ), $name, $type ), 'Unrelated upload intercepted' );
	// Compare the actual core MIME decision, including fileinfo, with and without the IOF filters.
	remove_filter( 'upload_mimes', array( 'IOFXMLResults_Sources', 'upload_mimes' ), 1 );
	remove_filter( 'wp_check_filetype_and_ext', 'iofxmlresults_check_filetype_and_ext' );
	$native = wp_check_filetype_and_ext( $file, $name );
	add_filter( 'upload_mimes', array( 'IOFXMLResults_Sources', 'upload_mimes' ), 1 );
	add_filter( 'wp_check_filetype_and_ext', 'iofxmlresults_check_filetype_and_ext', 10, 4 );
	staging_privacy_check( $native === wp_check_filetype_and_ext( $file, $name ), 'Changed WordPress MIME decision' );
	remove_filter( 'upload_mimes', $register );
	wp_delete_file( $file );
}
wp_set_current_user( 0 );
staging_privacy_check( false === IOFXMLResults_Sources::original( $id ), 'Visitor must not recover original' );
wp_set_current_user( 1 );
staging_privacy_check( $raw === IOFXMLResults_Sources::original( $id ), 'Media recovery without a page context' );
wp_set_current_user( 0 );
WP_CLI::success( 'Independent XML and JSON policy and Media Library permissions passed' );
$key = 'iof_diagram_' . hash( 'sha256', $raw );
IOFXMLResults_DB::remember( $key, 'diagram' );
set_transient( 'iof_diagram_unrelated', 'keep', DAY_IN_SECONDS );
IOFXMLResults_DB::clear_all_data();
staging_privacy_check( false === get_transient( $key ) && 'keep' === get_transient( 'iof_diagram_unrelated' ), 'Selective cache purge' );
staging_privacy_check( IOFXMLResults_Sources::read( $id, $path ) === $raw, 'Purge removed source' );
WP_CLI::success( 'Media permissions, protection, recovery and purge checks passed' );
