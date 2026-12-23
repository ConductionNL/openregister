<?php

/**
 * Reads an external source's configuration and mock responses for ExternalIntegrationRouter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use Psr\Log\LoggerInterface;

/**
 * The configuration and mock half of {@see ExternalIntegrationRouter}, split out of it.
 */
class ExternalSourceConfig {

	/**
	 * Constructor.
	 *
	 * @param ConnectorResponseReader $responses Flattens response headers.
	 * @param LoggerInterface         $logger    Logger.
	 */
	public function __construct(
		private readonly ConnectorResponseReader $responses,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Read the `configuration` array off a resolved OpenConnector source,
	 * whatever concrete shape the SourceMapper handed back. OpenConnector
	 * sources are OpenRegister `ObjectEntity` objects whose payload lives
	 * under `getObject()`; older builds returned a plain array or a
	 * `jsonSerialize`-able entity. This reads the `configuration` sub-array
	 * (where the mock flag + canned fixture live) defensively across all
	 * three shapes, returning an empty array when there is none.
	 *
	 * This is the ONLY place the router introspects the source body — and it
	 * reads transport configuration only (never a credential), so the mock
	 * short-circuit stays foundation-safe and additive.
	 *
	 * @param mixed $source The resolved source entity.
	 *
	 * @return array<string,mixed> The source's `configuration` array (possibly empty).
	 *
	 * @spec openspec/changes/integration-mock-mode/tasks.md
	 */
	public function readSourceConfiguration($source): array {
		if (is_array($source) === true) {
			return $this->configurationOf(data: $source);
		}

		if (is_object($source) === false) {
			return [];
		}

		return $this->objectConfiguration(source: $source);
	}//end readSourceConfiguration()

	/**
	 * The configuration of a source object: through getObject(), jsonSerialize()
	 * or getConfiguration(), in that order of preference.
	 *
	 * @param object $source The source object.
	 *
	 * @return array<string,mixed> The configuration (possibly empty).
	 */
	private function objectConfiguration(object $source): array {
		if (method_exists($source, 'getObject') === true) {
			return $this->configurationOf(data: $source->getObject());
		}

		if (method_exists($source, 'jsonSerialize') === true) {
			return $this->configurationOf(data: $source->jsonSerialize());
		}

		if (method_exists($source, 'getConfiguration') === true) {
			return $this->arrayOrEmpty(value: $source->getConfiguration());
		}

		return [];
	}//end objectConfiguration()

	/**
	 * The `configuration` of serialized source data.
	 *
	 * @param mixed $data The source data.
	 *
	 * @return array<string,mixed> The configuration (possibly empty).
	 */
	private function configurationOf(mixed $data): array {
		if (is_array($data) === false) {
			return [];
		}

		return $this->arrayOrEmpty(value: ($data['configuration'] ?? []));
	}//end configurationOf()

	/**
	 * The value when it is an array, else an empty array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>
	 */
	private function arrayOrEmpty(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end arrayOrEmpty()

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
	public function resolveMockBody(array $config, string $sourceId): array {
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
	}//end resolveMockBody()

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
	public function mockMeta(array $config): array {
		$override      = $this->arrayOrEmpty(value: ($config['mockMeta'] ?? []));
		$correlationId = $this->mockCorrelationId(override: $override);
		$status        = (int)($override['status'] ?? 200);

		$headers = $this->arrayOrEmpty(value: ($override['headers'] ?? []));
		if ($correlationId !== null && isset($headers['X-Correlation-ID']) === false) {
			$headers['X-Correlation-ID'] = $correlationId;
		}

		return [
			'status' => $status,
			'durationMs' => (int)($override['durationMs'] ?? 12),
			'correlationId' => $correlationId,
			'headers' => $this->responses->flattenHeaders(headers: $headers),
		];
	}//end mockMeta()

	/**
	 * The mock correlation id: the override's, else a fresh `MOCK-CID-…`.
	 *
	 * @param array<string,mixed> $override The `mockMeta` override.
	 *
	 * @return string|null
	 */
	private function mockCorrelationId(array $override): ?string {
		$correlationId = ($override['correlationId'] ?? ('MOCK-CID-' . bin2hex(random_bytes(6))));
		if ($correlationId !== null) {
			$correlationId = (string)$correlationId;
		}

		return $correlationId;
	}//end mockCorrelationId()
}//end class
