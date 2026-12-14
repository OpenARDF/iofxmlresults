<?php
/** Synthetic mixed event. No participant records from the club are needed. */
function check_course_pairing() {
	$results = file_get_contents( __DIR__ . '/fixtures/mixed-radio.xml' );
	$courses = file_get_contents( __DIR__ . '/fixtures/mixed-courses.xml' );
	$plain = IOFXMLResults_Parser::parse_xml_string( $results );
	$pair = static function ( $xml ) use ( $results ) {
		return IOFXMLResults_Parser::parse_xml_strings( array( $xml, $results ) );
	};
	$wrong = $pair( str_replace( 'Club Radio-O and Foot-O', 'Other club', $courses ) );
	assert_same( $plain['classes'], $wrong['classes'], 'A different event cannot supply split alignment or route points' );
	assert_contains( 'Other club', $wrong['course_error'] ?? '', 'The editor diagnostic names the rejected event' );
	$data = $pair( $courses );
	assert_same( $data, IOFXMLResults_Parser::parse_xml_strings( array( $results, $courses ) ), 'Pairing works in either file order' );
	assert_same( $plain['classes'][1], $data['classes'][1], 'A conflicting fixed course cannot erase the finish leg' );
	assert_same( $plain['classes'][2], $data['classes'][2], 'No mapping by partial punch overlap when a course is absent' );
	assert_contains( '99', $data['course_issues'][1] ?? '', 'The editor sees the recorded control code' );
	assert_contains( '180', $data['course_issues'][1] ?? '', 'The editor sees the course control code' );
	assert_contains( 'Radio Sprint', $data['course_issues'][2] ?? '', 'The missing course is named' );
	assert_true( ! empty( $data['classes'][0]['course_map'] ), 'The valid sibling still supplies a map' );
	$maps = IOFXMLResults_Course_Data::diagrams( $courses, $data, array() );
	assert_same( array( 0 ), array_keys( $maps ), 'Only compatible classes receive diagrams' );
	assert_same( 'radio', $maps[0]['type'] ?? null, 'An explicit band and any-order results outweigh per-control points' );
	assert_same( $maps, IOFXMLResults_Course_Data::diagrams( $courses, $plain, array() ), 'Diagram-only attachments share all class checks' );
	$radio = IOFXMLResults_Course_Data::radio_courses( $courses, $data, true );
	assert_same( $radio, IOFXMLResults_Course_Data::radio_courses( $courses, $plain, true ), 'Standalone routes cannot bypass the pairing checks' );
	assert_same( array( 0 ), array_keys( $radio ), 'Only compatible classes supply radio route data' );
	assert_same( 'radio', IOFXMLResults_Radio::class_format( 'radio', null, $radio[0], $data['classes'][0] ), 'A radio class with points stays radio' );
	$free = $pair( str_replace( '<Control>99</Control>', '<Control>180</Control>', $courses ) );
	assert_contains( '180', $free['course_issues'][0] ?? '', 'Conflicting any-order course reports unobserved code' );
	assert_same( $plain['classes'][0], $free['classes'][0], 'Incompatible free-order course cannot supply a partial map' );
	$good = $pair( str_replace( '<Control>180</Control>', '<Control>99</Control>', $courses ) );
	assert_same( 1200, $good['classes'][1]['length_meters'], 'A compatible fixed course still supplies its length' );
	assert_same( 10, $good['classes'][1]['runners'][0]['finish_leg'], 'The final visit still times the finish' );
	$extra = str_replace( '<SplitTime><ControlCode>99</ControlCode><Time>140', '<SplitTime><ControlCode>49</ControlCode><Time>80</Time></SplitTime><SplitTime><ControlCode>99</ControlCode><Time>140', $results );
	$changed = str_replace( '<NumberOfControls>2', '<NumberOfControls>3', $extra );
	$with_extra = IOFXMLResults_Parser::parse_xml_strings( array( $changed, str_replace( '<Control>180</Control>', '<Control>99</Control>', $courses ) ) );
	assert_contains( '49', $with_extra['course_issues'][1] ?? '', 'Extra recorded visit and conflicting declared length trigger fallback' );
	$reversed = $pair( str_replace( array( '<Control>41</Control>', '<Control>180</Control>' ), array( '<Control>99</Control>', '<Control>41</Control>' ), $courses ) );
	assert_same( $plain['classes'][1], $reversed['classes'][1], 'Reversed fixed-course controls cannot shift results' );
	$wrong_day = IOFXMLResults_Parser::parse_xml_strings( array(
		str_replace( '</Event>', '<StartTime><Date>2026-12-12</Date></StartTime></Event>', $results ),
		str_replace( '</Event>', '<StartTime><Date>2026-12-11</Date></StartTime></Event>', $courses ),
	) );
	assert_same( $plain['classes'], $wrong_day['classes'], 'Same name with different dates rejects all course data' );
}
