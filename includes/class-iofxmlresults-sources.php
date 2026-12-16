<?php
/** WordPress storage boundary for Results, CourseData and Radio-Oracle publications. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_Sources {
	const META = '_iofxmlresults_source_v1';
	const XML = array( 'application/xml', 'text/xml' );
	const JSON = array( 'application/json', 'text/plain' );
	// These uninformative placeholders preserve Media Library IDs and filenames.
	const XML_MARKER = '<PrivateIOFSource/>';
	const JSON_MARKER = '{"privateIOFSource":true}';
	private static $pending = array();
	private static $checking_site_policy = false;

	public static function upload_mimes( $mimes ) {
		if ( ! self::$checking_site_policy ) {
			$mimes += array( 'xml' => 'application/xml', 'json' => 'application/json' );
		}
		return $mimes;
	}

	/** Ask WordPress for this user's normal policy without our two additions. Other
	 * plugins may independently register exactly the same MIME types, even later.
	 */
	public static function site_allows( $filename ) {
		if ( self::$checking_site_policy ) {
			return false;
		}
		self::$checking_site_policy = true;
		try {
			$mimes = get_allowed_mime_types();
			return $mimes && wp_check_filetype( $filename, $mimes )['type'];
		} finally {
			self::$checking_site_policy = false;
		}
	}

	/** Resolve symlinks before comparing directories. URLs and server paths are never opened directly. */
	public static function path( $id, $types, $preview = false ) {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'attachment' !== $post->post_type || ! in_array( $post->post_mime_type, $types, true ) ||
			! in_array( $post->post_status, array( 'inherit', 'publish' ), true ) || '' !== $post->post_password ) {
			return null;
		}
		$parent = $post->post_parent ? get_post( $post->post_parent ) : null;
		if ( $post->post_parent && ! $parent ) {
			return null;
		}
		if ( 'publish' !== get_post_status( $post ) || ( $parent && ( ! is_post_publicly_viewable( $parent ) || '' !== $parent->post_password ) ) ) {
			// A draft attachment is previewable only by someone editing that particular draft.
			if ( ! $preview || ! $parent || 'inherit' !== $post->post_status || (int) $parent->ID !== (int) get_the_ID() ||
				! current_user_can( 'edit_post', $parent->ID ) || ! current_user_can( 'read_post', $id ) ) {
				return null;
			}
		}
		$file = get_attached_file( $id, true );
		$uploads = wp_get_upload_dir();
		if ( ! $file || wp_is_stream( $file ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || is_link( $file ) ) {
			return null;
		}
		$base = realpath( $uploads['basedir'] );
		$path = realpath( $file );
		if ( ! $base || ! $path || 0 !== strpos( $path, trailingslashit( $base ) ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		return $path;
	}

	/** Old URL and uploads-relative shortcodes must still identify a registered attachment. */
	public static function id( $id, $input ) {
		if ( (int) $id > 0 ) {
			return (int) $id;
		}
		$input = trim( (string) $input );
		$base = trailingslashit( wp_get_upload_dir()['baseurl'] );
		if ( '' === $input || 0 === strpos( $input, '/' ) || false !== strpos( $input, '\\' ) ||
			preg_match( '#(^|/)\.\.?(/|$)#', rawurldecode( $input ) ) ) {
			return 0;
		}
		if ( 0 !== strpos( $input, $base ) ) {
			if ( false !== strpos( $input, ':' ) ) {
				return 0;
			}
			$input = $base . $input;
		}
		return (int) attachment_url_to_postid( $input );
	}

	/** Only an exact marker allows replacing file contents with private attachment metadata. */
	public static function read( $id, $path ) {
		$bytes = IOFXMLResults_Parser::read_file( $path );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		if ( self::XML_MARKER === $bytes || self::JSON_MARKER === $bytes ) {
			$bytes = self::stored( $id );
			if ( false === $bytes ) {
				return new WP_Error( 'iof_private_missing', __( 'The protected source is unavailable. Restore the attachment from backup.', 'iofxmlresults' ) );
			}
		}
		return $bytes;
	}

	/** Page deletion and a missing placeholder must not strand a verified private backup. */
	public static function original( $id ) {
		return self::can_recover( $id ) ? self::stored( $id ) : false;
	}

	public static function can_recover( $id ) {
		return $id > 0 && current_user_can( 'manage_options' ) && 'attachment' === get_post_type( $id ) &&
			current_user_can( 'edit_post', $id ) && metadata_exists( 'post', $id, self::META );
	}

	/** Metadata stays with the attachment when the plugin is disabled or removed. */
	private static function stored( $id ) {
		$record = get_post_meta( $id, self::META, true );
		if ( ! is_array( $record ) || ! is_string( $record['content'] ?? null ) ||
			strlen( $record['content'] ) > 4 * ceil( IOFXMLResults_Parser::MAX_BYTES / 3 ) ) {
			return false;
		}
		$bytes = base64_decode( $record['content'], true );
		return false !== $bytes && strlen( $bytes ) <= IOFXMLResults_Parser::MAX_BYTES &&
			hash( 'sha256', $bytes ) === ( $record['sha256'] ?? null ) ? $bytes : false;
	}

	private static function store( $id, $bytes ) {
		// Base64 preserves the exact source across WordPress slashing and DB character sets.
		// Privacy comes from keeping it off the web server's public path, not the encoding.
		if ( ! metadata_exists( 'post', $id, self::META ) ) {
			add_post_meta( $id, self::META, array( 'sha256' => hash( 'sha256', $bytes ), 'content' => base64_encode( $bytes ) ), true );
		}
		wp_cache_delete( $id, 'post_meta' );
		return $bytes === self::stored( $id );
	}

	/** Confirm the on-disk marker as well as the integrity of the private record. */
	public static function protected_file( $id, $path ) {
		return filesize( $path ) < 64 && in_array( file_get_contents( $path ), array( self::XML_MARKER, self::JSON_MARKER ), true ) &&
			false !== self::stored( $id );
	}

	/** The admin migration runs only after explicit selection and verified private readback. */
	public static function protect( $id ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $id ) ) {
			return false;
		}
		$path = self::path( $id, array_merge( self::XML, self::JSON ) );
		$ext = $path ? strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) : '';
		if ( ! in_array( $ext, array( 'xml', 'json' ), true ) || ! is_writable( $path ) ) {
			return false;
		}
		// A second Media Library ID could depend on the same file without its own backup.
		global $wpdb;
		$owners = $wpdb->get_col( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN (%s, %s) LIMIT 2",
			_wp_relative_upload_path( $path ), $path
		) );
		if ( 1 !== count( $owners ) || (int) $owners[0] !== (int) $id ) {
			return false;
		}
		$bytes = IOFXMLResults_Parser::read_file( $path );
		$marker = 'xml' === $ext ? self::XML_MARKER : self::JSON_MARKER;
		if ( $marker === $bytes ) {
			return false !== self::stored( $id );
		}
		if ( is_wp_error( $bytes ) || ! self::can_protect( $ext, $bytes ) || ! self::store( $id, $bytes ) ) {
			return false;
		}
		// Replace just the reviewed file, only if it still matches the verified private copy.
		$tmp = wp_tempnam( 'iof-private', dirname( $path ) );
		if ( ! $tmp ) {
			return false;
		}
		$done = strlen( $marker ) === file_put_contents( $tmp, $marker ) &&
			$path === self::path( $id, array_merge( self::XML, self::JSON ) ) &&
			hash( 'sha256', $bytes ) === hash_file( 'sha256', $path ) &&
			rename( $tmp, $path );
		if ( ! $done ) {
			wp_delete_file( $tmp );
			return false;
		}
		clearstatcache( true, $path );
		return self::read( $id, $path ) === $bytes;
	}

	/** Older event pages predate resultCount and bib. Validate a temporary copy only
	 * for an administrator's migration. Store the original and keep uploads and display strict.
	 */
	private static function can_protect( $ext, $bytes ) {
		if ( 'json' !== $ext ) {
			return self::valid( $ext, $bytes );
		}
		$sample = json_decode( $bytes, false, 48 );
		if ( ! is_array( $sample->categories ?? null ) || property_exists( $sample, 'resultCount' ) ) {
			return self::valid( $ext, $bytes );
		}
		$sample->resultCount = 0;
		foreach ( $sample->categories as $category ) {
			if ( ! is_array( $category->results ?? null ) ) {
				return false;
			}
			$sample->resultCount += count( $category->results );
			if ( $sample->resultCount > IOFXMLResults_Parser::MAX_RUNNERS ) {
				return false;
			}
			foreach ( $category->results as $row ) {
				if ( ! is_object( $row ) ) {
					return false;
				}
				if ( ! property_exists( $row, 'bib' ) ) {
					$row->bib = '';
				}
			}
		}
		return $sample->resultCount > 0 && self::valid( $ext, wp_json_encode( $sample ) );
	}

	public static function valid( $ext, $bytes ) {
		if ( ! is_string( $bytes ) || '' === $bytes || strlen( $bytes ) > IOFXMLResults_Parser::MAX_BYTES ) {
			return false;
		}
		if ( 'xml' === $ext ) {
			$xml = IOFXMLResults_Parser::load_and_validate_xml( $bytes );
			return ! is_wp_error( $xml ) && in_array( $xml->getName(), array( 'ResultList', 'CourseData' ), true ) &&
				( ! isset( $xml['iofVersion'] ) || '3.0' === (string) $xml['iofVersion'] );
		}
		$event = json_decode( $bytes, false, 48 )->event ?? null;
		return 'json' === $ext && is_string( $event->name ?? null ) && is_string( $event->start ?? null ) &&
			! is_wp_error( IOFXMLResults_Publication::parse( $bytes, array( 'event_name' => $event->name, 'event_start' => $event->start ) ) );
	}

	/** Companion files are public by design. Never embed active artwork or trust an extension alone. */
	public static function valid_asset( $file, $type ) {
		$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		if ( 0 === strpos( $type, 'image/' ) && 'image/svg+xml' !== $type ) {
			return $type === wp_get_image_mime( $file ) && wp_check_filetype( $file )['type'] === $type;
		}
		if ( 'application/pdf' === $type ) {
			return 'pdf' === $ext && '%PDF-' === file_get_contents( $file, false, null, 0, 5 );
		}
		$bytes = IOFXMLResults_Parser::read_file( $file );
		if ( ! is_string( $bytes ) || false !== strpos( $bytes, "\0" ) ) {
			return false;
		}
		if ( 'image/svg+xml' === $type && 'svg' === $ext ) {
			// Existing site-approved artwork is image-only. Allow simple geometry and text,
			// without scripts, stylesheets, linked content or interactive elements.
			if ( ! IOFXMLResults_Parser::safe_xml_input( $bytes ) ) {
				return false;
			}
			$svg = simplexml_load_string( $bytes, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
			if ( false === $svg || 'svg' !== $svg->getName() ) {
				return false;
			}
			foreach ( $svg->xpath( '//*' ) as $element ) {
				if ( ! in_array( $element->getName(), array( 'svg', 'title', 'desc', 'g', 'path', 'line', 'polyline', 'polygon', 'circle', 'ellipse', 'rect', 'text', 'tspan' ), true ) ) {
					return false;
				}
			}
			foreach ( $svg->xpath( '//@*' ) as $attribute ) {
				if ( preg_match( '/^(on|href|style|base)/i', $attribute->getName() ) || false !== strpos( (string) $attribute, '\\' ) || preg_match( '/url\s*\(/i', (string) $attribute ) ) {
					return false;
				}
			}
			return (bool) $svg->xpath( 'self::*[namespace-uri()="http://www.w3.org/2000/svg"]' );
		}
		if ( 'text/csv' === $type ) {
			return 'csv' === $ext && ! preg_match( '/^\s*</', $bytes );
		}
		// Restrict printable reports to static text markup.
		if ( 'text/html' === $type && in_array( $ext, array( 'html', 'htm' ), true ) ) {
			$html = preg_replace( '/^\s*<!doctype html>/i', '', $bytes );
			return wp_kses( $html, array_fill_keys( array( 'html', 'head', 'title', 'body', 'main', 'header', 'footer', 'div', 'p', 'h1', 'h2', 'h3', 'h4', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'strong', 'span', 'br' ), array() ) ) === $html;
		}
		return false;
	}

	/** Reserve only the placeholder on disk. The original never passes through a public URL. */
	public static function before_move( $handled, $file, $new_file, $type ) {
		$ext = strtolower( pathinfo( $new_file, PATHINFO_EXTENSION ) );
		if ( null !== $handled || ! in_array( $ext, array( 'xml', 'json' ), true ) ) {
			return $handled;
		}
		$bytes = IOFXMLResults_Parser::read_file( $file['tmp_name'] );
		if ( ! self::valid( $ext, $bytes ) ) {
			// Other plugins may own unrelated media types such as theme JSON.
			return $handled;
		}
		$marker = 'xml' === $ext ? self::XML_MARKER : self::JSON_MARKER;
		$stream = fopen( $new_file, 'xb' );
		if ( $stream ) {
			$written = fwrite( $stream, $marker );
			fclose( $stream );
		}
		// A non-null pre_move result skips core's own error handling.
		if ( ! $stream || strlen( $marker ) !== $written ) {
			wp_die( esc_html__( 'Could not reserve the protected attachment. Keep your local copy and retry the upload.', 'iofxmlresults' ) );
		}
		self::$pending[ wp_normalize_path( $new_file ) ] = $bytes;
		return true;
	}

	public static function finish_upload( $id ) {
		$path = wp_normalize_path( (string) get_attached_file( $id, true ) );
		if ( isset( self::$pending[ $path ] ) ) {
			$bytes = self::$pending[ $path ];
			unset( self::$pending[ $path ] );
			if ( ! self::store( $id, $bytes ) ) {
				wp_die( esc_html__( 'Could not store the protected source. Keep your local copy and retry the upload.', 'iofxmlresults' ) );
			}
		}
	}
}
