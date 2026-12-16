<?php
/**
 * Offline WMM2025 magnetic declination at the WGS84 surface, in degrees east.
 * Adapted from NOAA/NCEI's public-domain World Magnetic Model and Radio-Oracle's
 * DesktopMagneticDeclination. No event data is sent to an external service.
 * https://www.ncei.noaa.gov/products/world-magnetic-model
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_WMM {
	const EPOCH = 2025;
	const END_YEAR = 2030; // Exclusive. Update with the coefficients and reference tests.

	/** The final UTC day is shared by the magnetic calculation and the editor. */
	public static function last_date() {
		return ( self::END_YEAR - 1 ) . '-12-31';
	}

	public static function year( $date ) {
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );
		if ( ! $day || $date !== $day->format( 'Y-m-d' ) ) {
			return null;
		}
		// Validate first so an impossible future date cannot acquire a plausible angle.
		// Freeze at the last supported day instead of extrapolating the coefficients.
		if ( $date > self::last_date() ) {
			$day = new DateTimeImmutable( self::last_date(), $day->getTimezone() );
		}
		$year = (int) $day->format( 'Y' );
		return $year >= self::EPOCH && $year < self::END_YEAR
			? $year + (int) $day->format( 'z' ) / ( 365 + (int) $day->format( 'L' ) ) : null;
	}

	public static function declination( $latitude, $longitude, $year ) {
		if ( ! is_finite( $latitude ) || ! is_finite( $longitude ) || abs( $latitude ) >= 90 || abs( $longitude ) > 180 ||
			! is_finite( $year ) || $year < self::EPOCH || $year >= self::END_YEAR ) {
			return null;
		}
		// Convert geodetic latitude to geocentric latitude on the WGS84 ellipsoid.
		$lat = deg2rad( $latitude );
		$lon = deg2rad( $longitude );
		$ratio = ( 6356.7523142 / 6378.137 ) ** 2;
		$radius = 6378.137 / sqrt( 1 - ( 1 - $ratio ) * sin( $lat ) ** 2 );
		$x = $radius * cos( $lat );
		$z = $radius * $ratio * sin( $lat );
		$phi = atan2( $z, $x );
		$sin = sin( $phi );
		$cos = cos( $phi );
		if ( $cos < 1e-10 ) {
			return null;
		}
		$radial = 6371.2 / hypot( $x, $z );
		$years = $year - self::EPOCH;
		$north = $east = $down = 0.0;
		$p = $norm = array( array( 1.0 ) );
		$dp = array( array( 0.0 ) );
		foreach ( self::COEFFICIENTS as list( $n, $m, $g, $h, $dg, $dh ) ) {
			// Associated Legendre functions, latitude derivatives and Schmidt normalization.
			if ( $m === $n ) {
				$p[ $n ][ $m ] = $cos * $p[ $n - 1 ][ $m - 1 ];
				$dp[ $n ][ $m ] = $cos * $dp[ $n - 1 ][ $m - 1 ] - $sin * $p[ $n - 1 ][ $m - 1 ];
			} else {
				$k = ( ( $n - 1 ) ** 2 - $m ** 2 ) / ( ( 2 * $n - 1 ) * ( 2 * $n - 3 ) );
				$p[ $n ][ $m ] = $sin * $p[ $n - 1 ][ $m ] - $k * ( $p[ $n - 2 ][ $m ] ?? 0 );
				$dp[ $n ][ $m ] = $sin * $dp[ $n - 1 ][ $m ] + $cos * $p[ $n - 1 ][ $m ] - $k * ( $dp[ $n - 2 ][ $m ] ?? 0 );
			}
			$norm[ $n ][ $m ] = 0 === $m
				? $norm[ $n - 1 ][0] * ( 2 * $n - 1 ) / $n
				: $norm[ $n ][ $m - 1 ] * sqrt( ( $n - $m + 1 ) * ( 1 === $m ? 2 : 1 ) / ( $n + $m ) );

			// Sum the spherical field, including each coefficient's annual change.
			$g += $years * $dg;
			$h += $years * $dh;
			$c = cos( $m * $lon );
			$s = sin( $m * $lon );
			$factor = $norm[ $n ][ $m ] * $radial ** ( $n + 2 );
			$term = $factor * ( $g * $c + $h * $s );
			$north -= $term * $dp[ $n ][ $m ];
			$east += $factor * ( $g * $s - $h * $c ) * $m * $p[ $n ][ $m ];
			$down -= $term * ( $n + 1 ) * $p[ $n ][ $m ];
		}
		// Return to the local horizontal plane. Withhold bearings in the magnetic blackout zone.
		$north = $north * cos( $phi - $lat ) - $down * sin( $phi - $lat );
		$east /= $cos;
		return hypot( $north, $east ) < 2000 ? null : rad2deg( atan2( $east, $north ) );
	}

	// NOAA WMM.COF, degree, order, g, h, annual change in g and h (nT and nT/year).
	private const COEFFICIENTS = array(
		array( 1, 0, -29351.8, 0.0, 12.0, 0.0 ),
		array( 1, 1, -1410.8, 4545.4, 9.7, -21.5 ),
		array( 2, 0, -2556.6, 0.0, -11.6, 0.0 ),
		array( 2, 1, 2951.1, -3133.6, -5.2, -27.7 ),
		array( 2, 2, 1649.3, -815.1, -8.0, -12.1 ),
		array( 3, 0, 1361.0, 0.0, -1.3, 0.0 ),
		array( 3, 1, -2404.1, -56.6, -4.2, 4.0 ),
		array( 3, 2, 1243.8, 237.5, 0.4, -0.3 ),
		array( 3, 3, 453.6, -549.5, -15.6, -4.1 ),
		array( 4, 0, 895.0, 0.0, -1.6, 0.0 ),
		array( 4, 1, 799.5, 278.6, -2.4, -1.1 ),
		array( 4, 2, 55.7, -133.9, -6.0, 4.1 ),
		array( 4, 3, -281.1, 212.0, 5.6, 1.6 ),
		array( 4, 4, 12.1, -375.6, -7.0, -4.4 ),
		array( 5, 0, -233.2, 0.0, 0.6, 0.0 ),
		array( 5, 1, 368.9, 45.4, 1.4, -0.5 ),
		array( 5, 2, 187.2, 220.2, 0.0, 2.2 ),
		array( 5, 3, -138.7, -122.9, 0.6, 0.4 ),
		array( 5, 4, -142.0, 43.0, 2.2, 1.7 ),
		array( 5, 5, 20.9, 106.1, 0.9, 1.9 ),
		array( 6, 0, 64.4, 0.0, -0.2, 0.0 ),
		array( 6, 1, 63.8, -18.4, -0.4, 0.3 ),
		array( 6, 2, 76.9, 16.8, 0.9, -1.6 ),
		array( 6, 3, -115.7, 48.8, 1.2, -0.4 ),
		array( 6, 4, -40.9, -59.8, -0.9, 0.9 ),
		array( 6, 5, 14.9, 10.9, 0.3, 0.7 ),
		array( 6, 6, -60.7, 72.7, 0.9, 0.9 ),
		array( 7, 0, 79.5, 0.0, -0.0, 0.0 ),
		array( 7, 1, -77.0, -48.9, -0.1, 0.6 ),
		array( 7, 2, -8.8, -14.4, -0.1, 0.5 ),
		array( 7, 3, 59.3, -1.0, 0.5, -0.8 ),
		array( 7, 4, 15.8, 23.4, -0.1, 0.0 ),
		array( 7, 5, 2.5, -7.4, -0.8, -1.0 ),
		array( 7, 6, -11.1, -25.1, -0.8, 0.6 ),
		array( 7, 7, 14.2, -2.3, 0.8, -0.2 ),
		array( 8, 0, 23.2, 0.0, -0.1, 0.0 ),
		array( 8, 1, 10.8, 7.1, 0.2, -0.2 ),
		array( 8, 2, -17.5, -12.6, 0.0, 0.5 ),
		array( 8, 3, 2.0, 11.4, 0.5, -0.4 ),
		array( 8, 4, -21.7, -9.7, -0.1, 0.4 ),
		array( 8, 5, 16.9, 12.7, 0.3, -0.5 ),
		array( 8, 6, 15.0, 0.7, 0.2, -0.6 ),
		array( 8, 7, -16.8, -5.2, -0.0, 0.3 ),
		array( 8, 8, 0.9, 3.9, 0.2, 0.2 ),
		array( 9, 0, 4.6, 0.0, -0.0, 0.0 ),
		array( 9, 1, 7.8, -24.8, -0.1, -0.3 ),
		array( 9, 2, 3.0, 12.2, 0.1, 0.3 ),
		array( 9, 3, -0.2, 8.3, 0.3, -0.3 ),
		array( 9, 4, -2.5, -3.3, -0.3, 0.3 ),
		array( 9, 5, -13.1, -5.2, 0.0, 0.2 ),
		array( 9, 6, 2.4, 7.2, 0.3, -0.1 ),
		array( 9, 7, 8.6, -0.6, -0.1, -0.2 ),
		array( 9, 8, -8.7, 0.8, 0.1, 0.4 ),
		array( 9, 9, -12.9, 10.0, -0.1, 0.1 ),
		array( 10, 0, -1.3, 0.0, 0.1, 0.0 ),
		array( 10, 1, -6.4, 3.3, 0.0, 0.0 ),
		array( 10, 2, 0.2, 0.0, 0.1, -0.0 ),
		array( 10, 3, 2.0, 2.4, 0.1, -0.2 ),
		array( 10, 4, -1.0, 5.3, -0.0, 0.1 ),
		array( 10, 5, -0.6, -9.1, -0.3, -0.1 ),
		array( 10, 6, -0.9, 0.4, 0.0, 0.1 ),
		array( 10, 7, 1.5, -4.2, -0.1, 0.0 ),
		array( 10, 8, 0.9, -3.8, -0.1, -0.1 ),
		array( 10, 9, -2.7, 0.9, -0.0, 0.2 ),
		array( 10, 10, -3.9, -9.1, -0.0, -0.0 ),
		array( 11, 0, 2.9, 0.0, 0.0, 0.0 ),
		array( 11, 1, -1.5, 0.0, -0.0, -0.0 ),
		array( 11, 2, -2.5, 2.9, 0.0, 0.1 ),
		array( 11, 3, 2.4, -0.6, 0.0, -0.0 ),
		array( 11, 4, -0.6, 0.2, 0.0, 0.1 ),
		array( 11, 5, -0.1, 0.5, -0.1, -0.0 ),
		array( 11, 6, -0.6, -0.3, 0.0, -0.0 ),
		array( 11, 7, -0.1, -1.2, -0.0, 0.1 ),
		array( 11, 8, 1.1, -1.7, -0.1, -0.0 ),
		array( 11, 9, -1.0, -2.9, -0.1, 0.0 ),
		array( 11, 10, -0.2, -1.8, -0.1, 0.0 ),
		array( 11, 11, 2.6, -2.3, -0.1, 0.0 ),
		array( 12, 0, -2.0, 0.0, 0.0, 0.0 ),
		array( 12, 1, -0.2, -1.3, 0.0, -0.0 ),
		array( 12, 2, 0.3, 0.7, -0.0, 0.0 ),
		array( 12, 3, 1.2, 1.0, -0.0, -0.1 ),
		array( 12, 4, -1.3, -1.4, -0.0, 0.1 ),
		array( 12, 5, 0.6, -0.0, -0.0, -0.0 ),
		array( 12, 6, 0.6, 0.6, 0.1, -0.0 ),
		array( 12, 7, 0.5, -0.1, -0.0, -0.0 ),
		array( 12, 8, -0.1, 0.8, 0.0, 0.0 ),
		array( 12, 9, -0.4, 0.1, 0.0, -0.0 ),
		array( 12, 10, -0.2, -1.0, -0.1, -0.0 ),
		array( 12, 11, -1.3, 0.1, -0.0, 0.0 ),
		array( 12, 12, -0.7, 0.2, -0.1, -0.1 ),
	);
}
