<?php
/** Validate radio-only rendering and the geometry of the saved Sprint route. */

require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-radio.php';
require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-course-data.php';
require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-publication.php';
require_once __DIR__ . '/fixtures/radio-sprint.php';

/** A radio setting must still let other classes use the ordinary XML paths. */
function check_mixed_radio_detection() {
	$data = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/mixed-radio.xml' );
	$args = array( 'layout' => 'modern', 'radio_presentation' => 'radio' );
	$html = IOFXMLResults_Renderer::render( $data, $args );
	assert_same( 1, substr_count( $html, 'class="iof-comparison ' ), 'Foot Sprint keeps its fixed comparison in a mixed event' );
	assert_same( 2, substr_count( $html, 'data-label="Foxes scored">2<' ), 'Only the two radio classes use the SI-Droid fox totals' );
	assert_contains( '>Radio-O Sprint</p>', $html, 'The course name identifies Radio Sprint even when the class name is generic' );
	assert_contains( '>Net 20</span>', $html, 'Ordinary Score-O keeps its own score and penalty' );
	assert_contains( 'data-label="Route order">171, 121, 142, 99<', $html, 'The extra punch is separate from the scored route' );
	assert_contains( 'data-label="Status">Additional</td>', $html, 'The extra punch remains in the details' );
	assert_contains( 'data-label="From">99</td><td data-label="Control">Finish</td>', $html, 'An appended duplicate cannot displace the final control' );
	$radio = $data['classes'][0];
	$radio['name'] = '2m Classic';
	assert_same( 'classic', IOFXMLResults_Radio::class_format( 'radio', null, array(), $radio ), 'An any-order band label can identify a named discipline' );
	foreach ( array( '12m', 'Sprint', '2m Score-O', 'Open' ) as $name ) {
		$radio['name'] = $name;
		assert_same( '', IOFXMLResults_Radio::class_format( 'radio', null, array(), $radio ), $name . ' does not identify a radio class' );
	}
	$pair = $radio['runners'][0]['scores'];
	$pair[1]['value'] = '1';
	assert_same( 1, IOFXMLResults_Radio::xml_points( $pair, true ), 'A valid SI-Droid penalty reduces the fox total' );
	assert_same( null, IOFXMLResults_Radio::xml_points( $pair, false ), 'Another exporter may use Score and Penalty differently' );
	$pair[1]['value'] = '3';
	assert_same( null, IOFXMLResults_Radio::xml_points( $pair, true ), 'A penalty larger than the score cannot yield a fox total' );
	$standard = IOFXMLResults_Renderer::render( $data, array( 'layout' => 'modern' ) );
	assert_same( false, strpos( $standard, 'Foxes scored' ), 'Class names alone do not opt a standard block into radio presentation' );
	$fixed = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/mixed-radio.xml', array( 0 => 'fixed' ) );
	assert_same( 2, substr_count( IOFXMLResults_Renderer::render( $fixed, $args ), 'class="iof-comparison ' ), 'A fixed class override takes priority over a band label' );
}

