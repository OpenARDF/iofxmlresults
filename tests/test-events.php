<?php
/** Full event pairs complement the small, single-fault examples in test-course-pairing.php. */
function check_event_pairs() {
	// Each category specifies its expected discipline and number of competitors.
	$events = array(
		'eno-2m' => array( 'classic', 39, array(
			'Long' => array( 'classic', 2 ), 'Medium' => array( 'classic', 4 ), 'Short' => array( 'classic', 2 ),
		) ),
		'eno-score' => array( 'auto', 973, array(
			'Score-2Hr+Knight' => array( 'score', 21 ), 'Score-4+Knight' => array( 'score', 19 ),
		) ),
		'gray-owl' => array( 'radio', 185, array(
			'80m 3' => array( 'radio', 1 ), '80m 4' => array( 'radio', 2 ), '80m 5' => array( 'radio', 1 ),
			'Blue' => array( 'fixed', 2 ), 'Brown' => array( 'fixed', 1 ), 'Green' => array( 'fixed', 3 ),
			'Red' => array( 'fixed', 4 ), 'Tan' => array( 'fixed', 1 ), 'Radio Sprint' => array( 'sprint', 4 ),
		) ),
	);
	foreach ( $events as $event => list( $mode, $punches, $categories ) ) {
		$path = __DIR__ . '/fixtures/events/' . $event;
		$results = file_get_contents( $path . '-results.xml' );
		$courses = file_get_contents( $path . '-courses.xml' );
		$xml = simplexml_load_string( $results );
		$data = IOFXMLResults_Parser::parse_xml_strings( array( $results, $courses ) );
		assert_same( '', $data['course_error'], "$event accepts the corrected event name" );
		assert_same( array(), $data['course_issues'], "$event matches every course" );
		assert_same( array_keys( $categories ), array_column( $data['classes'], 'name' ), "$event categories in results order" );
		$maps = IOFXMLResults_Course_Data::diagrams( $courses, $data, array() );
		assert_same( range( 0, count( $categories ) - 1 ), array_keys( $maps ), "$event has a diagram for every category" );
		$radio = IOFXMLResults_Course_Data::radio_courses( $courses, $data, true );
		$si_droid = 'SI-Droid Event 1.17.1' === $data['creator'];
		$count = 0;
		$points = array();
		foreach ( $data['classes'] as $i => $class ) {
			$name = $class['name'];
			$course = $radio[ $i ] ?? array();
			$format = IOFXMLResults_Radio::class_format( $mode, null, $course, $class );
			$discipline = $format ?: ( $class['is_score'] ? 'score' : 'fixed' );
			assert_same( $categories[ $name ][0], $discipline, "$event $name discipline" );
			assert_same( 'fixed' === $discipline ? 'fixed' : 'any', $class['course_order'], "$event $name order" );
			$runners = $class['runners'];
			if ( $format ) {
				$runners = IOFXMLResults_Radio::build( $name, $format, $course, $runners, null, $si_droid )['runners'];
			}
			assert_same( $categories[ $name ][1], count( $runners ), "$event $name field size" );
			foreach ( $runners as $j => $runner ) {
				$source = $xml->ClassResult[ $i ]->PersonResult[ $j ];
				check_event_runner( $source, $runner, $class, $discipline );
				$count += count( $runner['splits'] );
				if ( 'fixed' !== $discipline ) {
					$points[] = $runner['points'];
				}
			}
		}
		assert_same( $punches, $count, "$event complete punch count including extras" );
		if ( 'eno-2m' === $event ) {
			assert_same( array( 5, 5, 4, 4, 4, 3, 2, 1 ), $points, 'Eno fox totals exclude stray punches and the beacon' );
		} elseif ( 'eno-score' === $event ) {
			assert_same( 4750 - 226, array_sum( $points ), 'Score-O net total across both courses' );
		} else {
			assert_same( array( 3, 4, 4, 5, 10, 10, 10, 10 ), $points, 'Gray Owl fox totals, including all four Sprint finishes' );
		}
		if ( 'eno-2m' !== $event ) {
			check_event_name_errors( $event, $results, $courses );
		}
	}
}

