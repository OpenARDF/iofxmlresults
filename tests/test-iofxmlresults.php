<?php
/**
 * Unit tests for IOFXMLResults_Parser and IOFXMLResults_Renderer.
 *
 * Run with:
 *   php tests/test-iofxmlresults.php
 */

define( 'ABSPATH', __DIR__ . '/' );

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) { return $text; }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = 'default' ) { echo htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); }
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public function __construct( $code, $message ) {
			$this->code    = $code;
			$this->message = $message;
		}
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
}

require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-parser.php';
require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-renderer.php';

$passed = 0;
$failed = 0;

function assert_same( $expected, $actual, $label ) {
	global $passed, $failed;
	if ( $expected === $actual ) {
		++$passed;
		return;
	}
	++$failed;
	fwrite(
		STDERR,
		sprintf(
			"FAIL: %s\n  Expected: %s\n  Actual:   %s\n",
			$label,
			var_export( $expected, true ),
			var_export( $actual, true )
		)
	);
}

function assert_true( $condition, $label ) {
	assert_same( true, (bool) $condition, $label );
}

function assert_contains( $needle, $haystack, $label ) {
	global $passed, $failed;
	if ( false !== strpos( $haystack, $needle ) ) {
		++$passed;
		return;
	}
	++$failed;
	fwrite( STDERR, sprintf( "FAIL: %s\n  Missing substring: %s\n", $label, $needle ) );
}

// 1. Parse fixture XML.
$fixture_path = __DIR__ . '/fixture-results.xml';
$data         = IOFXMLResults_Parser::parse_file( $fixture_path );

assert_true( ! is_wp_error( $data ), 'Fixture parses without WP_Error' );
if ( is_wp_error( $data ) ) {
	fwrite( STDERR, 'Parse error: ' . $data->get_error_message() . "\n" );
	exit( 1 );
}
assert_same( 'Test Forest (Nov 2026)', $data['event_name'], 'Event name parsed' );
assert_same( '2026-11-22', $data['event_date'], 'Event date parsed' );
assert_same( 3, count( $data['classes'] ), 'Three classes parsed' );

// 2. Verify 01_White splits, rankings, additional punch, and Ideal time.
$white = $data['classes'][0];
assert_same( '01_White', $white['name'], '01_White name' );
assert_same( 2600, $white['length_meters'], '01_White length' );
assert_same( 10, $white['number_of_controls'], '01_White control count' );
assert_same( 2310, $white['ideal_total'], '01_White ideal time equals 38:30 (2310s)' );
assert_same( 84, $white['ideal_finish_leg'], '01_White ideal finish leg equals 1:24 (84s) from Runner Beta' );

$alpha = $white['runners'][0];
$beta  = $white['runners'][1];
assert_same( 'Runner Alpha', $alpha['name'], 'Runner Alpha full name' );
assert_same( 'Club North', $alpha['club'], 'Runner Alpha club' );
assert_same( 175, $alpha['legs'][0]['leg'], 'Alpha leg 1 = 175s' );
assert_same( 79, $alpha['legs'][1]['leg'], 'Alpha leg 2 = 254 - 175 = 79s' );
assert_same( 307, $alpha['legs'][6]['leg'], 'Alpha leg 7 = 1439 - 1132 = 307s' );
assert_same( 2, $alpha['legs'][6]['leg_rank'], 'Alpha leg 7 rank = 2 (Beta was 282s)' );
assert_same( 25, $alpha['legs'][6]['leg_behind'], 'Alpha leg 7 behind = +25s' );
assert_same( 244, $alpha['finish_leg'], 'Alpha finish leg = 2495 - 2251 = 244s' );
assert_same( 2, $alpha['finish_leg_rank'], 'Alpha finish leg rank = 2' );
assert_same( 1, count( $alpha['additional_splits'] ), 'Alpha has 1 additional split' );
assert_same( '36', $alpha['additional_splits'][0]['code'], 'Alpha additional split code = 36' );
assert_same( 1441, $alpha['additional_splits'][0]['time'], 'Alpha additional split time = 1441s' );
assert_same( 84, $beta['finish_leg'], 'Beta finish leg = 3997 - 3913 = 84s' );
assert_same( 1, $beta['finish_leg_rank'], 'Beta finish leg rank = 1' );

