<?php

/**
 * Reads the headers and query of the current request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * IRequest names one header at a time; a webhook binds every header the caller
 * sent, so the server globals are read here, behind a class a test can replace.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * The headers and query parameters of the current request.
 *
 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
 */
class IncomingRequestParts {

	/**
	 * Every request header, lower-cased with dashes (`x-delivery-id`).
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
	 */
	public function headers(): array {
		$headers = [];
		foreach ($_SERVER as $key => $value) {
			if (is_string($key) === false || is_scalar($value) === false) {
				continue;
			}

			if (str_starts_with($key, 'HTTP_') === true) {
				$headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string)$value;
			} else if ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
				$headers[strtolower(str_replace('_', '-', $key))] = (string)$value;
			}
		}

		return $headers;
	}//end headers()

	/**
	 * The query parameters.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
	 */
	public function query(): array {
		return $_GET;
	}//end query()

	/**
	 * The HTTP method.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
	 */
	public function httpMethod(): string {
		return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'POST'));
	}//end httpMethod()
}//end class
