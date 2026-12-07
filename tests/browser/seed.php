<?php
// Only the disposable Playground blueprint calls this file.
if ( ! defined( 'IOF_BROWSER_FIXTURES' ) ) {
	return;
}
require '/wordpress/wp-load.php';
require __DIR__ . '/../baseline/seed-wordpress.php';
$fixed = parse_blocks( get_post_field( 'post_content', get_option( 'page_on_front' ) ) )[0]['attrs']['attachmentId'];

function browser_fixture( $file, $xml = null ) {
	$upload = wp_upload_bits( $file, null, $xml ?? file_get_contents( __DIR__ . '/../fixtures/' . $file ) );
	if ( $upload['error'] ) {
		throw new RuntimeException( $upload['error'] );
	}
	return wp_insert_attachment( array( 'post_title' => $file, 'post_mime_type' => 'application/xml', 'post_status' => 'inherit' ), $upload['file'] );
}
function results_block( $id, $attrs = array() ) {
	return '<!-- wp:iofxmlresults/results ' . wp_json_encode( array_merge( array( 'attachmentId' => $id, 'layout' => 'modern' ), $attrs ) ) . ' /-->';
}
function results_page( $slug, $content ) {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_title' => $slug, 'post_name' => $slug, 'post_status' => 'publish', 'post_content' => $content ), true );
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
}
$radio = browser_fixture( 'radio-eno.xml' );
$score = browser_fixture( 'score-o.xml' );
results_page( 'fixed', results_block( $fixed ) );
results_page( 'radio', results_block( $radio, array( 'courseOrder' => 'any' ) ) );
results_page( 'both', results_block( $fixed ) . "\n" . '[iofxmlresults id="' . $radio . '" layout="modern" course_order="any"]' );
results_page( 'score', '[iofxmlresults id="' . $score . '" layout="modern" course_order="any"]' );
results_page( 'mixed', results_block( $fixed, array( 'courseOrder' => 'any', 'classOrders' => '2=fixed' ) ) );
results_page( 'orders', results_block( $score, array( 'courseOrder' => 'fixed' ) ) . "\n" . results_block( $score, array( 'courseOrder' => 'any' ) ) );
foreach ( array( 'summary' => array( true, false ), 'splits' => array( false, true ), 'neither' => array( false, false ) ) as $slug => $flags ) {
	results_page( $slug, results_block( $radio, array( 'showResults' => $flags[0], 'showSplits' => $flags[1], 'courseOrder' => 'any' ) ) );
}
// Two different entrants with the same long name and different published bibs.
$names = simplexml_load_file( __DIR__ . '/../fixtures/score-o.xml' );
foreach ( array( '0042', '0043' ) as $index => $bib ) {
	$entry = $names->ClassResult->PersonResult[ $index ];
	$entry->Person->Name->Given = 'Alexandria';
	$entry->Person->Name->Family = 'Montgomery-Winterbottom del Campo Sørensen';
	$entry->Result->addChild( 'BibNumber', $bib );
}
results_page( 'names', results_block( browser_fixture( 'names.xml', $names->asXML() ), array( 'courseOrder' => 'any' ) ) );

$native = file_get_contents( __DIR__ . '/../fixtures/si-droid-score/results.xml' );
results_page( 'tablet-score', results_block( browser_fixture( 'tablet-score.xml', $native ), array( 'courseOrder' => 'any' ) ) );
$unknown = str_replace( 'SI-Droid Event 1.17.1', 'Other exporter', $native );
results_page( 'other-score', results_block( browser_fixture( 'other-score.xml', $unknown ), array( 'courseOrder' => 'any' ) ) );

require __DIR__ . '/seed-publication.php';
