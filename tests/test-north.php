<?php
/** Independently published field values and simple rotations with known bearings. */
function check_north() {
	require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-wmm.php';
	// NOAA WMM2025 zero-height cases, with 240° east written as 120° west.
	// https://www.ncei.noaa.gov/sites/default/files/2025-02/WMM2025_TEST_VALUES.txt
	foreach ( array(
		array( 80, 0, 2025.0, 1.28 ), array( 0, 120, 2025.0, -0.16 ), array( -80, -120, 2025.0, 68.78 ),
		array( 80, 0, 2027.5, 2.59 ), array( 0, 120, 2027.5, -0.24 ), array( -80, -120, 2027.5, 68.49 ),
	) as list( $lat, $lng, $year, $expected ) ) {
		$angle = IOFXMLResults_WMM::declination( $lat, $lng, $year );
		assert_true( null !== $angle && abs( $angle - $expected ) < 0.01, "NOAA reference at $lat, $lng in $year" );
	}
	foreach ( array( '2024-12-31', '2030-02-29', '2026-02-29', 'invalid' ) as $date ) {
		assert_same( null, IOFXMLResults_WMM::year( $date ), "No extrapolation for $date" );
	}
	// Keep a supported historical date precise, but never extrapolate the field beyond the last day.
	$last = 2029 + 364 / 365;
	foreach ( array( '2029-12-31', '2030-01-01', '2032-02-29', '2099-12-31' ) as $date ) {
		assert_same( $last, IOFXMLResults_WMM::year( $date ), "Last supported decimal date for $date" );
	}
	assert_same( 2029 + 363 / 365, IOFXMLResults_WMM::year( '2029-12-30' ), 'Do not shift earlier dates to December 31' );
	assert_same( null, IOFXMLResults_WMM::declination( 36, -79, 2030.0 ), 'The field calculation itself still rejects extrapolation' );
	assert_same( 2028.5, IOFXMLResults_WMM::year( '2028-07-02' ), 'Decimal date accounts for leap days' );
	assert_same( null, IOFXMLResults_WMM::declination( 90, 0, 2026 ), 'A geographic pole has no reliable north reference' );
	assert_same( null, IOFXMLResults_WMM::declination( 85.8, 139, 2026 ), 'Do not use a weak horizontal field near the magnetic pole' );
	$points = array( array( 'x' => 0, 'y' => 1, 'code' => 'A' ), null, array( 'x' => 1, 'y' => 0 ) );
	assert_same( $points, IOFXMLResults_North::rotate( $points, 0 ), 'Zero declination leaves the geometry intact' );
	foreach ( array( -9, 9 ) as $angle ) {
		$rotated = IOFXMLResults_North::rotate( $points, $angle );
		assert_true( abs( $rotated[0]['x'] + sin( deg2rad( $angle ) ) ) < 1e-10, "True north lies opposite the $angle degree declination" );
		assert_true( abs( $rotated[2]['y'] - sin( deg2rad( $angle ) ) ) < 1e-10, 'The east axis rotates with the north axis' );
		assert_same( null, $rotated[1], 'An unmapped radio visit still breaks the path' );
		assert_same( 'A', $rotated[0]['code'], 'Rotation preserves marker identity' );
	}
}

