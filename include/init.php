<?php
if (!defined('JETHRO_VERSION')) {  // Allow overriding in conf.php
	if (file_exists(dirname(__FILE__).'/version.txt')) {
		define('JETHRO_VERSION', trim(file_get_contents(dirname(__FILE__).'/version.txt')));
	} else {
		define('JETHRO_VERSION', 'DEV');
	}
}

$path_sep = defined('PATH_SEPARATOR') ? PATH_SEPARATOR : ((FALSE === strpos($_ENV['OS'], 'Win')) ? ';' : ':');
set_include_path(ini_get('include_path').$path_sep.JETHRO_ROOT.$path_sep.JETHRO_ROOT.'/include/'.$path_sep.JETHRO_ROOT.'/db_objects/');

spl_autoload_register(function ($class_name) {
	// If this autoloader fails, we want it to quietly continue on to other autoloaders
	// (eg the Composer one). But the @(shutup) operator does not supress include-once 
	// errors in PHP8+.  And file_exists does not take include_path into account.
	// So this ugly approach to supressing 'file not found' errors is necessary.
	$old_er = error_reporting();
	error_reporting(0);
	@include_once strtolower($class_name) . '.class.php';
	error_reporting($old_er);
});

// If vendor/ deps are missing, fail in a clear way (503 for web, stderr on CLI)
$composerAutoload = dirname(__DIR__).'/vendor/autoload.php';
if (!file_exists($composerAutoload)) {
	$msg = 'This Jethro installation is missing its dependencies: ' . dirname(__DIR__) . '/vendor/autoload.php was not found. Run `composer install` in ' . dirname(__DIR__) . ' (the Jethro checkout; each workspace needs its own vendor/ directory).';
	error_log('JETHRO: ' . $msg);
	if (PHP_SAPI === 'cli') {
		fwrite(STDERR, $msg . "\n");
	} else {
		http_response_code(503);
		header('Content-Type: text/html; charset=UTF-8');
		header('Retry-After: 300');
		echo '<!DOCTYPE html><html lang="en"><head><title>Jethro &mdash; dependencies not installed</title></head>'
			. '<body><h1>Jethro &mdash; dependencies not installed</h1>'
			. '<p>This Jethro installation is missing its <code>vendor/</code> directory, so it cannot serve requests.</p>'
			. '<p>To fix: run <code>composer install</code> in <code>' . htmlspecialchars(dirname(__DIR__), ENT_QUOTES) . '</code>, then reload this page.</p>'
			. '</body></html>';
	}
	exit(1);
}
require_once $composerAutoload;

// set error level such that we cope with PHP versions before and after 5.3 when E_DEPRECATED was introduced.
$error_level = defined('E_DEPRECATED') ? (E_ALL & ~constant('E_DEPRECATED') /*& ~constant('E_STRICT')*/) : E_ALL;
error_reporting($error_level);
@ini_set('display_errors', 1);

require_once JETHRO_ROOT.'/include/general.php';
strip_all_slashes();

// Reject state-changing requests that the browser reports as cross-origin before
// any database or session work happens. Safe methods, CLI/curl clients, and
// browsers without Fetch Metadata are unaffected.
// See docs/docs/developer/reference/request-origin-protection.mdx
enforce_request_origin();

// Set up the DB
require_once JETHRO_ROOT .'/include/jethrodb.php';
JethroDB::init(ifdef('DB_MODE', 'PRIVATE'));

// Apply Mysql mode if applicable
if ($sqlMode = ifdef('SQL_MODE')) {
	$GLOBALS['db']->query('SET SESSION sql_mode="'.$sqlMode.'"');
}

@ini_set('default_charset', 'UTF-8');

Config_Manager::init();

// The session we're about to create should not be GC'ed by PHP until at least SESSION_TIMEOUT_MINS have elapsed.
// The default 'session.gc_maxlifetime' is 24 minutes, so we need to override it.
if (defined('SESSION_TIMEOUT_MINS')) {
	@ini_set('session.gc_maxlifetime', SESSION_TIMEOUT_MINS*60);
}

// Infer BASE_URL from the request, if it hasn't been set manually.
if (!defined('BASE_URL')) define('BASE_URL', baseurl_relative());

// Infer the absolute base URL (scheme://host[/path]) from the request.
// If BASE_URL is already absolute (e.g. set in conf.php), use it directly.
if (!defined('BASE_URL_ABSOLUTE')) {
	if (defined('BASE_URL') && str_starts_with(BASE_URL, 'http')) {
		define('BASE_URL_ABSOLUTE', rtrim(BASE_URL, '/'));
	} else {
		define('BASE_URL_ABSOLUTE', baseurl_absolute());
	}
}

if (session_id() == '') {
  	// If max length is set, set the cookie timeout - this will allow sessions to outlast browser invocations
  	$expiryTime = defined('SESSION_MAXLENGTH_MINS') ? SESSION_MAXLENGTH_MINS * 60 : NULL;
  	session_set_cookie_params([
  		'lifetime'=> $expiryTime,
 		'path'     => baseurl_relative() . '/',
		'httponly' => true,
  		'samesite' => 'Lax'
  		]);
	session_name('JethroSess');
    session_start();

}

if (defined('TIMEZONE') && constant('TIMEZONE')) {
	date_default_timezone_set(constant('TIMEZONE'));
	$res = $GLOBALS['db']->query('SET time_zone = "'.date('P').'"');
}

@ini_set('default_charset', 'UTF-8');
