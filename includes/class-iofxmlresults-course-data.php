<?php
/** Match IOF 3.0 course definitions to result classes without inferring courses from punches. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/class-iofxmlresults-course-route.php';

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

	public static function diagrams( $bytes, array $results, array $options ) {
		$previous = libxml_use_internal_errors( true );
		$root = simplexml_load_string( $bytes, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( false === $root || 'CourseData' !== $root->getName() || '3.0' !== (string) $root->attributes()->iofVersion ||
			! $root->xpath( 'self::*[namespace-uri()="' . self::NS . '"]' ) ) {
			return new WP_Error( 'iof_course_xml', __( 'Select an IOF XML 3.0 CourseData attachment.', 'iofxmlresults' ) );
		}
		$xml = $root->children( self::NS );
		if ( ! self::same_event( $xml->Event, $results ) ) {
			return new WP_Error( 'iof_course_event', __( 'The CourseData event does not match the results.', 'iofxmlresults' ) );
		}

		$types = self::settings( $options['class_types'] ?? '' );
		$orders = self::settings( $options['ideal_orders'] ?? '' );
		$class_routes = array();
		$planned = array();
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
			$controls = array();
			foreach ( $race->Control as $control ) {
				$id = trim( (string) $control->Id );
				// An ambiguous or unlocated object invalidates only courses that reference it.
				$controls[ $id ] = array_key_exists( $id, $controls ) ? null : self::control( $id, $control );
			}
			foreach ( $results['classes'] as $i => $class ) {
				if ( $class['course_count'] > 1 || ( '' === $class['race_number'] && count( $xml->RaceCourseData ) > 1 ) ||
					( '' !== $class['race_number'] && $class['race_number'] !== ( $race_number ?: '1' ) ) ) {
					continue;
				}
				$course = self::match_course( $race, $class );
				if ( null === $course ) {
					continue;
				}
				$visits = self::visits( $course, $controls );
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
		}
		return array_map( static function ( $key ) use ( $planned ) {
			return $planned[ $key ]['diagram'];
		}, $class_routes );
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
