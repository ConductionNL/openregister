<?php

/**
 * BRP Answer Shape
 *
 * Shapes what the BRP provider answers: the person rows of a HaalCentraal
 * response, its call meta, and the lookup, family and degraded envelopes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-10-05-integration-brp-haalcentraal/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * Builds the BRP provider's answer envelopes from HaalCentraal responses.
 *
 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-haalcentraal-person-lookup
 */
final class BrpAnswerShape {
	/**
	 * The answer for a BSN lookup the source answered.
	 *
	 * @param array<string,mixed> $envelope The call's `{ body, meta }`.
	 *
	 * @return array<string,mixed> `{ results, total, meta }`.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-haalcentraal-person-lookup
	 */
	public function personenAnswer(array $envelope): array {
		$personen = $this->extractPersonen(response: ($envelope['body'] ?? []));

		return [
			'results' => $personen,
			'total' => count($personen),
			'meta' => $this->shapeMeta(meta: ($envelope['meta'] ?? [])),
		];
	}//end personenAnswer()

	/**
	 * The family answer: the minimised relatives and the transport metadata of both calls.
	 *
	 * @param array<int,array<string,mixed>> $results The minimised relatives.
	 * @param array<string,mixed>            $calls   The calls (`familyCalls()`): `residentCall` and, if made, `relativesCall`.
	 *
	 * @return array<string,mixed> `{ results, total, meta, relativesMeta }`.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function familyAnswer(array $results, array $calls): array {
		$relativesMeta = null;
		if ($calls['relativesCall'] !== null) {
			$relativesMeta = $this->shapeMeta(meta: ($calls['relativesCall']['meta'] ?? []));
		}

		return [
			'results' => $results,
			'total' => count($results),
			'meta' => $this->shapeMeta(meta: ($calls['residentCall']['meta'] ?? [])),
			'relativesMeta' => $relativesMeta,
		];
	}//end familyAnswer()

	/**
	 * The residents count answer: how many people the call returned, and its meta.
	 *
	 * @param array<string,mixed> $envelope The router envelope: `body` and `meta`.
	 *
	 * @return array{total: int, meta: array{correlationId: string|null, durationMs: int, status: int}}
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-count-of-residents-at-an-address-object
	 */
	public function countAnswer(array $envelope): array {
		return [
			'total' => count($this->extractPersonen(response: ($envelope['body'] ?? []))),
			'meta' => $this->shapeMeta(meta: ($envelope['meta'] ?? [])),
		];
	}//end countAnswer()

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
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-person-lookup-relays-wet-brp-audit-metadata
	 */
	public function shapeMeta(array $meta): array {
		$correlationId = ($meta['correlationId'] ?? null);
		if ($correlationId !== null) {
			$correlationId = (string)$correlationId;
		}

		return [
			'correlationId' => $correlationId,
			'durationMs' => (int)($meta['durationMs'] ?? 0),
			'status' => (int)($meta['status'] ?? 0),
		];
	}//end shapeMeta()

	/**
	 * The empty `meta` shape used on the no-BSN short-circuit (no upstream
	 * call was made, so there is no correlation id / duration / status).
	 *
	 * @return array{correlationId: ?string, durationMs: int, status: int}
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-haalcentraal-person-lookup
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
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-haalcentraal-person-lookup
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
	 * Pull the person objects out of a HaalCentraal response envelope.
	 * HaalCentraal v2 returns the matches under `personen` (or
	 * `_embedded.personen` on some gateways); a bare list is used as-is;
	 * anything else yields an empty list.
	 *
	 * @param array<string,mixed> $response Decoded source response (HAL+JSON).
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-haalcentraal-person-lookup
	 */
	public function extractPersonen(array $response): array {
		$out = [];
		foreach (self::personenList(response: $response) as $row) {
			if (is_array($row) === true) {
				$out[] = $row;
			}
		}

		return $out;
	}//end extractPersonen()

	/**
	 * The person list of a response: `personen`, else `_embedded.personen`, else a bare list, else none.
	 *
	 * @param array<string,mixed> $response Decoded source response (HAL+JSON).
	 *
	 * @return array<mixed> The rows, not yet checked to be objects.
	 */
	private static function personenList(array $response): array {
		$direct = self::listUnder(container: $response, key: 'personen');
		if ($direct !== null) {
			return $direct;
		}

		$embedded = self::listUnder(container: ($response['_embedded'] ?? null), key: 'personen');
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
	private static function listUnder(mixed $container, string $key): ?array {
		if (is_array($container) === false || isset($container[$key]) === false || is_array($container[$key]) === false) {
			return null;
		}

		return $container[$key];
	}//end listUnder()
}//end class
