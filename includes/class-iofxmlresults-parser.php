<?php
/**
 * IOF XML 3.0 ResultList parser.
 *
 * @package IOFXMLResults
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_Parser {

	// The cache includes calculated ranks as well as parsed source records.
	const DATA_FORMAT = 8;

	/**
	 * Parse an IOF XML 3.0 ResultList file from a local filesystem path.
	 *
	 * @param string $file_path Absolute path to XML file.
	 * @param array $course_orders Course order by zero-based ClassResult index. Use 'any' for competitor-selected order.
	 * @return array|WP_Error Structured event/class/runner/split data or WP_Error.
	 */
	public static function parse_file( $file_path, array $course_orders = array() ) {
		$xml_content = self::read_file( $file_path );
		return is_wp_error( $xml_content ) ? $xml_content : self::parse_xml_string( $xml_content, $course_orders );
	}

	/** Use the same snapshot for the content hash and the parser after an upload is corrected. */
	public static function read_file( $file_path ) {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return new WP_Error( 'iofxmlresults_file_not_found', __( 'XML file could not be read from disk.', 'iofxmlresults' ) );
		}

		$xml_content = file_get_contents( $file_path );
		if ( false === $xml_content || '' === trim( $xml_content ) ) {
			return new WP_Error( 'iofxmlresults_empty_file', __( 'XML file is empty.', 'iofxmlresults' ) );
		}

		return $xml_content;
	}

	/**
	 * Parse an IOF XML 3.0 ResultList XML string.
	 *
	 * @param string $xml_content Raw XML string.
	 * @param array $course_orders Course order by zero-based ClassResult index. Use 'any' for competitor-selected order.
	 * @return array|WP_Error
	 */
	public static function parse_xml_string( $xml_content, array $course_orders = array() ) {
		$prev_use_errors = libxml_use_internal_errors( true );
		$xml             = simplexml_load_string( $xml_content, 'SimpleXMLElement', LIBXML_NOCDATA );

		if ( false === $xml ) {
			$errors = libxml_get_errors();
			libxml_clear_errors();
			libxml_use_internal_errors( $prev_use_errors );
			$msg = ! empty( $errors ) ? trim( $errors[0]->message ) : __( 'Invalid XML.', 'iofxmlresults' );
			return new WP_Error( 'iofxmlresults_invalid_xml', $msg );
		}

		libxml_use_internal_errors( $prev_use_errors );

		$root_name = $xml->getName();
		if ( 'ResultList' !== $root_name ) {
			return new WP_Error(
				'iofxmlresults_unsupported_root',
				sprintf(
					/* translators: %s: XML root element name */
					__( 'Expected IOF XML 3.0 ResultList root element, found <%s>.', 'iofxmlresults' ),
					$root_name
				)
			);
		}

		$event_name = isset( $xml->Event->Name ) ? trim( (string) $xml->Event->Name ) : __( 'Event', 'iofxmlresults' );
		$event_date = isset( $xml->Event->StartTime->Date ) ? trim( (string) $xml->Event->StartTime->Date ) : '';

		// Use the scheduled event start for pairing, independently of individual runner starts.
		$event_time = trim( (string) ( $xml->Event->StartTime->Time ?? '' ) );
		$event_start = isset( $xml->Event->Name ) && '' !== $event_name && '' !== $event_date && '' !== $event_time
			? $event_date . 'T' . $event_time : '';
		$classes = array();

		foreach ( $xml->ClassResult as $class_result ) {
			// Class names can repeat. A score or an exporter name does not establish course order.
			$any_order = 'any' === ( $course_orders[ count( $classes ) ] ?? $course_orders['*'] ?? 'fixed' );
			$classes[] = self::parse_class_result( $class_result, $any_order );
		}

		return array(
			'data_format' => self::DATA_FORMAT,
			'creator'     => trim( (string) $xml['creator'] ),
			'event_name'  => $event_name,
			'event_id'    => trim( (string) $xml->Event->Id ),
			'event_time'  => $event_time,
			'event_date'  => $event_date,
			'event_start' => $event_start,
			'classes'     => $classes,
		);
	}

	/**
	 * Parse a single ClassResult node and compute split rankings & ideal times.
	 *
	 * @param SimpleXMLElement $class_result ClassResult XML element.
	 * @param bool $any_order Whether competitors choose their own visit order.
	 * @return array
	 */
	private static function parse_class_result( $class_result, $any_order ) {
		$class_name = isset( $class_result->Class->Name ) ? trim( (string) $class_result->Class->Name ) : '';
		if ( '' === $class_name && isset( $class_result->Course->Name ) ) {
			$class_name = trim( (string) $class_result->Course->Name );
		}

		$length_meters       = isset( $class_result->Course->Length ) ? (int) $class_result->Course->Length : 0;
		$number_of_controls  = isset( $class_result->Course->NumberOfControls ) ? (int) $class_result->Course->NumberOfControls : 0;
		$control_codes       = array();
		$runners             = array();

		foreach ( $class_result->PersonResult as $person_result ) {
			$given  = isset( $person_result->Person->Name->Given ) ? trim( (string) $person_result->Person->Name->Given ) : '';
			$family = isset( $person_result->Person->Name->Family ) ? trim( (string) $person_result->Person->Name->Family ) : '';
			$name   = trim( $given . ' ' . $family );

			$club = '';
			if ( isset( $person_result->Organisation->ShortName ) && '' !== trim( (string) $person_result->Organisation->ShortName ) ) {
				$club = trim( (string) $person_result->Organisation->ShortName );
			} elseif ( isset( $person_result->Organisation->Name ) ) {
				$club = trim( (string) $person_result->Organisation->Name );
			}

			$res        = $person_result->Result;
			$status     = isset( $res->Status ) ? trim( (string) $res->Status ) : 'OK';
			$position   = isset( $res->Position ) && '' !== trim( (string) $res->Position ) ? (int) $res->Position : null;
			$time_sec   = self::read_seconds( $res->Time );
			$behind_sec = self::read_seconds( $res->TimeBehind );
			$card       = isset( $res->ControlCard ) ? trim( (string) $res->ControlCard ) : '';

			$start_ts  = isset( $res->StartTime ) ? strtotime( (string) $res->StartTime ) : false;
			$finish_ts = isset( $res->FinishTime ) ? strtotime( (string) $res->FinishTime ) : false;

			$elapsed_sec = null === $time_sec ? null : (int) $time_sec;
			if ( null === $elapsed_sec && false !== $start_ts && false !== $finish_ts && $finish_ts >= $start_ts ) {
				$elapsed_sec = $finish_ts - $start_ts;
			}
			// Live and retired runners can have a published elapsed time without finishing.
			// Fixed-order tables also show classified runtimes for MP, DSQ and unofficial
			// runners. Their finish leg still requires the final prescribed visit.
			$finished = false !== $finish_ts || in_array( $status, array( 'OK', 'Finished', 'OverTime' ), true );
			$fixed_result_time = ! $any_order && in_array( $status, array( 'MissingPunch', 'Disqualified', 'NotCompeting' ), true );
			$finish_cum = null;
			if ( $finished || $fixed_result_time ) {
				$finish_cum = $any_order ? ( $time_sec ?? $elapsed_sec ) : $elapsed_sec;
			}

			// Score types are exporter-defined and may repeat. Preserve their text
			// so a published net score, including zero, survives a cache round trip.
			$scores = array();
			foreach ( $res->Score as $score ) {
				$scores[] = array(
					'type'  => isset( $score['type'] ) ? (string) $score['type'] : null,
					'value' => trim( (string) $score ),
				);
			}

			$splits            = array();
			$regular_codes     = array();
			$legs              = array();
			$additional_splits = array();

			foreach ( $res->SplitTime as $split ) {
				$split_index = count( $splits );
				$record      = array(
					'code'     => trim( (string) $split->ControlCode ),
					'status'   => isset( $split['status'] ) ? (string) $split['status'] : 'OK',
					'time_sec' => self::read_seconds( $split->Time ),
				);
				$splits[] = $record;
				if ( 'Additional' === $record['status'] ) {
					$additional_splits[] = array(
						'code' => $record['code'],
						'time' => null === $record['time_sec'] ? null : (int) $record['time_sec'],
					);
				} else {
					$regular_codes[] = $record['code'];
					$legs[]          = array( 'split_index' => $split_index );
				}
			}

			// A DNF can supply only the beginning of the course. Append headings
			// when a longer sequence confirms every existing column. If the export
			// declares a control count, wait for a sequence of exactly that length.
			$visit_count = count( $regular_codes );
			if ( ! $any_order && $visit_count > count( $control_codes ) ) {
				$usable_length = empty( $control_codes ) || 0 === $number_of_controls || $visit_count === $number_of_controls;
				if ( $usable_length && array_slice( $regular_codes, 0, count( $control_codes ) ) === $control_codes ) {
					$control_codes = $regular_codes;
				}
			}

			$runners[] = array(
				'name'              => $name,
				'club'              => $club,
				'status'            => $status,
				'position'          => $position,
				'time_sec'          => $time_sec,
				'elapsed_sec'       => $elapsed_sec,
				'behind_sec'        => $behind_sec,
				'card'              => $card,
				'bib'               => trim( (string) $res->BibNumber ),
				'scores'            => $scores,
				'splits'            => $splits,
				'punch_order'       => self::punch_order( $splits ),
				'legs'              => $legs,
				'finish_cum'        => $finish_cum,
				'finish_leg'        => null,
				'additional_splits' => $additional_splits,
			);
		}

		$controls = array();
		foreach ( $control_codes as $idx => $code ) {
			$controls[] = array( 'num' => $idx + 1, 'code' => $code );
		}
		if ( 0 === $number_of_controls && ! empty( $controls ) ) {
			$number_of_controls = count( $controls );
		}

		$class = array(
			'name'               => $class_name,
			'class_id'           => trim( (string) $class_result->Class->Id ),
			'course_order'       => $any_order ? 'any' : 'fixed',
			'length_meters'      => $length_meters,
			'number_of_controls' => $number_of_controls,
			'controls'           => $controls,
			'runners'            => $runners,
			'ideal_legs'         => array(),
			'ideal_finish_leg'   => null,
			'ideal_total'        => null,
		);
		$class += self::diagram_course_reference( $class_result );
		if ( $any_order ) {
			self::rank_directed_legs( $class['runners'] );
		} else {
			self::rank_fixed_course( $class );
		}
		return $class;
	}

	/** Results can override the class course per runner or race. Only one consistent reference can identify a class diagram. */
	private static function diagram_course_reference( $class_result ) {
		$course = $class_result->Course;
		$reference = array(
			'course_id' => trim( (string) $course->Id ), 'course_name' => trim( (string) $course->Name ),
			'course_family' => trim( (string) $course->CourseFamily ), 'race_number' => (string) ( $course['raceNumber'] ?? '' ),
		);
		$count = count( $course );
		foreach ( $class_result->PersonResult as $person ) {
			foreach ( $person->Result as $result ) {
				$individual = $result->Course;
				$fields = array( 'course_id' => (string) $individual->Id, 'course_name' => (string) $individual->Name,
					'course_family' => (string) $individual->CourseFamily, 'race_number' => (string) ( $result['raceNumber'] ?? '' ) );
				foreach ( $fields as $key => $value ) {
					$value = trim( $value );
					if ( '' !== $value ) {
						if ( '' !== $reference[ $key ] && $reference[ $key ] !== $value ) {
							$count = 2;
							break 3;
						}
						$reference[ $key ] = $value;
					}
				}
			}
		}
		$reference['course_count'] = $count;
		return $reference;
	}

	/** Compare prescribed visit slots, including separate appearances of the same code. */
	private static function rank_fixed_course( array &$class ) {
		$runners  = &$class['runners'];
		$controls = $class['controls'];
		$num_ctrl = count( $controls );
		if ( 0 === $num_ctrl ) {
			// A standings-only export supplies no last control for a finish-leg comparison.
			return;
		}
		// After an omitted or conflicting visit the remaining columns cannot be
		// aligned safely, especially on loops. An explicit Missing still owns its slot.
		foreach ( $runners as &$runner ) {
			$matches   = true;
			$prev_time = 0;
			foreach ( $runner['legs'] as $i => &$leg ) {
				$split   = $runner['splits'][ $leg['split_index'] ];
				$matches = $matches && '' !== $split['code'] && $split['code'] === ( $controls[ $i ]['code'] ?? null );
				$time    = $split['time_sec'];
				// Preserve the precision of the legacy table. Missing and untimed
				// visits break the leg on either side, but keep their column.
				$cum = $matches && 'OK' === $split['status'] && null !== $time && $time >= 0 ? (int) $time : null;
				$leg['cum'] = $cum;
				$leg['leg'] = null !== $cum && null !== $prev_time && $cum >= $prev_time ? $cum - $prev_time : null;
				$prev_time  = $cum;
			}
			unset( $leg );
			$finish = $runner['finish_cum'];
			if ( $matches && count( $runner['legs'] ) === $class['number_of_controls']
				&& null !== $prev_time && null !== $finish && $finish >= $prev_time ) {
				$runner['finish_leg'] = $finish - $prev_time;
			}
		}
		unset( $runner );

		$ideal_legs     = array();
		$ideal_total    = 0;
		$ideal_complete = $num_ctrl === $class['number_of_controls'];

		for ( $c = 0; $c < $num_ctrl; $c++ ) {
			self::rank_split_column( $runners, $c, 'cum' );
			$best_leg = self::rank_split_column( $runners, $c, 'leg' );
			$ideal_legs[ $c ] = $best_leg;
			if ( null !== $best_leg ) {
				$ideal_total += $best_leg;
			} else {
				$ideal_complete = false;
			}
		}

		// Rank Finish cumulative (only OK runners get Finish cum rank & behind) and Finish leg.
		self::rank_finish_column( $runners, 'finish_cum', true );
		$best_finish_leg = self::rank_finish_column( $runners, 'finish_leg', false );
		if ( null !== $best_finish_leg ) {
			$ideal_total += $best_finish_leg;
		} else {
			$ideal_complete = false;
		}

		$class['ideal_legs']       = $ideal_legs;
		$class['ideal_finish_leg'] = $best_finish_leg;
		$class['ideal_total']      = $ideal_complete ? $ideal_total : null;
	}

	/** Rank observed legs within this class, independently of each runner's visit numbers. */
	private static function rank_directed_legs( array &$runners ) {
		$groups = array();
		foreach ( $runners as $runner_index => &$runner ) {
			$runner['directed_legs'] = array();
			$order  = $runner['punch_order'];
			$finish = $runner['finish_cum'];
			if ( null !== $finish && 'DidNotStart' !== $runner['status'] ) {
				$order[] = null;
			}

			// Null is a synthetic start on the left and finish on the right.
			// A literal control named "Start" or "Finish" remains a distinct endpoint.
			$from           = null;
			$from_code      = null;
			$from_time      = 0;
			$from_confirmed = true;
			foreach ( $order as $leg_index => $to ) {
				$split   = null === $to ? null : $runner['splits'][ $to ];
				$to_code = $split['code'] ?? null;
				$to_time = null === $to ? $finish : $split['time_sec'];
				$seconds = self::leg_seconds( $from_time, $to_time );
				$runner['directed_legs'][] = array(
					'from_split' => $from,
					'to_split'   => $to,
					'seconds'    => $seconds,
					'rank'       => null,
				);
				// XML sequence breaks timestamp ties for display. Either tied control
				// could actually be first, so neither identifies a comparable endpoint.
				$next       = $order[ $leg_index + 1 ] ?? null;
				$tied       = null !== $to && null !== $to_time && (
					( null !== $from && $from_time === $to_time ) ||
					( null !== $next && $runner['splits'][ $next ]['time_sec'] === $to_time )
				);
				// An Additional may be rankable, duplicate, or invalid in the radio
				// export. Its known location can still start the next valid leg.
				$known      = '' !== $to_code && ! $tied;
				$rankable   = null === $to || 'OK' === $split['status'];
				// A bare result time, or two visits to one code, does not identify a course leg.
				if ( $seconds > 0 && $from_confirmed && $known && $rankable && $from_code !== $to_code ) {
					$key = serialize( array( $from_code, $to_code ) );
					$groups[ $key ][] = array( $runner_index, $leg_index, $seconds );
				}
				$from           = $to;
				$from_code      = $to_code;
				$from_time      = $to_time;
				$from_confirmed = $known && ( $rankable || 'Additional' === $split['status'] );
			}
		}
		unset( $runner );

		foreach ( $groups as $entries ) {
			foreach ( self::places( array_column( $entries, 2 ) ) as $index => $rank ) {
				list( $runner_index, $leg_index ) = $entries[ $index ];
				$runners[ $runner_index ]['directed_legs'][ $leg_index ]['rank'] = $rank;
			}
		}
	}

	/** Preserve decimal ties to nanosecond precision across different start times. */
	private static function leg_seconds( $from, $to ) {
		if ( null === $from || null === $to || $from < 0 || $to < $from ) {
			return null;
		}
		$seconds = $to - $from;
		return is_float( $seconds ) ? self::normalize_seconds( round( $seconds, 9 ) ) : $seconds;
	}

	/** Competition ranking keeps equal times together and skips occupied places (1, 1, 3). */
	private static function places( array $times ) {
		asort( $times, SORT_NUMERIC );
		$previous = null;
		$position = 0;
		$place    = 0;
		foreach ( $times as $index => $time ) {
			++$position;
			// Integral and fractional XML representations of the same duration tie.
			if ( null === $previous || $previous != $time ) {
				$place    = $position;
				$previous = $time;
			}
			yield $index => $place;
		}
	}

	/** IOF elapsed times can contain fractional seconds. An absent time is distinct from zero. */
	private static function read_seconds( $element ) {
		$text = trim( (string) $element );
		if ( ! is_numeric( $text ) || ! is_finite( (float) $text ) ) {
			return null;
		}
		return self::normalize_seconds( $text + 0 );
	}

	/** The JSON cache encodes integral floats as integers. Match it on fresh reads. */
	private static function normalize_seconds( $seconds ) {
		if ( is_float( $seconds ) && (float) (int) $seconds === $seconds ) {
			return (int) $seconds;
		}
		return $seconds;
	}

	/** Return indexes into the source records, keeping repeated visits distinct. */
	private static function punch_order( array $splits ) {
		$order = array();
		$timed = array();
		foreach ( $splits as $index => $split ) {
			if ( 'Missing' === $split['status'] ) {
				continue;
			}
			if ( null !== $split['time_sec'] ) {
				$timed[ count( $order ) ] = $index;
			}
			$order[] = $index;
		}

		// Some exporters append additional punches after the course visits. Only
		// timed observations can be placed chronologically. Leave untimed punches
		// in their source-relative slots and resolve equal times by XML position.
		$slots = array_keys( $timed );
		usort( $timed, static function ( $a, $b ) use ( $splits ) {
			$comparison = $splits[ $a ]['time_sec'] <=> $splits[ $b ]['time_sec'];
			return 0 !== $comparison ? $comparison : $a <=> $b;
		} );
		foreach ( $slots as $i => $slot ) {
			$order[ $slot ] = $timed[ $i ];
		}
		return $order;
	}

	/**
	 * Rank a control column (cumulative or leg) across runners.
	 *
	 * @param array  $runners Runners array passed by reference.
	 * @param int    $ctrl_idx Control index.
	 * @param string $type 'cum' or 'leg'.
	 * @return int|null Best time in seconds, or null if none.
	 */
	private static function rank_split_column( array &$runners, $ctrl_idx, $type ) {
		$values = array();
		foreach ( $runners as $r_idx => $runner ) {
			if ( isset( $runner['legs'][ $ctrl_idx ][ $type ] ) && null !== $runner['legs'][ $ctrl_idx ][ $type ] ) {
				$values[ $r_idx ] = $runner['legs'][ $ctrl_idx ][ $type ];
			}
		}

		if ( empty( $values ) ) {
			return null;
		}

		$best_time = min( $values );
		foreach ( self::places( $values ) as $r_idx => $rank ) {
			$val = $values[ $r_idx ];
			$runners[ $r_idx ]['legs'][ $ctrl_idx ][ $type . '_rank' ]   = $rank;
			$runners[ $r_idx ]['legs'][ $ctrl_idx ][ $type . '_behind' ] = $val - $best_time;
		}

		return $best_time;
	}

	/**
	 * Rank the Finish column (cumulative or leg) across runners.
	 *
	 * @param array  $runners Runners array passed by reference.
	 * @param string $field 'finish_cum' or 'finish_leg'.
	 * @param bool   $ok_only Whether only OK runners should be ranked.
	 * @return int|null Best time in seconds, or null if none.
	 */
	private static function rank_finish_column( array &$runners, $field, $ok_only ) {
		$values = array();
		foreach ( $runners as $r_idx => $runner ) {
			if ( $ok_only && 'OK' !== $runner['status'] ) {
				continue;
			}
			if ( isset( $runner[ $field ] ) && null !== $runner[ $field ] ) {
				$values[ $r_idx ] = $runner[ $field ];
			}
		}

		if ( empty( $values ) ) {
			return null;
		}

		$best_time = min( $values );
		foreach ( self::places( $values ) as $r_idx => $rank ) {
			$val = $values[ $r_idx ];
			$runners[ $r_idx ][ $field . '_rank' ]   = $rank;
			$runners[ $r_idx ][ $field . '_behind' ] = $val - $best_time;
		}

		return $best_time;
	}
}
