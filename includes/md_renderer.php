<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_shortcode( 'iofxmlresults_doc', function( $atts ) {
    $atts = shortcode_atts( [
        'file' => 'website-developer-guide.md',
    ], $atts, 'iofxmlresults_doc' );

    // Sanitize filename to prevent directory traversal
    $filename = sanitize_file_name( basename( $atts['file'] ) );

    if ( pathinfo( $filename, PATHINFO_EXTENSION ) !== 'md' ) {
        return '<p>Invalid file type.</p>';
    }

    // Only a known guide ID can override an embedded guide. Use a strict match
    // so the query cannot select other files in the plugin.
    $guides = [ 'website-developer-guide', 'event-director-guide', 'wordpress-administrator-guide', 'developer-reference' ];
    $requested = $_GET['iof_guide'] ?? '';
    if ( in_array( $requested, $guides, true ) && in_array( basename( $filename, '.md' ), $guides, true ) ) {
        $filename = $requested . '.md';
    }

    $filepath = IOFXMLRESULTS_PLUGIN_DIR . 'docs/' . $filename;
    $docs_url = IOFXMLRESULTS_PLUGIN_URL . 'docs/';
    $page_url = (string) get_permalink();

    if ( ! file_exists( $filepath ) ) {
        return '<p>Documentation file not found.</p>';
    }

    // Cached links must point to the page that embeds this copy of the guide.
    $cache_key   = 'iofxmlresults_doc_v3_' . md5( $filepath . '|' . filemtime( $filepath ) . '|' . $page_url . '|' . $docs_url );
    $cached_html = get_transient( $cache_key );

    if ( false !== $cached_html ) {
        return $cached_html;
    }

    if ( ! class_exists( 'Parsedown' ) ) {
        require_once IOFXMLRESULTS_PLUGIN_DIR . 'includes/Parsedown.php';
    }

    $parsedown = new Parsedown();
    $parsedown->setSafeMode( true );

    $markdown = file_get_contents( $filepath );
    $html     = $parsedown->text( $markdown );

    // Add GitHub-style slug IDs to headings so top anchor links jump properly
    $html = preg_replace_callback(
        '/<h([1-6])>(.*?)<\/h\1>/i',
        function( $matches ) {
            $level = $matches[1];
            $title = $matches[2];
            $slug  = sanitize_title( wp_strip_all_tags( $title ) );
            return sprintf( '<h%s id="%s">%s</h%s>', $level, esc_attr( $slug ), $title, $level );
        },
        $html
    );

    // Parsedown has already escaped attributes. Only resolve local paths here,
    // leaving fragments, query-only links, root URLs and external schemes alone.
    $html = preg_replace_callback(
        '~(<(?:a\b[^>]*?\bhref|img\b[^>]*?\bsrc)=["\'])([^"\']+)(["\'])~i',
        function( $match ) use ( $guides, $page_url, $docs_url ) {
            $link = html_entity_decode( $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            if ( preg_match( '~^(?:[a-z][a-z0-9+.-]*:|[/#?])|(?:^|/)\.\.(?:/|$)~i', $link ) ) {
                return $match[0];
            }

            // Keep the host page and its access rules. A direct .md link would
            // serve raw Markdown and could not scroll to the requested heading.
            $link = preg_replace( '~^\./~', '', $link );
            if ( preg_match( '/^([a-z0-9-]+)\.md(#.*)?$/', $link, $target ) && in_array( $target[1], $guides, true ) ) {
                $url = add_query_arg( 'iof_guide', $target[1], $page_url ) . ( $target[2] ?? '' );
            } else {
                $url = $docs_url . $link;
            }

            return $match[1] . esc_url( $url ) . $match[3];
        },
        $html
    );

    // Sanitize HTML while keeping heading 'id' attributes intact
    $output = '<div class="iofxmlresults-doc">' . wp_kses_post( $html ) . '</div>';

    set_transient( $cache_key, $output, 12 * HOUR_IN_SECONDS );

    return $output;
} );
