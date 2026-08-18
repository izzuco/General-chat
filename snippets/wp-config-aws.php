<?php
/**
 * Copy these defines into wp-config.php ABOVE the stop-editing comment.
 * Do not deploy this file as-is.
 */

define( 'FS_METHOD', 'direct' );
define( 'WP_MEMORY_LIMIT', '256M' );
define( 'WP_MAX_MEMORY_LIMIT', '256M' );

if ( ! defined( 'CONCATENATE_SCRIPTS' ) ) {
	define( 'CONCATENATE_SCRIPTS', false );
}

// Uncomment only if WordPress lives on a read-only image and you deploy plugins via CI/CD:
// define( 'DISALLOW_FILE_MODS', true );
