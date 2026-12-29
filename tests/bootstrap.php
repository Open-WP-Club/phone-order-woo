<?php
/**
 * Test bootstrap: the Composer autoloader plus the few WordPress constants the
 * code under test needs. No WordPress install is loaded.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

require dirname( __DIR__ ) . '/vendor/autoload.php';
require __DIR__ . '/SqliteWpdb.php';
