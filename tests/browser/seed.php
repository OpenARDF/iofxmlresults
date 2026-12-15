<?php
// Only the disposable Playground blueprint calls this file.
if ( ! defined( 'IOF_BROWSER_FIXTURES' ) ) {
	return;
}
require '/wordpress/wp-load.php';
require __DIR__ . '/../baseline/seed-wordpress.php';
$fixed = parse_blocks( get_post_field( 'post_content', get_option( 'page_on_front' ) ) )[0]['attrs']['attachmentId'];

require_once __DIR__ . '/fixtures.php';
$radio = browser_fixture( 'radio-eno.xml' );
$score = browser_fixture( 'score-o.xml' );
results_page( 'fixed', results_block( $fixed ) );
results_page( 'radio', results_block( $radio, array( 'courseOrder' => 'any' ) ) );
// Exercise the XML-only settings used for each event. Gray Owl needs radio
// detection by category, while Eno 2m derives fox counts from Classic roles.
foreach ( array( 'eno-2m' => 'classic', 'eno-score' => 'auto', 'gray-owl' => 'radio' ) as $event => $mode ) {
	$pair = array();
	foreach ( array( 'results', 'courses' ) as $kind ) {
		$file = $event . '-' . $kind . '.xml';
		$pair[ $kind ] = browser_fixture( $file, file_get_contents( __DIR__ . '/../fixtures/events/' . $file ) );
	}
	results_page( $event, results_block( $pair['results'], array(
		'courseAttachmentId' => $pair['courses'], 'presentation' => $mode,
	) ) );
}
$mixed = browser_fixture( 'mixed-radio.xml' );
results_page( 'mixed-radio', results_block( $mixed, array( 'presentation' => 'radio' ) ) );
$pair_xml = file_get_contents( __DIR__ . '/../fixtures/mixed-courses.xml' );
$pair_id = browser_fixture( 'mixed-courses.xml', $pair_xml );
$other_id = browser_fixture( 'other.xml', str_replace( 'Club Radio-O and Foot-O', 'Other &lt;b&gt;event&lt;/b&gt;', $pair_xml ) );
results_page( 'checked-pair', results_block( $mixed, array( 'courseAttachmentId' => $pair_id, 'presentation' => 'radio' ) ) );
results_page( 'wrong-pair', sprintf( '[iofxmlresults id="%d" course_id="%d" presentation="radio"]', $other_id, $mixed ) );
results_page( 'legacy-pair', results_block( $mixed, array( 'courseDataId' => $pair_id, 'presentation' => 'radio' ) ) );
$choices = '1=score, 2=fixed, 3=sprint, 4=classic';
results_page( 'per-class', results_block( $mixed, array( 'presentation' => 'radio', 'classPresentations' => $choices ) ) .
	"\n" . sprintf( '[iofxmlresults id="%d" layout="modern" class_presentations="%s"]', $mixed, $choices ) );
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

$upstream_results = browser_fixture( 'upstream-score-results.xml', file_get_contents( __DIR__ . '/../fixture-score-results.xml' ) );
$upstream_course = browser_fixture( 'upstream-score-course.xml', file_get_contents( __DIR__ . '/../fixture-score-coursedata.xml' ) );
results_page( 'upstream-classic', results_block( $upstream_results, array(
	'layout' => 'classic', 'courseAttachmentId' => $upstream_course,
) ) );
results_page( 'upstream-reversed', '[iofxmlresults id="' . $upstream_course . '" course_id="' . $upstream_results .
	'" layout="modern" show_additional="false"]' );
require_once __DIR__ . '/../fixtures/radio-sprint.php';
$sprint = browser_fixture( 'sprint.xml', radio_fixture_results( radio_crossed_loops() ) );
$sprint_course = browser_fixture( 'sprint-course.xml', radio_fixture_course() );
results_page( 'sprint-route', results_block( $sprint, array( 'courseDataId' => $sprint_course, 'presentation' => 'sprint' ) ) );
results_page( 'sprint-route-shortcode', sprintf( '[iofxmlresults id="%d" course_id="%d"]', $sprint, $sprint_course ) );

require __DIR__ . '/seed-publication.php';
