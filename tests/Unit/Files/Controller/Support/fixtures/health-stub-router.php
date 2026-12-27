<?php

/**
 * Router for the local HTTP stub that ServiceConnectionChecksTest probes.
 *
 * Paths: /<mode>/health answers per mode (ok 200, created 201, down 503, auth 200 only with
 * "Authorization: Bearer k1"), /ok/supportedentities answers a JSON list and
 * /badjson/supportedentities answers text that is not JSON.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

$path = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH);
$codes = ['/ok/health' => 200, '/badjson/health' => 200, '/created/health' => 201, '/down/health' => 503];

if (isset($codes[$path]) === true) {
	http_response_code($codes[$path]);
	return true;
}

if ($path === '/auth/health') {
	$code = 401;
	if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') === 'Bearer k1') {
		$code = 200;
	}

	http_response_code($code);
	return true;
}

if ($path === '/ok/supportedentities') {
	header('Content-Type: application/json');
	echo json_encode(['PERSON', 'EMAIL_ADDRESS']);
	return true;
}

if ($path === '/badjson/supportedentities') {
	echo 'not json';
	return true;
}

http_response_code(404);
return true;
