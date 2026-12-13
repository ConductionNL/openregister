<?php

/**
 * The incoming call of a webhook trigger, as the run context carries it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A webhook run reads its call from one documented key, `context.request`:
 * `{method, path, segments, query, headers, body}`. Nothing else in the engine
 * reads the HTTP request, so a manual run given the same `context.request`
 * walks exactly like the triggered one.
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
 * Builds the `request` entry of a webhook run's context.
 *
 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
 */
final class FlowWebhookRequest {

	/**
	 * The run-context key the call is bound under.
	 */
	public const KEY = 'request';

	/**
	 * Headers never bound: they carry the caller's credentials, and the run
	 * context is stored with the run.
	 */
	public const WITHHELD_HEADERS = [
		'authorization',
		'cookie',
		'x-openregister-signature',
		'x-openregister-secret',
	];

	/**
	 * Bind a call.
	 *
	 * @param IncomingRequestParts $parts The method, the query parameters and the headers of the call.
	 * @param string               $path  The part of the address after the trigger's token, without slashes at the ends.
	 * @param mixed                $body  The decoded JSON body (null for an empty body).
	 *
	 * @return array{method: string, path: string, segments: list<string>, query: array<string, mixed>, headers: array<string, string>, body: mixed}
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
	 */
	public static function bind(IncomingRequestParts $parts, string $path, mixed $body): array {
		$path = trim($path, '/');

		return [
			'method' => strtoupper($parts->httpMethod()),
			'path' => $path,
			'segments' => self::segmentsOf(path: $path),
			'query' => $parts->query(),
			'headers' => self::boundHeaders(headers: $parts->headers()),
			'body' => $body,
		];
	}//end bind()

	/**
	 * The decoded segments of a trimmed path; none for an empty path.
	 *
	 * @param string $path The path without slashes at the ends.
	 *
	 * @return list<string>
	 */
	private static function segmentsOf(string $path): array {
		if ($path === '') {
			return [];
		}

		return array_map('rawurldecode', explode('/', $path));
	}//end segmentsOf()

	/**
	 * The headers lower-cased and sorted by name, without the withheld ones.
	 *
	 * @param array<string, string> $headers The headers.
	 *
	 * @return array<string, string>
	 */
	private static function boundHeaders(array $headers): array {
		$bound = [];
		foreach ($headers as $name => $value) {
			$name = strtolower((string)$name);
			if (in_array($name, self::WITHHELD_HEADERS, true) === false) {
				$bound[$name] = (string)$value;
			}
		}

		ksort($bound);

		return $bound;
	}//end boundHeaders()
}//end class
