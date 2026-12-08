<?php
/** Render only plugin-owned SVG primitives and text; uploaded XML is never embedded as markup. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_Course_Diagram {
	public static function display( $diagram ) {
		if ( empty( $diagram ) ) {
			return;
		}
		$title = sprintf( __( 'Course diagram — %s', 'iofxmlresults' ), $diagram['name'] );
		echo '<figure class="iof-course-diagram">';
		if ( ! empty( $diagram['image'] ) ) {
			printf( '<img src="%s" alt="%s" loading="lazy">', esc_url( $diagram['image'] ), esc_attr( $title ) );
		} else {
			self::svg( $diagram, $title );
		}
		echo '<figcaption><strong>' . esc_html( $title ) . '</strong>';
		if ( ! empty( $diagram['basis'] ) && ! empty( $diagram['visits'] ) ) {
			echo '<span>' . esc_html( $diagram['basis'] . ' · ' . implode( ' → ', array_column( $diagram['visits'], 'label' ) ) ) . '</span>';
		}
		$metrics = array();
		if ( isset( $diagram['length'] ) ) {
			$label = $diagram['straight'] ? __( 'Straight-line length', 'iofxmlresults' ) :
				( 'radio' === $diagram['type'] ? __( 'Horizontal length', 'iofxmlresults' ) : __( 'Course length', 'iofxmlresults' ) );
			$metrics[] = $label . ' ' . number_format_i18n( $diagram['length'] ) . ' m';
		}
		foreach ( array( 'climb' => __( 'Climb', 'iofxmlresults' ), 'effective' => __( 'Effective length', 'iofxmlresults' ) ) as $field => $label ) {
			if ( isset( $diagram[ $field ] ) ) {
				$metrics[] = $label . ' ' . number_format_i18n( $diagram[ $field ] ) . ' m';
			}
		}
		if ( $metrics ) {
			echo '<span>' . esc_html( implode( ' · ', $metrics ) ) . '</span>';
		}
		if ( isset( $diagram['published_climb'] ) ) {
			$published = array();
			if ( isset( $diagram['published_length'] ) ) {
				$published[] = sprintf( __( 'Length %s m', 'iofxmlresults' ), number_format_i18n( $diagram['published_length'] ) );
			}
			$published[] = sprintf( __( 'Climb %s m', 'iofxmlresults' ), number_format_i18n( $diagram['published_climb'] ) );
			if ( isset( $diagram['published_length'] ) ) {
				$published[] = sprintf( __( 'Effective length %s m', 'iofxmlresults' ), number_format_i18n( $diagram['published_length'] + 10 * $diagram['published_climb'] ) );
			}
			echo '<span>' . esc_html( __( 'Organizer’s course figures', 'iofxmlresults' ) . ' · ' . implode( ' · ', $published ) ) . '</span>';
		}
		if ( ! empty( $diagram['notice'] ) ) {
			echo '<span>' . esc_html( $diagram['notice'] ) . '</span>';
		}
		echo '</figcaption></figure>';
	}

	private static function svg( $diagram, $title ) {
		$visits = $diagram['visits'];
		$origin = $visits[0]['lng'];
		$cosine = cos( deg2rad( array_sum( array_column( $visits, 'lat' ) ) / count( $visits ) ) );
		$xs = $ys = array();
		foreach ( $visits as $point ) {
			// Unwrap longitude around the start so a local course can cross the antimeridian.
			$xs[] = ( fmod( $point['lng'] - $origin + 540, 360 ) - 180 ) * $cosine;
			$ys[] = -$point['lat'];
		}
		$width = max( $xs ) - min( $xs );
		$height = max( $ys ) - min( $ys );
		$scale = min( 460 / max( $width, 0.000001 ), 235 / max( $height, 0.000001 ) );
		$left = ( 600 - $width * $scale ) / 2 - min( $xs ) * $scale;
		$top = ( 310 - $height * $scale ) / 2 - min( $ys ) * $scale;
		$points = array();
		foreach ( $visits as $i => $point ) {
			$points[] = array( (int) round( $left + $xs[ $i ] * $scale ), (int) round( $top + $ys[ $i ] * $scale ) );
		}
		printf( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 310" role="img" aria-label="%s"><title>%s</title>', esc_attr( $title ), esc_html( $title ) );
		echo '<desc>' . esc_html( implode( ', ', array_map( static function ( $point ) {
			return $point['label'] . ( null === $point['score'] ? '' : ' (' . sprintf( __( '%s pts', 'iofxmlresults' ), $point['score'] ) . ')' );
		}, $visits ) ) ) . '</desc>';
		if ( $diagram['draw'] ) {
			for ( $i = 1, $count = count( $visits ); $i < $count; ++$i ) {
				if ( 'regular' === $diagram['type'] && ( $visits[ $i ]['free'] || $visits[ $i - 1 ]['free'] ) ) {
					continue;
				}
				printf( '<line x1="%d" y1="%d" x2="%d" y2="%d"/>', $points[ $i - 1 ][0], $points[ $i - 1 ][1], $points[ $i ][0], $points[ $i ][1] );
			}
		}
		// Group repeated visits and colocated objects. Each distinct label appears at the shared symbol.
		$markers = array();
		foreach ( $visits as $i => $visit ) {
			$key = implode( ',', $points[ $i ] );
			$label = $visit['label'];
			if ( 'regular' === $diagram['type'] && 'Control' === $visit['role'] && ! $visit['free'] ) {
				$label = $i . ' (' . $label . ')';
			} elseif ( 'score' === $diagram['type'] && null !== $visit['score'] ) {
				$label .= ' (' . sprintf( __( '%s pts', 'iofxmlresults' ), $visit['score'] ) . ')';
			}
			$markers[ $key ]['roles'][ $visit['role'] ] = true;
			$markers[ $key ]['labels'][] = $label;
			$markers[ $key ]['point'] = $points[ $i ];
		}
		$placed_labels = array();
		foreach ( $markers as $marker ) {
			list( $x, $y ) = $marker['point'];
			printf( '<g transform="translate(%d %d)">', $x, $y );
			if ( isset( $marker['roles']['Finish'] ) ) {
				echo '<circle r="12"/><circle r="8"/>';
			}
			if ( isset( $marker['roles']['Start'] ) ) {
				echo '<polygon points="0,-10 -9,7 9,7"/>';
			} elseif ( ! isset( $marker['roles']['Finish'] ) ) {
				echo '<circle r="8"/>';
			}
			$label = implode( ' / ', array_unique( $marker['labels'] ) );
			// Use the least crowded nearby label row, keeping text within the SVG viewport.
			$label_width = min( 580, max( 16, strlen( $label ) * 8 ) );
			$label_x = max( 4, min( 596 - $label_width, $x + ( $x > 300 ? -8 - $label_width : 8 ) ) );
			$best_overlap = INF;
			foreach ( array( -14, 25, -34, 45, -54, 65 ) as $dy ) {
				$baseline = max( 18, min( 305, $y + $dy ) );
				$overlap = 0;
				foreach ( $placed_labels as list( $other_x, $other_y, $other_width ) ) {
					if ( abs( $baseline - $other_y ) < 18 ) {
						$overlap += max( 0, min( $label_x + $label_width, $other_x + $other_width ) - max( $label_x, $other_x ) );
					}
				}
				if ( $overlap < $best_overlap ) {
					$best_overlap = $overlap;
					$label_y = $baseline;
				}
				if ( 0 === $overlap ) {
					break;
				}
			}
			$placed_labels[] = array( $label_x, $label_y, $label_width );
			printf( '<text x="%d" y="%d">%s</text></g>', $label_x - $x, $label_y - $y, esc_html( $label ) );
		}
		echo '</svg>';
	}
}
