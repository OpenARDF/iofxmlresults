<?php
/** Check the bytes a visitor receives, including the download, not just visible cells. */
function check_privacy() {
	require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-sources.php';
	$raw = file_get_contents( __DIR__ . '/fixture-results.xml' );
	$event = IOFXMLResults_Parser::parse_xml_string( $raw );
	$event['classes'][0]['runners'][0]['name'] = 'Public & <Name>';
	foreach ( array( 'classic', 'modern' ) as $layout ) {
		foreach ( array( false, true ) as $cards ) {
			foreach ( array( false, true ) as $export ) {
				$args = array( 'layout' => $layout, 'show_cards' => $cards, 'allow_xml_download' => $export );
				$html = IOFXMLResults_Renderer::render( $event, $args );
				assert_same( $cards, false !== strpos( $html, '1000001' ), "$layout card disclosure needs opt-in" );
				assert_same( $export, (bool) preg_match( '/data:application\/xml;base64,([^"]+)/', $html, $match ), "$layout export needs opt-in" );
				if ( $export ) {
					$xml = base64_decode( $match[1], true );
					assert_true( ! preg_match( '/ControlCard|1000001|SplitTime|StartTime|FinishTime|BibNumber|PersonId|Organisation|Contact|BirthDate/', $xml ), 'No source identifiers or timings in the download' );
					$parsed = IOFXMLResults_Parser::parse_xml_string( $xml );
					assert_same( 'Public & <Name>', $parsed['classes'][0]['runners'][0]['name'], 'Sanitized standings round trip XML text' );
				}
				$args['show_results'] = false;
				assert_true( ! preg_match( '/iof-download|1000001/', IOFXMLResults_Renderer::render( $event, $args ) ), 'Splits alone never export hidden standings' );
			}
		}
		assert_true( ! preg_match( '/iof-download|1000001/', IOFXMLResults_Renderer::render( $event, array( 'layout' => $layout ) ) ), 'Legacy defaults with no stored choices are private' );
	}
	assert_true( IOFXMLResults_Sources::valid( 'xml', $raw ), 'IOF 3.0 upload allowed' );
	assert_true( IOFXMLResults_Sources::valid( 'xml', file_get_contents( __DIR__ . '/fixture-score-coursedata.xml' ) ), 'CourseData upload allowed' );
	assert_true( IOFXMLResults_Sources::valid( 'json', file_get_contents( __DIR__ . '/fixtures/radio-eno-public.json' ) ), 'Radio-Oracle publication allowed' );
	foreach ( array( '', '<unrelated/>', '<xml', '<!DOCTYPE root><root/>', '<?xml-stylesheet type="text/xsl"?><root/>',
		str_repeat( ' ', IOFXMLResults_Parser::MAX_BYTES + 1 ), str_replace( 'iofVersion="3.0"', 'iofVersion="2.0"', $raw ) ) as $invalid ) {
		assert_same( false, IOFXMLResults_Sources::valid( 'xml', $invalid ), 'Reject unrelated, unsupported and oversized XML' );
	}
	foreach ( array( 'ClassResult' => 201, 'PersonResult' => 2001, 'SplitTime' => 30001 ) as $tag => $count ) {
		$large = '<ResultList xmlns="' . IOFXMLResults_Parser::IOF_XMLNS . '">' . str_repeat( '<' . $tag . '/>', $count ) . '</ResultList>';
		assert_same( 'iof_limits', IOFXMLResults_Parser::parse_xml_string( $large )->get_error_code(), "Bounded $tag count" );
	}
	assert_same( false, IOFXMLResults_Sources::valid( 'json', '{}' ), 'Unrelated JSON cannot be imported as a publication' );
	assert_same( false, IOFXMLResults_Sources::valid( 'json', '{' ), 'Malformed JSON rejected' );
}
check_privacy();