// 3. Verify 02_Yellow tie-breaking on control 1 (both 155s) and >10 controls.
$yellow = $data['classes'][1];
assert_same( 11, count( $yellow['controls'] ), '02_Yellow has 11 controls' );
assert_same( 1, $yellow['runners'][0]['legs'][0]['cum_rank'], 'Gamma leg 1 tie rank = 1' );
assert_same( 1, $yellow['runners'][1]['legs'][0]['cum_rank'], 'Delta leg 1 tie rank = 1' );
assert_same( 0, $yellow['runners'][1]['legs'][0]['cum_behind'], 'Delta leg 1 tie behind = 0' );

// 4. Verify 03_Orange MP and DNF handling.
$orange = $data['classes'][2];
$zeta   = $orange['runners'][1];
$eta    = $orange['runners'][2];
assert_same( 'MissingPunch', $zeta['status'], 'Zeta status is MissingPunch' );
assert_same( 3929, $zeta['finish_cum'], 'Zeta MP elapsed time = 65:29 (3929s)' );
assert_same( null, $zeta['finish_leg'], 'Zeta MP has null finish_leg after missing controls' );
assert_same( null, $zeta['legs'][3]['cum'], 'Zeta control 4 missing cum is null' );
assert_same( 'DidNotFinish', $eta['status'], 'Eta status is DidNotFinish' );
assert_same( null, $eta['finish_cum'], 'Eta DNF without FinishTime has null finish_cum' );

// 5. Verify rendered HTML.
$html = IOFXMLResults_Renderer::render( $data );
assert_contains( '<th class="pl">', str_replace( '<th class="pos">', '<th class="pl">', $html ), 'Dummy sanity check' );
assert_contains( '<th class="pos">Pl</th>', $html, 'Results table has Pl header' );
assert_contains( '<th class="name">Name</th>', $html, 'Results table has Name header' );
assert_contains( '<th class="club">Club</th>', $html, 'Results table has Club header' );
assert_contains( '<th class="time">Time</th>', $html, 'Results table has Time header' );
assert_contains( '<th class="loss">Behind</th>', $html, 'Results table has Behind header' );
assert_contains( '<th class="card">Card</th>', $html, 'Results table has Card header' );
assert_contains( '2.8 km (11 Controls)', $html, '02_Yellow 2750m rounds to 2.8 km' );
assert_contains( '3.9 km (10 Controls)', $html, '03_Orange 3925m rounds to 3.9 km' );
assert_contains( '<td class="time">104:00</td>', $html, 'Time > 60 min formats as 104:00' );
assert_contains( '<td class="time">MP</td>', $html, 'MissingPunch renders as MP' );
assert_contains( '<td class="time">DNF</td>', $html, 'DidNotFinish renders as DNF' );
assert_contains( '<td class="c_ct">*36</td>', $html, 'Additional punch renders as *36' );
assert_contains( '<td class="c_tt iofxmlresults-cum-cell">-:&#8211;</td>', $html, 'Missing split renders as -:–' );
assert_contains( '<tr class="rr2a iofxmlresults-cum-row">', $html, 'Continuation cum row has iofxmlresults-cum-row class' );
assert_contains( '38:30', $html, '01_White Ideal time 38:30 rendered' );
assert_same( 3, substr_count( $html, 'class="iofxmlresults-toggle-cum"' ), 'One toggle button per course splits table (3)' );

// 6. Verify show_results=false and show_splits=false toggles.
$splits_only = IOFXMLResults_Renderer::render( $data, array( 'show_results' => false, 'show_splits' => true ) );
assert_true( false === strpos( $splits_only, 'iofxmlresults-summary-table' ), 'show_results=false omits summary tables' );
assert_contains( 'iofxmlresults-splits-table', $splits_only, 'show_results=false keeps splits tables' );

$results_only = IOFXMLResults_Renderer::render( $data, array( 'show_results' => true, 'show_splits' => false ) );
assert_contains( 'iofxmlresults-summary-table', $results_only, 'show_splits=false keeps summary tables' );
assert_true( false === strpos( $results_only, 'iofxmlresults-splits-table' ), 'show_splits=false omits splits tables' );

// 7. Verify invalid XML, XMLNS enforcement, and CourseData-only behavior.
$bad_xml = IOFXMLResults_Parser::parse_xml_string( '<not-valid' );
assert_true( is_wp_error( $bad_xml ), 'Malformed XML returns WP_Error' );
assert_same( 'iofxmlresults_invalid_xml', $bad_xml->get_error_code(), 'Malformed XML error code' );

$missing_ns = IOFXMLResults_Parser::parse_xml_string( '<ResultList><Event><Name>No NS</Name></Event></ResultList>' );
assert_true( is_wp_error( $missing_ns ), 'ResultList without IOF 3.0 XMLNS returns WP_Error' );
assert_same( 'iofxmlresults_invalid_xmlns', $missing_ns->get_error_code(), 'Missing XMLNS error code' );

