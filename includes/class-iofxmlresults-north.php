<?php
/** Shared projection for course overviews, Score-O routes and Radio-O routes. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_North {
	/**
	 * Project unique control IDs so repeat visits cannot move the course center.
	 * One position locates the course for declination. Geographic geometry
	 * needs distinct positions to establish an orientation.
	 */
	public static function project( array $geo ) {
		if ( ! $geo ) {
			return array( array(), null, false );
		}
		$origin = reset( $geo )['lng'];
		$lat = array_sum( array_column( $geo, 'lat' ) ) / count( $geo );
		$cos = cos( deg2rad( $lat ) );
		$points = array();
		$sum = 0.0;
		$distinct = false;
		$first = reset( $geo );
		foreach ( $geo as $key => $point ) {
			// Work in local east/north axes, even when the course crosses the antimeridian.
			$delta = fmod( $point['lng'] - $origin + 540, 360 ) - 180;
			$sum += $delta;
			$points[ $key ] = array( 'x' => $delta * $cos, 'y' => $point['lat'] - $lat );
			$distinct = $distinct || 0.0 !== $delta || $point['lat'] !== $first['lat'];
		}
		$lng = fmod( $origin + $sum / count( $geo ) + 540, 360 ) - 180;
		return array( $points, array( $lat, $lng ), $distinct );
	}

	/** Round only for display. A value that rounds to zero has no direction. */
	public static function format_declination( $degrees ) {
		$magnitude = round( abs( $degrees ), 1 );
		$text = number_format_i18n( $magnitude, 1 ) . '°';
		if ( 0.0 === $magnitude ) {
			return $text;
		}
		return $text . ( $degrees < 0 ? __( 'W', 'iofxmlresults' ) : __( 'E', 'iofxmlresults' ) );
	}

	/** Apply a positive east declination before SVG flips the vertical axis. Labels stay upright. */
	public static function rotate( array $points, $degrees ) {
		if ( ! $degrees ) {
			return $points;
		}
		$cos = cos( deg2rad( $degrees ) );
		$sin = sin( deg2rad( $degrees ) );
		foreach ( $points as $i => $point ) {
			if ( null !== $point ) {
				$points[ $i ]['x'] = $point['x'] * $cos - $point['y'] * $sin;
				$points[ $i ]['y'] = $point['x'] * $sin + $point['y'] * $cos;
			}
		}
		return $points;
	}

	/**
	 * Annotate only the display copies, after the shared XML and diagram caches.
	 * Publication categories may change order later, so use XML indexes here.
	 * The optional UTC date only supplies a missing event date.
	 */
	public static function apply( array &$data, array &$diagrams, array &$radio, $today = null ) {
		require_once __DIR__ . '/class-iofxmlresults-wmm.php';
		$date = $data['event_date'] ?: ( $data['course_date'] ?? '' );
		$requested = $date ?: ( $today ?? gmdate( 'Y-m-d' ) );
		$year = IOFXMLResults_WMM::year( $requested );
		$last = IOFXMLResults_WMM::last_date();
		$issues = array();
		$angles = array();
		foreach ( $data['classes'] as $i => $class ) {
			if ( isset( $data['course_issues'][ $i ] ) || ( ! empty( $diagrams[ $i ]['image'] ) &&
				empty( $class['course_map'] ) && empty( $radio[ $i ]['map'] ) ) ) {
				continue;
			}
			$location = $class['course_location'] ?? $radio[ $i ]['map']['location'] ?? null;
			$overview = ! empty( $diagrams[ $i ]['visits'] ) && empty( $diagrams[ $i ]['image'] );
			if ( $overview && empty( $class['course_map']['true_north'] ) ) {
				list( , $center, $overview ) = self::project( array_column( $diagrams[ $i ]['visits'], null, 'id' ) );
				$location = $location ?? $center;
			}
			if ( ! $location ) {
				$issues[ $i ] = __( 'Calculating magnetic declination requires latitude and longitude for at least one course point. Local grids keep their original orientation.', 'iofxmlresults' );
				continue;
			}
			if ( null === $year ) {
				/* translators: %d is the first year covered by the bundled model. */
				$issues[ $i ] = sprintf( __( 'Magnetic north needs a valid date in %d or later. Geographic diagrams use true north.', 'iofxmlresults' ), IOFXMLResults_WMM::EPOCH );
				continue;
			}
			$key = serialize( $location );
			if ( ! array_key_exists( $key, $angles ) ) {
				$angles[ $key ] = IOFXMLResults_WMM::declination( $location[0], $location[1], $year );
			}
			$angle = $angles[ $key ];
			if ( null === $angle ) {
				$issues[ $i ] = __( 'Magnetic north is unreliable at this location. Geographic diagrams use true north.', 'iofxmlresults' );
				continue;
			}
			if ( $overview ) {
				$diagrams[ $i ]['declination'] = $angle;
			}
			if ( ! empty( $class['course_map']['true_north'] ) ) {
				$data['classes'][ $i ]['course_map']['declination'] = $angle;
			}
			if ( ! empty( $radio[ $i ]['map']['true_north'] ) ) {
				$radio[ $i ]['map']['declination'] = $angle;
			}
			if ( ! $overview && empty( $class['course_map']['true_north'] ) && empty( $radio[ $i ]['map']['true_north'] ) ) {
				/* translators: %s is the course declination in degrees, for example 9.3°W. */
				$issues[ $i ] = sprintf( __( 'Course declination is %s. The available positions do not establish the diagram’s orientation. Local grids keep their original alignment.', 'iofxmlresults' ), self::format_declination( $angle ) );
			}
			// A future event may need the fallback even before the model expires for editors.
			if ( $requested > $last ) {
				/* translators: %s is the last supported date of the bundled World Magnetic Model. */
				$notice = sprintf( __( 'The date exceeds the WMM coverage period. Magnetic declination uses %s.', 'iofxmlresults' ), $last );
				$issues[ $i ] = trim( ( $issues[ $i ] ?? '' ) . ' ' . $notice );
			} elseif ( ! $date ) {
				$issues[ $i ] = trim( ( $issues[ $i ] ?? '' ) . ' ' . __( 'No event date was supplied. Magnetic north uses today’s date.', 'iofxmlresults' ) );
			}
		}
		return $issues;
	}
}