/** Read the exporter records directly, independently of the plugin's split and scoring logic. */
function check_event_runner( $source, $runner, $class, $discipline ) {
	$name = $source->Person->Name->Given . ' ' . $source->Person->Name->Family;
	$result = $source->Result;
	$time = (int) $result->Time;
	assert_same( array( $name, (int) $result->Position, (string) $result->Status, $time ),
		array( $runner['name'], $runner['position'], $runner['status'], $runner['time_sec'] ), "$name standing" );

	$labels = array( 221 => 'Fox-1', 222 => 'Fox-2', 223 => 'Fox-3', 224 => 'Fox-4', 225 => 'Fox-5', 136 => 'Beacon' );
	$records = array();
	$visits = array();
	$times = array();
	foreach ( $result->SplitTime as $split ) {
		$code = (string) $split->ControlCode;
		$status = (string) $split['status'] ?: 'OK';
		$records[] = array( $code, $status, (int) $split->Time );
		if ( 'Additional' === $status ) {
			continue;
		}
		// 67 and 76 are unmarked extras in the 2m event but legitimate Eno Score-O controls.
		if ( 'classic' === $discipline ) {
			if ( in_array( $code, array( '67', '76' ), true ) ) {
				continue;
			}
			$code = $labels[ $code ];
		}
		$visits[] = $code;
		$times[] = (int) $split->Time;
	}
	$actual = array_map( static function ( $split ) {
		return array( $split['code'], $split['status'], $split['time_sec'] );
	}, $runner['splits'] );
	assert_same( $records, $actual, "$name every punch, status and cumulative time in source order" );
	if ( 'fixed' === $discipline ) {
		assert_same( $visits, array_column( $class['controls'], 'code' ), "$name prescribed order including repeated controls" );
		assert_same( $times, array_column( $runner['legs'], 'cum' ), "$name fixed split alignment" );
		assert_same( $time - end( $times ), $runner['finish_leg'], "$name finish from the last regular punch" );
		return;
	}
	assert_same( array_merge( array( 'Start' ), $visits, array( 'Finish' ) ),
		array_column( $runner['route_points'], 'code' ), "$name complete route without extra punches" );
	if ( 'classic' === $discipline ) {
		$extras = array_filter( $runner['score_legs'], static function ( $leg ) {
			return $leg['extra'];
		} );
		$expected = array_intersect( array_column( $records, 0 ), array( '67', '76' ) );
		assert_same( array_values( $expected ), array_column( $extras, 'to' ), "$name extras remain in splits" );
		return;
	}
	// SI-Droid exports gross and deduction separately, including an exact zero net.
	$scores = array();
	foreach ( $result->Score as $score ) {
		$scores[ (string) $score['type'] ] = (int) $score;
	}
	assert_same( $scores['Score'] - $scores['Penalty'], $runner['points'], "$name official net" );
	if ( 'score' === $discipline ) {
		assert_same( array( $scores['Score'], $scores['Penalty'] ), array( $runner['score'], $runner['penalty'] ), "$name gross and penalty" );
	}
	// Difference consecutive source times. In particular, keep the one-minute
	// Score-O legs exactly as recorded, even at the 900-series controls.
	$times[] = $time;
	$legs = array();
	$previous = 0;
	foreach ( $times as $total ) {
		// Score Runner 18 has punches after the official finish. Preserve
		// both timestamps, but an impossible negative leg has no duration.
		$legs[] = $total < $previous ? null : $total - $previous;
		$previous = $total;
	}
	assert_same( $legs, array_column( $runner['score_legs'], 'leg' ), "$name individual leg times" );
	assert_same( $times, array_column( $runner['score_legs'], 'cum' ), "$name timed visits through Finish" );
}

/** Reproduce the original exports in memory so no duplicate or unredacted XML is needed. */
function check_event_name_errors( $event, $results, $courses ) {
	if ( 'gray-owl' === $event ) {
		$names = str_replace( 'Radio Sprint', 'Sprint Controls', $courses );
		$wrong = str_replace( 'Gray Owl Radio-O and Orienteering 26-12-12', 'Gray Owl 26-12-12', $names );
		$index = 8;
	} else {
		$names = str_replace( array( 'Score-2Hr+Knight', 'Score-4+Knight' ), array( 'Score-2Hr', 'Score-4Hr' ), $courses );
		$wrong = str_replace( 'Eno Score-O', 'Eno River December 2026', $names );
		$index = 1;
	}
	$plain = IOFXMLResults_Parser::parse_xml_string( $results );
	$rejected = IOFXMLResults_Parser::parse_xml_strings( array( $results, $wrong ) );
	assert_contains( 'does not match', $rejected['course_error'], "$event wrong event produces a diagnostic" );
	assert_same( $plain['classes'], $rejected['classes'], "$event wrong event preserves results without maps" );
	assert_true( is_wp_error( IOFXMLResults_Course_Data::diagrams( $wrong, $rejected, array() ) ), "$event rejected courses cannot supply diagrams" );

	// After the event name alone is repaired, Score-2Hr is a recognized alias.
	$partial = IOFXMLResults_Parser::parse_xml_strings( array( $results, $names ) );
	assert_same( array( $index ), array_keys( $partial['course_issues'] ), "$event only the unmatched course is flagged" );
	assert_contains( $plain['classes'][ $index ]['name'], $partial['course_issues'][ $index ], "$event diagnostic names the affected category" );
	assert_same( $plain['classes'][ $index ], $partial['classes'][ $index ], "$event unmatched category keeps its original splits" );
	$maps = IOFXMLResults_Course_Data::diagrams( $names, $partial, array() );
	assert_same( range( 0, $index - 1 ), array_keys( $maps ), "$event valid siblings keep their diagrams" );
}
