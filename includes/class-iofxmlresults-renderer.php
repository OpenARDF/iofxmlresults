<?php
/**
 * HTML renderer for IOF XML Results and Split times tables.
 *
 * Matches the table structure and CSS classes used on backwoodsok.org.
 *
 * @package IOFXMLResults
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-iofxmlresults-course-diagram.php';

class IOFXMLResults_Renderer {

	/**
	 * Number of controls per row chunk in the split-times table.
	 */
	const CONTROLS_PER_ROW = 10;

	/**
	 * Render parsed results data into HTML.
	 *
	 * @param array $data Parsed event/class/runner data.
	 * @param array $args Display options ('show_results' => bool, 'show_splits' => bool).
	 * @return string
	 */
	public static function render( array $data, array $args = array() ) {
		$defaults = array(
			'show_results' => true,
			'show_splits'  => true,
		);
		$args     = wp_parse_args( $args, $defaults );

		$event_name = isset( $data['event_name'] ) ? $data['event_name'] : '';
		$event_date = isset( $data['event_date'] ) ? $data['event_date'] : '';
		$classes    = isset( $data['classes'] ) && is_array( $data['classes'] ) ? $data['classes'] : array();

		if ( empty( $classes ) && empty( $args['publication'] ) ) {
			return '<p>' . esc_html__( 'No class results found in XML file.', 'iofxmlresults' ) . '</p>';
		}

		if ( 'modern' === ( $args['layout'] ?? 'classic' ) ) {
			require_once __DIR__ . '/class-iofxmlresults-modern-renderer.php';
			return IOFXMLResults_Modern_Renderer::results( $data, $args );
		}

		$classes = self::with_diagrams( $classes, $args['diagrams'] ?? array() );
		ob_start();
		echo '<div class="iofxmlresults-container">';

		if ( $args['show_results'] ) {
			self::render_results_section( $event_name, $event_date, $classes );
		}

		if ( $args['show_splits'] ) {
			self::render_splits_section( $event_name, $event_date, $classes, true, ! $args['show_results'] );
		}

		echo '</div>';
		return ob_get_clean();
	}

	/** Assign one figure per course in display order, including when a publication reorders its classes. */
	protected static function with_diagrams( $classes, $diagrams, $xml_classes = array(), $publication = null ) {
		if ( ! $diagrams ) {
			return $classes;
		}
		$seen = array();
		foreach ( $classes as $i => $class ) {
			$source = $publication ? IOFXMLResults_Publication::class_index( $publication->categories[ $i ], $xml_classes ) : $i;
			$diagram = $diagrams[ $source ] ?? null;
			if ( ! $diagram ) {
				continue;
			}
			if ( ! isset( $seen[ $diagram['key'] ] ) ) {
				$classes[ $i ]['diagram'] = $diagram;
				$seen[ $diagram['key'] ] = count( $seen ) + 1;
			}
			$classes[ $i ]['diagram_group'] = $seen[ $diagram['key'] ];
		}
		return $classes;
	}

	/**
	 * Render Section 1: Summary Results per class.
	 *
	 * @param string $event_name Event name.
	 * @param string $event_date Event date.
	 * @param array  $classes    Parsed classes.
	 */
	private static function render_results_section( $event_name, $event_date, array $classes ) {
		?>
		<header>
			<h1><?php echo esc_html( $event_name ); ?>,<br />
			<?php esc_html_e( 'Results', 'iofxmlresults' ); ?></h1>
			<?php if ( '' !== $event_date ) : ?>
				<h2><?php echo esc_html( $event_date ); ?></h2>
			<?php endif; ?>
		</header>
		<?php
		foreach ( $classes as $class ) :
			$km       = self::format_km( $class['length_meters'] );
			$num_ctrl = (int) $class['number_of_controls'];
			?>
			<section>
				<p class="cat-title">
					<span class="category"><?php echo esc_html( $class['name'] ); ?></span><br />
					<span class="controls"><?php echo esc_html( $km ); ?> km (<?php echo esc_html( $num_ctrl ); ?> Controls)</span>
				</p><?php IOFXMLResults_Course_Diagram::display( $class['diagram'] ?? null ); ?>
				<table class="iofxmlresults-summary-table">
					<thead>
						<tr>
							<th class="pos"><?php esc_html_e( 'Pl', 'iofxmlresults' ); ?></th>
							<th class="name"><?php esc_html_e( 'Name', 'iofxmlresults' ); ?></th>
							<th class="club"><?php esc_html_e( 'Club', 'iofxmlresults' ); ?></th>
							<th class="time"><?php esc_html_e( 'Time', 'iofxmlresults' ); ?></th>
							<th class="loss"><?php esc_html_e( 'Behind', 'iofxmlresults' ); ?></th>
							<th class="card"><?php esc_html_e( 'Card', 'iofxmlresults' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $class['runners'] as $runner ) : ?>
						<?php
						$pos_display  = ( 'OK' === $runner['status'] && null !== $runner['position'] ) ? (string) $runner['position'] : '&#8211;';
						$time_display = self::format_runner_result_time( $runner );
						// This table displays whole seconds even when the export has finer resolution.
						$loss_display = ( 'OK' === $runner['status'] && (int) $runner['behind_sec'] > 0 )
							? '+' . self::format_seconds( $runner['behind_sec'] )
							: '';
						$club_display = '' !== $runner['club'] ? esc_html( $runner['club'] ) : '&nbsp;';
						?>
						<tr>
							<td class="pos"><?php echo $pos_display; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td class="name"><?php echo esc_html( $runner['name'] ); ?></td>
							<td class="club"><?php echo $club_display; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td class="time"><?php echo esc_html( $time_display ); ?></td>
							<td class="loss"><?php echo esc_html( $loss_display ); ?></td>
							<td class="card"><?php echo esc_html( $runner['card'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</section>
			<?php
		endforeach;
	}

	/**
	 * Render Section 2: Split times per class.
	 *
	 * @param string $event_name Event name.
	 * @param string $event_date Event date.
	 * @param array  $classes    Parsed classes.
	 */
	protected static function render_splits_section( $event_name, $event_date, array $classes, $show_heading = true, $show_diagrams = false ) {
		?>
		<div class="iofxmlresults-splits-section">
		<?php if ( $show_heading ) : ?>
		<h1><?php echo esc_html( $event_name ); ?>, <?php esc_html_e( 'Split times', 'iofxmlresults' ); ?></h1>
		<?php if ( '' !== $event_date ) : ?>
			<h2><?php echo esc_html( $event_date ); ?></h2>
		<?php endif; ?>
		<?php
		endif;
		foreach ( $classes as $class ) :
			$controls      = $class['controls'];
			$runners       = $class['runners'];
			$runner_count  = count( $runners );
			$km            = self::format_km( $class['length_meters'] );
			$num_ctrl      = (int) $class['number_of_controls'];
			$control_items = array();

			foreach ( $controls as $ctrl ) {
				$control_items[] = array(
					'type'  => 'control',
					'index' => $ctrl['num'] - 1,
					'label' => $ctrl['num'] . ' (' . $ctrl['code'] . ')',
				);
			}
			$control_items[] = array(
				'type'  => 'finish',
				'label' => __( 'Finish', 'iofxmlresults' ),
			);

			$chunks = array_chunk( $control_items, self::CONTROLS_PER_ROW );
			?>
			<div class="iofxmlresults-course-splits"><?php if ( $show_diagrams ) { IOFXMLResults_Course_Diagram::display( $class['diagram'] ?? null ); } ?>
			<div class="iofxmlresults-splits-controls">
				<button type="button" class="iofxmlresults-toggle-cum" aria-pressed="false" data-hide-label="<?php echo esc_attr__( 'Hide cumulative times', 'iofxmlresults' ); ?>" data-show-label="<?php echo esc_attr__( 'Show cumulative times', 'iofxmlresults' ); ?>"><?php esc_html_e( 'Hide cumulative times', 'iofxmlresults' ); ?></button>
			</div>
			<div class="iofxmlresults-splits-wrap">
				<table class="iofxmlresults-splits-table" width="1670px">
					<colgroup>
						<col width="30px" />
						<col width="140px" />
						<col width="100px" />
						<?php for ( $i = 0; $i < self::CONTROLS_PER_ROW; $i++ ) : ?>
							<col width="60px" />
							<col width="50px" />
							<col width="30px" />
						<?php endfor; ?>
					</colgroup>
					<thead>
						<tr class="head1">
							<td colspan="2"><?php echo esc_html( $class['name'] ); ?> (<?php echo esc_html( $runner_count ); ?>)</td>
							<td colspan="4"><?php echo esc_html( $km ); ?> km <?php echo esc_html( $num_ctrl ); ?> C </td>
							<td colspan="27">&nbsp;</td>
						</tr>
						<tr class="head2">
							<td>Pl</td>
							<td>Name / Club</td>
							<td align="right">Time</td>
							<td colspan="30">&nbsp;</td>
						</tr>
						<?php foreach ( $chunks as $chunk_idx => $chunk ) : ?>
							<tr class="<?php echo 0 === ( $chunk_idx % 2 ) ? 'codes1' : 'codes2'; ?>">
								<td colspan="3">&nbsp;</td>
								<?php foreach ( $chunk as $item ) : ?>
									<td colspan="3" align="center"><?php echo esc_html( $item['label'] ); ?></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
						<tr>
							<td>&nbsp;</td>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $runners as $runner ) : ?>
							<?php
							$pos_display  = ( 'OK' === $runner['status'] && null !== $runner['position'] ) ? (string) $runner['position'] : '&#8211;';
							$time_display = self::format_runner_result_time( $runner );

							foreach ( $chunks as $chunk_idx => $chunk ) :
								$row_num = $chunk_idx + 1;
								$cls_a   = 'rr' . $row_num . 'a' . ( $chunk_idx > 0 ? ' iofxmlresults-cum-row' : '' );
								$cls_b   = 'rr' . $row_num . 'b';
								?>
								<tr class="<?php echo esc_attr( $cls_a ); ?>">
									<?php if ( 0 === $chunk_idx ) : ?>
										<td class="pos"><?php echo $pos_display; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
										<td class="name"><?php echo esc_html( $runner['name'] ); ?></td>
										<td class="time"><?php echo esc_html( $time_display ); ?></td>
									<?php else : ?>
										<td colspan="3">&nbsp;</td>
									<?php endif; ?>
									<?php
									foreach ( $chunk as $item ) {
										self::render_split_cells( $runner, $item, 'cum' );
									}
									?>
								</tr>
								<tr class="<?php echo esc_attr( $cls_b ); ?>">
									<?php if ( 0 === $chunk_idx ) : ?>
										<td>&nbsp;</td>
										<td class="club"><?php echo esc_html( $runner['club'] ); ?></td>
										<td>&nbsp;</td>
									<?php else : ?>
										<td colspan="3">&nbsp;</td>
									<?php endif; ?>
									<?php
									foreach ( $chunk as $item ) {
										self::render_split_cells( $runner, $item, 'leg' );
									}
									?>
								</tr>
							<?php endforeach; ?>

							<?php if ( ! empty( $runner['additional_splits'] ) ) : ?>
								<?php
								$extra_chunks = array_chunk( $runner['additional_splits'], self::CONTROLS_PER_ROW );
								foreach ( $extra_chunks as $extra_chunk ) :
									?>
									<tr class="rrEa">
										<td colspan="3">&nbsp;</td>
										<?php foreach ( $extra_chunk as $extra ) : ?>
											<td class="c_tt"><?php echo null !== $extra['time'] ? esc_html( self::format_seconds( $extra['time'] ) ) : '&nbsp;'; ?></td>
											<td>&nbsp;</td>
											<td>&nbsp;</td>
										<?php endforeach; ?>
									</tr>
									<tr class="rrEb">
										<td colspan="3">&nbsp;</td>
										<?php foreach ( $extra_chunk as $extra ) : ?>
											<td class="c_ct">*<?php echo esc_html( $extra['code'] ); ?></td>
											<td>&nbsp;</td>
											<td>&nbsp;</td>
										<?php endforeach; ?>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>

							<tr>
								<td>&nbsp;</td>
							</tr>
						<?php endforeach; ?>

						<?php if ( null !== $class['ideal_total'] || ! empty( $class['ideal_legs'] ) ) : ?>
							<?php foreach ( $chunks as $chunk_idx => $chunk ) : ?>
								<tr class="rIdeal">
									<?php if ( 0 === $chunk_idx ) : ?>
										<td>&nbsp;</td>
										<td><?php esc_html_e( 'Ideal time:', 'iofxmlresults' ); ?></td>
										<td class="time"><?php echo null !== $class['ideal_total'] ? esc_html( self::format_seconds( $class['ideal_total'] ) ) : ''; ?></td>
									<?php else : ?>
										<td colspan="3">&nbsp;</td>
									<?php endif; ?>
									<?php foreach ( $chunk as $item ) : ?>
										<?php
										$ideal_sec = null;
										if ( 'control' === $item['type'] && isset( $class['ideal_legs'][ $item['index'] ] ) ) {
											$ideal_sec = $class['ideal_legs'][ $item['index'] ];
										} elseif ( 'finish' === $item['type'] ) {
											$ideal_sec = $class['ideal_finish_leg'];
										}
										?>
										<td class="c_tt"><?php echo null !== $ideal_sec ? esc_html( self::format_seconds( $ideal_sec ) ) : '&nbsp;'; ?></td>
										<td colspan="2">&nbsp;</td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
			</div>
			<?php
		endforeach;
		echo '</div>';
	}

	/**
	 * Render the 3 cells (time, behind, rank) for a single control or Finish.
	 *
	 * @param array  $runner Runner data.
	 * @param array  $item   Control or finish item.
	 * @param string $mode   'cum' or 'leg'.
	 */
	private static function render_split_cells( array $runner, array $item, $mode ) {
		$prefix = ( 'cum' === $mode ) ? 'c_t' : 'c_c';

		if ( 'control' === $item['type'] ) {
			$idx  = $item['index'];
			$leg  = isset( $runner['legs'][ $idx ] ) ? $runner['legs'][ $idx ] : array();
			$sec  = isset( $leg[ $mode ] ) ? $leg[ $mode ] : null;
			$rank = isset( $leg[ $mode . '_rank' ] ) ? $leg[ $mode . '_rank' ] : null;
			$diff = isset( $leg[ $mode . '_behind' ] ) ? $leg[ $mode . '_behind' ] : null;
		} else {
			$field = ( 'cum' === $mode ) ? 'finish_cum' : 'finish_leg';
			$sec   = isset( $runner[ $field ] ) ? $runner[ $field ] : null;
			$rank  = isset( $runner[ $field . '_rank' ] ) ? $runner[ $field . '_rank' ] : null;
			$diff  = isset( $runner[ $field . '_behind' ] ) ? $runner[ $field . '_behind' ] : null;
		}

		$cum_class = ( 'cum' === $mode ) ? ' iofxmlresults-cum-cell' : '';

		if ( null === $sec ) {
			if ( 'cum' === $mode && 'control' === $item['type'] ) {
				echo '<td class="c_tt iofxmlresults-cum-cell">-:&#8211;</td><td class="iofxmlresults-cum-cell">&nbsp;</td><td class="iofxmlresults-cum-cell">&nbsp;</td>';
			} else {
				echo '<td class="' . esc_attr( trim( $cum_class ) ) . '">&nbsp;</td><td class="' . esc_attr( trim( $cum_class ) ) . '">&nbsp;</td><td class="' . esc_attr( trim( $cum_class ) ) . '">&nbsp;</td>';
			}
			return;
		}

		$pos_class = '';
		if ( null !== $rank && $rank >= 1 && $rank <= 3 && 'OK' === $runner['status'] ) {
			$pos_class = ' pos' . $rank;
		}

		$time_str = self::format_seconds( $sec );
		$diff_str = ( null !== $diff ) ? '+' . self::format_seconds( $diff ) : '';
		$rank_str = ( null !== $rank ) ? '(' . $rank . ')' : '';

		printf(
			'<td class="%1$s">%2$s</td><td class="%3$s">%4$s</td><td class="%5$s">%6$s</td>',
			esc_attr( $prefix . 't' . $pos_class . $cum_class ),
			esc_html( $time_str ),
			esc_attr( $prefix . 'a' . $pos_class . $cum_class ),
			'' !== $diff_str ? esc_html( $diff_str ) : '&nbsp;',
			esc_attr( $prefix . 'p' . $pos_class . $cum_class ),
			'' !== $rank_str ? esc_html( $rank_str ) : '&nbsp;'
		);
	}

	/**
	 * Format runner's overall time or status code (MP, DNF, DNS, DSQ, OT).
	 *
	 * @param array $runner Runner data.
	 * @return string
	 */
	protected static function format_runner_result_time( array $runner ) {
		if ( 'OK' === $runner['status'] && null !== $runner['time_sec'] ) {
			return self::format_seconds( $runner['time_sec'] );
		}

		$map = array(
			'MissingPunch' => 'MP',
			'DidNotFinish' => 'DNF',
			'DidNotStart'  => 'DNS',
			'Disqualified' => 'DSQ',
			'OverTime'     => 'OT',
		);

		return isset( $map[ $runner['status'] ] ) ? $map[ $runner['status'] ] : $runner['status'];
	}

	/**
	 * Format seconds as mm:ss (e.g. 2495 -> 41:35, 6240 -> 104:00).
	 *
	 * @param int $seconds Total seconds.
	 * @return string
	 */
	protected static function format_seconds( $seconds ) {
		$seconds = max( 0, (int) $seconds );
		$mins    = (int) floor( $seconds / 60 );
		$secs    = $seconds % 60;
		return sprintf( '%d:%02d', $mins, $secs );
	}

	/**
	 * Format meters as km with 1 decimal place (e.g. 2750 -> 2.8).
	 *
	 * @param int $meters Distance in meters.
	 * @return string
	 */
	protected static function format_km( $meters ) {
		return number_format( round( ( (int) $meters ) / 1000, 1 ), 1, '.', '' );
	}
}