$wrong_ns = IOFXMLResults_Parser::parse_xml_string( '<ResultList xmlns="http://example.com/other"></ResultList>' );
assert_true( is_wp_error( $wrong_ns ), 'ResultList with wrong XMLNS returns WP_Error' );
assert_same( 'iofxmlresults_invalid_xmlns', $wrong_ns->get_error_code(), 'Wrong XMLNS error code' );

$wrong_root = IOFXMLResults_Parser::parse_xml_string( '<OtherRoot xmlns="http://www.orienteering.org/datastandard/3.0"></OtherRoot>' );
assert_true( is_wp_error( $wrong_root ), 'Unsupported root returns WP_Error' );
assert_same( 'iofxmlresults_unsupported_root', $wrong_root->get_error_code(), 'Unsupported root error code' );

$course_only_xml = '<CourseData xmlns="http://www.orienteering.org/datastandard/3.0"><RaceCourseData><Course><Name>TestCourse</Name><Length>1500</Length><CourseControl type="Control"><Control>31</Control></CourseControl><CourseControl type="Control"><Control>32</Control></CourseControl><CourseControl type="Finish"><Control>F</Control></CourseControl></Course></RaceCourseData></CourseData>';
$course_only     = IOFXMLResults_Parser::parse_xml_strings( array( $course_only_xml ) );
assert_true( is_wp_error( $course_only ), 'CourseData alone does not compute results' );
assert_same( 'iofxmlresults_missing_result_list', $course_only->get_error_code(), 'CourseData alone returns missing_result_list' );

// 8. Verify CourseData + ResultList in either order aligns splits and flags non-course punches as additional.
$result_with_extra_xml = '<ResultList xmlns="http://www.orienteering.org/datastandard/3.0"><Event><Name>CourseData Test</Name><StartTime><Date>2026-12-08</Date></StartTime></Event><ClassResult><Class><Name>TestCourse</Name></Class><PersonResult><Person><Name><Given>Runner</Given><Family>One</Family></Name></Person><Result><Time>600</Time><TimeBehind>0</TimeBehind><Position>1</Position><Status>OK</Status><SplitTime><ControlCode>31</ControlCode><Time>200</Time></SplitTime><SplitTime><ControlCode>99</ControlCode><Time>300</Time></SplitTime><SplitTime><ControlCode>32</ControlCode><Time>450</Time></SplitTime><ControlCard>1000010</ControlCard></Result></PersonResult><PersonResult><Person><Name><Given>Runner</Given><Family>Two</Family></Name></Person><Result><Time>700</Time><TimeBehind>100</TimeBehind><Position>2</Position><Status>OK</Status><SplitTime><ControlCode>32</ControlCode><Time>500</Time></SplitTime><ControlCard>1000011</ControlCard></Result></PersonResult></ClassResult></ResultList>';

$order_a = IOFXMLResults_Parser::parse_xml_strings( array( $course_only_xml, $result_with_extra_xml ) );
$order_b = IOFXMLResults_Parser::parse_xml_strings( array( $result_with_extra_xml, $course_only_xml ) );
assert_true( ! is_wp_error( $order_a ) && ! is_wp_error( $order_b ), 'CourseData + ResultList parse in any order' );
assert_same( $order_a, $order_b, 'Order of CourseData and ResultList produces identical output' );

$tc = $order_a['classes'][0];
assert_same( 1500, $tc['length_meters'], 'Length inherited from CourseData when omitted in ResultList' );
assert_same( 2, $tc['number_of_controls'], 'Control count comes from CourseData (2)' );
assert_same( 1, count( $tc['runners'][0]['additional_splits'] ), 'Non-course punch 99 moved to additional_splits' );
assert_same( '99', $tc['runners'][0]['additional_splits'][0]['code'], 'Additional split code is 99' );
assert_same( null, $tc['runners'][1]['legs'][0]['cum'], 'Runner Two skipped control 31 aligned as missing' );
assert_same( 500, $tc['runners'][1]['legs'][1]['cum'], 'Runner Two control 32 aligned to column 2' );

$with_add    = IOFXMLResults_Renderer::render( $order_a, array( 'show_additional' => true ) );
$without_add = IOFXMLResults_Renderer::render( $order_a, array( 'show_additional' => false ) );
assert_contains( '*99', $with_add, 'show_additional=true displays *99' );
assert_true( false === strpos( $without_add, '*99' ), 'show_additional=false skips *99' );

