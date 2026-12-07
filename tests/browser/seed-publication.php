<?php
if ( ! defined( 'IOF_BROWSER_FIXTURES' ) ) {
	return;
}
// Seed real Media Library objects, including deliberately incompatible files.
function review_attachment( $name, $mime, $bytes ) {
	$dir = wp_upload_dir();
	$path = $dir['path'] . '/' . wp_unique_filename( $dir['path'], $name );
	file_put_contents( $path, $bytes );
	return wp_insert_attachment( array( 'post_title' => $name, 'post_mime_type' => $mime, 'post_status' => 'inherit' ), $path );
}
$raw = file_get_contents( __DIR__ . '/../fixtures/radio-eno-public.json' );
$companion = review_attachment( 'public-results.json', 'application/json', $raw );
$options = array( 'courseOrder' => 'any', 'publicationId' => $companion );
results_page( 'published-eno', results_block( $radio, $options ) );
results_page( 'eno-xml-shortcode', '[iofxmlresults layout="modern" course_order="any" id="' . $radio . '"]' );
$wrong = review_attachment( 'other-event.json', 'application/json', str_replace( '2026-12-05T10:00', '2026-12-05T12:00', $raw ) );
results_page( 'wrong-publication', results_block( $radio, array_merge( $options, array( 'publicationId' => $wrong ) ) ) );
$invalid = review_attachment( 'invalid.json', 'application/json', '{' );
results_page( 'malformed-publication', results_block( $radio, array_merge( $options, array( 'publicationId' => $invalid ) ) ) );

$variant = json_decode( $raw );
$variant->categories[0]->results[1]->competitor = 'Long Runner 1';
$variant->categories[0]->results[1]->bib = '009';
$variant->awards->usaAwards[] = array( 'id' => 'long', 'name' => 'Long', 'winners' => array( array(
	'awardLevel' => 'Gold', 'awardPlace' => '1', 'overallPlace' => '2', 'competitor' => 'Long Runner 1',
	'club' => 'Review Club', 'personId' => 'P02', 'points' => '5', 'runtime' => '04:03:00',
) ) );
$variant->categories[0]->heading = 'Long category final';
$variant->awards->region2Awards = $variant->awards->usaAwards;
$awarded = review_attachment( 'awards.json', 'application/json', wp_json_encode( $variant ) );
$html = review_attachment( 'printable-results.html', 'text/html', '<!doctype html><title>Eno printable review</title><h1>Eno printable review</h1><p>Long Runner 1 · 5 points</p>' );
$csv = review_attachment( 'split-results.csv', 'text/csv', "Competitor,Place\nReview,1\n" );
$pdf = review_attachment( 'split-results.pdf', 'application/pdf', file_get_contents( __DIR__ . '/../fixtures/radio-example-splits.pdf' ) );
$image = review_attachment( 'course.png', 'image/png', base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+kB1kAAAAASUVORK5CYII=' ) );
$missing = review_attachment( 'removed.csv', 'text/csv', 'missing file' );
unlink( get_attached_file( $missing ) );
results_page( 'eno-assets', sprintf( '[iofxmlresults layout="modern" id="%d" publication_id="%d" printable_id="%d" pdf_id="%d" csv_id="%d" diagram_ids="%d"]', $radio, $awarded, $html, $pdf, $csv, $image ) );
results_page( 'eno-absent-assets', results_block( $radio, array_merge( $options, array( 'pdfId' => $csv, 'csvId' => $missing, 'diagramIds' => array( $pdf ) ) ) ) );

// Exercise persistent cache rows with corrections at identical paths, sizes and mtimes.
$xml_text = file_get_contents( __DIR__ . '/../fixtures/radio-eno.xml' );
$mutable_xml = review_attachment( 'mutable.xml', 'application/xml', $xml_text );
$mutable_json = review_attachment( 'mutable.json', 'application/json', $raw );
function review_rewrite( $id, $bytes ) {
	$path = get_attached_file( $id );
	$time = filemtime( $path );
	file_put_contents( $path, $bytes );
	touch( $path, $time );
}
$render = static function ( $id ) use ( $mutable_xml ) {
	return wp_strip_all_tags( do_shortcode( sprintf( '[iofxmlresults layout="modern" course_order="any" id="%d" publication_id="%d"]', $mutable_xml, $id ) ) );
};
$cache = array( $render( $mutable_json ), $render( $mutable_json ) );
review_rewrite( $mutable_json, str_replace( 'Long Runner 1', 'Long Winner 1', $raw ) );
$cache[] = $render( $mutable_json );
review_rewrite( $mutable_xml, str_replace( 'Eno 2m', 'Ono 2m', $xml_text ) );
$cache[] = $render( $mutable_json );
review_rewrite( $mutable_xml, $xml_text );
$cache[] = $render( $awarded );
$cache[] = $render( 0 );
unlink( get_attached_file( $mutable_json ) );
$cache[] = $render( $mutable_json );
results_page( 'publication-cache', '<pre>' . wp_slash( esc_html( wp_json_encode( $cache ) ) ) . '</pre>' );