/** Compare every overview and mapped route with the same standings rendered true north up. */
function check_event_orientations() {
	foreach ( array(
		'eno-2m' => array( 'classic', 3, 8 ),
		'eno-score' => array( 'auto', 2, 40 ),
		'gray-owl' => array( 'radio', 9, 8 ),
	) as $event => list( $mode, $overviews, $routes ) ) {
		$base = __DIR__ . '/fixtures/events/' . $event;
		$xml = file_get_contents( $base . '-courses.xml' );
		$data = IOFXMLResults_Parser::parse_files( array( $base . '-results.xml', $base . '-courses.xml' ) );
		$diagrams = IOFXMLResults_Course_Data::diagrams( $xml, $data, array() );
		$radio = IOFXMLResults_Course_Data::radio_courses( $xml, $data, true );
		$args = array( 'layout' => 'modern', 'radio_presentation' => $mode );
		$before = IOFXMLResults_Renderer::render( $data, $args + array( 'diagrams' => $diagrams, 'radio_courses' => $radio ) );
		assert_same( array(), IOFXMLResults_North::apply( $data, $diagrams, $radio ), "$event has the location and date to rotate" );
		$after = IOFXMLResults_Renderer::render( $data, $args + array( 'diagrams' => $diagrams, 'radio_courses' => $radio ) );
		assert_same( $overviews + $routes, substr_count( $before, 'data-north="true"' ), "$event unrotated true north arrows" );
		assert_same( $overviews + $routes, substr_count( $after, 'data-north="magnetic"' ), "$event magnetic arrows on every diagram" );
		assert_same( $overviews, substr_count( $before, '<span>True north up</span>' ), "$event no angle for true north" );
		assert_same( $overviews, preg_match_all( '/<span>Magnetic north up \(\d+\.\d°W\)<\/span>/', $after ), "$event west declination on every overview" );
		foreach ( $diagrams as $i => $diagram ) {
			$map = 'eno-score' === $event ? $data['classes'][ $i ]['course_map'] : ( $radio[ $i ]['map'] ?? null );
			if ( $map ) {
				assert_same( $diagram['declination'], $map['declination'], "$event category $i uses one rotation" );
			}
		}
		// Exclude only geometry and the orientation caption. All results and distances must agree.
		$tables = static function ( $html ) {
			return preg_replace( '/<svg\b.*?<\/svg>|True north up|Magnetic north up \(\d+\.\d°W\)/s', '', $html );
		};
		assert_true( $tables( $before ) === $tables( $after ), "$event results and route summaries are unchanged" );
		preg_match_all( '/<polyline\b[^>]*points="([^"]+)"/', $before, $lines );
		preg_match_all( '/<polyline\b[^>]*points="([^"]+)"/', $after, $rotated );
		assert_same( $routes, count( $rotated[1] ), "$event route count" );
		assert_same( array(), array_intersect( $lines[1], $rotated[1] ), "$event every runner path moves" );
	}
}

