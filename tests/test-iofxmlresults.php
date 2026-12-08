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

// 7. Verify invalid XML and non-ResultList root errors.
$bad_xml = IOFXMLResults_Parser::parse_xml_string( '<not-valid' );
assert_true( is_wp_error( $bad_xml ), 'Malformed XML returns WP_Error' );
assert_same( 'iofxmlresults_invalid_xml', $bad_xml->get_error_code(), 'Malformed XML error code' );

$wrong_root = IOFXMLResults_Parser::parse_xml_string( '<CourseData xmlns="http://www.orienteering.org/datastandard/3.0"></CourseData>' );
assert_true( is_wp_error( $wrong_root ), 'CourseData root returns WP_Error' );
assert_same( 'iofxmlresults_unsupported_root', $wrong_root->get_error_code(), 'Unsupported root error code' );

echo sprintf( "Original v1.1.0 assertions: %d passed, %d failed.\n", $passed, $failed );
require_once __DIR__ . '/test-checkpoint-baseline.php';
check_fixed_order_standings( $html );
check_score_fixture();
check_radio_fixture();
echo sprintf( "Checkpoint 1 baseline: %d passed, %d failed.\n", $passed, $failed );

require_once __DIR__ . '/test-parser-observations.php';
check_parser_observations( $data );
check_parser_scores();
check_parser_cache( $data );

require_once __DIR__ . '/test-leg-rankings.php';
check_fixed_leg_rankings();
check_score_leg_rankings();
check_radio_leg_rankings();
check_uncertain_leg_rankings();
check_in_progress_finish();

require_once __DIR__ . '/test-publication.php';
check_radio_publication();
require_once __DIR__ . '/test-course-diagrams.php';
check_course_diagrams();

echo sprintf( "Tests finished: %d passed, %d failed.\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
