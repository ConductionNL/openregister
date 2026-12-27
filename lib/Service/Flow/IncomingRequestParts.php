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
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The headers and query parameters of the current request.
 *
 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
 */
class IncomingRequestParts {

	/**
	 * Every request header, lower-cased with dashes (`x-delivery-id`).
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
	 * @SuppressWarnings(PHPMD.Superglobals) This class is the seam over the raw request; IRequest cannot list every header.
	 */
	public function headers(): array {
		$headers = [];
		foreach ($_SERVER as $key => $value) {
			if (is_string($key) === false || is_scalar($value) === false) {
				continue;
			}

			$name = self::headerName(key: $key);
			if ($name !== null) {
				$headers[$name] = (string)$value;
			}
		}

		return $headers;
	}//end headers()

	/**
	 * The header name a server variable carries, lower-cased with dashes, or null when it is no header.
	 *
	 * @param string $key The server variable.
	 *
	 * @return string|null
	 */
	private static function headerName(string $key): string|null {
		if (str_starts_with($key, 'HTTP_') === true) {
			return strtolower(str_replace('_', '-', substr($key, 5)));
		}

		if ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
			return strtolower(str_replace('_', '-', $key));
		}

		return null;
	}//end headerName()

	/**
	 * The query parameters.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
	 * @SuppressWarnings(PHPMD.Superglobals) This class is the seam over the raw request; IRequest merges query and body parameters.
	 */
	public function query(): array {
		return $_GET;
	}//end query()

	/**
	 * The HTTP method.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
	 * @SuppressWarnings(PHPMD.Superglobals) This class is the seam over the raw request, so callers test against a double.
	 */
	public function httpMethod(): string {
		return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'POST'));
	}//end httpMethod()
}//end class