function check_north_fallbacks() {
	$pair = array( array( 'lat' => 35.0, 'lng' => 179.99 ), array( 'lat' => 35.0, 'lng' => -179.99 ) );
	list( $points, $location ) = IOFXMLResults_North::project( $pair );
	assert_true( abs( $location[1] ) > 179.99 && abs( $points[1]['x'] ) < 0.02, 'Use the local course center across the dateline' );
	foreach ( array( array(), array( $pair[0] ), array( $pair[0], $pair[0] ) ) as $fixes ) {
		list( , $center, $oriented ) = IOFXMLResults_North::project( $fixes );
		assert_same( false, $oriented, 'No orientation from absent or coincident positions' );
		assert_same( (bool) $fixes, null !== $center, 'One geographic point suffices for a declination estimate' );
	}
	$results = file_get_contents( __DIR__ . '/fixture-score-results.xml' );
	$courses = file_get_contents( __DIR__ . '/fixture-score-coursedata.xml' );
	$radio = array();
	$data = IOFXMLResults_Parser::parse_xml_strings( array( $results, $courses ) );
	$diagrams = IOFXMLResults_Course_Data::diagrams( $courses, $data, array() );
	// The caption alone rounds the angle. Check both signs and the zero boundary.
	foreach ( array( array( -9.32, '9.3°W' ), array( 12.96, '13.0°E' ), array( 14.3, '14.3°E' ), array( 0, '0.0°' ), array( -0.02, '0.0°' ) ) as list( $angle, $text ) ) {
		ob_start();
		IOFXMLResults_Course_Diagram::display( $diagrams[0] + array( 'declination' => $angle ) );
		assert_contains( '<span>Magnetic north up (' . $text . ')</span>', ob_get_clean(), "Inline caption for $angle" );
	}
	// Exercise the event, CourseData and no-date paths with the same post-expiration clock.
	list( $lat, $lng ) = $data['classes'][0]['course_location'];
	$last_angle = IOFXMLResults_WMM::declination( $lat, $lng, 2029 + 364 / 365 );
	foreach ( array( array( '2030-01-01', '' ), array( '', '2034-04-30' ), array( '', '' ) ) as list( $event, $course ) ) {
		$future = $data;
		$future['event_date'] = $event;
		$future['course_date'] = $course;
		$views = $diagrams;
		$issues = IOFXMLResults_North::apply( $future, $views, $radio, '2035-01-01' );
		assert_same( $last_angle, $views[0]['declination'] ?? null, 'Expired overview uses the final supported angle' );
		assert_same( $last_angle, $future['classes'][0]['course_map']['declination'] ?? null, 'Expired routes share the same angle' );
		assert_contains( '2029-12-31', $issues[0] ?? '', 'The editor reports the actual fallback date' );
		assert_true( false === strpos( $issues[0] ?? '', 'today' ), 'The notice never claims to use today after expiration' );
	}
	$past = $data;
	$views = $diagrams;
	assert_same( array(), IOFXMLResults_North::apply( $past, $views, $radio, '2035-01-01' ), 'A supported historical event keeps its own date' );
	assert_same( IOFXMLResults_WMM::declination( $lat, $lng, IOFXMLResults_WMM::year( $data['event_date'] ) ), $views[0]['declination'], 'Historical angle is unchanged' );
	$data['event_date'] = '2024-12-31';
	$issues = IOFXMLResults_North::apply( $data, $diagrams, $radio );
	assert_contains( '2025', $issues[0], 'Unsupported dates explain the model window' );
	assert_true( ! isset( $diagrams[0]['declination'] ) && ! isset( $data['classes'][0]['course_map']['declination'] ), 'Unsupported date retains true north throughout' );
	ob_start();
	IOFXMLResults_Course_Diagram::display( $diagrams[0] );
	assert_contains( '<span>True north up</span>', ob_get_clean(), 'Unsupported year has no numeric declination' );
	$data['event_date'] = '';
	$data['course_date'] = '2026-12-06';
	$diagrams[0]['image'] = 'course.png';
	assert_same( array(), IOFXMLResults_North::apply( $data, $diagrams, $radio ), 'CourseData date can supply the epoch' );
	assert_true( ! isset( $diagrams[0]['declination'] ) && isset( $data['classes'][0]['course_map']['declination'] ), 'Uploaded image stays untouched while its geographic runner routes rotate' );

	// A complete map grid is more useful than a geographic fragment. Only
	// the first two controls have usable positions, although three are needed.
	$xml = simplexml_load_string( '<RaceCourseData xmlns="http://www.orienteering.org/datastandard/3.0">
		<Control><Id>1</Id><Position lat="35" lng="-78"/><MapPosition x="1" y="2"/></Control>
		<Control><Id>2</Id><Position lat="35.01" lng="-78"/><MapPosition x="3" y="4"/></Control>
		<Control><Id>3</Id><MapPosition x="5" y="6"/></Control>
	</RaceCourseData>' );
	$nodes = IOFXMLResults_Course_Data::control_nodes( $xml );
	list( $grid, $where, $oriented ) = IOFXMLResults_Course_Data::coordinates( $nodes, array( 1, 2, 3 ) );
	assert_same( false, $oriented, 'A complete local grid has no implied geographic alignment' );
	assert_true( abs( $where[0] - 35.005 ) < 1e-8, 'Geographic positions still locate the course on a local grid' );
	assert_same( array( 1.0, 3.0, 5.0 ), array_column( $grid, 'x' ), 'All original grid controls survive partial GPS' );
	list( , $where ) = IOFXMLResults_Course_Data::coordinates( $nodes, array( 1, 2 ) );
	assert_true( abs( $where[0] - 35.005 ) < 1e-8, 'A fully located sibling course uses its own geographic positions' );

	// Keep only one fox location, with no start or finish GPS and no usable geographic route.
	$single = simplexml_load_string( $courses );
	foreach ( $single->RaceCourseData->Control as $control ) {
		if ( '56' !== (string) $control->Id ) {
			unset( $control->Position );
		}
	}
	$data = IOFXMLResults_Parser::parse_xml_strings( array( $results, $single->asXML() ) );
	$diagrams = array();
	$issues = IOFXMLResults_North::apply( $data, $diagrams, $radio );
	assert_contains( '9.3°W', $issues[0], 'A single matched control gives the course declination even without a route' );
	assert_same( null, $data['classes'][0]['course_map'], 'One location cannot invent a geographic route' );
	assert_same( array(), $diagrams, 'A single position cannot invent a course overview' );
	// A different category's valid controls cannot orient an otherwise unlocated course.
	$invalid = preg_replace( '/<Position [^>]+\/>/', '<Position lat="99" lng="0"/>', $courses );
	$invalid = str_replace( '<RaceCourseData>', '<RaceCourseData><Control><Id>XX</Id><Position lat="1" lng="1"/></Control><Control><Id>YY</Id><Position lat="2" lng="2"/></Control>', $invalid );
	$data = IOFXMLResults_Parser::parse_xml_strings( array( $results, $invalid ) );
	$diagrams = IOFXMLResults_Course_Data::diagrams( $invalid, $data, array() );
	$issues = IOFXMLResults_North::apply( $data, $diagrams, $radio );
	assert_contains( 'latitude and longitude', $issues[0], 'Insufficient location explains the required coordinates' );
	assert_same( null, $data['classes'][0]['course_map'], 'Invalid GPS cannot provide a route' );
	assert_same( 3, count( $data['classes'][0]['runners'] ), 'Standings survive absent map data' );
}
