<?php
/**
 * Load WordPress from the command line. Args: <wp dir> <port>
 */
$_SERVER['HTTP_HOST']   = '127.0.0.1:' . ( isset( $argv[2] ) ? $argv[2] : '8899' );
$_SERVER['REQUEST_URI'] = '/';
require rtrim( $argv[1], '/' ) . '/wp-load.php';