// 9. Verify fixture-coursedata.xml + fixture-results.xml via parse_files() in both orders.
$course_fixture_path = __DIR__ . '/fixture-coursedata.xml';
$files_course_only   = IOFXMLResults_Parser::parse_files( array( $course_fixture_path ) );
assert_true( is_wp_error( $files_course_only ), 'parse_files with only fixture-coursedata.xml returns WP_Error' );
assert_same( 'iofxmlresults_missing_result_list', $files_course_only->get_error_code(), 'parse_files with only CourseData returns missing_result_list' );

$files_cd_first = IOFXMLResults_Parser::parse_files( array( $course_fixture_path, $fixture_path ) );
$files_rl_first = IOFXMLResults_Parser::parse_files( array( $fixture_path, $course_fixture_path ) );
assert_true( ! is_wp_error( $files_cd_first ) && ! is_wp_error( $files_rl_first ), 'parse_files with both fixtures succeeds in any order' );
assert_same( $files_cd_first, $files_rl_first, 'parse_files produces identical output regardless of file order' );
assert_same( 2310, $files_cd_first['classes'][0]['ideal_total'], '01_White ideal time preserved with CourseData fixture' );
assert_same( 242, $files_cd_first['classes'][0]['controls'][0]['leg_length'], '01_White leg_length from CourseData fixture populated' );

// 10. Verify a punch on another course's control (85 from 02_Yellow) by a 01_White participant is NOT added to 01_White's splits table.
$white_extra_other_course_xml = '<ResultList xmlns="http://www.orienteering.org/datastandard/3.0"><Event><Name>Extra Other Course Control</Name><StartTime><Date>2026-12-09</Date></StartTime></Event><ClassResult><Class><Name>01_White</Name></Class><PersonResult><Person><Name><Given>Runner</Given><Family>Stray</Family></Name></Person><Result><Time>2500</Time><TimeBehind>0</TimeBehind><Position>1</Position><Status>OK</Status><SplitTime><ControlCode>54</ControlCode><Time>175</Time></SplitTime><SplitTime><ControlCode>72</ControlCode><Time>254</Time></SplitTime><SplitTime><ControlCode>85</ControlCode><Time>350</Time></SplitTime><SplitTime><ControlCode>31</ControlCode><Time>506</Time></SplitTime><SplitTime><ControlCode>35</ControlCode><Time>743</Time></SplitTime><SplitTime><ControlCode>40</ControlCode><Time>970</Time></SplitTime><SplitTime><ControlCode>76</ControlCode><Time>1132</Time></SplitTime><SplitTime><ControlCode>36</ControlCode><Time>1439</Time></SplitTime><SplitTime><ControlCode>37</ControlCode><Time>1859</Time></SplitTime><SplitTime><ControlCode>41</ControlCode><Time>2120</Time></SplitTime><SplitTime><ControlCode>50</ControlCode><Time>2251</Time></SplitTime><ControlCard>1000099</ControlCard></Result></PersonResult></ClassResult></ResultList>';
$other_course_parsed          = IOFXMLResults_Parser::parse_xml_strings( array( file_get_contents( $course_fixture_path ), $white_extra_other_course_xml ) );
assert_true( ! is_wp_error( $other_course_parsed ), '01_White with stray 02_Yellow control 85 parses cleanly' );

$stray_white = $other_course_parsed['classes'][0];
assert_same( 10, $stray_white['number_of_controls'], '01_White still has 10 controls (85 not added to course)' );
assert_same( 10, count( $stray_white['controls'] ), '01_White controls list still has 10 entries' );
assert_same( array(), array_values( array_filter( $stray_white['controls'], function ( $c ) { return '85' === $c['code']; } ) ), 'Control 85 is not in 01_White controls' );
assert_same( 1, count( $stray_white['runners'][0]['additional_splits'] ), 'Control 85 moved to additional_splits' );
assert_same( '85', $stray_white['runners'][0]['additional_splits'][0]['code'], 'Additional split is 85' );

$stray_html_no_add = IOFXMLResults_Renderer::render( $other_course_parsed, array( 'show_additional' => false ) );
assert_contains( '2.6 km 10 C', $stray_html_no_add, 'Splits table header shows 10 C for 01_White' );
assert_true( false === strpos( $stray_html_no_add, '(85)' ), 'Control 85 is not added as a column in 01_White splits table' );
assert_true( false === strpos( $stray_html_no_add, '*85' ), 'Control 85 is omitted when show_additional=false' );

echo sprintf( "Tests finished: %d passed, %d failed.\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
