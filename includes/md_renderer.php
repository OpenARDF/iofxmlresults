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

    // Resolve paths relative to the plugin root (one level up from /includes/)
    $plugin_root_dir = plugin_dir_path( dirname( __FILE__ ) );
    $plugin_root_url = plugin_dir_url( dirname( __FILE__ ) );

    $filepath = $plugin_root_dir . 'docs/' . $filename;

    if ( ! file_exists( $filepath ) ) {
        return '<p>Documentation file not found.</p>';
    }

    // Cache based on file modification time
    $cache_key   = 'iofxmlresults_doc_v2_' . md5( $filepath . filemtime( $filepath ) );
    $cached_html = get_transient( $cache_key );

    if ( false !== $cached_html ) {
        return $cached_html;
    }

    if ( ! class_exists( 'Parsedown' ) ) {
        require_once $plugin_root_dir . 'includes/Parsedown.php';
    }

    $parsedown = new Parsedown();
    $parsedown->setSafeMode( true );

    $markdown = file_get_contents( $filepath );
    $html     = $parsedown->text( $markdown );

    // 1. Add GitHub-style slug IDs to headings so top anchor links jump properly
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

    // 2. Rewrite relative image paths (e.g., src="images/...") to the plugin's /docs/ URL
    $docs_url = trailingslashit( $plugin_root_url . 'docs' );
    $html     = preg_replace(
        '/(<img\b[^>]*?\bsrc=["\'])(?!https?:\/\/|\/|data:)([^"\']+)(["\'])/i',
        '$1' . esc_url( $docs_url ) . '$2$3',
        $html
    );

    // 3. Sanitize HTML while keeping heading 'id' attributes intact
    $output = '<div class="iofxmlresults-doc">' . wp_kses_post( $html ) . '</div>';

    set_transient( $cache_key, $output, 12 * HOUR_IN_SECONDS );

    return $output;
} );
