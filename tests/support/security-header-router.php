<?php

declare(strict_types=1);

$_SERVER['HTTPS'] = 'on';

require_once dirname(__DIR__, 2) . '/server-php/src/helpers.php';
require_once dirname(__DIR__, 2) . '/server-php/src/response.php';
require_once dirname(__DIR__, 2) . '/server-php/src/auth.php';

emit_security_headers();
if (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === '/cookie') {
    set_account_session_cookie('test-cookie-token');
}
header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><script nonce="' . h(csp_nonce()) . '">document.body.dataset.ready="1";</script>';
