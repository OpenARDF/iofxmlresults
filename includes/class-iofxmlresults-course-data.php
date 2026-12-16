<?php
/** Match IOF 3.0 course definitions to result classes without inferring courses from punches. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/class-iofxmlresults-course-route.php';
require_once __DIR__ . '/class-iofxmlresults-north.php';
require_once __DIR__ . '/class-iofxmlresults-radio.php';

class IOFXMLResults_Course_Data {
	const NS = 'http://www.orienteering.org/datastandard/3.0';

	/** Editor mappings use the same one-based XML class indexes as the course-order overrides. */
	public static function settings( $text ) {
		$values = array();
		foreach ( explode( ',', (string) $text ) as $entry ) {
			if ( preg_match( '/^\s*([1-9][0-9]*)\s*=\s*(\S.*?)\s*$/D', $entry, $pair ) ) {
				$values[ (int) $pair[1] - 1 ] = $pair[2];
			}
		}
		return $values;
	}

	/**
	 * One decision per class for split alignment, runner routes and overviews.
	 * Only scalar data and arrays are cached. XML nodes never leave this request.
	 */
	public static function review( SimpleXMLElement $root, array &$results, array $orders = array() ) {
		$results['course_issues'] = array();
		if ( isset( $root->attributes()->iofVersion ) && '3.0' !== (string) $root->attributes()->iofVersion ) {
			$results['course_error'] = __( 'Select an IOF XML 3.0 CourseData attachment.', 'iofxmlresults' );
			return array();
		}
		$xml = $root->children( self::NS );
		$results['course_error'] = self::event_error( $xml, $results );
		$results['course_date'] = trim( (string) $xml->Event->StartTime->Date );
		$matches = array();
		foreach ( self::matching_courses( $xml, $results['classes'] ) as list( $i, $race, $number, $course ) ) {
			$order = $orders[ $i ] ?? $orders['*'] ?? 'auto';
			$problem = self::control_conflict( $course, $results['classes'][ $i ], $order );
			if ( '' !== $problem ) {
				$results['course_issues'][ $i ] = $problem;
			} else {
				$matches[ $i ] = array( $race, $number, $course );
			}
		}
		foreach ( $results['classes'] as $i => $class ) {
			if ( ! isset( $matches[ $i ] ) && ! isset( $results['course_issues'][ $i ] ) ) {
				$results['course_issues'][ $i ] = sprintf(
					/* translators: %s: course name from results. */
					__( 'No unique course matches “%s”.', 'iofxmlresults' ), $class['course_name'] ?: $class['name']
				);
			}
		}
		// Naming possible conflicts helps editors correct both files in one pass.
		// A different event must never contribute a single control or coordinate.
		return '' === $results['course_error'] ? $matches : array();
	}

	private static function event_error( $xml, $results ) {
		if ( self::same_event( $xml->Event, $results ) ) {
			return '';
		}
		return sprintf(
			/* translators: 1: CourseData event, 2: results event. */
			__( 'The CourseData event does not match the results. CourseData “%1$s”, results “%2$s”. Check the names, IDs and scheduled starts. Showing results only.', 'iofxmlresults' ),
			trim( (string) $xml->Event->Name . ' ' . (string) $xml->Event->StartTime->Date . ' ' . (string) $xml->Event->StartTime->Time . ' ' . (string) $xml->Event->Id ),
			trim( $results['event_name'] . ' ' . $results['event_date'] . ' ' . $results['event_time'] . ' ' . $results['event_id'] )
		);
	}

	/** Distinguish a class-wide contradiction from a stray punch, a DNF or a skipped optional control. */
	private static function control_conflict( $course, $class, $order ) {
		$codes = array();
		$free = ! empty( $class['is_score'] ) || ! empty( $class['random_order'] ) ||
			'any' === ( $class['course_order'] ?? '' ) || in_array( strtolower( (string) $course->attributes()->randomOrder ), array( 'true', '1' ), true );
		foreach ( $course->CourseControl as $visit ) {
			$attr = $visit->attributes();
			if ( in_array( (string) $attr->type, array( 'Start', 'Finish' ), true ) ) {
				continue;
			}
			if ( 1 !== count( $visit->Control ) || '' === trim( (string) $visit->Control ) ) {
				return __( 'A course visit has no unique control code.', 'iofxmlresults' );
			}
			$codes[] = trim( (string) $visit->Control );
			$free = $free || in_array( strtolower( (string) $attr->randomOrder ), array( 'true', '1' ), true );
		}
		if ( ! $codes ) {
			return __( 'No course controls are defined.', 'iofxmlresults' );
		}
		if ( 'auto' !== $order ) {
			$free = 'any' === $order;
		}
		$common = null;
		$observed = array();
		$complete = false;
		$consistent = false;
		$count = 0;
		foreach ( $class['runners'] as $runner ) {
			if ( 'OK' !== $runner['status'] || ! $runner['splits'] ) {
				continue;
			}
			$sequence = array();
			$next = 0;
			foreach ( $runner['splits'] as $split ) {
				if ( 'Additional' === $split['status'] || '' === $split['code'] ) {
					continue;
				}
				$code = $split['code'];
				$sequence[] = $code;
				if ( ( $codes[ $next ] ?? null ) === $code ) {
					++$next;
				}
			}
			if ( ! $sequence ) {
				continue;
			}
			++$count;
			$observed += array_fill_keys( $sequence, true );
			$extra = array_diff( $sequence, $codes );
			$consistent = $consistent || ! $extra;
			$common = null === $common ? $extra : array_intersect( $common, $extra );
			$complete = $complete || count( $codes ) === $next;
		}
		// Some exports leave stray punches unmarked, even when everyone visited the
		// same stray station. Accept an any-order course if all its controls were
		// visited across the class or one runner used only assigned controls.
		$unused = array_diff( $codes, array_keys( $observed ) );
		$declared = (int) $class['number_of_controls'];
		$wrong_count = ! $free && $declared && $declared !== count( $codes );
		$compatible = $free ? ( $consistent || ! $unused ) : $complete && ( ! $common || 1 === $count );
		if ( ! $wrong_count && ( ! $count || $compatible ) ) {
			return '';
		}
		$details = array();
		if ( $free && ! $consistent ) {
			$common = array_diff( array_keys( $observed ), $codes );
		}
		if ( $common ) {
			/* translators: %s: list of control codes. */
			$details[] = sprintf( __( 'The course omits recorded controls %s.', 'iofxmlresults' ), implode( ', ', array_unique( $common ) ) );
		}
		if ( $unused && $count ) {
			/* translators: %s: list of control codes. */
			$details[] = sprintf( __( 'The recorded splits have no corresponding entry for %s.', 'iofxmlresults' ), implode( ', ', array_unique( $unused ) ) );
		}
		if ( $wrong_count ) {
			/* translators: 1: declared controls, 2: assigned controls. */
			$details[] = sprintf( __( 'Results list %1$d controls, CourseData lists %2$d.', 'iofxmlresults' ), $declared, count( $codes ) );
		}
		return $details ? implode( ' ', $details ) : __( 'The recorded order conflicts with the assigned visits.', 'iofxmlresults' );
	}

	public static function diagrams( $bytes, array $results, array $options ) {
		$xml = self::read( $bytes, $results );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}

		$types = self::settings( $options['class_types'] ?? '' );
		$orders = self::settings( $options['ideal_orders'] ?? '' );
		$class_routes = array();
		$planned = array();
		$controls_by_race = array();
		foreach ( self::matching_courses( $xml, $results['classes'] ) as list( $i, $race, $race_number, $course ) ) {
			if ( isset( $results['course_issues'][ $i ] ) ) {
				continue;
			}
			if ( ! isset( $controls_by_race[ $race_number ] ) ) {
				$controls_by_race[ $race_number ] = self::controls( $race );
			}
			$class = $results['classes'][ $i ];
			$visits = self::visits( $course, $controls_by_race[ $race_number ] );
			if ( ! $visits ) {
				continue;
			}
			$type = $types[ $i ] ?? $options['course_type'] ?? 'auto';
			if ( ! in_array( $type, array( 'radio', 'score', 'regular' ), true ) ) {
				$type = self::course_type( $visits, $class, $results['creator'], $options['format'] ?? '' );
			}
			$name = trim( (string) $course->Name );
			$editor_order = $orders[ $i ] ?? '';
			$published_order = '';
			if ( 'radio' === $type && '' === $editor_order && isset( $options['published_orders'][ $i ] ) ) {
				$published_order = self::published_order( $visits, $options['published_orders'][ $i ] );
			}
			$has_editor_order = '' !== $editor_order;
			$key = serialize( array( $race_number, $name, (string) $course->CourseFamily, (string) $course->Id, $type, $has_editor_order ? $editor_order : $published_order ) );
			$class_routes[ $i ] = $key;
			// Classes sharing one diagram also share its figures. An editor override takes priority in either class order.
			if ( isset( $planned[ $key ] ) && ( ! $has_editor_order || $planned[ $key ]['has_editor_order'] ) ) {
				continue;
			}
			// Profiles, when supplied by a terrain integration, are directed and specific to this course.
			$profiles = function_exists( 'apply_filters' ) && 'score' !== $type ?
				apply_filters( 'iofxmlresults_leg_profiles', array(), $results['event_name'], $race_number, $name, $visits ) : array();
			$route = IOFXMLResults_Course_Route::plan( $visits, $type, $editor_order, is_array( $profiles ) ? $profiles : array(),
				self::number( $course->Length ), self::number( $course->Climb ), $published_order );
			$route['name'] = $name;
			$route['key'] = $key;
			$planned[ $key ] = array( 'diagram' => $route, 'has_editor_order' => $has_editor_order );
		}
		return array_map( static function ( $key ) use ( $planned ) {
			return $planned[ $key ]['diagram'];
		}, $class_routes );
	}

	/** Review older diagram-only attachments and direct callers against the exact file in use. */
	public static function read( $bytes, array &$results ) {
		$root = IOFXMLResults_Parser::load_and_validate_xml( $bytes );
		if ( is_wp_error( $root ) || 'CourseData' !== $root->getName() ) {
			return new WP_Error( 'iof_course_xml', __( 'Select an IOF XML 3.0 CourseData attachment.', 'iofxmlresults' ) );
		}
		$hash = hash( 'sha256', $bytes );
		if ( $hash !== ( $results['course_hash'] ?? null ) ) {
			self::review( $root, $results );
			$results['course_hash'] = $hash;
		}
		if ( ! empty( $results['course_error'] ) ) {
			return new WP_Error( 'iof_course_event', $results['course_error'] );
		}
		return $root->children( self::NS );
	}

	/** Use the same unambiguous class-to-course pairing for course and competitor diagrams. */
	private static function matching_courses( $xml, $classes ) {
		$race_numbers = array();
		foreach ( $xml->RaceCourseData as $race ) {
			$race_numbers[] = (string) $race->attributes()->raceNumber;
		}
		$race_counts = array_count_values( $race_numbers );
		foreach ( $xml->RaceCourseData as $race ) {
			$race_number = (string) $race->attributes()->raceNumber;
			if ( $race_counts[ $race_number ] > 1 ) {
				continue;
			}
			foreach ( $classes as $i => $class ) {
				if ( $class['course_count'] > 1 || ( '' === $class['race_number'] && count( $xml->RaceCourseData ) > 1 ) ||
					( '' !== $class['race_number'] && $class['race_number'] !== ( $race_number ?: '1' ) ) ) {
					continue;
				}
				$course = self::match_course( $race, $class );
				if ( null !== $course ) {
					yield array( $i, $race, $race_number, $course );
				}
			}
		}
	}

	private static function controls( $race ) {
		$controls = array();
		foreach ( $race->Control as $control ) {
			$id = trim( (string) $control->Id );
			// An ambiguous or unlocated object invalidates only courses that reference it.
			$controls[ $id ] = array_key_exists( $id, $controls ) ? null : self::control( $id, $control );
		}
		return $controls;
	}

	/** Open course data can still identify fox roles when a position is missing. */
	public static function radio_courses( $bytes, array $results, $trusted, array $radio_overrides = array() ) {
		$xml = self::read( $bytes, $results );
		if ( is_wp_error( $xml ) ) {
			return array(); // The class diagram loader reports the editor diagnostic.
		}
		$courses = $definitions = array();
		foreach ( self::matching_courses( $xml, $results['classes'] ) as list( $i, $race, $race_number, $course ) ) {
			if ( isset( $results['course_issues'][ $i ] ) ) {
				continue;
			}
			if ( ! isset( $definitions[ $race_number ] ) ) {
				$definitions[ $race_number ] = self::control_nodes( $race );
			}
			$nodes = $definitions[ $race_number ];
			$radio_class = $trusted || isset( $radio_overrides[ $i ] );
			$ids = $visits = array();
			$start = $finish = null;
			$scored_course = false;
			foreach ( $course->CourseControl as $visit ) {
				$id = trim( (string) $visit->Control );
				if ( 1 !== count( $visit->Control ) || ! isset( $nodes[ $id ] ) ) {
					continue 2;
				}
				switch ( (string) $visit->attributes()->type ) {
					case 'Start': $start = $id; break;
					case 'Finish': $finish = $id; break;
					default:
						$ids[] = $id;
						$scored_course = $scored_course || null !== self::number( $visit->Score );
				}
			}
			$last = end( $ids );
			foreach ( $ids as $id ) {
				$label = trim( (string) $nodes[ $id ]->children( self::NS )->Name ) ?: $id;
				$visits[ $id ] = array( 'code' => $id, 'label' => $label,
					'role' => IOFXMLResults_Radio::control_role( $nodes[ $id ], $label, $radio_class, $id === $last ) );
			}
			$courses[ $i ] = array( 'visits' => $visits, 'map' => self::radio_map( $nodes, $visits, $start, $finish ), 'scored_course' => $scored_course );
		}
		return $courses;
	}

	/** Duplicate IDs cannot establish a unique position or radio role. */
	public static function control_nodes( $race ) {
		$nodes = array();
		foreach ( $race->Control as $node ) {
			$id = trim( (string) $node->Id );
			$nodes[ $id ] = array_key_exists( $id, $nodes ) ? null : $node;
		}
		return $nodes;
	}

	private static function radio_map( $nodes, $visits, $start, $finish ) {
		$ids = array_merge( array( $start, $finish ), array_keys( $visits ) );
		list( $points, $location, $oriented ) = self::coordinates( $nodes, $ids );
		return count( $points ) < 2 ? null : array(
			'start' => $points[ $start ] ?? null, 'finish' => $points[ $finish ] ?? null,
			'controls' => $points, 'true_north' => $oriented, 'location' => $location,
		);
	}

	/** Select one coordinate system per matched course. A lone GPS fix cannot orient map coordinates. */
	public static function coordinates( $nodes, $ids ) {
		$geo = $map = array();
		$ids = array_unique( $ids );
		foreach ( $ids as $id ) {
			if ( ! isset( $nodes[ $id ] ) ) {
				continue;
			}
			$node = $nodes[ $id ]->children( self::NS );
			$point = self::control( (string) $id, $node );
			if ( null !== $point ) {
				$geo[ $id ] = $point;
			}
			if ( isset( $node->MapPosition ) ) {
				$position = $node->MapPosition->attributes();
				$x = (string) ( $position->x ?? '' );
				$y = (string) ( $position->y ?? '' );
				if ( is_numeric( $x ) && is_numeric( $y ) && is_finite( (float) $x ) && is_finite( (float) $y ) ) {
					$map[ $id ] = array( 'x' => (float) $x, 'y' => (float) $y );
				}
			}
		}
		list( $points, $location, $oriented ) = IOFXMLResults_North::project( $geo );
		// Keep a complete local grid when using partial GPS would drop controls.
		// MapPosition axes may already follow magnetic north. Never turn them again.
		if ( count( $map ) > count( $geo ) && count( $map ) === count( $ids ) ) {
			$oriented = false;
		}
		return array( $oriented ? $points : $map, $location, $oriented );
	}

	private static function same_event( $event, $results ) {
		$name = trim( (string) $event->Name );
		$id = trim( (string) $event->Id );
		if ( '' !== $id && '' !== $results['event_id'] && $id !== $results['event_id'] ) {
			return false;
		}
		if ( '' === $name || $name !== $results['event_name'] ) {
			return false;
		}
		$date = trim( (string) $event->StartTime->Date );
		$time = trim( (string) $event->StartTime->Time );
		if ( $date && $results['event_date'] && $time && $results['event_time'] ) {
			// Offset-free exporter timestamps refer to the event's local clock.
			$a = $date . 'T' . $time;
			$b = $results['event_start'];
			if ( ! preg_match( '/(?:Z|[+-]\d\d:\d\d)$/', $a ) || ! preg_match( '/(?:Z|[+-]\d\d:\d\d)$/', $b ) ) {
				$a = preg_replace( '/(?:Z|[+-]\d\d:\d\d)$/', '', $a );
				$b = preg_replace( '/(?:Z|[+-]\d\d:\d\d)$/', '', $b );
			}
			try {
				return new DateTimeImmutable( $a ) == new DateTimeImmutable( $b );
			} catch ( Exception $error ) {
				return false;
			}
		}
		return '' === $date || '' === $results['event_date'] || $date === $results['event_date'];
	}

	private static function match_course( $race, $class ) {
		$assigned = array();
		foreach ( $race->ClassCourseAssignment as $assignment ) {
			$id = trim( (string) $assignment->ClassId );
			$matches = '' !== $id && '' !== $class['class_id'] ? $id === $class['class_id'] : trim( (string) $assignment->ClassName ) === $class['name'];
			if ( $matches ) {
				$assigned[] = array( trim( (string) $assignment->CourseName ), trim( (string) $assignment->CourseFamily ) );
			}
		}
		$matches = array();
		foreach ( $race->Course as $course ) {
			$name = trim( (string) $course->Name );
			$id = trim( (string) $course->Id );
			$family = trim( (string) $course->CourseFamily );
			if ( '' === $name || ( $class['course_name'] !== '' && $name !== $class['course_name'] ) ||
				( $class['course_family'] !== '' && $family !== $class['course_family'] ) ||
				( $class['course_id'] !== '' && $id !== '' && $id !== $class['course_id'] ) ) {
				continue;
			}
			if ( $assigned ) {
				foreach ( $assigned as list( $assigned_name, $assigned_family ) ) {
					if ( ( '' !== $assigned_name || '' !== $assigned_family ) && ( '' === $assigned_name || $assigned_name === $name ) &&
						( '' === $assigned_family || $assigned_family === $family ) ) {
						$matches[] = $course;
						break;
					}
				}
			} elseif ( '' !== $class['course_name'] || '' !== $class['course_family'] || ( '' !== $id && $id === $class['course_id'] ) || $name === $class['name'] ) {
				$matches[] = $course;
			}
		}
		// SI-Droid sometimes appends a suffix such as +Knight to a Score-O
		// course. Never choose an unrelated course just because punches overlap.
		if ( ! $matches && ! $assigned && ! empty( $class['is_score'] ) && '' === $class['course_id'] &&
			'' === $class['course_family'] && false !== strpos( $class['course_name'], '+' ) ) {
			$base = explode( '+', $class['course_name'], 2 )[0];
			foreach ( $race->Course as $course ) {
				if ( '' !== $base && $base === trim( (string) $course->Name ) ) {
					$matches[] = $course;
				}
			}
		}
		return 1 === count( $matches ) ? $matches[0] : null;
	}

	private static function number( $node ) {
		$value = trim( (string) $node );
		return is_numeric( $value ) && is_finite( (float) $value ) && (float) $value >= 0 ? (float) $value : null;
	}

	private static function control( $id, $node ) {
		if ( ! isset( $node->Position ) ) {
			return null;
		}
		$pos = $node->Position->attributes();
		$lat = (string) ( $pos->lat ?? '' );
		$lng = (string) ( $pos->lng ?? '' );
		if ( '' === $id || ! is_numeric( $lat ) || ! is_numeric( $lng ) || abs( (float) $lat ) > 90 || abs( (float) $lng ) > 180 ) {
			return null;
		}
		return array( 'id' => $id, 'label' => trim( (string) $node->Name ) ?: $id, 'lat' => (float) $lat, 'lng' => (float) $lng,
			'role' => (string) ( $node->attributes()->type ?? 'Control' ) );
	}

	private static function visits( $course, $controls ) {
		$visits = array();
		foreach ( $course->CourseControl as $visit ) {
			$id = trim( (string) $visit->Control );
			// Alternative punches do not describe one unambiguous route.
			if ( 1 !== count( $visit->Control ) || ! isset( $controls[ $id ] ) ) {
				return array();
			}
			$point = $controls[ $id ];
			$attr = $visit->attributes();
			$point['role'] = (string) ( $attr->type ?? $point['role'] );
			$point['free'] = in_array( (string) $attr->randomOrder, array( 'true', '1' ), true );
			$point['score'] = self::number( $visit->Score );
			$visits[] = $point;
		}
		if ( count( $visits ) < 2 || 'Start' !== $visits[0]['role'] || 'Finish' !== end( $visits )['role'] ) {
			return array();
		}
		return $visits;
	}

	/** Classic headings contain hyphen-joined fox labels, omitting the fixed terminal beacon. */
	private static function published_order( $visits, $text ) {
		$middle = array_slice( $visits, 1, -1 );
		$terminal = array();
		while ( $middle && ! end( $middle )['free'] ) {
			array_unshift( $terminal, array_pop( $middle )['id'] );
		}
		$order = array();
		while ( $middle ) {
			$matches = array();
			foreach ( $middle as $i => $visit ) {
				$label = $visit['label'];
				if ( ! $visit['free'] ) {
					return '';
				}
				if ( $text === $label || 0 === strpos( $text, $label . '-' ) ) {
					$matches[] = $i;
				}
			}
			if ( 1 !== count( $matches ) ) {
				return '';
			}
			$visit = $middle[ $matches[0] ];
			unset( $middle[ $matches[0] ] );
			$order[] = $visit['id'];
			$text = substr( $text, strlen( $visit['label'] ) + 1 );
		}
		return '' === (string) $text ? implode( ' ', array_merge( $order, $terminal ) ) : '';
	}

	private static function course_type( $visits, $class, $creator, $format ) {
		if ( IOFXMLResults_Radio::name_format( $class ) ) {
			return 'radio';
		}
		if ( array_filter( $visits, static function ( $v ) { return null !== $v['score']; } ) ) {
			return 'score';
		}
		if ( in_array( $format, array( 'CLASSIC', 'SPRINT', 'FOXORING', 'SHORT' ), true ) ||
			( 0 === strpos( $creator, 'Radio-Oracle' ) && in_array( true, array_column( $visits, 'free' ), true ) ) ) {
			return 'radio';
		}
		if ( array_filter( array_column( $class['runners'], 'scores' ) ) ) {
			return 'score';
		}
		return 'regular';
	}
}
