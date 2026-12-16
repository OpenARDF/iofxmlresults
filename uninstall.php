<?php
/** Remove derived data only. The owner retains the original Media Library attachments. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
require_once __DIR__ . '/includes/class-iofxmlresults-db.php';

function iofxmlresults_uninstall_site() {
	global $wpdb;
	IOFXMLResults_DB::clear_all_data();
	$table = IOFXMLResults_DB::get_table_name();
	$wpdb->query( "DROP TABLE IF EXISTS `$table`" );
	delete_option( IOFXMLResults_DB::OPTION_VERSION );
}

if ( is_multisite() ) {
	$offset = 0;
	do {
		$sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $offset ) );
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			iofxmlresults_uninstall_site();
			restore_current_blog();
		}
		$offset += count( $sites );
	} while ( 100 === count( $sites ) );
} else {
	iofxmlresults_uninstall_site();
}
