<?php
//  OpenEMR
//  MySQL Config

global $disable_utf8_flag;
$disable_utf8_flag = false;

// Allow overriding via environment variables (safer than hardcoding secrets in VCS)
// Supported vars: OPENEMR_DB_HOST, OPENEMR_DB_PORT, OPENEMR_DB_USER, OPENEMR_DB_PASS, OPENEMR_DB_NAME, OPENEMR_DB_ENCODING
$host = getenv('OPENEMR_DB_HOST') ?: 'test-database.c8v8acc4wfhi.us-east-1.rds.amazonaws.com';
$port = getenv('OPENEMR_DB_PORT') ?: '3306';
$login = getenv('OPENEMR_DB_USER') ?: 'admin';
$pass = getenv('OPENEMR_DB_PASS');
if ($pass === false || $pass === '') {
    $pass = 'WC3qsr94]PypiM>Wm3_Aa*EO:YgX';
}
$dbase = getenv('OPENEMR_DB_NAME') ?: 'abs';
$db_encoding = getenv('OPENEMR_DB_ENCODING') ?: 'utf8mb4';

$sqlconf = array();
global $sqlconf;
$sqlconf["host"]= $host;
$sqlconf["port"] = $port;
$sqlconf["login"] = $login;
$sqlconf["pass"] = $pass;
$sqlconf["dbase"] = $dbase;
$sqlconf["db_encoding"] = $db_encoding;

//////////////////////////
//////////////////////////
//////////////////////////
//////DO NOT TOUCH THIS///
$config = 1; /////////////
//////////////////////////
//////////////////////////
//////////////////////////
?>
