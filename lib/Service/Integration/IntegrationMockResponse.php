<?php

/**
 * The canned body and meta envelope a mock-flagged source answers with.
 *
 * Split out of ExternalIntegrationRouter, which keeps routing calls; this class
 * only builds what a source flagged `mock: true` returns instead of a real call.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/integration-mock-mode/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use Psr\Log\LoggerInterface;

/**
 * Builds the mock-mode response of a flagged source.
 */
class IntegrationMockResponse {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface         $logger    Warns about a malformed mockResponse.
	 * @param ConnectorResponseReader $responses Flattens the synthesized headers.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ConnectorResponseReader $responses,
	) {
	}//end __construct()

	/**
	 * Resolve the canned mock body for a flagged source.
	 *
	 * The realistic, upstream-shaped fixture is taken from
	 * `configuration.mockResponse` on the source (so each leaf's fixture lives
	 * with its source fragment). When a source is flagged `mock:true` but
	 * carries no `mockResponse`, an empty `{}` body is returned — the leaf's
	 * own extractor then yields an empty result set rather than fataling, so
	 * mock mode never produces a 500.
	 *
	 * @param array<string,mixed> $config The source's `configuration` array.
	 * @param string $sourceId The source slug (diagnostics only).
	 *
	 * @return array<string,mixed> The canned upstream-shaped body.
	 *
	 * @spec openspec/changes/integration-mock-mode/tasks.md
	 */
	public function body(array $config, string $sourceId): array {
		$body = ($config['mockResponse'] ?? []);
		if (is_array($body) === false) {
			$this->logger->warning(
				sprintf(
					'[ExternalIntegrationRouter] mock source "%s" has a non-array mockResponse; returning empty body.',
					$sourceId
				)
			);
			return [];
		}

		return $body;
	}//end body()

	/**
	 * Synthesize the `meta` envelope for a mock `callWithMeta()` response. A
	 * source may override any field via `configuration.mockMeta`; otherwise a
	 * realistic default is produced — `status:200`, a small non-zero
	 * `durationMs`, and a fresh fake `correlationId` (so a BRP-style consumer
	 * that persists the Wet-BRP `X-Correlation-ID` always has a value). No real
	 * call is made, so the `headers` map carries only the synthesized
	 * correlation header.
	 *
	 * @param array<string,mixed> $config The source's `configuration` array.
	 *
	 * @return array{status: int, durationMs: int, correlationId: ?string, headers: array<string,string>}
	 *
	 * @spec openspec/changes/integration-mock-mode/tasks.md
	 */
	public function meta(array $config): array {
		$override      = (new IntegrationSourceConfiguration())->arrayOrEmpty(value: ($config['mockMeta'] ?? []));
		$correlationId = $this->correlationId(override: $override);
		$status        = (int)($override['status'] ?? 200);

		$headers = (new IntegrationSourceConfiguration())->arrayOrEmpty(value: ($override['headers'] ?? []));
		if ($correlationId !== null && isset($headers['X-Correlation-ID']) === false) {
			$headers['X-Correlation-ID'] = $correlationId;
		}

		return [
			'status' => $status,
			'durationMs' => (int)($override['durationMs'] ?? 12),
			'correlationId' => $correlationId,
			'headers' => $this->responses->flattenHeaders(headers: $headers),
		];
	}//end meta()

	/**
	 * The mock correlation id: the override's, else a fresh `MOCK-CID-…`.
	 *
	 * @param array<string,mixed> $override The `mockMeta` override.
	 *
	 * @return string|null
	 */
	private function correlationId(array $override): ?string {
		$correlationId = ($override['correlationId'] ?? ('MOCK-CID-' . bin2hex(random_bytes(6))));
		if ($correlationId !== null) {
			$correlationId = (string)$correlationId;
		}

		return $correlationId;
	}//end correlationId()
}//end class
