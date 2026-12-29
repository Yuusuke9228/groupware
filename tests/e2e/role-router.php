<?php
// CLI fixture only. An empty request to certain admin endpoints changes data!
if (PHP_SAPI!=='cli-server' || $_SERVER['REMOTE_ADDR']!=='127.0.0.1' ||
    $_SERVER['DOCUMENT_ROOT']!==realpath('/tmp/ts-menu-check/public') ||
    ini_get('pdo_mysql.default_socket')!=='/tmp/gw-evolve-db/menu.sock' ||
    getenv('GW_SMTP_HOST')!=='127.0.0.1' || getenv('GW_SMTP_PORT')!=='18944' ||
    getenv('GW_MAIL_TRANSPORT')!=='smtp') exit;
require_once $_SERVER['DOCUMENT_ROOT'].'/../Core/Database.php';
if (\Core\Database::getInstance()->fetch('SELECT DATABASE() db')['db']!=='ts_nav_test') exit;
header('X-TeamSpace-Fixture: isolated-api-roles');
$_SERVER['SCRIPT_NAME']='/index.php';
require $_SERVER['DOCUMENT_ROOT'].'/index.php';
