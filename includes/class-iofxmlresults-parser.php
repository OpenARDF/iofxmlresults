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

	/**
	 * Parse an IOF XML 3.0 ResultList file from a local filesystem path.
	 *
	 * @param string $file_path Absolute path to XML file.
	 * @return array|WP_Error Structured event/class/runner/split data or WP_Error.
	 */
	public static function parse_file( $file_path ) {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return new WP_Error( 'iofxmlresults_file_not_found', __( 'XML file could not be read from disk.', 'iofxmlresults' ) );
		}

		$xml_content = file_get_contents( $file_path );
		if ( false === $xml_content || '' === trim( $xml_content ) ) {
			return new WP_Error( 'iofxmlresults_empty_file', __( 'XML file is empty.', 'iofxmlresults' ) );
		}

		return self::parse_xml_string( $xml_content );
	}

	/**
	 * Parse an IOF XML 3.0 ResultList XML string.
	 *
	 * @param string $xml_content Raw XML string.
	 * @return array|WP_Error
	 */
	public static function parse_xml_string( $xml_content ) {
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

		$classes = array();

		foreach ( $xml->ClassResult as $class_result ) {
			$classes[] = self::parse_class_result( $class_result );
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
	 * @param SimpleXMLElement $class_result ClassResult XML element.
	 * @return array
	 */
	private static function parse_class_result( $class_result ) {
		$class_name = isset( $class_result->Class->Name ) ? trim( (string) $class_result->Class->Name ) : '';
		if ( '' === $class_name && isset( $class_result->Course->Name ) ) {
			$class_name = trim( (string) $class_result->Course->Name );
		}

		$length_meters       = isset( $class_result->Course->Length ) ? (int) $class_result->Course->Length : 0;
		$number_of_controls  = isset( $class_result->Course->NumberOfControls ) ? (int) $class_result->Course->NumberOfControls : 0;
		$controls            = array();
		$controls_discovered = false;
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
			$time_sec   = isset( $res->Time ) && '' !== trim( (string) $res->Time ) ? (int) $res->Time : null;
			$behind_sec = isset( $res->TimeBehind ) && '' !== trim( (string) $res->TimeBehind ) ? (int) $res->TimeBehind : null;
			$card       = isset( $res->ControlCard ) ? trim( (string) $res->ControlCard ) : '';

			$start_ts  = isset( $res->StartTime ) ? strtotime( (string) $res->StartTime ) : false;
			$finish_ts = isset( $res->FinishTime ) ? strtotime( (string) $res->FinishTime ) : false;

			// If Time is omitted (e.g., MP with StartTime & FinishTime), compute elapsed seconds for the Finish cell in splits.
			$elapsed_sec = $time_sec;
			if ( null === $elapsed_sec && false !== $start_ts && false !== $finish_ts && $finish_ts >= $start_ts ) {
				$elapsed_sec = $finish_ts - $start_ts;
			}

			$regular_splits    = array();
			$additional_splits = array();

			foreach ( $res->SplitTime as $split ) {
				$split_status = isset( $split['status'] ) ? (string) $split['status'] : '';
				$code         = isset( $split->ControlCode ) ? trim( (string) $split->ControlCode ) : '';
				$split_time   = isset( $split->Time ) && '' !== trim( (string) $split->Time ) ? (int) $split->Time : null;

				if ( 'Additional' === $split_status ) {
					$additional_splits[] = array(
						'code' => $code,
						'time' => $split_time,
					);
				} else {
					$regular_splits[] = array(
						'code'    => $code,
						'time'    => ( 'Missing' === $split_status ) ? null : $split_time,
						'missing' => ( 'Missing' === $split_status || null === $split_time ),
					);
				}
			}

			if ( ! $controls_discovered && ! empty( $regular_splits ) ) {
				foreach ( $regular_splits as $idx => $sp ) {
					$controls[] = array(
						'num'  => $idx + 1,
						'code' => $sp['code'],
					);
				}
				$controls_discovered = true;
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

			// Finish leg.
			$finish_leg = null;
			if ( null !== $elapsed_sec && $prev_ok && $elapsed_sec >= $prev_time ) {
				$finish_leg = $elapsed_sec - $prev_time;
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
				'legs'              => $legs,
				'finish_cum'        => $elapsed_sec,
				'finish_leg'        => $finish_leg,
				'additional_splits' => $additional_splits,
			);
		}

		if ( 0 === $number_of_controls && ! empty( $controls ) ) {
			$number_of_controls = count( $controls );
		}

		// Rank cumulative and leg splits across all runners in this class.
		$num_ctrl       = count( $controls );
		$ideal_legs     = array();
		$ideal_total    = 0;
		$ideal_complete = true;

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

		return array(
			'name'               => $class_name,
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
