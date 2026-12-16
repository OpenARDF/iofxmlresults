<?php
/** Site administrator controls for protecting event sources and erasing derived data. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_Privacy {
	const SLUG = 'iofxmlresults-privacy';

	public static function policy() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'IOF XML Results', '<p>' . esc_html__( 'We publish organizer-supplied results including names, categories, clubs, bibs, times, places, scores and control visits. When expressly enabled, we may display SI card numbers or offer XML standings. Optional reports are public files.', 'iofxmlresults' ) . '</p><p>' .
				esc_html__( 'We retain original Media Library uploads until an administrator removes them. The plugin caches parsed results locally until cleared, updated or uninstalled. Backups or previously downloaded copies may persist. Contact the site administrator for corrections or removal. The plugin calculates magnetic north locally and does not track visitors.', 'iofxmlresults' ) . '</p>' );
		}
	}

	public static function menu() {
		add_management_page( 'IOF Results', 'IOF Results', 'manage_options', self::SLUG, array( self::class, 'screen' ) );
	}

	/** List view and Edit Media both use the same attachment-bound administrator action. */
	private static function original_link( $id ) {
		if ( ! IOFXMLResults_Sources::can_recover( $id ) ) {
			return '';
		}
		$url = add_query_arg( array( 'action' => 'iofxmlresults_original', 'attachment_id' => $id ), admin_url( 'admin-post.php' ) );
		return '<a href="' . esc_url( wp_nonce_url( $url, 'iofxmlresults_original_' . $id ) ) . '">' .
			esc_html__( 'Download original', 'iofxmlresults' ) . '</a>';
	}

	public static function media_actions( $actions, $post ) {
		$link = self::original_link( $post->ID );
		if ( $link ) {
			$actions['iofxmlresults_original'] = $link;
		}
		return $actions;
	}

	public static function edit_media( $post ) {
		$link = self::original_link( $post->ID );
		if ( $link ) {
			echo '<div class="misc-pub-section">' . $link . '</div>';
		}
	}

	/** Never serve the public path or trust a previously rendered link for authorization. */
	public static function download() {
		$id = absint( $_GET['attachment_id'] ?? 0 );
		check_admin_referer( 'iofxmlresults_original_' . $id );
		$bytes = IOFXMLResults_Sources::original( $id );
		if ( ! is_string( $bytes ) ) {
			wp_die( esc_html__( 'The original is unavailable.', 'iofxmlresults' ), '', array( 'response' => 403 ) );
		}
		$name = sanitize_file_name( wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) ) );
		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . ( $name ?: 'iof-source-' . $id ) . '"' );
		echo $bytes;
		exit;
	}

	/** Inspect the saved markup without executing blocks or shortcodes. */
	private static function collect( $blocks, &$ids ) {
		foreach ( $blocks as $block ) {
			if ( 'iofxmlresults/results' === $block['blockName'] ) {
				$a = $block['attrs'];
				$ids[] = IOFXMLResults_Sources::id( $a['attachmentId'] ?? 0, $a['fileUrl'] ?? '' );
				$ids[] = IOFXMLResults_Sources::id( $a['courseAttachmentId'] ?? 0, $a['courseFileUrl'] ?? '' );
				foreach ( array( 'courseDataId', 'publicationId', 'radioPublicationId' ) as $field ) {
					$ids[] = (int) ( $a[ $field ] ?? 0 );
				}
			}
			self::collect( $block['innerBlocks'], $ids );
		}
	}

	private static function sources( $page ) {
		$ids = array();
		if ( ! $page || ! current_user_can( 'edit_post', $page ) || 'publish' !== get_post_status( $page ) ||
			! in_array( get_post_type( $page ), array( 'post', 'page' ), true ) ) {
			return $ids;
		}
		$content = get_post_field( 'post_content', $page, 'raw' );
		self::collect( parse_blocks( $content ), $ids );
		preg_match_all( '/' . get_shortcode_regex( array( 'iofxmlresults' ) ) . '/s', $content, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			if ( '[' === $match[1] && ']' === $match[6] ) {
				continue;
			}
			$a = shortcode_parse_atts( $match[3] );
			$ids[] = IOFXMLResults_Sources::id( $a['id'] ?? 0, $a['file'] ?? '' );
			$ids[] = IOFXMLResults_Sources::id( $a['course_id'] ?? 0, $a['course_file'] ?? '' );
			foreach ( array( 'course_data_id', 'publication_id', 'radio_publication_id' ) as $field ) {
				$ids[] = (int) ( $a[ $field ] ?? 0 );
			}
		}
		return array_unique( array_filter( $ids ) );
	}

	/** Bind a protection request to the reviewed attachment IDs and file contents. */
	private static function fingerprint( $ids ) {
		$hashes = array();
		foreach ( $ids as $id ) {
			$path = self::path( $id );
			$hashes[ $id ] = $path && filesize( $path ) <= IOFXMLResults_Parser::MAX_BYTES ? hash_file( 'sha256', $path ) : '';
		}
		return hash( 'sha256', wp_json_encode( $hashes ) );
	}

	private static function path( $id ) {
		return current_user_can( 'edit_post', $id ) ? IOFXMLResults_Sources::path( $id, array_merge( IOFXMLResults_Sources::XML, IOFXMLResults_Sources::JSON ) ) : null;
	}

	private static function form( $operation, $page, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="iofxmlresults_privacy"><input type="hidden" name="source_page" value="' . (int) $page . '">';
		echo '<input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">';
		wp_nonce_field( self::SLUG . $page . ':' . $operation, '_wpnonce', true, true );
		submit_button( $label, 'secondary', 'submit', false );
		echo '</form>';
	}

	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = absint( $_GET['source_page'] ?? 0 );
		$ids = self::sources( $page );
		echo '<div class="wrap"><h1>IOF Results</h1>';
		$messages = array(
			'cleared' => __( 'Results caches cleared. Published pages rebuild them on the next visit.', 'iofxmlresults' ),
			'protected' => __( 'All listed sources were verified and protected. Clear page and CDN caches.', 'iofxmlresults' ),
			'failed' => __( 'Some sources could not be protected. Check file permissions and original backups.', 'iofxmlresults' ),
		);
		echo '<p><strong>' . esc_html( $messages[ sanitize_key( $_GET['done'] ?? '' ) ] ?? '' ) . '</strong></p>';
		echo '<h2>' . esc_html__( 'Protect event sources', 'iofxmlresults' ) . '</h2><p>' .
			esc_html__( 'Select a published page or post to review older XML and publication JSON. Optional reports and images remain public.', 'iofxmlresults' ) . '</p>';
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		// Search for direct block and shortcode references without loading every post on the site.
		$items = get_posts( array(
			'post_type' => array( 'page', 'post' ), 'post_status' => 'publish', 'numberposts' => -1,
			's' => 'iofxmlresults', 'orderby' => 'title', 'order' => 'ASC',
			'update_post_meta_cache' => false, 'update_post_term_cache' => false,
		) );
		echo '<select name="source_page" id="source_page" aria-label="' . esc_attr__( 'Results page or post', 'iofxmlresults' ) . '">';
		echo '<option value="0">' . esc_html__( 'Select a page or post', 'iofxmlresults' ) . '</option>';
		foreach ( $items as $item ) {
			if ( ! current_user_can( 'edit_post', $item->ID ) ) {
				continue;
			}
			$type = get_post_type_object( $item->post_type )->labels->singular_name;
			echo '<option value="' . (int) $item->ID . '"' . selected( $page, $item->ID, false ) . '>' .
				esc_html( $item->post_title . ' (' . $type . ' #' . $item->ID . ')' ) . '</option>';
		}
		echo '</select>';
		submit_button( __( 'Review sources', 'iofxmlresults' ), 'secondary', 'submit', false );
		echo '</form>';
		if ( $ids ) {
			echo '<p>' . esc_html__( 'Keep an original backup. Protection replaces public file contents with placeholders for every page sharing these attachments. The originals remain in private Media Library metadata. Earlier downloads and cached copies cannot be recalled.', 'iofxmlresults' ) . '</p>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Attachment', 'iofxmlresults' ) . '</th><th>' . esc_html__( 'Storage', 'iofxmlresults' ) . '</th><th>' . esc_html__( 'Administrator copy', 'iofxmlresults' ) . '</th></tr></thead><tbody>';
			$pending = false;
			foreach ( $ids as $id ) {
				$path = self::path( $id );
				$protected = $path && IOFXMLResults_Sources::protected_file( $id, $path );
				$pending = $pending || ! $protected;
				$status = ! $path ? __( 'Unavailable', 'iofxmlresults' ) : ( $protected ? __( 'Protected', 'iofxmlresults' ) : __( 'Review public file', 'iofxmlresults' ) );
				echo '<tr><td>' . (int) $id . ' ' . esc_html( $path ? wp_basename( $path ) : '' ) . '</td><td>' . esc_html( $status ) . '</td><td>';
				if ( $protected ) {
					echo self::original_link( $id );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table><p></p>';
			if ( $pending ) {
				self::form( 'protect-' . self::fingerprint( $ids ), $page, __( 'Protect listed sources', 'iofxmlresults' ) );
			}
		} elseif ( $page ) {
			echo '<p>' . esc_html__( 'No matching sources found in these results blocks or shortcodes.', 'iofxmlresults' ) . '</p>';
		}
		echo '<h2>' . esc_html__( 'Cached results', 'iofxmlresults' ) . '</h2><p>' .
			esc_html__( 'Clear derived data for all events on this site. Page settings and source attachments are preserved.', 'iofxmlresults' ) . '</p>';
		self::form( 'clear', 0, __( 'Clear results caches', 'iofxmlresults' ) );
		echo '</div>';
	}

	public static function submit() {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'iofxmlresults' ), '', array( 'response' => 403 ) );
		}
		$page = absint( $_POST['source_page'] ?? 0 );
		$op = sanitize_key( $_POST['operation'] ?? '' );
		check_admin_referer( self::SLUG . $page . ':' . $op );
		$ids = self::sources( $page );
		$done = 'failed';
		if ( 'clear' === $op ) {
			IOFXMLResults_DB::clear_all_data();
			$done = 'cleared';
		} elseif ( $ids && 'protect-' . self::fingerprint( $ids ) === $op ) {
			$done = 'protected';
			foreach ( $ids as $id ) {
				if ( ! IOFXMLResults_Sources::protect( $id ) ) {
					$done = 'failed';
				}
			}
			IOFXMLResults_DB::clear_all_data();
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'source_page' => $page, 'done' => $done ), admin_url( 'tools.php' ) ) );
		exit;
	}
}
