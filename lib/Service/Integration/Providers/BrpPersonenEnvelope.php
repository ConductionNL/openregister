<?php

/**
 * Reads a HaalCentraal Personen answer for BrpPersonProvider.
 *
 * The persons of a call's body, whatever envelope HaalCentraal used, the
 * Wet-BRP audit metadata of the call, and the degraded answer for a source that
 * is missing or down.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * The persons, the audit metadata and the degraded answer of a BRP call.
 *
 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
 */
class BrpPersonenEnvelope {

	/**
	 * Pull the person objects out of a HaalCentraal response envelope.
	 * HaalCentraal v2 returns the matches under `personen` (or
	 * `_embedded.personen` on some gateways); a bare list is used as-is;
	 * anything else yields an empty list.
	 *
	 * @param array<string,mixed> $response Decoded source response (HAL+JSON).
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
	 */
	public function personen(array $response): array {
		$out = [];
		foreach ($this->personenList(response: $response) as $row) {
			if (is_array($row) === true) {
				$out[] = $row;
			}
		}

		return $out;
	}//end personen()

	/**
	 * Shape the router's transport metadata into the leaf's stable `meta`
	 * contract consumed by the calling app's Wet-BRP audit record:
	 *   - `correlationId` ← the upstream `X-Correlation-ID` response header
	 *     (consumer persists it as `haalcentraalCorrelationId`)
	 *   - `durationMs`    ← the OpenConnector-measured round-trip duration
	 *     (consumer persists it as `responseDuurMs`)
	 *   - `status`        ← the upstream HTTP status code
	 *     (consumer persists it as the response status / `responseCode`)
	 *
	 * The BSN is never present in `meta` — only transport metadata.
	 *
	 * @param array<string,mixed> $meta The router's raw meta array.
	 *
	 * @return array{correlationId: ?string, durationMs: int, status: int}
	 *
	 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
	 */
	public function meta(array $meta): array {
		$correlationId = ($meta['correlationId'] ?? null);
		if ($correlationId !== null) {
			$correlationId = (string)$correlationId;
		}

		return [
			'correlationId' => $correlationId,
			'durationMs' => (int)($meta['durationMs'] ?? 0),
			'status' => (int)($meta['status'] ?? 0),
		];
	}//end meta()

	/**
	 * The empty `meta` shape used on the no-BSN short-circuit (no upstream
	 * call was made, so there is no correlation id / duration / status).
	 *
	 * @return array{correlationId: ?string, durationMs: int, status: int}
	 *
	 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
	 */
	public function emptyMeta(): array {
		return [
			'correlationId' => null,
			'durationMs' => 0,
			'status' => 0,
		];
	}//end emptyMeta()

	/**
	 * Build the degraded envelope mirroring the unconfigured-source
	 * descriptor so the lookup shape stays stable across success +
	 * degraded paths (AD-23).
	 *
	 * @param string $cause One of the ProviderUnavailableException CAUSE_* values.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
	 */
	public function degraded(string $cause): array {
		return [
			'unavailable' => true,
			'cause' => $cause,
			'results' => [],
			'total' => 0,
		];
	}//end degraded()

	/**
	 * The person list of a response: `personen`, else `_embedded.personen`, else a bare list, else none.
	 *
	 * @param array<string,mixed> $response Decoded source response (HAL+JSON).
	 *
	 * @return array<mixed> The rows, not yet checked to be objects.
	 */
	private function personenList(array $response): array {
		$direct = $this->listUnder(container: $response, key: 'personen');
		if ($direct !== null) {
			return $direct;
		}

		$embedded = $this->listUnder(container: ($response['_embedded'] ?? null), key: 'personen');
		if ($embedded !== null) {
			return $embedded;
		}

		if (array_is_list($response) === true) {
			return $response;
		}

		return [];
	}//end personenList()

	/**
	 * The array a container holds under a key, or null when the container or the value is not an array.
	 *
	 * @param mixed  $container The envelope, or part of it.
	 * @param string $key       The key.
	 *
	 * @return array<mixed>|null
	 */
	private function listUnder(mixed $container, string $key): ?array {
		if (is_array($container) === false || isset($container[$key]) === false || is_array($container[$key]) === false) {
			return null;
		}

		return $container[$key];
	}//end listUnder()

	/**
	 * The family answer: the minimised relatives and the transport metadata of both calls.
	 *
	 * @param array<int,array<string,mixed>> $results The minimised relatives.
	 * @param array<string,mixed>            $calls   The calls (`familyCalls()`): `residentCall` and, if made, `relativesCall`.
	 *
	 * @return array<string,mixed> `{ results, total, meta, relativesMeta }`.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function familyAnswer(array $results, array $calls): array {
		$relativesMeta = null;
		if ($calls['relativesCall'] !== null) {
			$relativesMeta = $this->meta(meta: ($calls['relativesCall']['meta'] ?? []));
		}

		return [
			'results' => $results,
			'total' => count($results),
			'meta' => $this->meta(meta: ($calls['residentCall']['meta'] ?? [])),
			'relativesMeta' => $relativesMeta,
		];
	}//end familyAnswer()
}//end class
