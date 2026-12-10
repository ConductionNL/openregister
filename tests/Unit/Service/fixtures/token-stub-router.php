<?php

/**
 * Router for the local `php -S` stub used by token-endpoint and URL-stream unit tests.
 *
 * Echoes what it received so tests can assert on the request a client sent:
 * - POST /token   answers an OAuth token response built from the form body.
 * - POST /decos   answers a DeCOS token response built from the JSON body.
 * - GET  /status/<code> answers that status with a short body.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

$path = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');

if ($path === '/token') {
	$auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
	echo json_encode([
		'access_token' => 'at:' . ($_POST['grant_type'] ?? '') . ':' . ($_POST['username'] ?? '') . ':' . ($_POST['scope'] ?? ''),
		'id_token' => 'it:' . $auth,
	]);
	return true;
}

if ($path === '/decos') {
	$body = json_decode((string)file_get_contents('php://input'), true);
	echo json_encode([
		'token' => 'dt:' . ($body['user'] ?? '') . ':' . (isset($body['tokenUrl']) === true ? 'url-sent' : 'url-stripped'),
		'alt' => 'alt:' . ($body['user'] ?? ''),
	]);
	return true;
}

if (preg_match('#^/status/(\d{3})$#', $path, $match) === 1) {
	http_response_code((int)$match[1]);
	echo 'status ' . $match[1];
	return true;
}

http_response_code(500);
echo 'unknown stub path';
return true;
