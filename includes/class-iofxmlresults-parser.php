<?php
/**
 * IOF XML 3.0 ResultList and CourseData parser.
 *
 * @package IOFXMLResults
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_Parser {

	/**
	 * Required IOF XML 3.0 namespace URI.
	 */
	const IOF_XMLNS = 'http://www.orienteering.org/datastandard/3.0';

	/**
	 * Parse a single IOF XML 3.0 ResultList file from a local filesystem path.
	 *
	 * @param string $file_path Absolute path to XML file.
	 * @return array|WP_Error Structured event/class/runner/split data or WP_Error.
	 */
	public static function parse_file( $file_path ) {
		return self::parse_files( array( $file_path ) );
	}

	/**
	 * Parse one or more IOF XML 3.0 files (ResultList and optional CourseData) in any order.
	 *
	 * Results are only computed when a ResultList XML file is present.
	 *
	 * @param array $file_paths List of local filesystem paths.
	 * @return array|WP_Error Structured event/class/runner/split data or WP_Error.
	 */
	public static function parse_files( array $file_paths ) {
		$xml_strings = array();

		foreach ( $file_paths as $file_path ) {
			$file_path = trim( (string) $file_path );
			if ( '' === $file_path ) {
				continue;
			}
			if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
				return new WP_Error( 'iofxmlresults_file_not_found', __( 'XML file could not be read from disk.', 'iofxmlresults' ) );
			}
			$content = file_get_contents( $file_path );
			if ( false === $content || '' === trim( $content ) ) {
				return new WP_Error( 'iofxmlresults_empty_file', __( 'XML file is empty.', 'iofxmlresults' ) );
			}
			$xml_strings[] = $content;
		}

		return self::parse_xml_strings( $xml_strings );
	}

	/**
	 * Parse a single IOF XML 3.0 ResultList XML string.
	 *
	 * @param string $xml_content Raw XML string.
	 * @return array|WP_Error
	 */
	public static function parse_xml_string( $xml_content ) {
		return self::parse_xml_strings( array( $xml_content ) );
	}

	/**
	 * Parse one or more IOF XML 3.0 XML strings (ResultList and optional CourseData) in any order.
	 *
	 * @param array $xml_strings List of raw XML strings.
	 * @return array|WP_Error
	 */
	public static function parse_xml_strings( array $xml_strings ) {
		$result_list_xml = null;
		$course_data_xml = null;

		foreach ( $xml_strings as $xml_content ) {
			$xml = self::load_and_validate_xml( $xml_content );
			if ( is_wp_error( $xml ) ) {
				return $xml;
			}

			$root_name = $xml->getName();
			if ( 'ResultList' === $root_name ) {
				$result_list_xml = $xml;
			} elseif ( 'CourseData' === $root_name ) {
				$course_data_xml = $xml;
			} else {
				return new WP_Error(
					'iofxmlresults_unsupported_root',
					sprintf(
						/* translators: %s: XML root element name */
						__( 'Expected IOF XML 3.0 ResultList or CourseData root element, found <%s>.', 'iofxmlresults' ),
						$root_name
					)
				);
			}
		}

		if ( null === $result_list_xml ) {
			return new WP_Error(
				'iofxmlresults_missing_result_list',
				__( 'A ResultList XML file is required before results can be computed.', 'iofxmlresults' )
			);
		}

		$courses_by_name = array();
		if ( null !== $course_data_xml ) {
			$courses_by_name = self::parse_course_data_element( $course_data_xml );
		}

		return self::parse_result_list_element( $result_list_xml, $courses_by_name );
	}

	/**
	 * Load an XML string and enforce the IOF XML 3.0 namespace.
	 *
	 * @param string $xml_content Raw XML string.
	 * @return SimpleXMLElement|WP_Error
	 */
	private static function load_and_validate_xml( $xml_content ) {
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

		$namespaces = $xml->getNamespaces( false );
		if ( ! in_array( self::IOF_XMLNS, $namespaces, true ) ) {
			return new WP_Error(
				'iofxmlresults_invalid_xmlns',
				sprintf(
					/* translators: %s: expected XML namespace URI */
					__( 'XML file must use the IOF 3.0 namespace (%s).', 'iofxmlresults' ),
					self::IOF_XMLNS
				)
			);
		}

		return $xml;
	}

	/**
	 * Parse a CourseData root element into a map of courses keyed by course name.
	 *
	 * @param SimpleXMLElement $xml CourseData XML element.
	 * @return array
	 */
	private static function parse_course_data_element( SimpleXMLElement $xml ) {
		$ns      = $xml->children( self::IOF_XMLNS );
		$courses = array();

		if ( ! isset( $ns->RaceCourseData ) ) {
			return $courses;
		}

		foreach ( $ns->RaceCourseData as $race_course_data ) {
			$rcd_ns         = $race_course_data->children( self::IOF_XMLNS );
			$control_coords = self::parse_race_control_coords( $rcd_ns );

			foreach ( $rcd_ns->Course as $course ) {
				$c_ns        = $course->children( self::IOF_XMLNS );
				$course_name = isset( $c_ns->Name ) ? trim( (string) $c_ns->Name ) : '';
				if ( '' === $course_name ) {
					continue;
				}

				$length_meters = isset( $c_ns->Length ) ? (int) $c_ns->Length : 0;
				$course_attrs  = $course->attributes();
				$random_order  = isset( $course_attrs['randomOrder'] ) && in_array( strtolower( (string) $course_attrs['randomOrder'] ), array( 'true', '1' ), true );
				$controls      = array();
				$finish_leg    = null;
				$start_code    = null;
				$finish_code   = null;
				$ctrl_num      = 0;

				foreach ( $c_ns->CourseControl as $course_control ) {
					$cc_attrs = $course_control->attributes();
					$type     = isset( $cc_attrs['type'] ) ? (string) $cc_attrs['type'] : 'Control';
					if ( isset( $cc_attrs['randomOrder'] ) && in_array( strtolower( (string) $cc_attrs['randomOrder'] ), array( 'true', '1' ), true ) ) {
						$random_order = true;
					}
					$cc_ns = $course_control->children( self::IOF_XMLNS );
					$code  = isset( $cc_ns->Control ) ? trim( (string) $cc_ns->Control ) : '';
					$leg_m = isset( $cc_ns->LegLength ) ? (int) $cc_ns->LegLength : null;
					$score = isset( $cc_ns->Score ) && '' !== trim( (string) $cc_ns->Score ) ? self::parse_number( (string) $cc_ns->Score ) : null;

					if ( 'Start' === $type && '' !== $code ) {
						$start_code = $code;
					} elseif ( 'Control' === $type && '' !== $code ) {
						++$ctrl_num;
						$ctrl_entry = array(
							'num'        => $ctrl_num,
							'code'       => $code,
							'leg_length' => $leg_m,
						);
						if ( null !== $score ) {
							$ctrl_entry['score'] = $score;
						}
						if ( isset( $control_coords[ $code ] ) ) {
							$ctrl_entry['x'] = $control_coords[ $code ]['x'];
							$ctrl_entry['y'] = $control_coords[ $code ]['y'];
						}
						$controls[] = $ctrl_entry;
					} elseif ( 'Finish' === $type ) {
						$finish_leg = $leg_m;
						if ( '' !== $code ) {
							$finish_code = $code;
						}
					}
				}

				$course_map = self::build_course_map( $controls, $start_code, $finish_code, $control_coords );

				$courses[ $course_name ] = array(
					'name'               => $course_name,
					'length_meters'      => $length_meters,
					'number_of_controls' => count( $controls ),
					'controls'           => $controls,
					'finish_leg_length'  => $finish_leg,
					'random_order'       => $random_order,
					'course_map'         => $course_map,
				);
			}
		}

		return $courses;
	}

	/**
	 * Extract planar coordinates for all Control nodes in RaceCourseData.
	 *
	 * Prefers MapPosition (x, y); falls back to equirectangular projection of Position (lng, lat).
	 *
	 * @param SimpleXMLElement $rcd_ns RaceCourseData children in IOF namespace.
	 * @return array Map of control ID => [ 'x' => float, 'y' => float ].
	 */
	private static function parse_race_control_coords( SimpleXMLElement $rcd_ns ) {
		$map_coords = array();
		$geo_coords = array();
		$lat_sum    = 0.0;

		foreach ( $rcd_ns->Control as $ctrl ) {
			$ctrl_ns = $ctrl->children( self::IOF_XMLNS );
			$id      = isset( $ctrl_ns->Id ) ? trim( (string) $ctrl_ns->Id ) : '';
			if ( '' === $id ) {
				continue;
			}

			if ( isset( $ctrl_ns->MapPosition ) ) {
				$mp_attrs = $ctrl_ns->MapPosition->attributes();
				if ( isset( $mp_attrs['x'], $mp_attrs['y'] ) && is_numeric( (string) $mp_attrs['x'] ) && is_numeric( (string) $mp_attrs['y'] ) ) {
					$map_coords[ $id ] = array(
						'x' => (float) $mp_attrs['x'],
						'y' => (float) $mp_attrs['y'],
					);
				}
			}

			if ( isset( $ctrl_ns->Position ) ) {
				$pos_attrs = $ctrl_ns->Position->attributes();
				if ( isset( $pos_attrs['lng'], $pos_attrs['lat'] ) && is_numeric( (string) $pos_attrs['lng'] ) && is_numeric( (string) $pos_attrs['lat'] ) ) {
					$lat               = (float) $pos_attrs['lat'];
					$lng               = (float) $pos_attrs['lng'];
					$geo_coords[ $id ] = array(
						'lat' => $lat,
						'lng' => $lng,
					);
					$lat_sum          += $lat;
				}
			}
		}

		if ( ! empty( $geo_coords ) ) {
			$mean_lat = $lat_sum / count( $geo_coords );
			$cos_lat  = cos( deg2rad( $mean_lat ) );
			$out      = array();
			foreach ( $geo_coords as $id => $g ) {
				$out[ $id ] = array(
					'x' => $g['lng'] * $cos_lat,
					'y' => $g['lat'],
				);
			}
			return $out;
		}

		return $map_coords;
	}

	/**
	 * Build course coordinate metadata and bounding box if coordinates are available.
	 *
	 * @param array       $controls       Parsed course controls.
	 * @param string|null $start_code     Start control ID.
	 * @param string|null $finish_code    Finish control ID.
	 * @param array       $control_coords Map of control ID => [ 'x' => float, 'y' => float ].
	 * @return array|null Course map data, or null if no coordinates exist.
	 */
	private static function build_course_map( array $controls, $start_code, $finish_code, array $control_coords ) {
		$ctrl_map = array();
		$points   = array();

		foreach ( $controls as $ctrl ) {
			if ( isset( $ctrl['x'], $ctrl['y'] ) ) {
				$pt                         = array(
					'x' => $ctrl['x'],
					'y' => $ctrl['y'],
				);
				$ctrl_map[ $ctrl['code'] ] = $pt;
				$points[]                  = $pt;
			}
		}

		$start_pt = null;
		if ( null !== $start_code && isset( $control_coords[ $start_code ] ) ) {
			$start_pt = $control_coords[ $start_code ];
			$points[] = $start_pt;
		}

		$finish_pt = null;
		if ( null !== $finish_code && isset( $control_coords[ $finish_code ] ) ) {
			$finish_pt = $control_coords[ $finish_code ];
			$points[]  = $finish_pt;
		}

		if ( count( $points ) < 2 ) {
			return null;
		}

		$xs = array_column( $points, 'x' );
		$ys = array_column( $points, 'y' );

		return array(
			'bounds'   => array(
				'min_x' => min( $xs ),
				'max_x' => max( $xs ),
				'min_y' => min( $ys ),
				'max_y' => max( $ys ),
			),
			'start'    => $start_pt,
			'finish'   => $finish_pt,
			'controls' => $ctrl_map,
		);
	}

	/**
	 * Parse a numeric string into int or float.
	 *
	 * @param string $value Numeric string.
	 * @return int|float
	 */
	private static function parse_number( $value ) {
		$value = trim( (string) $value );
		if ( false !== strpos( $value, '.' ) ) {
			$float = (float) $value;
			return ( (float) (int) $float === $float ) ? (int) $float : $float;
		}
		return (int) $value;
	}

	/**
	 * Parse a ResultList root element using optional CourseData definitions.
	 *
	 * @param SimpleXMLElement $xml             ResultList XML element.
	 * @param array            $courses_by_name Optional CourseData map keyed by course name.
	 * @return array
	 */
	private static function parse_result_list_element( SimpleXMLElement $xml, array $courses_by_name = array() ) {
		$ns         = $xml->children( self::IOF_XMLNS );
		$event_ns   = isset( $ns->Event ) ? $ns->Event->children( self::IOF_XMLNS ) : null;
		$event_name = ( $event_ns && isset( $event_ns->Name ) ) ? trim( (string) $event_ns->Name ) : __( 'Event', 'iofxmlresults' );
		$event_date = '';
		if ( $event_ns && isset( $event_ns->StartTime ) ) {
			$st_ns      = $event_ns->StartTime->children( self::IOF_XMLNS );
			$event_date = isset( $st_ns->Date ) ? trim( (string) $st_ns->Date ) : '';
		}

		$classes = array();
		foreach ( $ns->ClassResult as $class_result ) {
			$classes[] = self::parse_class_result( $class_result, $courses_by_name );
		}

		return array(
			'event_name' => $event_name,
			'event_date' => $event_date,
			'classes'    => $classes,
		);
	}

	/**
	 * Parse a single ClassResult node and compute split rankings & ideal times.
	 *
	 * @param SimpleXMLElement $class_result    ClassResult XML element.
	 * @param array            $courses_by_name Optional CourseData map keyed by course name.
	 * @return array
	 */
	private static function parse_class_result( SimpleXMLElement $class_result, array $courses_by_name = array() ) {
		$cr_ns       = $class_result->children( self::IOF_XMLNS );
		$class_name  = ( isset( $cr_ns->Class ) && isset( $cr_ns->Class->children( self::IOF_XMLNS )->Name ) )
			? trim( (string) $cr_ns->Class->children( self::IOF_XMLNS )->Name )
			: '';
		$course_ns   = isset( $cr_ns->Course ) ? $cr_ns->Course->children( self::IOF_XMLNS ) : null;
		$course_name = ( $course_ns && isset( $course_ns->Name ) ) ? trim( (string) $course_ns->Name ) : '';

		if ( '' === $class_name ) {
			$class_name = $course_name;
		}

		$course_def = null;
		if ( '' !== $course_name && isset( $courses_by_name[ $course_name ] ) ) {
			$course_def = $courses_by_name[ $course_name ];
		} elseif ( '' !== $class_name && isset( $courses_by_name[ $class_name ] ) ) {
			$course_def = $courses_by_name[ $class_name ];
		}

		$length_meters      = ( $course_ns && isset( $course_ns->Length ) ) ? (int) $course_ns->Length : 0;
		$number_of_controls = ( $course_ns && isset( $course_ns->NumberOfControls ) ) ? (int) $course_ns->NumberOfControls : 0;
		$controls           = array();
		$is_score           = false;

		if ( isset( $cr_ns->Course ) ) {
			$cr_course_attrs = $cr_ns->Course->attributes();
			if ( isset( $cr_course_attrs['randomOrder'] ) && in_array( strtolower( (string) $cr_course_attrs['randomOrder'] ), array( 'true', '1' ), true ) ) {
				$is_score = true;
			}
		}

		if ( null !== $course_def ) {
			if ( 0 === $length_meters && $course_def['length_meters'] > 0 ) {
				$length_meters = $course_def['length_meters'];
			}
			if ( $course_def['number_of_controls'] > 0 ) {
				$number_of_controls = $course_def['number_of_controls'];
			}
			$controls = $course_def['controls'];
			if ( ! empty( $course_def['random_order'] ) ) {
				$is_score = true;
			}
		}

		$raw_runners = array();

		foreach ( $cr_ns->PersonResult as $person_result ) {
			$pr_ns     = $person_result->children( self::IOF_XMLNS );
			$person_ns = isset( $pr_ns->Person ) ? $pr_ns->Person->children( self::IOF_XMLNS ) : null;
			$name_ns   = ( $person_ns && isset( $person_ns->Name ) ) ? $person_ns->Name->children( self::IOF_XMLNS ) : null;
			$given     = ( $name_ns && isset( $name_ns->Given ) ) ? trim( (string) $name_ns->Given ) : '';
			$family    = ( $name_ns && isset( $name_ns->Family ) ) ? trim( (string) $name_ns->Family ) : '';
			$name      = trim( $given . ' ' . $family );

			$club   = '';
			$org_ns = isset( $pr_ns->Organisation ) ? $pr_ns->Organisation->children( self::IOF_XMLNS ) : null;
			if ( $org_ns && isset( $org_ns->ShortName ) && '' !== trim( (string) $org_ns->ShortName ) ) {
				$club = trim( (string) $org_ns->ShortName );
			} elseif ( $org_ns && isset( $org_ns->Name ) ) {
				$club = trim( (string) $org_ns->Name );
			}

			$res        = $pr_ns->Result->children( self::IOF_XMLNS );
			$status     = isset( $res->Status ) ? trim( (string) $res->Status ) : 'OK';
			$position   = isset( $res->Position ) && '' !== trim( (string) $res->Position ) ? (int) $res->Position : null;
			$time_sec   = isset( $res->Time ) && '' !== trim( (string) $res->Time ) ? (int) $res->Time : null;
			$behind_sec = isset( $res->TimeBehind ) && '' !== trim( (string) $res->TimeBehind ) ? (int) $res->TimeBehind : null;
			$card       = isset( $res->ControlCard ) ? trim( (string) $res->ControlCard ) : '';

			$score_val   = null;
			$penalty_val = null;
			foreach ( $res->Score as $score_el ) {
				$s_attrs = $score_el->attributes();
				$s_type  = isset( $s_attrs['type'] ) ? strtolower( trim( (string) $s_attrs['type'] ) ) : '';
				$s_raw   = trim( (string) $score_el );
				if ( '' === $s_raw || ! is_numeric( $s_raw ) ) {
					continue;
				}
				$s_num = self::parse_number( $s_raw );
				if ( 'penalty' === $s_type ) {
					$penalty_val = $s_num;
					$is_score    = true;
				} elseif ( 'rank' !== $s_type && 'ranking' !== $s_type ) {
					$score_val = $s_num;
					$is_score  = true;
				}
			}

			$start_ts  = isset( $res->StartTime ) ? strtotime( (string) $res->StartTime ) : false;
			$finish_ts = isset( $res->FinishTime ) ? strtotime( (string) $res->FinishTime ) : false;

			$elapsed_sec = $time_sec;
			if ( null === $elapsed_sec && false !== $start_ts && false !== $finish_ts && $finish_ts >= $start_ts ) {
				$elapsed_sec = $finish_ts - $start_ts;
			}

			$raw_splits        = array();
			$additional_splits = array();

			foreach ( $res->SplitTime as $split ) {
				$sp_attrs     = $split->attributes();
				$split_status = isset( $sp_attrs['status'] ) ? (string) $sp_attrs['status'] : '';
				$sp_ns        = $split->children( self::IOF_XMLNS );
				$code         = isset( $sp_ns->ControlCode ) ? trim( (string) $sp_ns->ControlCode ) : '';
				$split_time   = isset( $sp_ns->Time ) && '' !== trim( (string) $sp_ns->Time ) ? (int) $sp_ns->Time : null;

				if ( 'Additional' === $split_status ) {
					$additional_splits[] = array(
						'code' => $code,
						'time' => $split_time,
					);
				} else {
					$raw_splits[] = array(
						'code'    => $code,
						'time'    => ( 'Missing' === $split_status ) ? null : $split_time,
						'missing' => ( 'Missing' === $split_status || null === $split_time ),
					);
				}
			}

			$raw_runners[] = array(
				'name'              => $name,
				'club'              => $club,
				'status'            => $status,
				'position'          => $position,
				'time_sec'          => $time_sec,
				'elapsed_sec'       => $elapsed_sec,
				'behind_sec'        => $behind_sec,
				'card'              => $card,
				'score'             => $score_val,
				'penalty'           => $penalty_val,
				'raw_splits'        => $raw_splits,
				'additional_splits' => $additional_splits,
			);
		}

		if ( null === $course_def && ! empty( $courses_by_name ) ) {
			$course_def = self::find_fallback_score_course( $course_name, $class_name, $is_score, $raw_runners, $courses_by_name );
			if ( null !== $course_def ) {
				if ( 0 === $length_meters && $course_def['length_meters'] > 0 ) {
					$length_meters = $course_def['length_meters'];
				}
				if ( 0 === $number_of_controls && $course_def['number_of_controls'] > 0 ) {
					$number_of_controls = $course_def['number_of_controls'];
				}
				$controls = $course_def['controls'];
				if ( ! empty( $course_def['random_order'] ) ) {
					$is_score = true;
				}
			}
		}

		$course_map = ( null !== $course_def && ! empty( $course_def['course_map'] ) ) ? $course_def['course_map'] : null;

		if ( $is_score ) {
			return self::build_score_class_result( $class_name, $length_meters, $number_of_controls, $controls, $raw_runners, $course_map );
		}

		$controls_discovered = ! empty( $controls );
		$runners             = array();

		foreach ( $raw_runners as $raw_runner ) {
			$raw_splits        = $raw_runner['raw_splits'];
			$additional_splits = $raw_runner['additional_splits'];
			$elapsed_sec       = $raw_runner['elapsed_sec'];

			if ( ! $controls_discovered && ! empty( $raw_splits ) ) {
				foreach ( $raw_splits as $idx => $sp ) {
					$controls[] = array(
						'num'  => $idx + 1,
						'code' => $sp['code'],
					);
				}
				$controls_discovered = true;
			}

			if ( null !== $course_def && ! empty( $controls ) ) {
				list( $regular_splits, $extra_from_course ) = self::align_splits_to_course( $raw_splits, $controls );
				if ( ! empty( $extra_from_course ) ) {
					$additional_splits = array_merge( $additional_splits, $extra_from_course );
				}
			} else {
				$regular_splits = $raw_splits;
			}

			// Compute leg split times (delta from previous control).
			$legs      = array();
			$prev_time = 0;
			$prev_ok   = true;

			foreach ( $regular_splits as $idx => $sp ) {
				$cum = $sp['time'];
				if ( ! $sp['missing'] && null !== $cum ) {
					$leg = ( $prev_ok && $cum >= $prev_time ) ? ( $cum - $prev_time ) : null;
					$legs[ $idx ] = array(
						'cum' => $cum,
						'leg' => $leg,
					);
					$prev_time = $cum;
					$prev_ok   = true;
				} else {
					$legs[ $idx ] = array(
						'cum' => null,
						'leg' => null,
					);
					$prev_ok      = false;
				}
			}

			$finish_leg = null;
			if ( null !== $elapsed_sec && $prev_ok && $elapsed_sec >= $prev_time ) {
				$finish_leg = $elapsed_sec - $prev_time;
			}

			$runners[] = array(
				'name'              => $raw_runner['name'],
				'club'              => $raw_runner['club'],
				'status'            => $raw_runner['status'],
				'position'          => $raw_runner['position'],
				'time_sec'          => $raw_runner['time_sec'],
				'elapsed_sec'       => $elapsed_sec,
				'behind_sec'        => $raw_runner['behind_sec'],
				'card'              => $raw_runner['card'],
				'legs'              => $legs,
				'finish_cum'        => $elapsed_sec,
				'finish_leg'        => $finish_leg,
				'additional_splits' => $additional_splits,
			);
		}

		if ( 0 === $number_of_controls && ! empty( $controls ) ) {
			$number_of_controls = count( $controls );
		}

		$num_ctrl       = count( $controls );
		$ideal_legs     = array();
		$ideal_total    = 0;
		$ideal_complete = true;

		for ( $c = 0; $c < $num_ctrl; $c++ ) {
			self::rank_split_column( $runners, $c, 'cum' );
			$best_leg         = self::rank_split_column( $runners, $c, 'leg' );
			$ideal_legs[ $c ] = $best_leg;
			if ( null !== $best_leg ) {
				$ideal_total += $best_leg;
			} else {
				$ideal_complete = false;
			}
		}

		self::rank_finish_column( $runners, 'finish_cum', true );
		$best_finish_leg = self::rank_finish_column( $runners, 'finish_leg', false );
		if ( null !== $best_finish_leg ) {
			$ideal_total += $best_finish_leg;
		} else {
			$ideal_complete = false;
		}

		return array(
			'name'               => $class_name,
			'is_score'           => false,
			'length_meters'      => $length_meters,
			'number_of_controls' => $number_of_controls,
			'controls'           => $controls,
			'runners'            => $runners,
			'ideal_legs'         => $ideal_legs,
			'ideal_finish_leg'   => $best_finish_leg,
			'ideal_total'        => $ideal_complete ? $ideal_total : null,
		);
	}

	/**
	 * Fallback course lookup for Score-O classes whose ResultList class/course name
	 * does not exactly match a CourseData <Course><Name> (e.g., "Score-2Hr+Knight" vs "Score-2Hr").
	 *
	 * @param string $course_name     ResultList Course/Name.
	 * @param string $class_name      ResultList Class/Name.
	 * @param bool   $is_score        Whether ResultList already indicates Score-O.
	 * @param array  $raw_runners     Parsed raw runners for this class.
	 * @param array  $courses_by_name CourseData courses keyed by name.
	 * @return array|null Matched course definition or null.
	 */
	private static function find_fallback_score_course( $course_name, $class_name, $is_score, array $raw_runners, array $courses_by_name ) {
		$punched_codes = array();
		foreach ( $raw_runners as $runner ) {
			foreach ( $runner['raw_splits'] as $sp ) {
				if ( '' !== $sp['code'] ) {
					$punched_codes[ $sp['code'] ] = true;
				}
			}
		}

		$target_name = strtolower( '' !== $course_name ? $course_name : $class_name );
		$best_course = null;
		$best_score  = -1;

		foreach ( $courses_by_name as $cand_name => $cand ) {
			if ( ! $is_score && empty( $cand['random_order'] ) ) {
				continue;
			}

			$cand_codes = array();
			foreach ( $cand['controls'] as $ctrl ) {
				$cand_codes[ $ctrl['code'] ] = true;
			}

			$overlap = 0;
			foreach ( $punched_codes as $code => $unused ) {
				if ( isset( $cand_codes[ $code ] ) ) {
					++$overlap;
				}
			}

			if ( ! empty( $punched_codes ) && 0 === $overlap ) {
				continue;
			}

			$cand_lower = strtolower( $cand_name );
			$lcp        = 0;
			$max_len    = min( strlen( $target_name ), strlen( $cand_lower ) );
			while ( $lcp < $max_len && $target_name[ $lcp ] === $cand_lower[ $lcp ] ) {
				++$lcp;
			}

			$is_prefix = ( '' !== $cand_lower && 0 === strpos( $target_name, $cand_lower ) )
				|| ( '' !== $target_name && 0 === strpos( $cand_lower, $target_name ) );

			similar_text( $target_name, $cand_lower, $pct );

			$score = ( $is_prefix ? 10000 : 0 ) + ( $lcp * 100 ) + (int) round( $pct ) + ( $overlap * 2 );
			if ( $score > $best_score ) {
				$best_score  = $score;
				$best_course = $cand;
			}
		}

		return $best_course;
	}

	/**
	 * Build a Score-O ClassResult with punched control order and per-leg rankings.
	 *
	 * @param string $class_name         Class name.
	 * @param int    $length_meters      Course length in meters.
	 * @param int    $number_of_controls Number of controls.
	 * @param array  $controls           Course controls from CourseData (if available).
	 * @param array  $raw_runners        Raw parsed runners.
	 * @return array
	 */
	private static function build_score_class_result( $class_name, $length_meters, $number_of_controls, array $controls, array $raw_runners, $course_map = null ) {
		$runners     = array();
		$leg_buckets = array();

		foreach ( $raw_runners as $r_idx => $raw_runner ) {
			$punches     = array();
			$score_legs  = array();
			$prev_code   = 'Start';
			$prev_time   = 0;
			$prev_ok     = true;
			$elapsed_sec = $raw_runner['elapsed_sec'];

			foreach ( $raw_runner['raw_splits'] as $sp ) {
				$code = $sp['code'];
				if ( '' === $code ) {
					continue;
				}
				$punches[] = $code;
				$cum       = $sp['time'];
				$leg       = ( ! $sp['missing'] && null !== $cum && $prev_ok && $cum >= $prev_time ) ? ( $cum - $prev_time ) : null;

				$l_idx        = count( $score_legs );
				$score_legs[] = array(
					'from'      => $prev_code,
					'to'        => $code,
					'cum'       => $cum,
					'leg'       => $leg,
					'leg_rank'  => null,
					'leg_count' => 0,
				);

				if ( null !== $leg ) {
					$leg_key                   = $prev_code . '->' . $code;
					$leg_buckets[ $leg_key ][] = array(
						'r_idx' => $r_idx,
						'l_idx' => $l_idx,
						'leg'   => $leg,
					);
				}

				if ( ! $sp['missing'] && null !== $cum ) {
					$prev_time = $cum;
					$prev_ok   = true;
				} else {
					$prev_ok = false;
				}
				$prev_code = $code;
			}

			if ( null !== $elapsed_sec && ! empty( $score_legs ) ) {
				$finish_leg   = ( $prev_ok && $elapsed_sec >= $prev_time ) ? ( $elapsed_sec - $prev_time ) : null;
				$l_idx        = count( $score_legs );
				$score_legs[] = array(
					'from'      => $prev_code,
					'to'        => 'Finish',
					'cum'       => $elapsed_sec,
					'leg'       => $finish_leg,
					'leg_rank'  => null,
					'leg_count' => 0,
				);

				if ( null !== $finish_leg ) {
					$leg_key                   = $prev_code . '->Finish';
					$leg_buckets[ $leg_key ][] = array(
						'r_idx' => $r_idx,
						'l_idx' => $l_idx,
						'leg'   => $finish_leg,
					);
				}
			}

			$route_points = array();
			if ( null !== $course_map && ! empty( $punches ) ) {
				if ( ! empty( $course_map['start'] ) ) {
					$route_points[] = array(
						'type' => 'start',
						'code' => 'Start',
						'x'    => $course_map['start']['x'],
						'y'    => $course_map['start']['y'],
					);
				}
				foreach ( $punches as $p_code ) {
					if ( isset( $course_map['controls'][ $p_code ] ) ) {
						$route_points[] = array(
							'type' => 'control',
							'code' => $p_code,
							'x'    => $course_map['controls'][ $p_code ]['x'],
							'y'    => $course_map['controls'][ $p_code ]['y'],
						);
					}
				}
				if ( ! empty( $course_map['finish'] ) && null !== $elapsed_sec && 'DidNotStart' !== $raw_runner['status'] && 'DidNotFinish' !== $raw_runner['status'] ) {
					$route_points[] = array(
						'type' => 'finish',
						'code' => 'Finish',
						'x'    => $course_map['finish']['x'],
						'y'    => $course_map['finish']['y'],
					);
				}
				if ( count( $route_points ) < 2 ) {
					$route_points = array();
				}
			}

			$score_val   = $raw_runner['score'];
			$penalty_val = $raw_runner['penalty'];
			$points_val  = ( null !== $score_val ) ? ( $score_val - ( null !== $penalty_val ? $penalty_val : 0 ) ) : null;

			$runners[] = array(
				'name'              => $raw_runner['name'],
				'club'              => $raw_runner['club'],
				'status'            => $raw_runner['status'],
				'position'          => $raw_runner['position'],
				'time_sec'          => $raw_runner['time_sec'],
				'elapsed_sec'       => $elapsed_sec,
				'behind_sec'        => $raw_runner['behind_sec'],
				'card'              => $raw_runner['card'],
				'score'             => $score_val,
				'penalty'           => $penalty_val,
				'points'            => $points_val,
				'punches'           => $punches,
				'score_legs'        => $score_legs,
				'route_points'      => $route_points,
				'additional_splits' => $raw_runner['additional_splits'],
			);
		}

		// Rank each exact (from -> to) leg across all participants who ran that same leg.
		foreach ( $leg_buckets as $entries ) {
			$count = count( $entries );
			if ( $count < 2 ) {
				$only = $entries[0];
				$runners[ $only['r_idx'] ]['score_legs'][ $only['l_idx'] ]['leg_count'] = 1;
				continue;
			}

			usort(
				$entries,
				function ( $a, $b ) {
					return $a['leg'] <=> $b['leg'];
				}
			);

			$pos      = 0;
			$rank     = 0;
			$prev_val = null;

			foreach ( $entries as $entry ) {
				++$pos;
				if ( $entry['leg'] !== $prev_val ) {
					$rank     = $pos;
					$prev_val = $entry['leg'];
				}
				$runners[ $entry['r_idx'] ]['score_legs'][ $entry['l_idx'] ]['leg_rank']  = $rank;
				$runners[ $entry['r_idx'] ]['score_legs'][ $entry['l_idx'] ]['leg_count'] = $count;
			}
		}

		if ( 0 === $number_of_controls && ! empty( $controls ) ) {
			$number_of_controls = count( $controls );
		}

		return array(
			'name'               => $class_name,
			'is_score'           => true,
			'length_meters'      => $length_meters,
			'number_of_controls' => $number_of_controls,
			'controls'           => $controls,
			'course_map'         => $course_map,
			'runners'            => $runners,
			'ideal_legs'         => array(),
			'ideal_finish_leg'   => null,
			'ideal_total'        => null,
		);
	}

	/**
	 * Align a runner's raw SplitTime list to the authoritative CourseData control sequence.
	 *
	 * Splits that do not match the ordered course controls are returned as additional splits.
	 *
	 * @param array $raw_splits Raw splits from ResultList.
	 * @param array $controls   Ordered course controls from CourseData.
	 * @return array Tuple of [ aligned_regular_splits, extra_additional_splits ].
	 */
	private static function align_splits_to_course( array $raw_splits, array $controls ) {
		$aligned    = array();
		$additional = array();
		$raw_count  = count( $raw_splits );
		$raw_idx    = 0;

		foreach ( $controls as $ctrl ) {
			$target_code = $ctrl['code'];
			$matched_idx = null;

			for ( $i = $raw_idx; $i < $raw_count; $i++ ) {
				if ( $raw_splits[ $i ]['code'] === $target_code ) {
					$matched_idx = $i;
					break;
				}
			}

			if ( null !== $matched_idx ) {
				// Any punches between $raw_idx and $matched_idx that weren't in the course sequence are extra punches.
				for ( $j = $raw_idx; $j < $matched_idx; $j++ ) {
					if ( ! $raw_splits[ $j ]['missing'] ) {
						$additional[] = array(
							'code' => $raw_splits[ $j ]['code'],
							'time' => $raw_splits[ $j ]['time'],
						);
					}
				}
				$aligned[] = $raw_splits[ $matched_idx ];
				$raw_idx   = $matched_idx + 1;
			} else {
				$aligned[] = array(
					'code'    => $target_code,
					'time'    => null,
					'missing' => true,
				);
			}
		}

		// Any trailing punches after the last course control are also additional punches.
		for ( $k = $raw_idx; $k < $raw_count; $k++ ) {
			if ( ! $raw_splits[ $k ]['missing'] ) {
				$additional[] = array(
					'code' => $raw_splits[ $k ]['code'],
					'time' => $raw_splits[ $k ]['time'],
				);
			}
		}

		return array( $aligned, $additional );
	}

	/**
	 * Rank a control column (cumulative or leg) across runners.
	 *
	 * @param array  $runners  Runners array passed by reference.
	 * @param int    $ctrl_idx Control index.
	 * @param string $type     'cum' or 'leg'.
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

		asort( $values, SORT_NUMERIC );
		$best_time = reset( $values );
		$rank      = 0;
		$pos       = 0;
		$prev_val  = null;

		foreach ( $values as $r_idx => $val ) {
			++$pos;
			if ( $val !== $prev_val ) {
				$rank     = $pos;
				$prev_val = $val;
			}
			$runners[ $r_idx ]['legs'][ $ctrl_idx ][ $type . '_rank' ]   = $rank;
			$runners[ $r_idx ]['legs'][ $ctrl_idx ][ $type . '_behind' ] = $val - $best_time;
		}

		return $best_time;
	}

	/**
	 * Rank the Finish column (cumulative or leg) across runners.
	 *
	 * @param array  $runners Runners array passed by reference.
	 * @param string $field   'finish_cum' or 'finish_leg'.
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

		asort( $values, SORT_NUMERIC );
		$best_time = reset( $values );
		$rank      = 0;
		$pos       = 0;
		$prev_val  = null;

		foreach ( $values as $r_idx => $val ) {
			++$pos;
			if ( $val !== $prev_val ) {
				$rank     = $pos;
				$prev_val = $val;
			}
			$runners[ $r_idx ][ $field . '_rank' ]   = $rank;
			$runners[ $r_idx ][ $field . '_behind' ] = $val - $best_time;
		}

		return $best_time;
	}
}