function check_radio_routes() {
	check_mixed_radio_detection();
	$entries = radio_crossed_loops() + array(
		'Appended duplicate' => array( 'OK', 1080, array( array( '31', 100 ), array( '70', 400 ), array( '51', 700 ), array( '99', 1053 ), array( '51', 704, 'Additional' ) ) ),
		'Retired' => array( 'DidNotFinish', 30, array( array( '31', 19 ), array( '70', null, 'Missing' ), array( '99', null, 'Missing' ) ) ),
		'Off-course punch' => array( 'OK', 100, array( array( '31', 10 ), array( '70', 20 ), array( '67', 40, 'Additional' ), array( '51', 75 ), array( '99', 90 ) ) ),
	);
	$xml = IOFXMLResults_Parser::parse_xml_string( radio_fixture_results( $entries ), array( '*' => 'any' ) );
	$course_xml = radio_fixture_course();
	$courses = IOFXMLResults_Course_Data::radio_courses( $course_xml, $xml, true );
	$built = IOFXMLResults_Radio::build( 'Medium', 'sprint', $courses[0], $xml['classes'][0]['runners'] );
	$runners = array_column( $built['runners'], null, 'name' );
	$duplicate = $runners['Appended duplicate'];
	assert_same( array( 'Start', 'Fox-1', 'Spectator', 'Fox-1F', 'Finish Beacon', 'Finish' ), array_column( $duplicate['route_points'], 'code' ), 'An appended earlier punch cannot add a detour to the mapped Sprint route' );
	assert_same( array( 100, 300, 300, 353, 27 ), array_column( $duplicate['score_legs'], 'leg' ), 'An appended duplicate leaves the original timed legs intact' );
	$finish = end( $duplicate['score_legs'] );
	assert_same( array( 'Finish Beacon', 3, 3 ), array( $finish['from'], $finish['leg_rank'], $finish['leg_count'] ), 'The genuine finish leg ranks with the other beacon-to-finish legs' );
	$crossed = $runners['Crossed loops'];
	assert_same( 1, $crossed['points'], 'Early fast and late slow punches do not score and the correct revisit does' );
	assert_same( array( 'Fox-2F', 'Sp', 'Fox-1', 'Fox-2F', 'B' ), $crossed['punches'], 'Radio standings show the recorded order, including wrong-loop punches' );
	assert_same( array( true, false, true, false, false, false ), array_column( $crossed['score_legs'], 'extra' ), 'Wrong-loop punches are additional splits' );
	assert_same( array( 'Fox-1' ), $runners['Retired']['punches'], 'Missing spectator and beacon punches are omitted' );
	assert_same( array( 'Fox-1', 'Sp', 'Fox-1F', 'B' ), $runners['Off-course punch']['punches'], 'Off-course punches are excluded from route order' );
	assert_same( array( 'Start', 'Fox-1', 'Spectator', 'Fox-1F', 'Finish Beacon', 'Finish' ), array_column( $runners['Off-course punch']['route_points'], 'code' ), 'Off-course punches leave mapped legs connected' );
	assert_same( array(), IOFXMLResults_Course_Data::radio_courses( str_replace( 'Radio fixture', 'Other race', $course_xml ), $xml, true ), 'Course data for a different event cannot supply runner routes' );

	$args = array( 'layout' => 'modern', 'radio_presentation' => 'sprint', 'radio_courses' => $courses );
	$html = IOFXMLResults_Renderer::render( $xml, $args );
	assert_contains( 'data-label="From">–</td><td data-label="Control">Fox-1F</td><td data-label="Status">Additional</td><td data-label="Leg time">–</td><td data-label="Total">11:44</td><td data-label="Leg place">–</td>', $html, 'The duplicate retains its cumulative time without a leg or rank' );
	assert_contains( 'data-label="Route order">Fox-2F, Sp, Fox-1, Fox-2F, B', $html, 'The standings render the recorded route' );
	assert_contains( 'data-label="Status">Additional</td>', $html, 'The default split table identifies additional punches' );
	assert_same( false, strpos( IOFXMLResults_Renderer::render( $xml, $args + array( 'show_additional' => false ) ), 'data-label="Status">Additional</td>' ), 'Additional split display can be turned off without changing the route' );
	assert_same( false, strpos( IOFXMLResults_Renderer::render( $xml, $args + array( 'show_splits' => false ) ), 'iofxmlresults-radio-route' ), 'Results-only display omits the runner diagram' );
	$score_course = str_replace( '<Control>31</Control>', '<Control>31</Control><Score>10</Score>', $course_xml );
	$score_args = array( 'layout' => 'modern', 'radio_presentation' => 'auto',
		'radio_courses' => IOFXMLResults_Course_Data::radio_courses( $score_course, $xml, true ) );
	assert_same( false, strpos( IOFXMLResults_Renderer::render( $xml, $score_args ), 'Foxes scored' ), 'A beacon label does not opt a course with control point values into radio styling' );

	$score_args['radio_presentation'] = 'radio';
	assert_same( false, strpos( IOFXMLResults_Renderer::render( $xml, $score_args ), 'Foxes scored' ), 'Radio detection respects assigned control points even with beacon roles' );

	// Compare SVG vertices to the emitted marker positions instead of hard-coding the projection scale.
	preg_match( '/<svg\b[^>]*aria-label="Course route map for Crossed loops"[^>]*>.*?<\/svg>/s', $html, $match );
	assert_true( ! empty( $match ), 'Crossed loops has a rendered SVG' );
	if ( ! empty( $match ) ) {
		$svg = simplexml_load_string( $match[0] );
		$svg->registerXPathNamespace( 'svg', 'http://www.w3.org/2000/svg' );
		$lines = array();
		foreach ( $svg->xpath( './svg:polyline' ) as $line ) {
			$lines[ (string) $line['class'] ][] = explode( ' ', (string) $line['points'] );
		}
		$markers = array();
		foreach ( $svg->xpath( './svg:text' ) as $label ) {
			$marker = $label->xpath( 'preceding-sibling::*[1]' )[0];
			$markers[ (string) $label ] = $marker['cx'] . ',' . $marker['cy'];
		}
		$finish = $svg->xpath( './svg:circle[@r="7.5"]' )[0];
		assert_same( array( 'iofxmlresults-radio-route slow', 'iofxmlresults-radio-route fast', 'iofxmlresults-radio-route finish' ), array_keys( $lines ), 'SVG uses three phase styles' );
		assert_same( array( $markers['Fox-2F'], $markers['Spectator'] ), array_slice( $lines['iofxmlresults-radio-route slow'][0] ?? array(), 1 ), 'The first loop reaches the early fast fox before Sp' );
		assert_same( array( array( $markers['Spectator'], $markers['Fox-1'], $markers['Fox-2F'], $markers['Finish Beacon'] ) ), $lines['iofxmlresults-radio-route fast'] ?? null, 'The next loop reaches the late slow fox and scoring revisit before B' );
		assert_same( array( array( $markers['Finish Beacon'], $finish['cx'] . ',' . $finish['cy'] ) ), $lines['iofxmlresults-radio-route finish'] ?? null, 'The final line connects B to Finish' );
	}

	$shared = array( 'Shared station' => array( 'OK', 95, array( array( '31', 17 ), array( '99', 28 ), array( '51', 63 ), array( '99', 88, 'Additional' ) ) ) );
	$xml = IOFXMLResults_Parser::parse_xml_string( radio_fixture_results( $shared ), array( '*' => 'any' ) );
	$courses = IOFXMLResults_Course_Data::radio_courses( radio_fixture_course( 'B', false ), $xml, true );
	$runner = IOFXMLResults_Radio::build( 'Medium', 'sprint', $courses[0], $xml['classes'][0]['runners'] )['runners'][0];
	assert_same( array( 'Fox-1', 'Sp', 'Fox-1F', 'B' ), $runner['punches'], 'A shared spectator and finish beacon appears twice in route order' );
	assert_same( 2, $runner['points'], 'Visits to a shared station never count as scored foxes' );

	$eno = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/radio-eno.xml' );
	$publication = IOFXMLResults_Publication::parse( file_get_contents( __DIR__ . '/fixtures/radio-eno-public.json' ), $eno );
	assert_same( 'classic', IOFXMLResults_Radio::format( $publication ), 'Validated publication identifies Classic' );
	$published = IOFXMLResults_Renderer::render( $eno, array( 'layout' => 'modern', 'publication' => $publication, 'radio_presentation' => 'radio' ) );
	assert_contains( 'data-label="Foxes scored">5', $published, 'Radio display keeps the published fox total' );
	assert_contains( 'data-label="Route order">Fox-1, Fox-2, Fox-4, Fox-5, Fox-3, B', $published, 'The publication can supply a recorded route without CourseData' );
	assert_same( false, strpos( $published, 'iofxmlresults-radio-route' ), 'A publication without coordinates has no runner diagram' );
}
