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
 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Builds the `request` entry of a webhook run's context.
 *
 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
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
	 * @param string                $method  The HTTP method.
	 * @param string                $path    The part of the address after the trigger's token, without slashes at the ends.
	 * @param array<string, mixed>  $query   The query parameters.
	 * @param array<string, string> $headers The headers, lower-cased.
	 * @param mixed                 $body    The decoded JSON body (null for an empty body).
	 *
	 * @return array{method: string, path: string, segments: list<string>, query: array<string, mixed>, headers: array<string, string>, body: mixed}
	 *
	 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
	 */
	public static function bind(string $method, string $path, array $query, array $headers, mixed $body): array {
		$path = trim($path, '/');
		$segments = [];
		if ($path !== '') {
			$segments = array_map('rawurldecode', explode('/', $path));
		}

		$bound = [];
		foreach ($headers as $name => $value) {
			$name = strtolower((string)$name);
			if (in_array($name, self::WITHHELD_HEADERS, true) === false) {
				$bound[$name] = (string)$value;
			}
		}

		ksort($bound);

		return [
			'method' => strtoupper($method),
			'path' => $path,
			'segments' => $segments,
			'query' => $query,
			'headers' => $bound,
			'body' => $body,
		];
	}//end bind()
}//end class
